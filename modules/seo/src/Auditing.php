<?php

namespace Narvi\Seo;

use Narvi\Core\Blocks\Violation;

/**
 * Sent during a check of the site, after the pages were read. Another module listens to it and adds its own rules.
 */
final class Auditing
{
    /** @var list<array{file: string, path: string, rule: string, message: string, found: mixed, page_id: int|null, question: bool}> */
    public private(set) array $findings = [];

    /** @var array<string, true> the paths that somebody links to */
    public private(set) array $linked = [];

    /** @var array<string, true> the types of the blocks that visitors see somewhere, composites expanded, such as "contact/form" */
    public private(set) array $types = [];

    /** Whether a module said that visitors can write to the site. */
    public private(set) bool $canWrite = false;

    /**
     * @param  Violation  $finding  with "page <path>", "header", "footer" or "site" as the file
     * @param  int|null  $pageId  the page to change, when it is one
     * @param  bool  $isQuestion  it may be right as it is, and only a person knows
     */
    public function add(Violation $finding, ?int $pageId = null, bool $isQuestion = false): void
    {
        $this->findings[] = [...$finding->jsonSerialize(), 'page_id' => $pageId, 'question' => $isQuestion];
    }

    /**
     * Say that visitors find a link to this page, such as in a list that a block of the module shows.
     */
    public function linked(string $path): void
    {
        $this->linked[$path] = true;
    }

    /**
     * Say that visitors can write from a page, such as with a form that the module gives.
     */
    public function canWrite(): void
    {
        $this->canWrite = true;
    }

    /**
     * @param  list<string>  $types
     */
    public function shown(array $types): void
    {
        $this->types += array_fill_keys($types, true);
    }
}
