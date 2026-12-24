<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->json('names')->default('[]');
            $table->string('google_category')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('shop_products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('slug', 150)->unique();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->boolean('title_by_ai')->default(false);
            $table->boolean('description_by_ai')->default(false);
            $table->string('brand', 70)->nullable();
            $table->string('condition', 20)->default('new');
            $table->foreignId('category_id')->nullable()->index()->constrained('shop_categories')->nullOnDelete();
            $table->json('options')->default('[]');
            $table->json('details')->default('[]');
            $table->json('pictures')->default('[]');
            $table->unsignedSmallInteger('vat_rate')->nullable();
            $table->text('manufacturer')->nullable();
            $table->text('responsible_person')->nullable();
            $table->text('warnings')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('shop_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('shop_products')->cascadeOnDelete();
            $table->string('language', 35);
            $table->string('slug', 150);
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->boolean('title_by_ai')->default(false);
            $table->boolean('description_by_ai')->default(false);
            $table->text('warnings')->nullable();
            $table->json('words')->default('[]');
            $table->timestamps();
            $table->unique(['product_id', 'language']);
            $table->unique(['language', 'slug']);
        });

        Schema::create('shop_old_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->index()->constrained('shop_products')->cascadeOnDelete();
            $table->string('language', 35)->default('');
            $table->string('slug', 150);
            $table->timestamp('created_at')->nullable();
            $table->unique(['language', 'slug']);
        });

        // Nothing cascades from here on: a code that was used stays, and so do the prices that were asked.
        Schema::create('shop_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->index()->constrained('shop_products');
            $table->string('sku', 50);
            $table->unsignedSmallInteger('position')->default(0);
            $table->json('options')->default('[]');
            $table->string('gtin', 14)->nullable();
            $table->string('mpn', 70)->nullable();
            $table->string('picture')->nullable();
            $table->unsignedInteger('stock')->default(0);
            $table->string('when_sold_out', 20)->default('stop');
            $table->date('available_on')->nullable();
            $table->unsignedInteger('measure')->nullable();
            $table->string('measure_unit', 10)->nullable();
            $table->char('currency', 3)->nullable();
            $table->unsignedInteger('price')->nullable();
            $table->unsignedInteger('sale_price')->nullable();
            $table->timestamp('sale_from')->nullable();
            $table->timestamp('sale_until')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        // Channels may take two codes that differ only in capital letters for one.
        DB::statement('create unique index shop_variants_sku_unique on shop_variants (lower(sku))');

        Schema::create('shop_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('shop_variants');
            $table->char('currency', 3);
            $table->unsignedInteger('price');
            $table->unsignedInteger('sale_price')->nullable();
            $table->timestamp('sale_from')->nullable();
            $table->timestamp('sale_until')->nullable();
            $table->boolean('is_public');
            $table->timestamp('since');
            $table->index(['variant_id', 'id']);
        });

        Schema::create('shop_waiting_prices', function (Blueprint $table) {
            $table->foreignId('variant_id')->primary()->constrained('shop_variants')->cascadeOnDelete();
            $table->unsignedInteger('price');
            $table->unsignedInteger('sale_price')->nullable();
            $table->timestamp('sale_from')->nullable();
            $table->timestamp('sale_until')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['waiting_prices', 'prices', 'variants', 'old_addresses', 'translations', 'products', 'categories'] as $table) {
            Schema::dropIfExists("shop_$table");
        }
    }
};
