<?php

namespace Narvi\Core\Blocks;

use RuntimeException;

final class InvalidBlock extends RuntimeException
{
    /**
     * @param  non-empty-list<Violation>  $violations
     */
    public function __construct(public readonly string $directory, public readonly array $violations)
    {
        $first = $violations[0];

        parent::__construct(sprintf(
            'Invalid block in [%s]: %s%s %s%s',
            $directory,
            $first->file,
            $first->path,
            $first->message,
            count($violations) > 1 ? sprintf(' (and %d more)', count($violations) - 1) : '',
        ));
    }
}
