<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('revisions', function (Blueprint $table) {
            // Where visitors found the page in this state. The content holds it too, but reading that for a whole history takes seconds.
            $table->text('public_path')->nullable()->index()->storedAs("case when content->>'published_at' is not null then content->>'path' end");
        });
    }

    public function down(): void
    {
        Schema::table('revisions', function (Blueprint $table) {
            $table->dropColumn('public_path');
        });
    }
};
