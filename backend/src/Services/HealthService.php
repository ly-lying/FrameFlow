<?php
declare(strict_types=1);

final class HealthService
{
    public function databaseStatus(): string
    {
        $config = require __DIR__ . '/../../config/database.php';
        if ($config['password'] === '') {
            return 'unconfigured';
        }

        try {
            $pdo = Database::connect($config);
            return (int) $pdo->query('SELECT 1')->fetchColumn() === 1 ? 'ok' : 'unavailable';
        } catch (InvalidArgumentException) {
            return 'invalid_config';
        } catch (PDOException $e) {
            error_log('Database health check failed: ' . $e->getCode());
            return 'unavailable';
        }
    }
}

