<?php
declare(strict_types=1);

$env = require __DIR__ . '/environment.php';

return [
    'host' => $env['DB_HOST'] ?? '127.0.0.1',
    'port' => $env['DB_PORT'] ?? '3306',
    'name' => $env['DB_DATABASE'] ?? 'frameflow',
    'user' => $env['DB_USERNAME'] ?? 'frameflow_app',
    'password' => $env['DB_PASSWORD'] ?? '',
];

