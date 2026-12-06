<?php

namespace Tests\Feature;

use App\Models\Borrower;
use App\Models\Device;
use App\Models\Item;
use App\Models\Loan;
use App\Models\ScanEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RfidFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    private Device $device;

    private Item $item;

    private Borrower $borrower;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = Device::create([
            'code' => 'KIOSK-TEST',
            'name' => 'Test Kiosk',
            'token_hash' => hash('sha256', config('rfid.device_token')),
            'mode' => 'borrow',
        ]);

        $this->headers = ['X-Device-Token' => config('rfid.device_token')];

        $this->borrower = Borrower::create([
            'code' => 'BRW-TEST',
            'name' => 'Test Borrower',
            'tag_uid' => 'B1000000000099',
            'type' => 'student',
        ]);

        $this->item = Item::create([
            'code' => 'ITM-TEST',
            'name' => 'Test Laptop',
            'uid' => '041A2B3C4D5E99',
            'status' => 'available',
            'condition' => 'good',
        ]);
    }

    public function test_scan_requires_a_valid_device_token(): void
    {
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid])
            ->assertUnauthorized()
            ->assertJsonPath('ok', false);
    }

    public function test_borrower_card_then_item_tag_creates_and_closes_a_loan(): void
    {
        $card = $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers);
        $card->assertOk()->assertJsonPath('tone', 'info')->assertJsonPath('mode', 'borrow');
        $this->assertEquals($this->borrower->id, $this->device->fresh()->current_borrower_id);

        $checkout = $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers);
        $checkout->assertOk()->assertJsonPath('tone', 'success')->assertJsonPath('title', 'Checkout complete');

        $loan = Loan::firstOrFail();
        $this->assertEquals('active', $loan->status);
        $this->assertEquals($this->borrower->id, $loan->borrower_id);
        $this->assertEquals('borrowed', $this->item->fresh()->status);

        $checkin = $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers);
        $checkin->assertOk()->assertJsonPath('tone', 'success')->assertJsonPath('title', 'Item returned');

        $this->assertEquals('returned', $loan->fresh()->status);
        $this->assertEquals('available', $this->item->fresh()->status);
        $this->assertGreaterThanOrEqual(3, ScanEvent::count());
    }

    public function test_item_tag_is_rejected_without_a_borrower_card(): void
    {
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('title', 'Scan your card first');

        $this->assertEquals(0, Loan::count());
        $this->assertEquals('available', $this->item->fresh()->status);
    }

    public function test_unknown_tag_is_logged_as_rejected(): void
    {
        $this->postJson('/api/scans', ['uid' => 'FFFFFFFFFFFF'], $this->headers)
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('title', 'Unknown tag');

        $event = ScanEvent::latest('created_at')->firstOrFail();
        $this->assertFalse($event->success);
        $this->assertEquals('unknown', $event->kind);
    }

    public function test_reader_separators_do_not_change_tag_matching(): void
    {
        $this->postJson('/api/scans', ['uid' => '04:1A-2B 3C 4D5E99'], $this->headers)
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('title', 'Scan your card first');

        $event = ScanEvent::latest('created_at')->firstOrFail();
        $this->assertEquals('041A2B3C4D5E99', $event->uid);
    }
}
