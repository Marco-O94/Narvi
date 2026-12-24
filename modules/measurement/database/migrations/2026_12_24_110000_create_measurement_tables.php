<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('measurement_counts', function (Blueprint $table) {
            $table->string('tool');
            $table->date('day');
            // Empty when the tool does not say on which page.
            $table->string('path');
            $table->string('event');
            $table->unsignedBigInteger('count');

            $table->primary(['tool', 'day', 'path', 'event']);
        });

        Schema::create('measurement_server_events', function (Blueprint $table) {
            $table->id();
            $table->string('tool');
            $table->string('name');
            $table->string('event_id');
            $table->text('payload')->nullable();
            $table->timestamp('happened_at');
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestamp('try_at')->index();

            $table->unique(['tool', 'name', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('measurement_counts');
        Schema::dropIfExists('measurement_server_events');
    }
};
