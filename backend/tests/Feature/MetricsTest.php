<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PrometheusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MetricsTest extends TestCase
{
    use RefreshDatabase;

    private string $testSqlitePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testSqlitePath = sys_get_temp_dir().'/prometheus_test_'.uniqid('', true).'.sqlite';
        $this->swapPrometheusPath($this->testSqlitePath);
    }

    protected function tearDown(): void
    {
        foreach ([$this->testSqlitePath, $this->testSqlitePath.'-wal', $this->testSqlitePath.'-shm'] as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    private function swapPrometheusPath(string $path): void
    {
        config(['prometheus.sqlite_path' => $path]);
        $this->app->singleton(PrometheusService::class, fn () => new PrometheusService($path));
    }

    /**
     * Test /metrics endpoint returns 200 with Prometheus exposition content-type.
     */
    public function test_metrics_endpoint_returns_prometheus_exposition_format(): void
    {
        $response = $this->get('/metrics');

        $response->assertStatus(200);
        $this->assertStringStartsWith('text/plain; version=0.0.4', (string) $response->headers->get('Content-Type'));
    }

    /**
     * Test http_requests_total increments and persists in SQLite across separate requests.
     */
    public function test_counter_increments_and_persists_across_separate_requests(): void
    {
        $this->getJson('/api/tasks')->assertStatus(401);

        // Simulate new classic PHP request lifecycle by clearing in-memory registry instance
        $this->app->make(PrometheusService::class)->resetInstance();

        $this->getJson('/api/tasks')->assertStatus(401);

        $this->app->make(PrometheusService::class)->resetInstance();

        $metricsResponse = $this->get('/metrics');
        $metricsResponse->assertStatus(200);

        $body = $metricsResponse->getContent();
        $this->assertStringContainsString('# TYPE http_requests_total counter', $body);
        $this->assertStringContainsString('http_requests_total{method="GET",route="/api/tasks",status="401"} 2', $body);
    }

    /**
     * Test route pattern is used in labels instead of raw URL with resource ID.
     */
    public function test_route_pattern_is_recorded_without_raw_id(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/tasks/999')->assertStatus(404);

        $body = $this->get('/metrics')->getContent();
        $this->assertStringContainsString('http_requests_total{method="GET",route="/api/tasks/{id}",status="404"} 1', $body);
        $this->assertStringNotContainsString('/api/tasks/999', $body);
    }

    /**
     * Test /health and /metrics requests are excluded from http_requests_total traffic counter.
     */
    public function test_health_and_metrics_are_excluded_from_traffic_counter(): void
    {
        $this->getJson('/health')->assertStatus(200);
        $this->get('/metrics')->assertStatus(200);
        $this->get('/metrics')->assertStatus(200);

        $body = $this->get('/metrics')->getContent();
        $this->assertStringNotContainsString('route="/health"', $body);
        $this->assertStringNotContainsString('route="/metrics"', $body);
    }

    /**
     * Test application request still succeeds if Prometheus SQLite storage fails.
     */
    public function test_metric_storage_failure_does_not_break_application_requests(): void
    {
        // Point to an invalid path nested under a regular file
        $blockingFile = sys_get_temp_dir().'/prom_blocker_'.uniqid('', true);
        file_put_contents($blockingFile, 'not-a-directory');

        try {
            $this->swapPrometheusPath($blockingFile.'/cannot_create/metrics.sqlite');

            // Application endpoint must still return its normal 401 response without throwing 500
            $this->getJson('/api/tasks')->assertStatus(401);

            // /metrics also degrades gracefully with 200 empty exposition
            $this->get('/metrics')->assertStatus(200);
        } finally {
            @unlink($blockingFile);
        }
    }
}
