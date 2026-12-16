<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Domain\Authorization\Models\Role;
use App\Domain\Events\Models\Event as TicketEvent;
use App\Domain\Events\Models\Venue;
use App\Domain\Identity\EmailAddress;
use App\Domain\Inventory\Models\Reservation;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Organizations\Models\DataExport;
use App\Domain\Organizations\Models\Invitation;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Ticketing\Models\SalesChannel;
use App\Http\Middleware\AuthenticateUserOrApiKey;
use App\Infrastructure\Health\Checks\DatabaseCheck;
use App\Infrastructure\Health\Checks\RedisCheck;
use App\Infrastructure\Health\Checks\StorageCheck;
use App\Infrastructure\Health\ReadinessProbe;
use App\Policies\ApiCredentialPolicy;
use App\Policies\DataExportPolicy;
use App\Policies\EventPolicy;
use App\Policies\InvitationPolicy;
use App\Policies\MembershipPolicy;
use App\Policies\OrganizationPolicy;
use App\Policies\PromotionPolicy;
use App\Policies\ReservationPolicy;
use App\Policies\RolePolicy;
use App\Policies\SalesChannelPolicy;
use App\Policies\VenuePolicy;
use App\Support\Correlation\CorrelationId;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tenant context per request (and per queued job), never shared.
        $this->app->scoped(TenantContext::class);

        $this->app->bind(ReadinessProbe::class, function (Application $app): ReadinessProbe {
            /** @var array<string, bool> $enabled */
            $enabled = config('health.checks', []);
            $checks = [];

            if (filter_var($enabled['database'] ?? true, FILTER_VALIDATE_BOOL)) {
                $checks[] = new DatabaseCheck($app->make('db'));
            }

            if (filter_var($enabled['redis'] ?? true, FILTER_VALIDATE_BOOL)) {
                $checks[] = new RedisCheck($app->make('redis'), config('health.redis_connections', ['default']));
            }

            if (filter_var($enabled['storage'] ?? true, FILTER_VALIDATE_BOOL)) {
                $checks[] = new StorageCheck($app->make('filesystem'), (string) config('health.storage_disk'));
            }

            return new ReadinessProbe($checks, config('health.critical', []));
        });
    }

    public function boot(): void
    {
        // Fail loudly on lazy loading, silently discarded attributes and
        // missing attributes outside production.
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->configureRateLimiting();
        $this->configureAuthorization();

        // Console commands and the scheduler have no HTTP request; give them
        // a correlation ID so their logs are traceable too. Jobs restore the
        // dispatcher's ID from Context before this listener runs.
        Event::listen(JobProcessing::class, static function (): void {
            CorrelationId::currentOrCreate();
        });

        if ($this->app->runningInConsole()) {
            CorrelationId::currentOrCreate();
        }
    }

    private function configureAuthorization(): void
    {
        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(Membership::class, MembershipPolicy::class);
        Gate::policy(Invitation::class, InvitationPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(ApiCredential::class, ApiCredentialPolicy::class);
        Gate::policy(DataExport::class, DataExportPolicy::class);
        Gate::policy(Venue::class, VenuePolicy::class);
        Gate::policy(TicketEvent::class, EventPolicy::class);
        Gate::policy(SalesChannel::class, SalesChannelPolicy::class);
        Gate::policy(Promotion::class, PromotionPolicy::class);
        Gate::policy(Reservation::class, ReservationPolicy::class);

        // Roles are not tenant-scoped by a global scope (templates have no
        // organization), so {role} is bound explicitly: only templates and
        // the current organization's own roles resolve; others are a 404.
        Route::bind('role', static function (string $value): Role {
            $context = app(TenantContext::class);

            return Role::query()->assignableIn($context->organization())->where('public_id', $value)->firstOrFail();
        });
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', static function (Request $request): Limit {
            $credential = $request->attributes->get(AuthenticateUserOrApiKey::CREDENTIAL_ATTRIBUTE);

            // API credentials: per credential, with an optional own limit.
            if ($credential instanceof ApiCredential) {
                return Limit::perMinute($credential->rate_limit_per_minute ?? (int) config('ticketos.rate_limits.api_credential_per_minute'))
                    ->by('credential:'.$credential->id);
            }

            $perMinute = (int) config('ticketos.rate_limits.api_per_minute', 120);
            $user = $request->user();

            return $user !== null
                ? Limit::perMinute($perMinute)->by('user:'.$user->getAuthIdentifier())
                : Limit::perMinute($perMinute)->by('ip:'.$request->ip());
        });

        // Reservations hold stock: a separate, per-actor budget so a single
        // client cannot lock up inventory with a flood of requests.
        RateLimiter::for('reservations', static function (Request $request): Limit {
            $credential = $request->attributes->get(AuthenticateUserOrApiKey::CREDENTIAL_ATTRIBUTE);
            $perMinute = (int) config('ticketos.rate_limits.reservations_per_minute', 120);

            return $credential instanceof ApiCredential
                ? Limit::perMinute($perMinute)->by('reservations:credential:'.$credential->id)
                : Limit::perMinute($perMinute)->by('reservations:user:'.($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        // Credential stuffing: per e-mail + IP, plus a wider per-IP cap.
        RateLimiter::for('login', static function (Request $request): array {
            $perMinute = (int) config('ticketos.rate_limits.login_per_minute', 5);
            $email = EmailAddress::normalize((string) $request->input('email', ''));

            return [
                Limit::perMinute($perMinute)->by('login:'.hash('sha256', $email.'|'.$request->ip())),
                Limit::perMinute($perMinute * 6)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('auth-mail', static fn (Request $request): Limit => Limit::perMinute(
            (int) config('ticketos.rate_limits.auth_mail_per_minute', 6),
        )->by('auth-mail:'.$request->ip()));

        RateLimiter::for('health', static fn (Request $request): Limit => Limit::perMinute(
            (int) config('ticketos.rate_limits.health_per_minute', 300),
        )->by('ip:'.$request->ip()));
    }
}
