<?php

namespace Narvi\Measurement;

use App\Mcp\Tools\NarviTool;
use App\Measurement;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('measurement_list_events')]
#[Description('What this site can measure, in its own words: each event with what it means, its fields as a JSON Schema and an example. No other event and no other field exists, and none holds personal data. "tools" are the services connected now that get the events of a visitor, with the purpose of each: "necessary" is one that the owner exempted from consent, and the others get nothing until the visitor agrees. Their "names" say how each calls an event, to find it in its reports: an event that is not there does not reach it. With no tool nothing is measured. You cannot add an event, connect a tool, or state that one needs no consent: a person does it in the admin panel.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListEvents extends NarviTool
{
    public function run(Request $request, Measurement $measurement): ResponseFactory
    {
        if (($violations = $this->check($request, [])) !== []) {
            return $this->refuse($violations);
        }

        $events = [];

        foreach (get_object_vars(Measurement::events()) as $name => $event) {
            $events[] = ['name' => $name, ...get_object_vars($event)];
        }

        $names = array_column($measurement->tools(), 'names', 'name');

        return Response::structured([
            'events' => $events,
            'tools' => array_map(fn (array $tool): array => ['name' => $tool['name'], 'title' => $tool['title'], 'purpose' => $tool['purpose'], 'names' => (object) $names[$tool['name']]], $measurement->forPage()['tools'] ?? []),
        ]);
    }
}
