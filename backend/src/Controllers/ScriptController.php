<?php
declare(strict_types=1);

final class ScriptController
{
    private ScriptService $scripts;

    public function __construct()
    {
        $this->scripts = new ScriptService(Database::application());
    }

    public function index(int $project): array
    {
        return ['code' => 0, 'data' => $this->scripts->all($project)];
    }

    public function show(int $project, int $id): array
    {
        return ['code' => 0, 'data' => $this->scripts->get($project, $id)];
    }

    public function create(int $project): array
    {
        $item = $this->scripts->save($project, null, Request::body(4194304));
        http_response_code(201);
        return ['code' => 0, 'data' => $item];
    }

    public function update(int $project, int $id): array
    {
        return ['code' => 0, 'data' => $this->scripts->save($project, $id, Request::body(4194304))];
    }

    public function delete(int $project, int $id): array
    {
        $this->scripts->delete($project, $id);
        return ['code' => 0, 'data' => ['id' => $id]];
    }
}
