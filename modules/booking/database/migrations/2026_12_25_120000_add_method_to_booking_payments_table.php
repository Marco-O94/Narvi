<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_payments', function (Blueprint $table) {
            // Such as "klarna": what was chosen, and then what the provider says that it was.
            $table->string('method', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('booking_payments', fn (Blueprint $table) => $table->dropColumn('method'));
    }
};
