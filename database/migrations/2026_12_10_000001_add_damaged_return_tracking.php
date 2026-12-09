<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table): void {
            $table->unsignedInteger('damaged_quantity')->default(0)->after('quantity');
        });

        Schema::table('loans', function (Blueprint $table): void {
            $table->boolean('returned_damaged')->default(false)->after('returned_at');
            $table->text('damage_notes')->nullable()->after('returned_damaged');
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table): void {
            $table->dropColumn(['returned_damaged', 'damage_notes']);
        });

        Schema::table('items', function (Blueprint $table): void {
            $table->dropColumn('damaged_quantity');
        });
    }
};
