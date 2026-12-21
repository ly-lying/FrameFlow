<?php
declare(strict_types=1);

final class StoryboardService
{
    private const LIMITS = [
        'title' => 100, 'description' => 10000, 'shot_type' => 30,
        'camera_movement' => 50, 'character_action' => 10000,
        'dialogue' => 10000, 'prompt' => 10000, 'status' => 20,
    ];

    public function __construct(private PDO $db, private int $project, private int $script) {}

    private function query(string $sql, array $params): PDOStatement
    {
        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            if ($e->getCode() === '42S22') {
                throw new ApiError('分镜表缺少字段，请先执行 database/004_storyboards.sql', 503);
            }
            throw $e;
        }
    }

    private function parentScript(bool $lock = false): void
    {
        $sql = 'SELECT id FROM scripts WHERE project_id = ? AND id = ?';
        if (!$this->query($sql . ($lock ? ' FOR UPDATE' : ''), [$this->project, $this->script])->fetchColumn()) {
            throw new ApiError('项目中不存在该剧本', 404);
        }
    }

    // All writers take the same parent lock, including the first insert into an empty script.
    private function write(callable $operation): mixed
    {
        $this->db->beginTransaction();
        try {
            $this->parentScript(true);
            $result = $operation();
            $this->db->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function all(): array
    {
        $this->parentScript();
        $rows = $this->query('SELECT id, sort_order, title, description, shot_type, duration, status, source
            FROM storyboards WHERE script_id = ? ORDER BY sort_order', [$this->script])->fetchAll();
        $ticks = 0;
        foreach ($rows as $row) {
            $ticks += (int)str_replace('.', '', $row['duration']);
        }
        return ['items' => $rows, 'total' => count($rows), 'total_duration' => $ticks / 100];
    }

    public function get(int $id): array
    {
        $row = $this->query('SELECT b.* FROM storyboards b JOIN scripts s ON b.script_id = s.id
            WHERE s.project_id = ? AND s.id = ? AND b.id = ?', [$this->project, $this->script, $id])->fetch();
        return $row ?: throw new ApiError('当前剧本中不存在此分镜', 404);
    }

    private function validate(array $fields, bool $create = false): array
    {
        if (!$fields || ($create && !isset($fields['title'], $fields['description'], $fields['duration']))) {
            throw new ApiError('请提供镜头标题、画面描述和预计时长', 422);
        }
        foreach ($fields as $name => $value) {
            if ($name === 'duration') {
                if ((!is_numeric($value)) || !preg_match('/^[0-9]{1,4}(?:\.[0-9]{1,2})?$/D', (string)$value)
                    || (float)$value <= 0) {
                    throw new ApiError('时长应为 0.01 至 9999.99 秒，最多两位小数', 422);
                }
                continue;
            }
            if (!isset(self::LIMITS[$name]) || !is_string($value)) {
                throw new ApiError('字段或数据类型错误', 422);
            }
            if (in_array($name, ['title', 'description'], true)) {
                $fields[$name] = preg_replace('/^\s+|\s+$/u', '', $value);
                if ($fields[$name] === '') {
                    throw new ApiError('镜头标题和画面描述不能为空', 422);
                }
            }
            if (mb_strlen($fields[$name]) > self::LIMITS[$name]) {
                throw new ApiError($name . ' 超过长度限制 ' . self::LIMITS[$name], 422);
            }
            if ($name === 'status' && !in_array($value, ['pending','in_progress','completed'], true)) {
                throw new ApiError('无效的分镜状态', 422);
            }
        }
        return $fields;
    }

    private function ids(): array
    {
        return $this->query('SELECT id FROM storyboards WHERE script_id = ? ORDER BY sort_order FOR UPDATE',
            [$this->script])->fetchAll(PDO::FETCH_COLUMN);
    }

    public function create(array $fields): array
    {
        $fields = $this->validate($fields, true);
        return $this->write(function () use ($fields) {
            $last = $this->query('SELECT MAX(sort_order) FROM storyboards WHERE script_id = ?',
                [$this->script])->fetchColumn();
            return $this->insert($fields, (int)$last + 1, 'manual');
        });
    }

    private function insert(array $fields, int $position, string $source): array
    {
        $fields['source'] = $source;
        $fields['script_id'] = $this->script;
        $fields['sort_order'] = $position;
        // Column names come only from the validated field allowlist.
        $columns = implode(', ', array_keys($fields));
        $slots = implode(', ', array_fill(0, count($fields), '?'));
        $this->query("INSERT INTO storyboards ($columns) VALUES ($slots)", array_values($fields));
        return $this->get((int)$this->db->lastInsertId());
    }

    private function snapshot(string $source): array
    {
        $script = $this->query('SELECT content, updated_at FROM scripts WHERE project_id = ? AND id = ?',
            [$this->project, $this->script])->fetch();
        if (!$script) throw new ApiError('项目中不存在该剧本', 404);
        $rows = $this->query('SELECT id, sort_order, updated_at FROM storyboards WHERE script_id = ? ORDER BY sort_order',
            [$this->script])->fetchAll();
        $revision = hash('sha256', serialize([$this->project, $this->script, $source, $script, $rows]));
        return [$revision, $script['content'], $rows];
    }

    public function preview(StoryboardGenerator $generator): array
    {
        $source = $generator->source();
        [$revision, $content, $rows] = $this->snapshot($source);
        // Keep generation outside the database transaction, including future remote calls.
        $items = $generator->generate($content);
        try {
            foreach ($items as $i => $item) $items[$i] = $this->validate($item, true);
        } catch (ApiError $error) {
            if ($source !== 'ai') throw $error;
            throw new ApiError('AI 返回的分镜字段不符合要求，请重新生成。', 502);
        }
        return ['revision' => $revision, 'source' => $source, 'existing' => count($rows), 'items' => $items];
    }

    public function appendPreview(string $revision, array $items, string $source): array
    {
        return $this->write(function () use ($revision, $items, $source) {
            [$current, , $rows] = $this->snapshot($source);
            if ($revision !== $current) {
                throw new ApiError('剧本或分镜已变化，或本次预览已经保存。请刷新后重新拆解。', 409);
            }
            $position = $rows ? (int)end($rows)['sort_order'] : 0;
            $saved = [];
            foreach ($items as $item) {
                if (!is_object($item)) throw new ApiError('分镜格式不正确', 422);
                $fields = $this->validate((array)$item, true);
                $saved[] = $this->insert($fields, ++$position, $source);
            }
            return $saved;
        });
    }

    public function update(array $items): array
    {
        return $this->write(function () use ($items) {
            $updated = [];
            foreach ($items as $item) {
                $id = $item->id ?? null;
                if (!is_int($id) || $id < 1 || $id > 4294967295 || isset($updated[$id])) {
                    throw new ApiError('分镜 ID 无效或重复', 422);
                }
                $fields = (array)$item;
                unset($fields['id']);
                $fields = $this->validate($fields);
                $assignments = implode(', ', array_map(fn($key) => "$key = ?", array_keys($fields)));
                $this->query("UPDATE storyboards SET $assignments WHERE script_id = ? AND id = ?",
                    [...array_values($fields), $this->script, $id]);
                $updated[$id] = $this->get($id);
            }
            return array_values($updated);
        });
    }

    private function renumber(array $ids): void
    {
        if (!$ids) return;
        // Move every position outside the destination range before assigning 1..N.
        $this->query('UPDATE storyboards SET sort_order = sort_order + ?
            WHERE script_id = ? ORDER BY sort_order DESC', [count($ids), $this->script]);
        $stmt = $this->db->prepare('UPDATE storyboards SET sort_order = ? WHERE script_id = ? AND id = ?');
        foreach ($ids as $index => $id) {
            $stmt->execute([$index + 1, $this->script, $id]);
        }
    }

    public function reorder(array $ids): void
    {
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1 || $id > 4294967295) {
                throw new ApiError('无效的镜头序号列表', 422);
            }
        }
        if (count(array_unique($ids)) !== count($ids)) {
            throw new ApiError('镜头不能重复', 422);
        }
        $this->write(function () use ($ids) {
            $current = $this->ids();
            if (count($current) !== count($ids) || array_diff($current, $ids)) {
                throw new ApiError('镜头列表已变化或不属于当前剧本，请刷新后重试', 409);
            }
            $this->renumber($ids);
        });
    }

    public function delete(int $id): void
    {
        $this->write(function () use ($id) {
            if (!$this->query('DELETE FROM storyboards WHERE script_id = ? AND id = ?',
                [$this->script, $id])->rowCount()) {
                throw new ApiError('当前剧本中不存在此分镜', 404);
            }
            $this->renumber($this->ids());
        });
    }
}
