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
            $table->softDeletes();
            $table->dropUnique(['path']);
        });

        // A page in the trash leaves its path to others.
        DB::statement('create unique index pages_path_unique on pages (path) where deleted_at is null');
    }

    public function down(): void
    {
        // Without the column they would be pages of the site again.
        DB::table('pages')->whereNotNull('deleted_at')->delete();
        DB::statement('drop index pages_path_unique');

        Schema::table('pages', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->unique('path');
        });
    }
};
