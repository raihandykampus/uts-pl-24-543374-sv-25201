<?php

namespace App\Http\Controllers;

use App\Services\PrometheusService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Prometheus\RenderTextFormat;

class MetricsController extends Controller
{
    public function __construct(
        private readonly PrometheusService $prometheus
    ) {}

    /**
     * Expose application metrics in Prometheus text exposition format.
     */
    public function index(): Response
    {
        try {
            $output = $this->prometheus->renderMetrics();
        } catch (\Throwable) {
            Log::warning('Failed to render Prometheus metrics from storage', [
                'actor_type' => 'system',
                'action' => 'prometheus_metrics_scrape',
                'reason' => 'metric_storage_error',
            ]);
            $output = $this->prometheus->renderFallbackEmpty();
        }

        return response($output, 200, [
            'Content-Type' => RenderTextFormat::MIME_TYPE,
        ]);
    }
}
