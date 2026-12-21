<?php
declare(strict_types=1);

final class Request
{
    public static function positive(mixed $value, int $max, string $field): int
    {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value) || (int)$value > $max) {
            throw new ApiError($field . ' 超出范围或格式错误', 422);
        }
        return (int)$value;
    }

    public static function body(int $limit = 65536): array
    {
        if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
            throw new ApiError('请使用 application/json', 415);
        }
        $raw = file_get_contents('php://input', false, null, 0, $limit + 1);
        if (strlen($raw) > $limit) {
            throw new ApiError('请求内容过长', 413);
        }
        try {
            $data = json_decode($raw, false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiError('JSON 格式错误', 400);
        }
        if (!is_object($data)) {
            throw new ApiError('请求体应为对象', 422);
        }
        return (array)$data;
    }

}
