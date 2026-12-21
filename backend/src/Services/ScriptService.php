<?php
declare(strict_types=1);

final class ScriptService
{
    private const SUMMARY = 'id, project_id, title, status, created_at, updated_at';

    public function __construct(private PDO $db) {}

    private function query(string $sql, array $values): PDOStatement
    {
        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($values);
            return $stmt;
        } catch (PDOException $e) {
            if ($e->getCode() === '42S22') {
                throw new ApiError('剧本表缺少字段，请先执行 database/003_scripts.sql', 503);
            }
            if (($e->errorInfo[1] ?? null) === 1452) {
                throw new ApiError('所属项目不存在', 404);
            }
            throw $e;
        }
    }

    private function requireProject(int $project): void
    {
        if (!$this->query('SELECT id FROM projects WHERE id = ?', [$project])->fetchColumn()) {
            throw new ApiError('所属项目不存在', 404);
        }
    }

    public function all(int $project): array
    {
        $this->requireProject($project);
        return $this->query('SELECT ' . self::SUMMARY .
            ' FROM scripts WHERE project_id = ? ORDER BY updated_at DESC, id DESC', [$project])->fetchAll();
    }

    public function get(int $project, int $id): array
    {
        $row = $this->query('SELECT ' . self::SUMMARY .
            ', content FROM scripts WHERE project_id = ? AND id = ?', [$project, $id])->fetch();
        return $row ?: throw new ApiError('该项目中不存在此剧本', 404);
    }

    private function validate(array $fields, bool $creating): array
    {
        if (!$fields || array_diff(array_keys($fields), ['title', 'content', 'status'])
            || ($creating && !isset($fields['title'], $fields['content']))) {
            throw new ApiError('新建需提供标题和正文，仅支持标题、正文与状态字段', 422);
        }
        foreach ($fields as $value) {
            if (!is_string($value)) {
                throw new ApiError('剧本字段必须为字符串', 422);
            }
        }
        if (isset($fields['title'])) {
            $fields['title'] = preg_replace('/^\s+|\s+$/u', '', $fields['title']);
            if ($fields['title'] === '' || mb_strlen($fields['title']) > 100) {
                throw new ApiError('剧本标题需为 1 至 100 个字符', 422);
            }
        }
        if (isset($fields['content']) && mb_strlen($fields['content']) > 300000) {
            throw new ApiError('正文最多 30 万字符', 422);
        }
        if (isset($fields['status']) && !in_array($fields['status'], ['draft', 'writing', 'completed'], true)) {
            throw new ApiError('无效的剧本状态', 422);
        }
        return $fields;
    }

    public function save(int $project, ?int $id, array $fields): array
    {
        $fields = $this->validate($fields, $id === null);
        if ($id === null) {
            $this->requireProject($project);
            $this->query('INSERT INTO scripts (project_id, title, content, status) VALUES (?, ?, ?, ?)',
                [$project, $fields['title'], $fields['content'], $fields['status'] ?? 'draft']);
            $id = (int)$this->db->lastInsertId();
        } else {
            $this->query('UPDATE scripts SET title = COALESCE(?, title), content = COALESCE(?, content),
                status = COALESCE(?, status) WHERE project_id = ? AND id = ?',
                [$fields['title'] ?? null, $fields['content'] ?? null, $fields['status'] ?? null, $project, $id]);
        }
        // An unchanged UPDATE may report zero affected rows.
        return $this->get($project, $id);
    }

    public function delete(int $project, int $id): void
    {
        // InnoDB cascades the related shots within this statement.
        if (!$this->query('DELETE FROM scripts WHERE project_id = ? AND id = ?', [$project, $id])->rowCount()) {
            throw new ApiError('该项目中不存在此剧本', 404);
        }
    }
}
