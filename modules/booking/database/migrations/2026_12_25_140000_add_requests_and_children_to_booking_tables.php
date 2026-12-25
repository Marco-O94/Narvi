<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_offers', function (Blueprint $table) {
            $table->boolean('by_request')->default(false);
            $table->unsignedSmallInteger('answer_hours')->default(48);
            $table->jsonb('bands')->default('[]');
        });

        Schema::table('booking_bookings', function (Blueprint $table) {
            $table->boolean('is_request')->default(false);
            $table->timestamp('answered_at')->nullable();
            $table->text('refusal')->nullable();
            $table->jsonb('children')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('booking_offers', fn (Blueprint $table) => $table->dropColumn(['by_request', 'answer_hours', 'bands']));
        Schema::table('booking_bookings', fn (Blueprint $table) => $table->dropColumn(['is_request', 'answered_at', 'refusal', 'children']));
    }
};
