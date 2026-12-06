<?php

namespace Database\Seeders;

use App\Models\Borrower;
use App\Models\Item;
use Illuminate\Database\Seeder;

/**
 * Optional seeder for the demo tags listed in the project documentation.
 * Run with: php artisan db:seed --class=PdfDemoSeeder
 */
class PdfDemoSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['code' => 'BRW-PDF-01', 'name' => 'Juan', 'tag_uid' => 'A1B2C3D4', 'type' => 'student'],
            ['code' => 'BRW-PDF-02', 'name' => 'Maria', 'tag_uid' => 'B2C3D4E5', 'type' => 'student'],
        ] as $borrower) {
            Borrower::updateOrCreate(['tag_uid' => $borrower['tag_uid']], $borrower);
        }

        foreach ([
            ['code' => 'ITM-PDF-01', 'uid' => '11223344', 'name' => 'Multimeter', 'category' => 'Tools', 'status' => 'available', 'condition' => 'good'],
            ['code' => 'ITM-PDF-02', 'uid' => '22334455', 'name' => 'Screwdriver', 'category' => 'Tools', 'status' => 'available', 'condition' => 'good'],
        ] as $item) {
            Item::updateOrCreate(['uid' => $item['uid']], $item);
        }
    }
}
