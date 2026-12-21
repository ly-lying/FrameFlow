<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

final class ApiError extends RuntimeException {}

try {
    $base = dirname(__DIR__);
    require $base . '/src/Core/Database.php';
    require $base . '/src/Services/HealthService.php';
    require $base . '/src/Controllers/HealthController.php';
    require $base . '/src/Services/ProjectService.php';
    require $base . '/src/Controllers/ProjectController.php';
    require $base . '/src/Core/Request.php';
    require $base . '/src/Services/ScriptService.php';
    require $base . '/src/Controllers/ScriptController.php';
    require $base . '/src/Services/StoryboardService.php';
    require $base . '/src/Controllers/StoryboardController.php';
    require $base . '/src/Generators/StoryboardGenerator.php';
    require $base . '/src/Generators/RuleGenerator.php';
    require $base . '/src/Generators/ChatGenerator.php';
    require $base . '/src/Controllers/GenerationController.php';
    $routes = require $base . '/routes/api.php';
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $method = $_SERVER['REQUEST_METHOD'];
    $args = [];
    $parts = explode('/', $path);
    if (array_slice($parts, 0, 4) === ['', 'api', 'v1', 'projects']) {
        foreach ([4 => ['id','项目'], 6 => ['scriptId','剧本'], 8 => ['shotId','分镜']] as $i => [$key,$name]) {
            if (!isset($parts[$i]) || ($i === 8 && in_array($parts[$i], ['order', 'preview', 'confirm'], true))) {
                break;
            }
            $args[] = Request::positive($parts[$i], 4294967295, $name . ' ID');
            $parts[$i] = '{' . $key . '}';
        }
        $path = implode('/', $parts);
    }
    if (!isset($routes[$path])) {
        throw new ApiError('接口不存在', 404);
    }
    if (!isset($routes[$path][$method])) {
        header('Allow: ' . implode(', ', array_keys($routes[$path])));
        throw new ApiError('请求方法不支持', 405);
    }
    [$controller, $action] = $routes[$path][$method];
    $result = (new $controller())->$action(...$args);
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (ApiError $e) {
    http_response_code($e->getCode());
    echo json_encode(['code' => $e->getCode() * 100, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Request failed: ' . $e::class . ' ' . $e->getCode());
    http_response_code(500);
    echo '{"code":50000,"message":"Internal server error"}';
}
