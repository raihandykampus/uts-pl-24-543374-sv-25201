<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Prometheus\CollectorRegistry;
use Prometheus\RenderTextFormat;
use Prometheus\Storage\InMemory;
use Prometheus\Storage\PDO as PrometheusPDO;

class PrometheusService
{
    private ?CollectorRegistry $registry = null;

    private string $sqlitePath;

    public function __construct(?string $sqlitePath = null)
    {
        $this->sqlitePath = $sqlitePath ?? (string) config('prometheus.sqlite_path', storage_path('framework/prometheus_metrics.sqlite'));
    }

    /**
     * Increment the http_requests_total counter safely without breaking app requests.
     */
    public function recordHttpRequest(string $method, string $route, int $status): void
    {
        try {
            $counter = $this->registry()->getOrRegisterCounter(
                '',
                'http_requests_total',
                'Total number of HTTP requests',
                ['method', 'route', 'status']
            );

            $counter->inc([$method, $route, (string) $status]);
        } catch (\Throwable $e) {
            Log::warning('Failed to record Prometheus HTTP metric', [
                'actor_type' => 'system',
                'action' => 'prometheus_metric_record',
                'reason' => 'metric_storage_error',
            ]);
        }
    }

    /**
     * Render all registered metrics in Prometheus text exposition format.
     */
    public function renderMetrics(): string
    {
        $renderer = new RenderTextFormat();

        return $renderer->render($this->registry()->getMetricFamilySamples());
    }

    /**
     * Lazily initialize the CollectorRegistry backed by SQLite PDO.
     */
    public function registry(): CollectorRegistry
    {
        if ($this->registry !== null) {
            return $this->registry;
        }

        $directory = dirname($this->sqlitePath);
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new \RuntimeException("Unable to create Prometheus storage directory: {$directory}");
        }

        $pdo = new \PDO('sqlite:'.$this->sqlitePath, null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        $pdo->exec('PRAGMA journal_mode = WAL;');

        $adapter = new PrometheusPDO($pdo);
        $this->registry = new CollectorRegistry($adapter, false);

        return $this->registry;
    }

    /**
     * Reset cached registry instance (useful when swapping SQLite path in tests).
     */
    public function resetInstance(): void
    {
        $this->registry = null;
    }

    /**
     * Fallback in-memory registry if SQLite initialization fails during /metrics rendering.
     */
    public function renderFallbackEmpty(): string
    {
        $renderer = new RenderTextFormat();
        $fallbackRegistry = new CollectorRegistry(new InMemory(), false);

        return $renderer->render($fallbackRegistry->getMetricFamilySamples());
    }
}
