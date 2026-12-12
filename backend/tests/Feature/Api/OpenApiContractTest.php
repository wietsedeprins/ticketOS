<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * Keeps the OpenAPI contract (openapi/v1.yaml) and the registered /api/v1
 * routes in sync in both directions.
 */
final class OpenApiContractTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $spec;

    protected function setUp(): void
    {
        parent::setUp();

        $this->spec = Yaml::parseFile(base_path('openapi/v1.yaml'));
    }

    public function test_spec_is_openapi_3_with_v1_server(): void
    {
        $this->assertStringStartsWith('3.', (string) $this->spec['openapi']);
        $this->assertStringEndsWith('/api/v1', (string) $this->spec['servers'][0]['url']);
    }

    public function test_every_v1_route_is_documented(): void
    {
        $documented = $this->documentedOperations();

        foreach ($this->registeredOperations() as $operation) {
            $this->assertContains($operation, $documented, "Route [{$operation}] is missing from openapi/v1.yaml.");
        }
    }

    public function test_every_documented_operation_exists(): void
    {
        $registered = $this->registeredOperations();

        foreach ($this->documentedOperations() as $operation) {
            $this->assertContains($operation, $registered, "openapi/v1.yaml documents [{$operation}] but no such route exists.");
        }
    }

    public function test_health_response_matches_documented_required_fields(): void
    {
        $schema = $this->spec['paths']['/health']['get']['responses']['200']['content']['application/json']['schema'];
        $json = $this->getJson('/api/v1/health')->json();

        foreach ($schema['required'] as $key) {
            $this->assertArrayHasKey($key, $json);
        }
        foreach ($schema['properties']['data']['required'] as $key) {
            $this->assertArrayHasKey($key, $json['data']);
        }
    }

    public function test_error_response_matches_documented_schema(): void
    {
        $required = $this->spec['components']['schemas']['ErrorResponse']['properties']['error']['required'];
        $json = $this->getJson('/api/v1/unknown-endpoint')->json();

        $this->assertSame($required, array_keys($json['error']));
    }

    /**
     * @return list<string>
     */
    private function documentedOperations(): array
    {
        $operations = [];

        foreach ($this->spec['paths'] as $path => $item) {
            foreach (array_keys($item) as $method) {
                if (in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    $operations[] = strtoupper($method).' '.$path;
                }
            }
        }

        sort($operations);

        return $operations;
    }

    /**
     * @return list<string>
     */
    private function registeredOperations(): array
    {
        $operations = [];

        /** @var RoutingRoute $route */
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/v1/')) {
                continue;
            }

            $path = '/'.substr($uri, strlen('api/v1/'));

            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }
                $operations[] = $method.' '.$path;
            }
        }

        sort($operations);

        return array_values(array_unique($operations));
    }
}
