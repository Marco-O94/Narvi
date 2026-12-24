<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_shipping_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->jsonb('countries');
        });

        Schema::create('shop_shipping_ways', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->nullable()->index()->constrained('shop_shipping_zones')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->jsonb('names');
            $table->bigInteger('price')->default(0);
            $table->bigInteger('free_from')->nullable();
            $table->unsignedSmallInteger('days_min')->nullable();
            $table->unsignedSmallInteger('days_max')->nullable();
            $table->text('place')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('shop_vat_rates', function (Blueprint $table) {
            $table->char('country', 2);
            $table->unsignedSmallInteger('home_rate');
            $table->unsignedSmallInteger('rate');
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at');
            $table->primary(['country', 'home_rate']);
        });

        Schema::create('shop_discounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('kind', 10);
            $table->bigInteger('value')->nullable();
            $table->bigInteger('minimum')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_each')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shop_discount_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discount_id')->constrained('shop_discounts');
            $table->foreignId('order_id')->unique()->constrained('shop_orders')->cascadeOnDelete();
            $table->char('email_hash', 64)->nullable();
            $table->bigInteger('amount');
            $table->index(['discount_id', 'email_hash']);
        });
    }

    public function down(): void
    {
        foreach (['discount_uses', 'discounts', 'vat_rates', 'shipping_ways', 'shipping_zones'] as $table) {
            Schema::dropIfExists("shop_$table");
        }
    }
};
