<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_channel_choices', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20);
            $table->foreignId('category_id')->nullable()->constrained('shop_categories')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('shop_products')->cascadeOnDelete();
            $table->string('choice', 10);
            $table->string('reason', 500);
            $table->string('policy', 2000)->nullable();
            $table->boolean('by_agent')->default(false);
            $table->boolean('waits')->default(false);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['category_id', 'channel']);
            $table->index(['product_id', 'channel']);
        });

        Schema::create('shop_feeds', function (Blueprint $table) {
            $table->string('channel', 20)->primary();
            $table->string('secret', 40);
            $table->unsignedInteger('rows')->nullable();
            $table->unsignedInteger('held_rows')->nullable();
            $table->timestamp('made_at')->nullable();
            $table->timestamp('read_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_feeds');
        Schema::dropIfExists('shop_channel_choices');
    }
};
