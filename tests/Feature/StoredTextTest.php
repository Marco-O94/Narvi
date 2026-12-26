<?php

namespace Tests\Feature;

use App\Models\Revision;
use App\StoredText;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

class StoredTextTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Words of its own, so that no change of a translation breaks it.
        $directory = sys_get_temp_dir().'/narvi-words-'.uniqid();
        File::makeDirectory($directory);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));
        File::put("$directory/xx.json", (string) json_encode([
            'Could not copy :path.' => 'XX :path XX.',
            'The archive could not be downloaded: :reason' => 'YY: :reason',
            'Files changed by hand: :count. :files.' => 'ZZ :count. :files.',
            'Move them away. Or add an option.' => 'WW.',
            ':names changed' => 'changed (:names)',
            'blocks' => 'BLOCKS',
            'page published' => 'PUBLISHED',
        ]));
        Lang::getLoader()->addJsonPath($directory);
    }

    public function test_a_text_that_was_stored_in_english_is_said_in_the_language_of_the_panel(): void
    {
        $this->assertSame('Could not copy a.txt.', StoredText::inPanel('Could not copy a.txt.'));

        app()->setLocale('xx');

        $this->assertSame('XX a.txt XX.', StoredText::inPanel('Could not copy a.txt.'));
        $this->assertSame('YY: XX /srv/a XX.', StoredText::inPanel('The archive could not be downloaded: Could not copy /srv/a.'));
        // What is wrong and what to do about it, in one text, with one between them that nobody translated.
        $this->assertSame('ZZ 2. a.php, b.php. Nobody knows. WW.', StoredText::inPanel('Files changed by hand: 2. a.php, b.php. Nobody knows. Move them away. Or add an option.'));
        $this->assertSame('../../auth.failed', StoredText::inPanel('../../auth.failed'));
    }

    public function test_the_history_is_in_the_language_of_the_panel(): void
    {
        $this->assertSame('blocks, title for search engines changed, published', Revision::inWords('blocks, seo title changed, published'));

        app()->setLocale('xx');

        $this->assertSame('changed (BLOCKS, title for search engines), PUBLISHED', Revision::inWords('blocks, seo title changed, published'));
        $this->assertSame('accepted a proposed version of "blocks changed"', Revision::inWords('accepted a proposed version of "blocks changed"'));
    }
}
