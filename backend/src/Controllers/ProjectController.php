<?php
declare(strict_types=1);

final class ProjectController
{
    private ProjectService $projects;

    public function __construct()
    {
        $this->projects = new ProjectService(Database::application());
    }

    public function index(): array
    {
        $q = $_GET;
        $page = Request::positive($q['page'] ?? '1', 1000000, '页码');
        $size = Request::positive($q['page_size'] ?? '9', 100, '每页数量');
        $keyword = $q['keyword'] ?? '';
        $status = $q['status'] ?? '';
        if (array_diff(array_keys($q), ['page','page_size','keyword','status'])
            || !is_string($keyword) || !mb_check_encoding($keyword, 'UTF-8') || mb_strlen($keyword) > 100
            || !in_array($status, ['', 'pending', 'script', 'storyboard', 'completed'], true)) {
            throw new ApiError('搜索或筛选参数错误', 422);
        }
        return ['code' => 0, 'data' => $this->projects->search(trim($keyword), $status, $page, $size)];
    }

    public function show(int $id): array
    {
        return ['code' => 0, 'data' => $this->projects->get($id)];
    }

    public function create(): array
    {
        $project = $this->projects->save(null, Request::body());
        http_response_code(201);
        return ['code' => 0, 'data' => $project];
    }

    public function update(int $id): array
    {
        return ['code' => 0, 'data' => $this->projects->save($id, Request::body())];
    }

    public function delete(int $id): array
    {
        $this->projects->delete($id);
        return ['code' => 0, 'data' => ['id' => $id]];
    }
}
