<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    /**
     * Test health endpoint is publicly accessible without authentication and returns 200 when healthy.
     */
    public function test_health_endpoint_is_publicly_accessible_and_returns_200_when_healthy(): void
    {
        $response = $this->getJson('/health');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'timestamp',
                'services' => [
                    'database',
                    'cache',
                ],
            ])
            ->assertJson([
                'status' => 'healthy',
                'services' => [
                    'database' => 'up',
                    'cache' => 'up',
                ],
            ]);
    }

    /**
     * Test health endpoint returns 503 when database is unavailable.
     */
    public function test_health_endpoint_returns_503_when_database_fails(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->with('SELECT 1')
            ->andThrow(new \PDOException('Database connection failed'));

        $response = $this->getJson('/health');

        $response->assertStatus(503)
            ->assertJson([
                'status' => 'unhealthy',
                'services' => [
                    'database' => 'down',
                ],
            ]);
    }

    /**
     * Test health endpoint returns 503 when cache is unavailable.
     */
    public function test_health_endpoint_returns_503_when_cache_fails(): void
    {
        Cache::shouldReceive('put')
            ->once()
            ->andThrow(new \RuntimeException('Cache service unavailable'));

        $response = $this->getJson('/health');

        $response->assertStatus(503)
            ->assertJson([
                'status' => 'unhealthy',
                'services' => [
                    'cache' => 'down',
                ],
            ]);
    }

    /**
     * Test health endpoint returns 503 when both database and cache fail.
     */
    public function test_health_endpoint_returns_503_when_both_fail(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->with('SELECT 1')
            ->andThrow(new \PDOException('Database connection failed'));

        Cache::shouldReceive('put')
            ->once()
            ->andThrow(new \RuntimeException('Cache service unavailable'));

        $response = $this->getJson('/health');

        $response->assertStatus(503)
            ->assertJson([
                'status' => 'unhealthy',
                'services' => [
                    'database' => 'down',
                    'cache' => 'down',
                ],
            ]);
    }
}

