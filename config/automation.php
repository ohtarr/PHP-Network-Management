<?php

return [
    'python_exe'               => env('PYTHON_EXE'),
    'device_output_retention'  => (int) env('DEVICE_OUTPUT_RETENTION', 0),
    'discovery_cache_timeout'  => env('DISCOVERY_CACHE_TIMEOUT'),
    'discovery_buffer_time'    => env('DISCOVERY_BUFFER_TIME'),
    'default_pagination'       => env('DEFAULT_PAGINATION'),
    'log_retention_days'       => (int) env('LOG_RETENTION_DAYS', 90),
];
