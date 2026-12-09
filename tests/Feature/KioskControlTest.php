<?php

namespace Tests\Feature;

use App\Models\Borrower;
use App\Models\Device;
use App\Models\Item;
use App\Models\Loan;
use App\Models\ScanEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KioskControlTest extends TestCase
{
    use RefreshDatabase;

    private Device $device;

    private User $admin;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();

        $this->device = Device::create([
            'code' => 'KIOSK-QA',
            'name' => 'QA Kiosk',
            'token_hash' => hash('sha256', config('rfid.device_token')),
            'mode' => 'borrow',
            'is_active' => true,
        ]);

        $this->headers = ['X-Device-Token' => config('rfid.device_token')];
    }

    public function test_api_mode_requires_a_valid_device_token(): void
    {
        $this->postJson('/api/device/mode', ['mode' => 'return'])
            ->assertUnauthorized()
            ->assertJsonPath('ok', false);
    }

    public function test_api_mode_switches_mode_and_clears_the_active_borrower(): void
    {
        $borrower = Borrower::create([
            'code' => 'BRW-QA',
            'name' => 'QA Borrower',
            'tag_uid' => 'B1000000000077',
            'type' => 'student',
        ]);

        $this->device->forceFill(['current_borrower_id' => $borrower->id])->save();

        $this->postJson('/api/device/mode', ['mode' => 'return'], $this->headers)
            ->assertOk()
            ->assertJsonPath('mode', 'return')
            ->assertJsonPath('display.title', 'RETURN MODE');

        $this->assertEquals('return', $this->device->fresh()->mode);
        $this->assertNull($this->device->fresh()->current_borrower_id);

        $this->postJson('/api/device/mode', ['mode' => 'borrow'], $this->headers)
            ->assertOk()
            ->assertJsonPath('mode', 'borrow');
    }

    public function test_api_rejects_an_invalid_mode(): void
    {
        $this->postJson('/api/device/mode', ['mode' => 'unknown'], $this->headers)
            ->assertStatus(422)
            ->assertJsonValidationErrors('mode');
    }

    public function test_disabled_kiosk_explains_why_api_calls_fail(): void
    {
        $this->device->forceFill(['is_active' => false])->save();

        $this->getJson('/api/ping', $this->headers)
            ->assertUnauthorized()
            ->assertJsonPath('title', 'Kiosk disabled')
            ->assertJsonPath('reason', 'inactive');
    }

    public function test_web_toggle_disables_then_enables_the_kiosk(): void
    {
        $this->actingAs($this->admin)
            ->post(route('devices.toggle', $this->device))
            ->assertRedirect();

        $this->assertFalse($this->device->fresh()->is_active);
        $this->getJson('/api/ping', $this->headers)->assertUnauthorized();

        $this->actingAs($this->admin)
            ->post(route('devices.toggle', $this->device))
            ->assertRedirect();

        $this->assertTrue($this->device->fresh()->is_active);
        $this->getJson('/api/ping', $this->headers)->assertOk();
    }

    public function test_web_simulate_endpoint_processes_a_tag(): void
    {
        $borrower = Borrower::create([
            'code' => 'BRW-SIM',
            'name' => 'Sim Borrower',
            'tag_uid' => 'B1000000000088',
            'type' => 'staff',
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('devices.simulate', $this->device), ['uid' => $borrower->tag_uid])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('borrower', 'Sim Borrower');

        $event = ScanEvent::latest('created_at')->firstOrFail();
        $this->assertEquals('B1000000000088', $event->uid);
        $this->assertTrue($event->success);
    }

    public function test_manual_return_endpoint_reopens_the_item(): void
    {
        $borrower = Borrower::create([
            'code' => 'BRW-RET',
            'name' => 'Return Borrower',
            'tag_uid' => 'B1000000000066',
            'type' => 'student',
        ]);

        $item = Item::create([
            'code' => 'ITM-RET',
            'name' => 'Return Test Item',
            'uid' => '041A2B3C4D5E66',
            'status' => 'borrowed',
            'condition' => 'good',
        ]);

        $loan = Loan::create([
            'item_id' => $item->id,
            'borrower_id' => $borrower->id,
            'borrowed_at' => now()->subDay(),
            'due_at' => now()->addDay(),
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)
            ->post(route('loans.return', $loan))
            ->assertRedirect();

        $this->assertEquals('returned', $loan->fresh()->status);
        $this->assertNotNull($loan->fresh()->returned_at);
        $this->assertEquals('available', $item->fresh()->status);
    }

    public function test_api_can_clear_a_timed_out_borrower_session(): void
    {
        $borrower = Borrower::create([
            'code' => 'BRW-TIMEOUT',
            'name' => 'Timeout Borrower',
            'tag_uid' => 'B1000000000044',
            'type' => 'student',
        ]);

        $this->device->forceFill(['current_borrower_id' => $borrower->id])->save();

        $this->postJson('/api/device/session/clear', [], $this->headers)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('borrower', null);

        $this->assertNull($this->device->fresh()->current_borrower_id);
    }

    public function test_checkout_ends_the_borrower_session(): void
    {
        $borrower = Borrower::create([
            'code' => 'BRW-CHECKOUT',
            'name' => 'Checkout Borrower',
            'tag_uid' => 'B1000000000033',
            'type' => 'student',
        ]);

        $item = Item::create([
            'code' => 'ITM-CHECKOUT',
            'name' => 'Checkout Test Item',
            'uid' => '041A2B3C4D5E33',
            'status' => 'available',
            'condition' => 'good',
        ]);

        $this->postJson('/api/scans', ['uid' => $borrower->tag_uid], $this->headers)->assertOk();
        $this->assertNotNull($this->device->fresh()->current_borrower_id);

        $this->postJson('/api/scans', ['uid' => $item->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Checkout complete');

        $this->assertNull($this->device->fresh()->current_borrower_id);
    }

    public function test_confirmed_checkin_response_includes_borrower_for_sheet_log(): void
    {
        $borrower = Borrower::create([
            'code' => 'BRW-SHEET',
            'name' => 'Sheet Borrower',
            'tag_uid' => 'B1000000000022',
            'type' => 'student',
        ]);

        $item = Item::create([
            'code' => 'ITM-SHEET',
            'name' => 'Sheet Test Item',
            'uid' => '041A2B3C4D5E22',
            'status' => 'borrowed',
            'condition' => 'good',
        ]);

        Loan::create([
            'item_id' => $item->id,
            'borrower_id' => $borrower->id,
            'borrowed_at' => now(),
            'due_at' => now()->addWeek(),
            'status' => 'active',
        ]);

        $this->postJson('/api/scans', ['uid' => $item->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Confirm return');

        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $item->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Item returned')
            ->assertJsonPath('borrower', 'Sheet Borrower')
            ->assertJsonPath('item', 'Sheet Test Item');
    }

    public function test_confirmed_checkin_resets_the_kiosk_to_borrow_mode(): void
    {
        $borrower = Borrower::create([
            'code' => 'BRW-MODE',
            'name' => 'Mode Borrower',
            'tag_uid' => 'B1000000000055',
            'type' => 'student',
        ]);

        $item = Item::create([
            'code' => 'ITM-MODE',
            'name' => 'Mode Test Item',
            'uid' => '041A2B3C4D5E55',
            'status' => 'borrowed',
            'condition' => 'good',
        ]);

        Loan::create([
            'item_id' => $item->id,
            'borrower_id' => $borrower->id,
            'borrowed_at' => now(),
            'due_at' => now()->addWeek(),
            'status' => 'active',
        ]);

        // The first scan asks for confirmation while leaving the loan active.
        $this->postJson('/api/scans', ['uid' => $item->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Confirm return')
            ->assertJsonPath('state', 'RETURN_CONFIRMATION_PENDING');

        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $item->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Item returned')
            ->assertJsonPath('mode', 'borrow')
            ->assertJsonPath('state', 'IDLE');

        $this->assertEquals('borrow', $this->device->fresh()->mode);
        $this->getJson('/api/device/state', $this->headers)
            ->assertOk()
            ->assertJsonPath('mode', 'borrow')
            ->assertJsonPath('scan_state', 'IDLE');
    }
}
