<?php
declare(strict_types=1);

final class Database
{
    public static function application(): PDO
    {
        try {
            return self::connect(require __DIR__ . '/../../config/database.php');
        } catch (PDOException | InvalidArgumentException) {
            throw new ApiError('数据库连接失败，请检查服务及本地配置', 503);
        }
    }

    public static function connect(array $config): PDO
    {
        if ($config['user'] !== 'frameflow_app' || $config['name'] !== 'frameflow'
            || $config['host'] !== '127.0.0.1' || $config['port'] !== '3306'
            || $config['password'] === '') {
            throw new InvalidArgumentException('Invalid local database configuration');
        }

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $config['host'], $config['port'], $config['name']);

        return new PDO($dsn, $config['user'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 3,
        ]);
    }
}

