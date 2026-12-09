<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table): void {
            // The item the operator has selected for the next person-card scan.
            $table->unsignedBigInteger('pending_item_id')->nullable()->after('current_borrower_id');
            $table->timestamp('pending_item_at')->nullable()->after('pending_item_id');
        });

        Schema::table('loans', function (Blueprint $table): void {
            // Set when a borrower scans their card to start the return confirmation.
            $table->timestamp('return_requested_at')->nullable()->after('returned_at');
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table): void {
            $table->dropColumn(['pending_item_id', 'pending_item_at']);
        });

        Schema::table('loans', function (Blueprint $table): void {
            $table->dropColumn('return_requested_at');
        });
    }
};
