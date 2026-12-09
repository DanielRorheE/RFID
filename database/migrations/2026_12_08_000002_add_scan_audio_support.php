<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table): void {
            $table->string('last_scan_uid', 50)->nullable();
            $table->timestamp('last_scan_at')->nullable();
            $table->foreignId('pending_return_loan_id')->nullable()
                ->constrained('loans')->nullOnDelete();
        });

        Schema::table('scan_events', function (Blueprint $table): void {
            $table->string('audio_event', 40)->nullable();
        });

        Schema::create('audio_announcements', function (Blueprint $table): void {
            $table->id();
            $table->string('event_key', 40)->unique();
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audio_announcements');

        Schema::table('scan_events', function (Blueprint $table): void {
            $table->dropColumn('audio_event');
        });

        Schema::table('devices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pending_return_loan_id');
            $table->dropColumn(['last_scan_uid', 'last_scan_at']);
        });
    }
};
