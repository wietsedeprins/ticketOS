<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Exceptions\ApiException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * The uniform error envelope from docs/TICKETOS_API.md §1. Test-only routes
 * are registered under /api/v1/__test to exercise each exception type.
 */
final class ErrorFormatTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->prefix('api/v1/__test')->group(function (): void {
            Route::post('validation', fn (Request $request) => $request->validate(['name' => ['required', 'string']]));
            Route::get('unauthenticated', fn () => throw new AuthenticationException);
            Route::get('forbidden', fn () => throw new AuthorizationException);
            Route::get('crash', fn () => throw new RuntimeException('SQLSTATE secret internal detail at /var/www/html/app/Secret.php'));
            Route::get('domain', fn () => throw new ApiException('inventory_unavailable', 'The requested quantity is not available.', 409, ['available' => 0]));
            Route::get('throttled', fn () => 'ok')->middleware('throttle:2,1');
        });
    }

    public function test_unknown_route_returns_json_404(): void
    {
        $this->getJson('/api/v1/nope')
            ->assertNotFound()
            ->assertExactJsonStructure(['error' => ['code', 'message', 'details', 'correlation_id']])
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_unknown_route_is_json_even_without_accept_header(): void
    {
        $this->get('/api/v1/nope')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_wrong_method_returns_405(): void
    {
        $this->postJson('/api/v1/health')
            ->assertStatus(405)
            ->assertJsonPath('error.code', 'method_not_allowed');
    }

    public function test_validation_errors_return_422_with_field_details(): void
    {
        $this->postJson('/api/v1/__test/validation', [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['name']]]]);
    }

    public function test_authentication_and_authorization_errors(): void
    {
        $this->getJson('/api/v1/__test/unauthenticated')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
        $this->getJson('/api/v1/__test/forbidden')->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    }

    public function test_domain_api_exception_keeps_code_status_and_details(): void
    {
        $this->getJson('/api/v1/__test/domain')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'inventory_unavailable')
            ->assertJsonPath('error.details.available', 0);
    }

    public function test_unexpected_exception_never_leaks_internals_even_with_debug_enabled(): void
    {
        config(['app.debug' => true]);

        $response = $this->getJson('/api/v1/__test/crash');

        $response->assertStatus(500)->assertJsonPath('error.code', 'internal_error');
        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('SQLSTATE', $body);
        $this->assertStringNotContainsString('/var/www', $body);
        $this->assertStringNotContainsString('trace', $body);
    }

    public function test_rate_limit_returns_429_envelope(): void
    {
        $this->getJson('/api/v1/__test/throttled')->assertOk();
        $this->getJson('/api/v1/__test/throttled')->assertOk();
        $this->getJson('/api/v1/__test/throttled')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertHeader('Retry-After');
    }

    public function test_error_messages_are_localized_from_accept_language(): void
    {
        $this->getJson('/api/v1/nope', ['Accept-Language' => 'nl-BE,nl;q=0.9'])
            ->assertJsonPath('error.message', 'De gevraagde resource werd niet gevonden.')
            ->assertHeader('Content-Language', 'nl');

        $this->getJson('/api/v1/nope', ['Accept-Language' => 'fr'])
            ->assertJsonPath('error.message', "La ressource demandée n'a pas été trouvée.");

        $this->getJson('/api/v1/nope', ['Accept-Language' => 'de'])
            ->assertJsonPath('error.code', 'not_found');
    }
}
