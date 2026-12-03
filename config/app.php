<?php
return [
    'name' => env('APP_NAME', 'دایا‌کشت'),
    'env' => env('APP_ENV', 'production'),
    'debug' => filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOL),
    'url' => rtrim((string) env('APP_URL', ''), '/'),
    'timezone' => env('APP_TIMEZONE', 'Asia/Tehran'),
    'key' => env('APP_KEY', ''),
    'force_https' => filter_var(env('APP_FORCE_HTTPS', false), FILTER_VALIDATE_BOOL),
    'per_page' => 25,
];
