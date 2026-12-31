<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->boolean('is_ai_generated')->default(false)->after('allow_comments')->index();
            $table->string('ai_trend_topic', 200)->nullable()->after('is_ai_generated')->index();
            $table->string('ai_image_provider', 32)->nullable()->after('ai_trend_topic');
            $table->timestamp('ai_generated_at')->nullable()->after('ai_image_provider');
            $table->json('ai_sources')->nullable()->after('ai_generated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropIndex(['is_ai_generated']);
            $table->dropIndex(['ai_trend_topic']);
            $table->dropColumn([
                'is_ai_generated',
                'ai_trend_topic',
                'ai_image_provider',
                'ai_generated_at',
                'ai_sources',
            ]);
        });
    }
};
