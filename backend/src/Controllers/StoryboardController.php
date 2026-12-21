<?php
declare(strict_types=1);

final class StoryboardController
{
    private function board(int $project, int $script): StoryboardService
    {
        return new StoryboardService(Database::application(), $project, $script);
    }

    private function collection(string $key): array
    {
        $body = Request::body(4194304);
        if (array_keys($body) !== [$key] || !is_array($body[$key]) || !$body[$key]) {
            throw new ApiError("请提交非空数组 $key", 422);
        }
        return $body[$key];
    }

    public function index(int $project, int $script): array
    {
        return ['code' => 0, 'data' => $this->board($project, $script)->all()];
    }

    public function show(int $project, int $script, int $id): array
    {
        return ['code' => 0, 'data' => $this->board($project, $script)->get($id)];
    }

    public function create(int $project, int $script): array
    {
        $item = $this->board($project, $script)->create(Request::body(1048576));
        http_response_code(201);
        return ['code' => 0, 'data' => $item];
    }

    public function update(int $project, int $script, int $id): array
    {
        $data = Request::body(1048576);
        if (array_key_exists('id', $data)) {
            throw new ApiError('不能修改分镜 ID', 422);
        }
        $items = $this->board($project, $script)->update([(object)(['id' => $id] + $data)]);
        return ['code' => 0, 'data' => $items[0]];
    }

    public function batch(int $project, int $script): array
    {
        return ['code' => 0, 'data' => $this->board($project, $script)->update($this->collection('items'))];
    }

    public function order(int $project, int $script): array
    {
        $this->board($project, $script)->reorder($this->collection('ids'));
        return ['code' => 0, 'data' => ['ordered' => true]];
    }

    public function delete(int $project, int $script, int $id): array
    {
        $this->board($project, $script)->delete($id);
        return ['code' => 0, 'data' => ['id' => $id]];
    }
}
