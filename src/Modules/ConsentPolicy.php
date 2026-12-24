<?php

namespace Narvi\Core\Modules;

use stdClass;

/**
 * How visitors are asked before a tool measures them, added with Modules::consentPolicy(). Without one no tool is loaded.
 */
interface ConsentPolicy
{
    /** What visitors are asked now. When it changes, a choice made before it counts no more, and they are asked again. */
    public function version(): string;

    /**
     * Whether the owner of the site stated that nobody needs to be asked about this tool with these settings.
     *
     * @param  string  $tool  "<module>/<script>", as in Modules::measurement()
     */
    public function isExempt(string $tool, stdClass $settings): bool;
}
