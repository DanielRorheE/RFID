<?php

namespace Database\Seeders;

use App\Models\Borrower;
use App\Models\Device;
use App\Models\Item;
use App\Models\Loan;
use App\Models\ScanEvent;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@rfid.local'],
            [
                'name' => 'System Administrator',
                'password' => Hash::make('password'),
            ],
        );

        Device::updateOrCreate(
            ['code' => 'KIOSK-01'],
            [
                'name' => 'Main RFID Kiosk',
                'token_hash' => hash('sha256', config('rfid.device_token')),
                'mode' => 'borrow',
                'is_active' => true,
            ],
        );

        $items = [
            ['code' => 'ITM-0001', 'uid' => '041A2B3C4D5E01', 'name' => 'Dell Latitude 5420', 'category' => 'Laptops', 'location' => 'Lab A / Shelf 1', 'condition' => 'excellent'],
            ['code' => 'ITM-0002', 'uid' => '041A2B3C4D5E02', 'name' => 'MacBook Air M2', 'category' => 'Laptops', 'location' => 'Lab A / Shelf 1', 'condition' => 'excellent'],
            ['code' => 'ITM-0003', 'uid' => '041A2B3C4D5E03', 'name' => 'ESP32 DevKit V1', 'category' => 'Electronics', 'location' => 'Lab B / Bin 4', 'condition' => 'good'],
            ['code' => 'ITM-0004', 'uid' => '041A2B3C4D5E04', 'name' => 'MFRC522 RFID Reader', 'category' => 'Electronics', 'location' => 'Lab B / Bin 4', 'condition' => 'good'],
            ['code' => 'ITM-0005', 'uid' => '041A2B3C4D5E05', 'name' => 'Keysight Multimeter', 'category' => 'Tools', 'location' => 'Lab B / Cabinet 2', 'condition' => 'good'],
            ['code' => 'ITM-0006', 'uid' => '041A2B3C4D5E06', 'name' => 'USB-C Data Cable', 'category' => 'Accessories', 'location' => 'Lab A / Drawer 3', 'condition' => 'good'],
            ['code' => 'ITM-0007', 'uid' => '041A2B3C4D5E07', 'name' => 'OLED I2C Display 0.96"', 'category' => 'Electronics', 'location' => 'Lab B / Bin 5', 'condition' => 'good'],
            ['code' => 'ITM-0008', 'uid' => '041A2B3C4D5E08', 'name' => 'Breadboard 830 Tie Points', 'category' => 'Electronics', 'location' => 'Lab B / Bin 5', 'condition' => 'fair'],
        ];

        foreach ($items as $item) {
            Item::updateOrCreate(['code' => $item['code']], $item + ['status' => 'available']);
        }

        $borrowers = [
            ['code' => 'BRW-0001', 'name' => 'Alice Johnson', 'email' => 'alice@student.rfid.local', 'department' => 'Computer Science', 'tag_uid' => 'B1000000000001', 'type' => 'student'],
            ['code' => 'BRW-0002', 'name' => 'Ben Carter', 'email' => 'ben@student.rfid.local', 'department' => 'Electrical Engineering', 'tag_uid' => 'B1000000000002', 'type' => 'student'],
            ['code' => 'BRW-0003', 'name' => 'Carla Mendes', 'email' => 'carla@staff.rfid.local', 'department' => 'Fab Lab', 'tag_uid' => 'B1000000000003', 'type' => 'staff'],
            ['code' => 'BRW-0004', 'name' => 'Daniel Kim', 'email' => 'daniel@student.rfid.local', 'department' => 'Computer Science', 'tag_uid' => 'B1000000000004', 'type' => 'student'],
        ];

        foreach ($borrowers as $borrower) {
            Borrower::updateOrCreate(['code' => $borrower['code']], $borrower);
        }

        $device = Device::where('code', 'KIOSK-01')->firstOrFail();
        $alice = Borrower::where('code', 'BRW-0001')->firstOrFail();
        $ben = Borrower::where('code', 'BRW-0002')->firstOrFail();

        $activeLoan = Loan::firstOrCreate(
            ['item_id' => Item::where('code', 'ITM-0001')->firstOrFail()->id, 'status' => 'active'],
            [
                'borrower_id' => $alice->id,
                'borrowed_at' => now()->subDays(2),
                'due_at' => now()->addDays(5),
                'notes' => 'Seeded demo checkout',
            ],
        );

        Item::where('id', $activeLoan->item_id)->update(['status' => 'borrowed']);

        if (Loan::count() <= 1) {
            $returned = Loan::create([
                'item_id' => Item::where('code', 'ITM-0005')->firstOrFail()->id,
                'borrower_id' => $ben->id,
                'borrowed_at' => now()->subDays(9),
                'due_at' => now()->subDays(2),
                'returned_at' => now()->subDays(3),
                'status' => 'returned',
                'notes' => 'Seeded demo return',
            ]);

            ScanEvent::create([
                'device_id' => $device->id,
                'uid' => 'ITM-0005',
                'kind' => 'item',
                'action' => 'checkin',
                'success' => true,
                'message' => 'Demo item returned',
                'created_at' => now()->subDays(3),
            ]);
        }
    }
}
