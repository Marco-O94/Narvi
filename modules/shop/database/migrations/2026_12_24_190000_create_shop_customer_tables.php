<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_customers', function (Blueprint $table) {
            $table->id();
            $table->text('email');
            $table->char('email_hash', 64)->unique();
            $table->text('address')->nullable();
            $table->string('language', 35);
            $table->string('session_key', 40);
            $table->timestamp('signed_in_at');
            $table->timestamps();
        });

        Schema::create('shop_sign_in_links', function (Blueprint $table) {
            $table->char('token_hash', 64)->primary();
            $table->text('email');
            $table->char('email_hash', 64)->index();
            $table->string('language', 35);
            $table->timestamp('expires_at')->index();
        });

        Schema::table('shop_orders', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->index()->constrained('shop_customers')->nullOnDelete();
        });

        Schema::create('shop_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->index()->constrained('shop_orders')->cascadeOnDelete();
            $table->text('number');
            $table->text('name');
            $table->text('email');
            $table->jsonb('lines')->nullable();
            $table->text('articles')->nullable();
            $table->string('language', 35);
            $table->timestamp('sent_at');
            $table->timestamp('handled_at')->nullable()->index();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('shop_mails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->index()->constrained('shop_orders')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('key', 64);
            $table->text('to');
            $table->string('language', 35);
            $table->text('data')->nullable();
            $table->string('status', 10);
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestamp('try_at')->nullable()->index();
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('created_at')->index();
            $table->unique(['kind', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_mails');
        Schema::dropIfExists('shop_withdrawals');
        Schema::table('shop_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('customer_id'));
        Schema::dropIfExists('shop_sign_in_links');
        Schema::dropIfExists('shop_customers');
    }
};
