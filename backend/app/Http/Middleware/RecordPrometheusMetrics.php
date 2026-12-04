<?php

namespace App\Http\Middleware;

use App\Services\PrometheusService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordPrometheusMetrics
{
    /**
     * Paths excluded from application traffic counting.
     *
     * @var array<int, string>
     */
    private const EXCLUDED_PATHS = [
        'metrics',
        'health',
        'up',
    ];

    public function __construct(
        private readonly PrometheusService $prometheus
    ) {}

    /**
     * Handle an incoming request and record HTTP request count after response.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $normalizedPath = ltrim($request->path(), '/');
        if (in_array($normalizedPath, self::EXCLUDED_PATHS, true)) {
            return $response;
        }

        try {
            $routeUri = $request->route()?->uri();
            $routeLabel = ($routeUri === null || $routeUri === '')
                ? 'unmatched'
                : '/'.ltrim($routeUri, '/');

            $this->prometheus->recordHttpRequest(
                $request->method(),
                $routeLabel,
                $response->getStatusCode()
            );
        } catch (\Throwable) {
            // Never let metric recording interrupt normal application responses.
        }

        return $response;
    }
}
