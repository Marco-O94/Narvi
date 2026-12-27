<?php

namespace App\Mcp\Tools;

use App\Mcp\Administration;
use App\RevisionConflict;
use App\Site;
use App\Theme;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\ObjectType;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\Violation;

#[Name('save_theme')]
#[Description('Change the look of the whole site: colours, fonts, corners, spacing and texture. Every block follows it, so set it before you design pages. Only what you send changes, and visitors see it at once, on every page. The other colours, such as those of a pressed button or of a link inside a band, are derived for you. A colour on which text would be hard to read is refused with the rule "contrast", and the message gives the nearest shade that passes. "warnings" in the result says when a button hardly shows on the page, or has another colour on a band. Call it with dry_run first.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SaveTheme extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        $options = Theme::options();

        return [
            'revision' => $this->revisionSchema($schema, 'get_theme')->required(),
            'primary' => $this->colourSchema($schema)
                ->description('The main colour of the brand: the buttons, and the text that stands out. Both modes together.'),
            'band' => $this->colourSchema($schema)
                ->description('The background of the sections with the background "primary" and of the cards with the tone "primary". A dark or a very light colour: text cannot be read on a middle one. When "primary" is too close to it, a button there takes the colour of the text. Both modes together.'),
            'neutral' => $schema->string()->enum(array_keys($options['neutral']))
                ->description('The backgrounds, texts and borders. '.implode('. ', $options['neutral']).'.'),
            'font_heading' => $schema->string()->enum(array_keys($options['font']))
                ->description('The font of the titles. get_theme describes each one. No other font can be used.'),
            'font_body' => $schema->string()->enum(array_keys($options['font']))
                ->description('The font of everything else. Choose one that is easy to read in small sizes.'),
            'radius' => $schema->string()->enum(array_keys($options['radius']))
                ->description('How round the corners of buttons, cards and images are.'),
            'density' => $schema->string()->enum(array_keys($options['density']))
                ->description('How much space there is in and between sections, cards and columns. The size of the text does not change.'),
            'texture' => $schema->string()->enum(array_keys($options['texture']))
                ->description('What is drawn over the background of the pages, behind the blocks. '.implode('. ', $options['texture']).'. A section with a background of its own covers it.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        $names = array_keys((array) Theme::defaults());
        $violations = $this->check($request, [
            'revision' => ['required', 'integer:strict'],
            ...array_fill_keys($names, []),
            'dry_run' => ['boolean:strict'],
        ]);

        $values = array_intersect_key($request->all(), array_flip($names));

        if ($values === []) {
            $violations[] = new Violation('arguments', '', 'argument', 'Send at least one of '.implode(', ', $names).'.');
        }

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $site = Site::current();
        // The package gives objects as arrays, and the checks need them as they were sent.
        $theme = json_decode((string) json_encode([...(array) $site->theme, ...$values]));

        if (($violations = Theme::violations($theme)) !== []) {
            return $this->refuse($violations);
        }

        RevisionConflict::check('site', $request->get('revision'), $site->revision, 'get_theme');

        $dryRun = $request->get('dry_run', false);
        $revision = $dryRun ? $site->revision : $site->save(['theme' => $theme]);

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'update', 'changed' => array_keys($values), 'theme' => $theme, 'revision' => $revision, 'warnings' => Theme::warnings($theme)]);
    }

    private function colourSchema(JsonSchema $schema): ObjectType
    {
        $colour = fn (string $mode) => $schema->string()->required()->pattern('^#[0-9a-fA-F]{6}$')
            ->description("Six hexadecimal digits, such as #1d4ed8. For the $mode theme.");

        return $schema->object(['light' => $colour('light'), 'dark' => $colour('dark')])->withoutAdditionalProperties();
    }
}
