<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->string('language', 35)->nullable();
            // The first page of a group has none: its id names the group. So nobody changes a public page to translate it.
            $table->string('translation_group', 36)->nullable();
        });

        // One page for each language in a group. A page of the trash holds no place, as it holds no path.
        DB::statement("CREATE UNIQUE INDEX pages_group_language_unique ON pages ((coalesce(translation_group, id::text)), (coalesce(language, ''))) WHERE deleted_at IS NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX pages_group_language_unique');

        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn(['language', 'translation_group']);
        });
    }
};
