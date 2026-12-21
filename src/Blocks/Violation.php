<?php

namespace Narvi\Core\Blocks;

use JsonSerializable;

/**
 * One reason a block is not valid, precise enough for an agent to fix it.
 */
final readonly class Violation implements JsonSerializable
{
    public function __construct(
        public string $file,
        public string $path,
        public string $rule,
        public string $message,
        public mixed $found = null,
    ) {}

    /**
     * @return array{file: string, path: string, rule: string, message: string, found: mixed}
     */
    public function jsonSerialize(): array
    {
        return [
            'file' => $this->file,
            'path' => $this->path,
            'rule' => $this->rule,
            'message' => $this->message,
            'found' => $this->found,
        ];
    }
}
