<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Prometheus SQLite Storage Path
    |--------------------------------------------------------------------------
    |
    | Path to the SQLite database used by Prometheus\Storage\PDO so counters
    | persist across classic PHP-FPM / FrankenPHP requests without depending
    | on external PostgreSQL or Redis services.
    |
    */
    'sqlite_path' => env('PROMETHEUS_SQLITE_PATH', storage_path('framework/prometheus_metrics.sqlite')),
];
