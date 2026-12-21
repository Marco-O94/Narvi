<?php

namespace Narvi\Core\Blocks;

use JsonSerializable;

/**
 * What narvi:verify found.
 */
final readonly class VerificationReport implements JsonSerializable
{
    /**
     * @param  list<string>  $blocks  directories checked, relative to the project
     * @param  list<Violation>  $violations
     * @param  list<string>  $skipped  checks that did not run, and why
     */
    public function __construct(
        public array $blocks,
        public array $violations,
        public array $skipped = [],
    ) {}

    public function passed(): bool
    {
        return $this->violations === [];
    }

    /**
     * @return array{ok: bool, blocks: list<string>, violations: list<Violation>, skipped: list<string>}
     */
    public function jsonSerialize(): array
    {
        return [
            'ok' => $this->passed(),
            'blocks' => $this->blocks,
            'violations' => $this->violations,
            'skipped' => $this->skipped,
        ];
    }
}
