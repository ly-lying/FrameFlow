<?php
declare(strict_types=1);

final class RuleGenerator implements StoryboardGenerator
{
    public function source(): string
    {
        return 'mock';
    }

    public function generate(string $content): array
    {
        $items = [];
        $scene = '';
        foreach (preg_split('/\R/u', $content) as $line) {
            $line = preg_replace('/^\s+|\s+$/u', '', $line);
            if ($line === '') continue;

            $heading = preg_match('/^(?:第[一二三四五六七八九十百零〇两\d]+[场幕]|场景\s*[\d一二三四五六七八九十:：]|(?:INT|EXT)\.)/iu', $line);
            $speaker = !$heading && preg_match('/^([\p{L}\d·_]{1,16}(?:[（(][^）)]{1,20}[）)])?)\s*[:：]\s*(.+)$/u', $line, $match);
            if ($heading) $scene = mb_substr($line, 0, 80);
            $text = $speaker ? $match[2] : $line;
            $chunks = $speaker || $heading ? [$text] : preg_split('/(?<=[。！？!?])(?=[^”’」』！？!?])/u', $text);
            foreach ($chunks as $chunk) {
                $chunk = trim($chunk);
                if ($chunk === '') continue;
                if (count($items) >= 200 || mb_strlen($chunk) > 9000) {
                    throw new ApiError('单次最多拆解 200 镜，每段最多 9000 字符，请分段处理。', 422);
                }
                $title = $speaker ? $match[1] . ' · 对白' : mb_substr($chunk, 0, 18);
                $description = $speaker ? $match[1] . '说话，镜头聚焦人物表情。' : $chunk;
                $size = $heading ? '全景' : ($speaker ? '近景' : '中景');
                $movement = $heading ? '缓慢推进' : ($speaker ? '固定' : '跟镜');
                $items[] = [
                    'title' => $title,
                    'description' => $description,
                    'shot_type' => $size,
                    'camera_movement' => $movement,
                    'character_action' => ($speaker || $heading) ? '' : $chunk,
                    'dialogue' => $speaker ? $match[1] . '：' . $chunk : '',
                    'duration' => (string)($heading ? 3 : min(15, max(3, (int)ceil(mb_strlen($chunk) / 4)))),
                    'prompt' => implode('，', array_filter([$heading ? '' : $scene, $description, $size, $movement], 'strlen')),
                    'status' => 'pending',
                ];
            }
        }
        if (!$items) throw new ApiError('请先填写并保存剧本正文。', 422);
        return $items;
    }
}
