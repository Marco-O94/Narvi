<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null means that the page was removed on purpose.
        Schema::table('redirects', function (Blueprint $table) {
            $table->unsignedBigInteger('page_id')->nullable()->change();
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->string('seo_title')->nullable();
        });

        Schema::table('media', function (Blueprint $table) {
            $table->jsonb('share')->nullable();
            $table->string('credit')->nullable();
            $table->string('creator')->nullable();
            $table->date('taken_on')->nullable();
            $table->string('license_url', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn(['share', 'credit', 'creator', 'taken_on', 'license_url']);
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('seo_title');
        });

        DB::table('redirects')->whereNull('page_id')->delete();

        Schema::table('redirects', function (Blueprint $table) {
            $table->unsignedBigInteger('page_id')->nullable(false)->change();
        });
    }
};
