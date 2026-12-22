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
        Schema::create('site_settings', function (Blueprint $table): void {
            $table->id();

            // Identity & Branding
            $table->string('site_name', 120)->default('Portal Editorial');
            $table->string('tagline', 200)->nullable();
            $table->text('description')->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('logo_dark_path', 255)->nullable();
            $table->string('icon_path', 255)->nullable();

            // Contact & Address
            $table->string('contact_email', 150)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('whatsapp_number', 40)->nullable();
            $table->string('operational_hours', 150)->nullable();
            $table->text('address')->nullable();
            $table->string('maps_url', 500)->nullable();

            // Footer & Social Media
            $table->text('footer_text')->nullable();
            $table->string('copyright_text', 200)->nullable();
            $table->string('social_facebook', 255)->nullable();
            $table->string('social_instagram', 255)->nullable();
            $table->string('social_x', 255)->nullable();
            $table->string('social_youtube', 255)->nullable();
            $table->string('social_tiktok', 255)->nullable();
            $table->string('social_linkedin', 255)->nullable();

            // Basic SEO
            $table->string('meta_title', 160)->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->string('meta_keywords', 255)->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('site_settings');
    }
};
