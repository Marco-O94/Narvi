<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_search_pages', function (Blueprint $table) {
            $table->string('path')->primary();
            $table->unsignedBigInteger('clicks');
            $table->unsignedBigInteger('impressions');
            $table->float('position');
            $table->unsignedBigInteger('ai_clicks')->nullable();
            $table->unsignedBigInteger('ai_impressions')->nullable();
            $table->jsonb('queries');
        });

        Schema::create('seo_indexnow_addresses', function (Blueprint $table) {
            $table->text('path')->primary();
            $table->string('changed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_search_pages');
        Schema::dropIfExists('seo_indexnow_addresses');
    }
};
