<?php

namespace Narvi\Seo;

use App\Models\Media;
use App\Models\Page;
use App\Site;
use App\SiteFrame;
use Narvi\Core\Blocks\BlockRegistry;
use stdClass;

/**
 * What the module adds to the structured data of a public page: who runs the site, and the questions that the page answers.
 */
final class StructuredData
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function nodes(Page $page, Site $site): array
    {
        return [...self::business($page, $site), ...self::questions($page)];
    }

    /**
     * On the home page and on the pages that say who runs the site and how to reach them: elsewhere a visitor does not see it.
     *
     * @return list<array<string, mixed>>
     */
    private static function business(Page $page, Site $site): array
    {
        $business = Business::current();
        $facts = $business->facts;
        $type = match (true) {
            // The page of another module has no id, as a fact that nobody filled in.
            ! $page->exists => null,
            $page->id === $facts['about_page'] => 'AboutPage',
            $page->id === $facts['contact_page'] => 'ContactPage',
            default => null,
        };

        if ($business->isEmpty() || ($type === null && $page->path !== '/')) {
            return [];
        }

        $id = ['@id' => Site::url('/').'#organization'];
        $policies = $business->pages(published: true)['policies_page'];

        return [
            self::filled([
                '@type' => $facts['kind'] === 'local_business' ? 'LocalBusiness' : 'Organization',
                ...$id,
                'name' => $facts['name'] ?? $site->name,
                'url' => Site::url('/'),
                'logo' => Media::findBySrc($site->icon)?->shareUrl(),
                'legalName' => $facts['legal_name'],
                'taxID' => $facts['tax_number'],
                'telephone' => $facts['telephone'],
                'email' => $facts['email'],
                'address' => self::typed('PostalAddress', [
                    'streetAddress' => $facts['street'],
                    'postalCode' => $facts['postal_code'],
                    'addressLocality' => $facts['city'],
                    'addressRegion' => $facts['region'],
                    'addressCountry' => $facts['country'],
                ]),
                'sameAs' => $facts['profiles'],
                'publishingPrinciples' => $policies === null ? null : Site::url($policies),
                ...$facts['kind'] === 'local_business' ? self::place($facts) : [],
            ]),
            ...$page->path === '/' ? [['@type' => 'WebSite', '@id' => Site::url('/').'#website', 'publisher' => $id]] : [],
            ...$type === null ? [] : [['@type' => $type, '@id' => Site::url($page->path).'#webpage', 'about' => $id]],
        ];
    }

    /**
     * What schema.org knows only of a place.
     *
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private static function place(array $facts): array
    {
        return [
            'geo' => $facts['latitude'] === null || $facts['longitude'] === null ? null : self::typed('GeoCoordinates', ['latitude' => $facts['latitude'], 'longitude' => $facts['longitude']]),
            'openingHoursSpecification' => array_map(fn (array $hours): array => [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => array_map(fn (string $day): string => 'https://schema.org/'.ucfirst($day), $hours['days']),
                'opens' => $hours['opens'],
                'closes' => $hours['closes'],
            ], $facts['hours']),
            'specialOpeningHoursSpecification' => array_map(fn (array $days): array => [
                '@type' => 'OpeningHoursSpecification',
                'validFrom' => $days['from'],
                'validThrough' => $days['to'],
                // The same time twice is how a closed day is written.
                'opens' => $days['opens'] ?? '00:00',
                'closes' => $days['closes'] ?? '00:00',
            ], $facts['exceptions']),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function questions(Page $page): array
    {
        $registry = app(BlockRegistry::class);
        $questions = [];
        $read = function (stdClass $block) use (&$read, &$questions): void {
            foreach ($block->type === 'core/faq' ? $block->props->items ?? [] : [] as $item) {
                $questions[] = ['@type' => 'Question', 'name' => $item->question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => self::plain($item->answer)]];
            }

            array_walk($block->children, $read);
        };

        foreach (app(SiteFrame::class)->dress($page) as $block) {
            $read($registry->expand($block));
        }

        return $questions === [] ? [] : [['@type' => 'FAQPage', '@id' => Site::url($page->path).'#webpage', 'mainEntity' => $questions]];
    }

    /**
     * The words of a text with "format": "inline", without its markers.
     *
     * shortcut: it does not follow every rule of resources/js/lib/inline.ts on stars without a pair, which only leaves out or keeps a star. Port that
     * parser when a visitor reads the result.
     */
    public static function plain(string $text): string
    {
        $text = (string) preg_replace('/\[((?:\\\\.|[^\[\]\\\\])+)\]\([^()]*\)/s', '$1', $text);

        do {
            $text = (string) preg_replace('/(?<![\\\\*])(\*{1,3})(?=[^\s*])((?:\\\\.|[^\\\\*])*)(?<=[^\s*])\1(?!\*)/s', '$2', $before = $text);
        } while ($text !== $before);

        return (string) preg_replace(['/\\\\([*\[\]()\\\\])/', '/\s+/'], ['$1', ' '], $text);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>|null null when nothing is filled in
     */
    private static function typed(string $type, array $values): ?array
    {
        $values = self::filled($values);

        return $values === [] ? null : ['@type' => $type, ...$values];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function filled(array $values): array
    {
        return array_filter($values, fn (mixed $value): bool => ! in_array($value, [null, '', []], true));
    }
}
