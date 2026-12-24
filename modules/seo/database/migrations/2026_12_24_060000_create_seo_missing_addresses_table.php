<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_missing_addresses', function (Blueprint $table) {
            $table->string('path')->primary();
            $table->unsignedBigInteger('hits');
            $table->string('referrer')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_missing_addresses');
    }
};
