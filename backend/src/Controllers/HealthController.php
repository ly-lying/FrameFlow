<?php
declare(strict_types=1);

final class HealthController
{
    public function show(): array
    {
        $database = (new HealthService())->databaseStatus();
        http_response_code($database === 'ok' ? 200 : 503);
        return [
            'code' => $database === 'ok' ? 0 : 50301,
            'data' => ['php' => 'ok', 'database' => $database],
        ];
    }
}

