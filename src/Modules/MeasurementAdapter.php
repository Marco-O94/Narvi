<?php

namespace Narvi\Core\Modules;

/**
 * A tool that receives the events of the public site, added with Modules::measurement(). Its script translates them.
 */
interface MeasurementAdapter
{
    /** The name of the tool, for people. */
    public function title(): string;

    /** Statistics or Marketing, never Necessary: only the owner of a site states that a tool needs no consent, in the panel. */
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
     * How the tool calls each event, by the name in schemas/events.json, for whoever reads its numbers. An event that the
     * tool does not get is not there.
     *
     * @return array<string, string>
     */
    public function names(): array;

    /**
     * The sites that the browser of a visitor talks to, such as "https://stats.example.com", for a Content-Security-Policy.
     *
     * @return list<string>
     */
    public function hosts(): array;

    /**
     * How the names start of what the tool leaves in the browser, such as "_pk_": cookies, and what is in the local and the session storage.
     * It is deleted when a visitor refuses or withdraws, and the owner reads it. Give also what it left with other settings than those of now, or
     * nobody deletes that. Empty when it never leaves anything.
     *
     * @return list<non-empty-string>
     */
    public function leaves(): array;
}
