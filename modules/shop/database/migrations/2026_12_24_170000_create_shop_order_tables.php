<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_products', function (Blueprint $table) {
            $table->boolean('withdrawal')->default(true);
        });

        Schema::create('shop_counters', function (Blueprint $table) {
            $table->string('name', 20)->primary();
            $table->bigInteger('value');
        });
        DB::table('shop_counters')->insert(['name' => 'orders', 'value' => 1000]);

        Schema::create('shop_terms', function (Blueprint $table) {
            $table->char('hash', 64)->primary();
            $table->string('language', 35);
            $table->text('text');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('shop_orders', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('number')->nullable()->unique();
            $table->string('status', 20)->index();
            $table->boolean('is_test');
            $table->char('secret_hash', 64)->unique();
            $table->text('secret');
            $table->unsignedBigInteger('cart_id')->nullable();
            $table->char('cart_print', 64);
            $table->text('email')->nullable();
            $table->char('email_hash', 64)->nullable()->index();
            $table->text('phone')->nullable();
            $table->text('note')->nullable();
            $table->string('language', 35);
            $table->char('country', 2);
            $table->char('currency', 3);
            $table->string('vat_mode', 12);
            $table->bigInteger('items_total');
            $table->bigInteger('discount_total');
            $table->bigInteger('shipping_total');
            $table->bigInteger('standard_shipping');
            $table->bigInteger('total');
            $table->bigInteger('vat_total');
            $table->jsonb('vat');
            $table->bigInteger('refunded_total')->default(0);
            $table->string('discount_code', 40)->nullable();
            $table->jsonb('shipping')->nullable();
            $table->char('terms_hash', 64)->nullable();
            $table->foreign('terms_hash')->references('hash')->on('shop_terms');
            $table->timestamp('accepted_at');
            $table->text('visit')->nullable();
            $table->string('problem', 30)->nullable()->index();
            $table->timestamp('pay_until')->nullable()->index();
            $table->string('carrier', 100)->nullable();
            $table->string('tracking', 300)->nullable();
            $table->timestamp('placed_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('anonymised_at')->nullable();
        });

        Schema::create('shop_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->index()->constrained('shop_variants')->nullOnDelete();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('sku', 50);
            $table->string('title', 150);
            $table->jsonb('options');
            $table->string('picture')->nullable();
            $table->unsignedInteger('quantity');
            $table->bigInteger('unit_price');
            $table->bigInteger('list_price')->nullable();
            $table->bigInteger('total');
            $table->bigInteger('discount')->default(0);
            $table->bigInteger('paid');
            $table->unsignedSmallInteger('vat_rate');
            $table->unsignedSmallInteger('home_vat_rate');
            $table->boolean('withdrawal');
            $table->date('available_on')->nullable();
            $table->unsignedInteger('taken')->default(0);
            $table->unsignedInteger('restocked')->default(0);
            $table->unsignedInteger('refunded_quantity')->default(0);
            $table->bigInteger('refunded')->default(0);
            $table->unsignedSmallInteger('position');
        });

        Schema::create('shop_order_addresses', function (Blueprint $table) {
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->text('data');
            $table->primary(['order_id', 'kind']);
        });

        Schema::create('shop_order_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained('shop_orders')->cascadeOnDelete();
            $table->timestamp('at');
            $table->string('what', 40);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('data');
        });

        Schema::create('shop_carts', function (Blueprint $table) {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->string('language', 35);
            $table->char('country', 2)->nullable();
            $table->unsignedBigInteger('way_id')->nullable();
            $table->string('code', 40)->nullable();
            $table->foreignId('order_id')->nullable()->index()->constrained('shop_orders')->nullOnDelete();
            $table->timestamp('touched_at')->index();
        });

        Schema::create('shop_cart_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained('shop_carts')->cascadeOnDelete();
            $table->foreignId('variant_id')->index()->constrained('shop_variants')->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->unique(['cart_id', 'variant_id']);
        });

        Schema::create('shop_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('variant_id')->index()->constrained('shop_variants')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamp('expires_at')->index();
            $table->unique(['order_id', 'variant_id']);
        });

        Schema::create('shop_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('order_id')->index()->constrained('shop_orders')->cascadeOnDelete();
            $table->string('provider', 20);
            $table->boolean('is_test');
            $table->string('status', 20)->index();
            $table->bigInteger('amount');
            $table->char('currency', 3);
            $table->bigInteger('received')->nullable();
            $table->char('received_currency', 3)->nullable();
            $table->string('reference')->nullable();
            $table->string('charge')->nullable()->index();
            $table->text('url')->nullable();
            $table->timestamp('closes_at');
            $table->timestamp('check_at')->nullable()->index();
            $table->unsignedSmallInteger('checks')->default(0);
            $table->timestamp('asked_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'reference']);
        });

        Schema::create('shop_refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('order_id')->index()->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignUuid('payment_id')->nullable()->constrained('shop_payments')->cascadeOnDelete();
            $table->string('status', 20)->index();
            $table->bigInteger('amount');
            $table->bigInteger('shipping')->default(0);
            $table->jsonb('lines');
            $table->bigInteger('free_amount')->default(0);
            $table->jsonb('vat');
            $table->string('reason', 30);
            $table->string('reference')->nullable();
            $table->boolean('is_outside')->default(false);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('check_at')->nullable()->index();
            $table->unsignedSmallInteger('checks')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->unique(['payment_id', 'reference']);
        });

        Schema::create('shop_payment_messages', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('message_id');
            $table->string('type', 100);
            $table->uuid('payment_id')->nullable();
            $table->timestamp('received_at')->index();
            $table->timestamp('handled_at')->nullable();
            $table->unique(['provider', 'message_id']);
        });
    }

    public function down(): void
    {
        foreach (['payment_messages', 'refunds', 'payments', 'reservations', 'cart_lines', 'carts', 'order_history', 'order_addresses', 'order_lines', 'orders', 'terms', 'counters'] as $table) {
            Schema::dropIfExists("shop_$table");
        }

        Schema::dropColumns('shop_products', 'withdrawal');
    }
};
