<?php

namespace Narvi\Seo;

use App\Mcp\Administration;
use App\Mcp\Tools\NarviTool;
use App\RevisionConflict;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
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

#[Name('seo_save_business')]
#[Description('Change the facts of the business. Only the arguments you send change, and a list is replaced as a whole: send null, or an empty list, to remove a fact. Write only what the user told you: never guess a fact, and never take one from another site. Search engines read them at once, from the home page and from the pages named here. They do not appear in the text of any page: write there what visitors must see, and correct the pages that say something else. It needs the revision that seo_get_business gave.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SaveBusiness extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        $text = fn (string $description): Type => $schema->string()->nullable()->max(255)->description($description);
        $time = fn (string $description): Type => $schema->string()->pattern('^([01]\d|2[0-3]):[0-5]\d$')->description($description);
        $day = fn (string $description): Type => $schema->string()->format('date')->description($description);

        return [
            'revision' => $this->revisionSchema($schema, 'seo_get_business')->required(),
            'kind' => $schema->string()->enum(['organization', 'local_business'])
                ->description('"local_business" for one that people visit or that serves an area, such as a shop, a hotel or a plumber. Only then are the hours and the coordinates given to search engines.'),
            'name' => $text('The name that people know. The name of the site is used when it is null.'),
            'legal_name' => $text('The registered name, when it is another one.'),
            'tax_number' => $text('The tax or VAT number.'),
            'street' => $text('Street and number.'),
            'postal_code' => $text('The postal code.'),
            'city' => $text('The city.'),
            'region' => $text('The region, province or state.'),
            'country' => $schema->string()->nullable()->pattern('^[A-Z]{2}$')->description('The country as its ISO code of two letters, such as "IT".'),
            'latitude' => $schema->number()->nullable()->min(-90)->max(90)->description('Send it together with "longitude". Ask for it: never guess it from the address.'),
            'longitude' => $schema->number()->nullable()->min(-180)->max(180)->description('Send it together with "latitude".'),
            'telephone' => $schema->string()->nullable()->description('With the prefix of the country, such as "+39 06 1234567".'),
            'email' => $text('The address that the public writes to.'),
            'hours' => $schema->array()->max(28)
                ->description('The usual opening hours. A day with a break has two entries, and a day without an entry is closed.')
                ->items($schema->object([
                    'days' => $schema->array()->required()->min(1)->items($schema->string()->enum(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'])),
                    'opens' => $time('Such as "09:00".')->required(),
                    'closes' => $time('Such as "18:30". After midnight when it is before "opens".')->required(),
                ])->withoutAdditionalProperties()),
            'exceptions' => $schema->array()->max(50)
                ->description('The days with other hours, such as a holiday. Without "opens" and "closes" it is closed.')
                ->items($schema->object([
                    'from' => $day('The first day, such as "2027-08-10".')->required(),
                    'to' => $day('The last day. The same as "from" for one day.')->required(),
                    'opens' => $time('The opening time on these days.')->nullable(),
                    'closes' => $time('The closing time on these days.')->nullable(),
                ])->withoutAdditionalProperties()),
            'profiles' => $schema->array()->max(20)->items($schema->string())
                ->description('The addresses of the official profiles of the business on other sites, starting with "https://".'),
            'about_page' => $text('The path of the page that says who runs the site, such as "/about".'),
            'contact_page' => $text('The path of the page that says how to reach them.'),
            'policies_page' => $text('The path of the page that says how they work and check what they publish.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        $rules = Business::rules();
        $this->trim($request, array_keys($rules));
        $violations = $this->check($request, [
            'revision' => ['required', 'integer:strict'],
            // Not "sometimes": it would skip what one fact asks of another.
            ...$rules,
            'dry_run' => ['boolean:strict'],
        ], Business::messages());

        $facts = Arr::only($request->all(), array_keys($rules));

        if ($facts === [] && $violations === []) {
            $violations[] = new Violation('arguments', '', 'argument', 'Send at least one fact.');
        }

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $revision = $request->get('revision');
        $dryRun = $request->get('dry_run', false);

        if ($dryRun) {
            RevisionConflict::check('site', $revision, Business::current()->revision, 'seo_get_business');
        } else {
            $revision = Business::save($facts, $revision);
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'update', 'changed' => array_keys($facts), 'revision' => $revision]);
    }
}
