<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_reviews', function (Blueprint $table) {
            $table->foreignId('page_id')->primary()->constrained()->cascadeOnDelete();
            $table->date('check_by')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_reviews');
    }
};
