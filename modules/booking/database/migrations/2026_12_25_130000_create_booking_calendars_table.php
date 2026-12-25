<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_resources', function (Blueprint $table) {
            $table->string('calendar_salt', 16)->default('');
        });

        Schema::create('booking_calendars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resource_id')->index()->constrained('booking_resources')->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('address');
            $table->unsignedInteger('busy')->default(0);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('tried_at')->nullable()->index();
            $table->string('error', 500)->nullable();
            $table->string('unread', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('booking_occupancies', function (Blueprint $table) {
            $table->unsignedBigInteger('booking_id')->nullable()->change();
            $table->foreignId('calendar_id')->nullable()->index()->constrained('booking_calendars')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('booking_occupancies')->whereNull('booking_id')->delete();

        Schema::table('booking_occupancies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('calendar_id');
            $table->unsignedBigInteger('booking_id')->nullable(false)->change();
        });
        Schema::dropIfExists('booking_calendars');
        Schema::table('booking_resources', fn (Blueprint $table) => $table->dropColumn('calendar_salt'));
    }
};
