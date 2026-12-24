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
            $table->string('edit_request_status', 20)->nullable()->index()->after('status');
            $table->text('edit_request_reason')->nullable()->after('edit_request_status');
            $table->foreignId('edit_requested_by')->nullable()->after('edit_request_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('edit_requested_at')->nullable()->after('edit_requested_by');
            $table->foreignId('edit_request_reviewed_by')->nullable()->after('edit_requested_at')->constrained('users')->nullOnDelete();
            $table->timestamp('edit_request_reviewed_at')->nullable()->after('edit_request_reviewed_by');
            $table->text('edit_request_rejection_reason')->nullable()->after('edit_request_reviewed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('edit_requested_by');
            $table->dropConstrainedForeignId('edit_request_reviewed_by');
            $table->dropColumn([
                'edit_request_status',
                'edit_request_reason',
                'edit_requested_at',
                'edit_request_reviewed_at',
                'edit_request_rejection_reason',
            ]);
        });
    }
};
