<?php

declare(strict_types=1);

namespace App\Providers;

use App\Infrastructure\Health\Checks\DatabaseCheck;
use App\Infrastructure\Health\Checks\RedisCheck;
use App\Infrastructure\Health\Checks\StorageCheck;
use App\Infrastructure\Health\ReadinessProbe;
use App\Support\Correlation\CorrelationId;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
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

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', static function (Request $request): Limit {
            $perMinute = (int) config('ticketos.rate_limits.api_per_minute', 120);
            $user = $request->user();

            return $user !== null
                ? Limit::perMinute($perMinute)->by('user:'.$user->getAuthIdentifier())
                : Limit::perMinute($perMinute)->by('ip:'.$request->ip());
        });

        RateLimiter::for('health', static fn (Request $request): Limit => Limit::perMinute(
            (int) config('ticketos.rate_limits.health_per_minute', 300),
        )->by('ip:'.$request->ip()));
    }
}
