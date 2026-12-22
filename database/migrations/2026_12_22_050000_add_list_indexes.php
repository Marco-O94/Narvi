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
            // The counts and the recent pages of the dashboard, without reading the rows, which hold the blocks.
            $table->index('published_at');
            $table->index(['updated_at', 'id']);
        });

        // The order of the list of accounts.
        DB::statement('create index users_list_index on users ((approved_at is null and needs_approval) desc, created_at desc, id desc)');
    }

    public function down(): void
    {
        DB::statement('drop index users_list_index');

        Schema::table('pages', function (Blueprint $table) {
            $table->dropIndex(['updated_at', 'id']);
            $table->dropIndex(['published_at']);
        });
    }
};
