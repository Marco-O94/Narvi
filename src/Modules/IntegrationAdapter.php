<?php

namespace Narvi\Core\Modules;

/**
 * A service that an administrator connects in the panel, added with Modules::integration(). What was connected is in
 * App\Models\Integration. A class can be a MeasurementAdapter too: both have the same title() and schema().
 */
interface IntegrationAdapter
{
    /** The name of the service, for people. */
    public function title(): string;

    /** What the site gets from it, in one sentence. */
    public function description(): string;

    public function group(): IntegrationGroup;

    /**
     * Which data of visitors goes to whom, such as "The address of each page that a visitor opens goes to Acme.". A person
     * confirms it each time they connect the service or change its settings. Null when nothing about visitors leaves the site.
     */
    public function visitorData(): ?string;

    /**
     * The settings that everybody may read, agents included, in the subset of JSON Schema of schemas/props.json.
     *
     * @return array<string, mixed>
     */
    public function schema(): array;

    /**
     * What only goes in: it is stored encrypted, and neither the panel nor a tool shows it again.
     *
     * @return array<string, array{label: string, hint?: string, required?: bool}> by name. Required unless it says otherwise
     */
    public function secrets(): array;
}
