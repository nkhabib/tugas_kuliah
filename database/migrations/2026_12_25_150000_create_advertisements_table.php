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
        Schema::create('advertisements', function (Blueprint $table): void {
            $table->id();
            $table->string('placement', 40);
            $table->string('title', 120);
            $table->string('description', 300)->nullable();
            $table->string('sponsor_name', 120)->nullable();
            $table->string('badge_label', 40)->nullable();
            $table->string('size_hint', 60)->nullable();
            $table->string('banner_path', 255)->nullable();
            $table->string('alt_text', 180)->nullable();
            $table->string('link_url', 500)->nullable();
            $table->string('cta_text', 60)->nullable();
            $table->boolean('open_in_new_tab')->default(true);
            $table->boolean('is_sponsored')->default(true);
            $table->boolean('show_label')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('priority')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedBigInteger('clicks_count')->default(0);
            $table->timestamps();

            $table->index(['placement', 'is_active', 'priority'], 'advertisements_slot_lookup_index');
            $table->index('is_active', 'advertisements_is_active_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('advertisements');
    }
};
