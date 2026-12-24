<?php

use App\Services\Article\ArticleCounterContract;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('article_global_counters', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedInteger('total_count')->default(0);
            $table->unsignedInteger('draft_count')->default(0);
            $table->unsignedInteger('pending_review_count')->default(0);
            $table->unsignedInteger('scheduled_count')->default(0);
            $table->unsignedInteger('published_count')->default(0);
            $table->unsignedInteger('archived_count')->default(0);
            $table->unsignedInteger('featured_count')->default(0);
            $table->unsignedInteger('trashed_count')->default(0);
            $table->unsignedInteger('pending_edit_count')->default(0);
            $table->unsignedInteger('pending_unpublish_count')->default(0);
            $table->unsignedInteger('pending_delete_count')->default(0);
            $table->timestamps();
        });

        // Clean up any legacy global row in article_counters and populate both tables.
        if (Schema::hasTable('article_counters')) {
            DB::table('article_counters')->where('scope_key', 'global')->delete();
        }

        if (Schema::hasTable('articles') && Schema::hasTable('article_counters')) {
            app(ArticleCounterContract::class)->recalculateAll();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('article_global_counters');
    }
};
