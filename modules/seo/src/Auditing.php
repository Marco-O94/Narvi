<?php

namespace Narvi\Seo;

use Narvi\Core\Blocks\Violation;

/**
 * Sent during a check of the site, after the pages were read. Another module listens to it and adds its own rules.
 */
final class Auditing
{
    /** @var list<array{file: string, path: string, rule: string, message: string, found: mixed, page_id: int|null, question: bool, name: string|null, text: string|null}> */
    public private(set) array $findings = [];

    /** @var array<string, true> the paths that somebody links to */
    public private(set) array $linked = [];

    /**
     * The links to an address of the site where there is something else than a page, such as the login or what a module shows, by path.
     *
     * @var array<string, list<array{broken: Violation, page_id: int|null}>>
     */
    public private(set) array $elsewhere = [];

    /** @var array<string, true> the types of the blocks that visitors see somewhere, composites expanded, such as "contact/form" */
    public private(set) array $types = [];

    /** Whether a module said that visitors can write to the site. */
    public private(set) bool $canWrite = false;

    /**
     * @param  Violation  $finding  with "page <path>", "header", "footer", "template <name>" or "site" as the file
     * @param  int|null  $pageId  the page to change, when it is one
     * @param  bool  $isQuestion  it may be right as it is, and only a person knows
     * @param  string|null  $name  a few words for the list of the panel. Without them it shows the message, and of a question its first sentence
     * @param  string|null  $text  what the panel shows under the name
     */
    public function add(Violation $finding, ?int $pageId = null, bool $isQuestion = false, ?string $name = null, ?string $text = null): void
    {
        $this->findings[] = [...$finding->jsonSerialize(), 'page_id' => $pageId, 'question' => $isQuestion, 'name' => $name, 'text' => $text];
    }

    /**
     * Say that visitors find a link to this page, such as in a list that a block of the module shows.
     */
    public function linked(string $path): void
    {
        $this->linked[$path] = true;
    }

    /**
     * @param  Violation  $broken  what to report when nothing is there after all
     * @param  int|null  $pageId  the page with the link, null for the header and the footer
     */
    public function leadsElsewhere(string $path, Violation $broken, ?int $pageId): void
    {
        $this->elsewhere[$path][] = ['broken' => $broken, 'page_id' => $pageId];
    }

    /**
     * Say that nothing is at one of the paths of $elsewhere, such as the page of something that was deleted. Only the module of an address
     * knows.
     */
    public function leadsNowhere(string $path): void
    {
        foreach ($this->elsewhere[$path] ?? [] as ['broken' => $broken, 'page_id' => $pageId]) {
            $this->add($broken, $pageId, name: __('A link leads nowhere'), text: __('Nothing of the site is at :path. Correct the link, or publish the page.', ['path' => $path]));
        }

        unset($this->elsewhere[$path]);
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
