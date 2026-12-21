<?php
declare(strict_types=1);

final class ProjectService
{
    // Use the same progress calculation in detail, list and filtered counts.
    private const VIEW = <<<'SQL'
        SELECT p.*, COALESCE(a.script_count, 0) AS script_count,
               COALESCE(a.shot_count, 0) AS shot_count,
               CASE WHEN a.script_count IS NULL THEN 'pending'
                    WHEN a.shot_count = 0 THEN 'script'
                    WHEN a.remaining = 0 THEN 'completed'
                    ELSE 'storyboard' END AS status
        FROM projects p
        LEFT JOIN (
            SELECT s.project_id, COUNT(DISTINCT s.id) AS script_count, COUNT(b.id) AS shot_count,
                   SUM(CASE WHEN b.status = 'completed' THEN 0 ELSE 1 END) AS remaining
            FROM scripts s LEFT JOIN storyboards b ON b.script_id = s.id
            GROUP BY s.project_id
        ) a ON a.project_id = p.id
        SQL;

    public function __construct(private PDO $db) {}

    public function search(string $keyword, string $status, int $page, int $size): array
    {
        $from = ' FROM (' . self::VIEW . ') v WHERE 1=1';
        $params = [];
        if ($keyword !== '') {
            $from .= ' AND LOCATE(:keyword, name) > 0';
            $params['keyword'] = $keyword;
        }
        if ($status !== '') {
            $from .= ' AND status = :status';
            $params['status'] = $status;
        }
        $count = $this->db->prepare('SELECT COUNT(*)' . $from);
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $list = $this->db->prepare('SELECT *' . $from . ' ORDER BY updated_at DESC, id DESC LIMIT :size OFFSET :offset');
        foreach ($params as $key => $value) {
            $list->bindValue(':' . $key, $value);
        }
        $list->bindValue(':size', $size, PDO::PARAM_INT);
        $list->bindValue(':offset', ($page - 1) * $size, PDO::PARAM_INT);
        $list->execute();
        return ['items' => $list->fetchAll(), 'total' => $total, 'page' => $page, 'page_size' => $size];
    }

    public function get(int $id): array
    {
        $stmt = $this->db->prepare(self::VIEW . ' WHERE p.id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: throw new ApiError('项目不存在或已删除', 404);
    }

    public function save(?int $id, array $fields): array
    {
        if (!$fields || array_diff(array_keys($fields), ['name', 'description'])
            || ($id === null && !isset($fields['name']))) {
            throw new ApiError('请提交项目名称及有效字段', 422);
        }
        foreach ($fields as $key => $value) {
            if (!is_string($value)) {
                throw new ApiError('名称和简介必须为文本', 422);
            }
            $fields[$key] = preg_replace('/^\s+|\s+$/u', '', $value);
        }
        if (isset($fields['name']) && ($fields['name'] === '' || mb_strlen($fields['name']) > 100)) {
            throw new ApiError('项目名称需为 1 至 100 个字符', 422);
        }
        if (mb_strlen($fields['description'] ?? '') > 2000) {
            throw new ApiError('项目简介最多 2000 个字符', 422);
        }

        if ($id === null) {
            $stmt = $this->db->prepare('INSERT INTO projects (name, description) VALUES (?, ?)');
            $stmt->execute([$fields['name'], $fields['description'] ?? '']);
            $id = (int)$this->db->lastInsertId();
        } else {
            $stmt = $this->db->prepare('UPDATE projects SET name = COALESCE(?, name),
                description = COALESCE(?, description) WHERE id = ?');
            $stmt->execute([$fields['name'] ?? null, $fields['description'] ?? null, $id]);
        }
        return $this->get($id);
    }

    public function delete(int $id): void
    {
        // Both foreign keys cascade within this single atomic InnoDB statement.
        $stmt = $this->db->prepare('DELETE FROM projects WHERE id = ?');
        $stmt->execute([$id]);
        if (!$stmt->rowCount()) {
            throw new ApiError('项目不存在或已删除', 404);
        }
    }
}
