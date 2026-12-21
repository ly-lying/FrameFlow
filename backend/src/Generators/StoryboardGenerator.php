<?php
declare(strict_types=1);

interface StoryboardGenerator
{
    public function source(): string;

    /** @return list<array<string,string>> Editable fields only, without IDs or provenance. */
    public function generate(string $content): array;
}
