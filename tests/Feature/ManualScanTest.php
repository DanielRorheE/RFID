<?php

namespace Tests\Feature;

use App\Models\Borrower;
use App\Models\Device;
use App\Models\Item;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualScanTest extends TestCase
{
    use RefreshDatabase;

    public function test_browser_serial_heartbeat_marks_reader_online(): void
    {
        $admin = User::factory()->create();
        $device = Device::create([
            'code' => 'KIOSK-USB',
            'name' => 'USB Kiosk',
            'token_hash' => hash('sha256', config('rfid.device_token')),
            'mode' => 'borrow',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->postJson(route('devices.heartbeat', $device))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertTrue($device->fresh()->isOnline());
    }

    public function test_manual_scan_runs_the_borrower_item_return_flow(): void
    {
        $this->withoutMiddleware();

        $admin = User::factory()->create();

        Device::create([
            'code' => 'KIOSK-MANUAL',
            'name' => 'Manual Kiosk',
            'token_hash' => hash('sha256', config('rfid.device_token')),
            'mode' => 'borrow',
            'is_active' => true,
        ]);

        $borrower = Borrower::create([
            'code' => 'BRW-MANUAL',
            'name' => 'Manual Test Borrower',
            'tag_uid' => 'CARD1234',
            'type' => 'student',
        ]);

        $item = Item::create([
            'code' => 'ITM-MANUAL',
            'name' => 'Manual Test Item',
            'uid' => 'ITEM1234',
            'status' => 'available',
            'condition' => 'good',
        ]);

        $this->actingAs($admin)
            ->post(route('dashboard.scan'), ['uid' => $borrower->tag_uid])
            ->assertRedirect()
            ->assertSessionHas('success');

        // The borrower card identifies who will borrow the next item.
        $this->assertSame($borrower->id, Device::firstOrFail()->current_borrower_id);
        $this->assertTrue(Device::firstOrFail()->isOnline());

        $this->actingAs($admin)
            ->post(route('dashboard.scan'), ['uid' => $item->uid])
            ->assertRedirect()
            ->assertSessionHas('success');

        $loan = Loan::firstOrFail();
        $this->assertSame('active', $loan->status);
        $this->assertSame($borrower->id, $loan->borrower_id);
        $this->assertSame('borrowed', $item->fresh()->status);
        $this->assertSame($borrower->id, Device::firstOrFail()->current_borrower_id);

        // The first borrowed-item scan asks for confirmation.
        $this->travel(2)->seconds();
        $this->actingAs($admin)
            ->post(route('dashboard.scan'), ['uid' => $item->uid])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('active', $loan->fresh()->status);
        $this->travel(2)->seconds();
        $this->actingAs($admin)
            ->post(route('dashboard.scan'), ['uid' => $item->uid])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('returned', $loan->fresh()->status);
        $this->assertSame('available', $item->fresh()->status);
        $this->assertNull(Device::firstOrFail()->current_borrower_id);
    }

    public function test_unknown_manual_uid_returns_to_dashboard_with_registration_actions(): void
    {
        $admin = User::factory()->create();
        Device::create([
            'code' => 'KIOSK-UNKNOWN',
            'name' => 'Unknown UID Kiosk',
            'token_hash' => hash('sha256', config('rfid.device_token')),
            'mode' => 'borrow',
            'is_active' => true,
        ]);
        $borrower = Borrower::create([
            'code' => 'BRW-UNKNOWN',
            'name' => 'Existing Borrower',
            'tag_uid' => 'BORROWER1234',
            'type' => 'student',
        ]);

        $this->actingAs($admin)
            ->from(route('dashboard'))
            ->post(route('dashboard.scan'), ['uid' => $borrower->tag_uid])
            ->assertRedirect(route('dashboard'));

        $this->actingAs($admin)
            ->from(route('dashboard'))
            ->post(route('dashboard.scan'), ['uid' => 'UNKNOWN1234'])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('unknown_uid', 'UNKNOWN1234');

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('UNKNOWN1234')
            ->assertSee('Register borrower card')
            ->assertSee('Register item tag');
    }
}
