<?php
declare(strict_types=1);

final class GenerationController
{
    private function generator(): StoryboardGenerator
    {
        $env = require __DIR__ . '/../../config/environment.php';
        return match ($env['AI_PROVIDER'] ?? 'mock') {
            'mock' => new RuleGenerator(),
            'openai_compatible' => new ChatGenerator($env),
            default => throw new ApiError('不支持该 AI_PROVIDER 配置。', 503),
        };
    }

    public function mode(): array
    {
        $generator = $this->generator();
        return ['code' => 0, 'data' => $generator instanceof ChatGenerator
            ? $generator->target() : ['source' => 'mock']];
    }

    public function preview(int $project, int $script): array
    {
        $board = new StoryboardService(Database::application(), $project, $script);
        $generator = $this->generator();
        if ($generator instanceof ChatGenerator) {
            $body = Request::body();
            $target = $generator->target();
            ksort($body);
            ksort($target);
            if ($body !== $target) {
                throw new ApiError('AI 服务配置已改变，请刷新页面后重新确认。', 409);
            }
            set_time_limit(135);
        } elseif (($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && Request::body() !== ['source' => 'mock']) {
            throw new ApiError('已切换到模拟模式，请刷新后重试。', 409);
        }
        return ['code' => 0, 'data' => $board->preview($generator)];
    }

    public function confirm(int $project, int $script): array
    {
        $body = Request::body(4194304);
        if (array_diff(array_keys($body), ['revision', 'items']) || !is_string($body['revision'] ?? null)
            || !is_array($body['items'] ?? null) || !$body['items'] || count($body['items']) > 200) {
            throw new ApiError('请提交预览版本和 1 至 200 个分镜。', 422);
        }
        $board = new StoryboardService(Database::application(), $project, $script);
        $rows = $board->appendPreview($body['revision'], $body['items'], $this->generator()->source());
        http_response_code(201);
        return ['code' => 0, 'data' => $rows];
    }
}
