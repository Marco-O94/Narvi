<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_authors', function (Blueprint $table) {
            $table->id();
            $table->string('kind')->default('person');
            $table->string('name');
            $table->string('role')->nullable();
            $table->text('about')->nullable();
            $table->json('qualifications')->default('[]');
            $table->json('subjects')->default('[]');
            $table->string('picture')->nullable();
            $table->json('profiles')->default('[]');
            $table->foreignId('page_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('article_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->foreignId('page_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->index()->constrained('article_authors')->nullOnDelete();
            $table->date('published_on')->nullable()->index();
            $table->date('updated_on')->nullable();
            $table->foreignId('reviewer_id')->nullable()->index()->constrained('article_authors')->nullOnDelete();
            $table->date('reviewed_on')->nullable();
            $table->json('sources')->default('[]');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('article_category_page', function (Blueprint $table) {
            $table->foreignId('page_id')->constrained('articles', 'page_id')->cascadeOnDelete();
            $table->foreignId('category_id')->index()->constrained('article_categories')->cascadeOnDelete();
            $table->primary(['page_id', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_category_page');
        Schema::dropIfExists('articles');
        Schema::dropIfExists('article_categories');
        Schema::dropIfExists('article_authors');
    }
};
