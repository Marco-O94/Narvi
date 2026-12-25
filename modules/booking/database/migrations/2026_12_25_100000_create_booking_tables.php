<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_offers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('slug', 150)->unique();
            $table->jsonb('former_slugs')->default('[]');
            $table->jsonb('texts');
            $table->jsonb('pictures')->default('[]');
            $table->string('unit', 10);
            $table->unsignedInteger('unit_minutes')->nullable();
            $table->unsignedSmallInteger('min_units')->default(1);
            $table->unsignedSmallInteger('max_units')->default(1);
            $table->time('check_in')->nullable();
            $table->time('check_out')->nullable();
            $table->unsignedInteger('buffer_before')->default(0);
            $table->unsignedInteger('buffer_after')->default(0);
            $table->unsignedSmallInteger('min_people')->default(1);
            $table->unsignedSmallInteger('max_people')->default(1);
            $table->string('takes', 10)->default('one');
            $table->boolean('chooses_resource')->default(false);
            $table->unsignedInteger('lead_minutes')->default(0);
            $table->unsignedSmallInteger('horizon_days')->default(365);
            $table->string('payment', 10)->default('arrival');
            $table->unsignedSmallInteger('deposit_percent')->nullable();
            $table->bigInteger('deposit_amount')->nullable();
            $table->jsonb('cancellation')->default('[]');
            $table->unsignedSmallInteger('vat_rate')->nullable();
            $table->boolean('withdrawal')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('booking_resources', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->jsonb('texts')->nullable();
            $table->unsignedInteger('capacity')->default(1);
            $table->string('shares', 10)->default('any');
            $table->unsignedSmallInteger('min_people')->default(1);
            $table->unsignedSmallInteger('max_people')->nullable();
            $table->string('timezone', 64)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('booking_offer_resource', function (Blueprint $table) {
            $table->foreignId('offer_id')->constrained('booking_offers')->cascadeOnDelete();
            $table->foreignId('resource_id')->index()->constrained('booking_resources')->restrictOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->primary(['offer_id', 'resource_id']);
        });

        Schema::create('booking_schedule', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->nullable()->index()->constrained('booking_offers')->cascadeOnDelete();
            $table->foreignId('resource_id')->nullable()->index()->constrained('booking_resources')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->boolean('is_exception')->default(false);
            $table->date('from_date')->nullable();
            $table->date('until_date')->nullable();
            $table->jsonb('weekdays')->nullable();
            $table->time('opens')->nullable();
            $table->time('closes')->nullable();
            $table->unsignedSmallInteger('every_minutes')->nullable();
            $table->string('note', 200)->nullable();
        });

        Schema::create('booking_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->index()->constrained('booking_offers')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('resource_id')->nullable()->index()->constrained('booking_resources')->cascadeOnDelete();
            $table->date('from_date')->nullable();
            $table->date('until_date')->nullable();
            $table->jsonb('weekdays')->nullable();
            $table->time('from_time')->nullable();
            $table->time('until_time')->nullable();
            $table->unsignedSmallInteger('min_people')->nullable();
            $table->unsignedSmallInteger('max_people')->nullable();
            $table->unsignedSmallInteger('min_units')->nullable();
            $table->bigInteger('amount');
            $table->string('per', 12);
        });

        Schema::create('booking_terms', function (Blueprint $table) {
            $table->char('hash', 64)->primary();
            $table->string('language', 35);
            $table->text('text');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('booking_bookings', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('number')->nullable()->unique();
            $table->string('status', 20)->index();
            $table->boolean('is_test');
            $table->char('secret_hash', 64)->unique();
            $table->text('secret');
            $table->string('form_key', 64)->nullable()->unique();
            $table->char('print', 64)->nullable();
            $table->string('source', 10);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('problem', 30)->nullable()->index();
            $table->unsignedInteger('revision')->default(1);

            $table->foreignId('offer_id')->nullable()->index()->constrained('booking_offers')->nullOnDelete();
            $table->string('title', 200);
            $table->jsonb('resource_names');
            $table->foreignId('resource_id')->nullable()->constrained('booking_resources')->nullOnDelete();
            $table->unsignedSmallInteger('people');
            $table->unsignedSmallInteger('units');
            $table->string('unit', 10);

            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('timezone', 64);
            $table->date('first_date');
            $table->date('last_date');
            $table->string('starts_local', 5);
            $table->string('ends_local', 5);

            $table->text('name')->nullable();
            $table->text('email')->nullable();
            $table->text('phone')->nullable();
            $table->text('note')->nullable();
            $table->char('email_hash', 64)->nullable()->index();
            $table->string('language', 35);

            $table->char('currency', 3);
            $table->jsonb('lines');
            $table->bigInteger('total');
            $table->unsignedSmallInteger('vat_rate')->nullable();
            $table->bigInteger('vat_total');
            $table->string('payment', 10);
            $table->bigInteger('due_now');
            $table->bigInteger('paid_total')->default(0);
            $table->bigInteger('paid_outside')->default(0);
            $table->bigInteger('refunded_total')->default(0);
            $table->bigInteger('to_give_back')->default(0);

            $table->jsonb('cancellation');
            $table->boolean('withdrawal');
            $table->timestamp('withdrawn_at')->nullable();
            $table->char('terms_hash', 64)->nullable();
            $table->foreign('terms_hash')->references('hash')->on('booking_terms');
            $table->timestamp('accepted_at')->nullable();

            $table->timestamp('hold_until')->nullable()->index();
            $table->timestamp('placed_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->boolean('no_show')->default(false);
            $table->text('visit')->nullable();
            $table->timestamp('anonymised_at')->nullable();
            $table->index(['status', 'starts_at']);
        });

        Schema::create('booking_occupancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->index()->constrained('booking_bookings')->cascadeOnDelete();
            $table->foreignId('resource_id')->constrained('booking_resources')->restrictOnDelete();
            $table->unsignedBigInteger('offer_id')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('from_at');
            $table->timestamp('until_at');
            $table->unsignedInteger('units');
            $table->timestamp('expires_at')->nullable();
            $table->index(['resource_id', 'until_at']);
        });

        Schema::create('booking_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->index()->constrained('booking_bookings')->cascadeOnDelete();
            $table->timestamp('at');
            $table->string('what', 40);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('data');
        });

        Schema::create('booking_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('booking_id')->index()->constrained('booking_bookings')->restrictOnDelete();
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

        Schema::create('booking_refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('booking_id')->index()->constrained('booking_bookings')->restrictOnDelete();
            $table->foreignUuid('payment_id')->constrained('booking_payments')->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->bigInteger('amount');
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

        Schema::create('booking_mails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->nullable()->index()->constrained('booking_bookings')->cascadeOnDelete();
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

        Schema::create('booking_counters', function (Blueprint $table) {
            $table->string('name', 20)->primary();
            $table->bigInteger('value');
        });
        DB::table('booking_counters')->insert(['name' => 'bookings', 'value' => 1000]);
    }

    public function down(): void
    {
        // The calendars came later, and hold on to the resources.
        foreach (['counters', 'mails', 'refunds', 'payments', 'history', 'occupancies', 'calendars', 'bookings', 'terms', 'prices', 'schedule', 'offer_resource', 'resources', 'offers'] as $table) {
            Schema::dropIfExists("booking_$table");
        }
    }
};
