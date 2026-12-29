<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the optional Spanish text of news, guides and pages.
     */
    public function up(): void
    {
        Schema::table('news_posts', function (Blueprint $table): void {
            $table->string('title_es', 160)->nullable();
            $table->string('excerpt_es', 300)->nullable();
            $table->text('body_es')->nullable();
        });
    }

    /**
     * Removes the Spanish text.
     */
    public function down(): void
    {
        Schema::table('news_posts', function (Blueprint $table): void {
            $table->dropColumn(['title_es', 'excerpt_es', 'body_es']);
        });
    }
};
