<?php

namespace Narvi\Booking\Tools;

use App\Mcp\Tools\NarviTool;
use App\Site;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Booking\Offers\Offer;
use Throwable;

#[Name('booking_save_offer')]
#[Description('Write the texts and the pictures of something that can be booked, or add a new offer as a draft. Only what you send changes. Everything here is read by people who then pay and travel: write only what the user told you, never make up a size, a service, a view, a distance, an accessibility or a rating, and ask for what is missing. Write no price, no opening hour, no number of places and no rule to cancel in a text: the page shows them as they are now, and yours would stay when they change. This tool does not set how it is booked, for how many, its resources, hours, prices, payment, VAT or rules to cancel, and it publishes nothing: a person does it in the admin panel, under Offers. "missing" says what a draft still needs. A change of the texts of a published offer is public at once.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class SaveOffer extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The offer to change. Leave it out to add one.'),
            'revision' => $this->revisionSchema($schema, 'booking_get_offer', 'Required with id, refused without it. '),
            'texts' => $schema->object()->description('The texts by language of the site: {"en": {"title", "summary", "description"}}. "title" of at most 150 characters, "summary" one or two sentences of at most 300, "description" at most 5000 characters of plain text with line breaks, no HTML and no Markdown. What you leave out stays, null for a text or for a language takes it away. A new offer needs the title in the language of the site.'),
            'pictures' => $schema->array()->max(20)->description('The pictures, the main one first, as a whole list. Only pictures of what is booked.')->items($schema->object([
                'src' => $schema->string()->required()->description('The src of an image from list_media.'),
                'alt' => $schema->string()->nullable()->max(1000)->description('What it shows.'),
            ])->withoutAdditionalProperties()),
            'slug' => $schema->string()->max(100)->description('The end of its address, "/book/<slug>". Left out, it is made from the title of a new offer. After a change the old address leads to the new one.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        return self::isPublic(Offer::query(), $request->get('id'));
    }

    public function run(Request $request): ResponseFactory
    {
        $id = $request->get('id');
        $isNew = $id === null;
        $main = Site::current()->language;
        $rules = Arr::where(Offer::rules($isNew), fn (array $rules, string $name): bool => preg_match('/^(slug|texts|pictures)(\.|$)/D', $name) === 1);

        if (($violations = $this->check($request, [
            'id' => ['nullable', 'integer:strict'],
            'revision' => $isNew ? ['prohibited'] : ['required', 'integer:strict'],
            ...$rules,
            // Those that are stored stay.
            "texts.$main" => [$isNew ? 'required' : 'filled', 'array:title,summary,description'],
            "texts.$main.title" => [$isNew ? 'required' : 'filled', ...array_diff($rules["texts.$main.title"], ['bail', 'required_with:texts'])],
            'dry_run' => ['boolean:strict'],
        ])) !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);
        DB::beginTransaction();

        try {
            $offer = $isNew ? new Offer : Offer::query()->whereKey($id)->lockForUpdate()->first();

            if ($offer !== null) {
                $values = array_filter($request->all(['slug', 'texts', 'pictures']), fn (mixed $value): bool => $value !== null);

                foreach ($values['texts'] ?? [] as $language => $texts) {
                    $values['texts'][$language] = $texts === null ? null : [...$offer->texts[$language] ?? [], ...$texts];
                }

                $offer->write($values, $request->get('revision'));
                $shown = GetOffer::shown($offer->refresh());
            }

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        return $offer === null ? $this->refuse([GetOffer::unknown('id', $id)]) : Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            'action' => $isNew ? 'create' : 'update',
            'revision' => $shown['revision'],
            'offer' => [...$shown, ...$dryRun && $isNew ? ['id' => null] : []],
        ]);
    }
}
