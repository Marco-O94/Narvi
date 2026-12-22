<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->string('share_image')->nullable();
            $table->boolean('noindex')->default(false);
        });

        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('path')->unique();
            $table->foreignId('page_id')->index()->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('redirects');

        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn(['share_image', 'noindex']);
        });
    }
};
