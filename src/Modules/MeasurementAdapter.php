<?php

namespace Narvi\Core\Modules;

/**
 * A tool that receives the events of the public site, added with Modules::measurement(). Its script translates them.
 */
interface MeasurementAdapter
{
    /** The name of the tool, for people. */
    public function title(): string;

    /** Necessary only where the owner of the site stated it: a visitor is not asked about it. */
    public function purpose(): Purpose;

    /**
     * What settings() gives, in the subset of JSON Schema of schemas/props.json.
     *
     * @return array<string, mixed>
     */
    public function schema(): array;

    /**
     * What the script gets, or null while the tool is not connected: a page then loads nothing of it. Every visitor can read
     * it, so never a secret.
     *
     * @return array<string, mixed>|null
     */
    public function settings(): ?array;

    /**
     * The sites that the browser of a visitor talks to, such as "https://stats.example.com", for a Content-Security-Policy.
     *
     * @return list<string>
     */
    public function hosts(): array;
}
