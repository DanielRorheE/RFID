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
        $card->assertOk()
            ->assertJsonPath('tone', 'info')
            ->assertJsonPath('mode', 'borrow')
            ->assertJsonPath('audio_event', 'ON_USER_ID_SCANNED')
            ->assertJsonPath('borrower_id', $this->borrower->id)
            ->assertJsonPath('borrower_number', 0)
            ->assertJsonPath('state', 'AWAITING_ITEM_SCAN');
        $this->assertEquals($this->borrower->id, $this->device->fresh()->current_borrower_id);

        $checkout = $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers);
        $checkout->assertOk()
            ->assertJsonPath('tone', 'success')
            ->assertJsonPath('title', 'Checkout complete')
            ->assertJsonPath('audio_event', 'ON_BORROW_SUCCESS')
            ->assertJsonPath('state', 'AWAITING_ITEM_SCAN');

        $loan = Loan::firstOrFail();
        $checkout->assertJsonPath('loan_id', $loan->id)
            ->assertJsonPath('record_number', 'BOR-'.str_pad((string) $loan->id, 6, '0', STR_PAD_LEFT));
        $this->assertEquals('active', $loan->status);
        $this->assertEquals($this->borrower->id, $loan->borrower_id);
        $this->assertEquals('borrowed', $this->item->fresh()->status);
        $this->assertEquals($this->borrower->id, $this->device->fresh()->current_borrower_id);

        $this->travel(2)->seconds();
        $returnPrompt = $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers);
        $returnPrompt->assertOk()
            ->assertJsonPath('tone', 'info')
            ->assertJsonPath('title', 'Confirm return')
            ->assertJsonPath('audio_event', 'ON_RETURN_FIRST_SCAN')
            ->assertJsonPath('state', 'RETURN_CONFIRMATION_PENDING');

        $this->assertEquals('active', $loan->fresh()->status);
        $this->assertEquals('borrowed', $this->item->fresh()->status);

        $this->travel(2)->seconds();
        $checkin = $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers);
        $checkin->assertOk()
            ->assertJsonPath('tone', 'success')
            ->assertJsonPath('title', 'Item returned')
            ->assertJsonPath('audio_event', 'ON_RETURN_SUCCESS')
            ->assertJsonPath('state', 'IDLE');

        $this->assertEquals('returned', $loan->fresh()->status);
        $this->assertEquals('available', $this->item->fresh()->status);
        $this->assertGreaterThanOrEqual(4, ScanEvent::count());
    }

    public function test_borrower_card_checks_out_one_unit_of_tagless_stock_and_next_scan_returns_it(): void
    {
        $stockItem = Item::create([
            'code' => 'STOCK-TEST',
            'name' => 'Shared Kit',
            'quantity' => 10,
            'uid' => null,
            'status' => 'available',
            'condition' => 'good',
        ]);

        $checkout = $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers);
        $checkout->assertOk()
            ->assertJsonPath('title', 'Checkout complete')
            ->assertJsonPath('item', 'Shared Kit')
            ->assertJsonPath('borrower_id', $this->borrower->id)
            ->assertJsonPath('audio_event', 'ON_BORROW_SUCCESS')
            ->assertJsonPath('state', 'IDLE');

        $loan = Loan::firstOrFail();
        $this->assertSame(48, (int) $loan->borrowed_at->diffInHours($loan->due_at));
        $this->assertSame(9, $stockItem->fresh()->availableQuantity());
        $this->assertSame('available', $stockItem->fresh()->status);

        $this->travel(2)->seconds();
        $returnPrompt = $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers);
        $returnPrompt->assertOk()
            ->assertJsonPath('tone', 'info')
            ->assertJsonPath('title', 'Confirm return')
            ->assertJsonPath('audio_event', 'ON_RETURN_FIRST_SCAN')
            ->assertJsonPath('state', 'RETURN_CONFIRMATION_PENDING');

        $this->assertSame('active', $loan->fresh()->status);

        $otherBorrower = Borrower::create([
            'code' => 'BRW-OTHER',
            'name' => 'Other Borrower',
            'tag_uid' => 'B1000000000098',
            'type' => 'student',
        ]);
        $this->postJson('/api/scans', ['uid' => $otherBorrower->tag_uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Wrong card scanned')
            ->assertJsonPath('state', 'RETURN_CONFIRMATION_PENDING');
        $this->assertSame('active', $loan->fresh()->status);

        $this->travel(2)->seconds();
        $return = $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers);
        $return->assertOk()
            ->assertJsonPath('tone', 'success')
            ->assertJsonPath('title', 'Item returned')
            ->assertJsonPath('item', 'Shared Kit')
            ->assertJsonPath('borrower_id', $this->borrower->id)
            ->assertJsonPath('audio_event', 'ON_RETURN_SUCCESS')
            ->assertJsonPath('state', 'IDLE');

        $this->assertSame('returned', $loan->fresh()->status);
        $this->assertSame(10, $stockItem->fresh()->availableQuantity());
    }

    public function test_borrower_can_scan_multiple_items_and_return_one_with_two_item_scans(): void
    {
        $secondItem = Item::create([
            'code' => 'ITM-SECOND',
            'name' => 'Test Projector',
            'uid' => '041A2B3C4D5E98',
            'status' => 'available',
            'condition' => 'good',
        ]);

        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertJsonPath('state', 'AWAITING_ITEM_SCAN');

        $this->travel(9)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Checkout complete')
            ->assertJsonPath('state', 'AWAITING_ITEM_SCAN');

        $this->travel(9)->seconds();
        $this->postJson('/api/scans', ['uid' => $secondItem->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Checkout complete')
            ->assertJsonPath('borrower_id', $this->borrower->id)
            ->assertJsonPath('state', 'AWAITING_ITEM_SCAN');

        $this->assertSame(2, Loan::where('borrower_id', $this->borrower->id)->where('status', 'active')->count());
        $this->assertSame($this->borrower->id, $this->device->fresh()->current_borrower_id);

        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertJsonPath('state', 'RETURN_CONFIRMATION_PENDING');

        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertJsonPath('title', 'Item returned');

        $this->assertSame('returned', Loan::where('item_id', $this->item->id)->firstOrFail()->status);
        $this->assertSame('active', Loan::where('item_id', $secondItem->id)->firstOrFail()->status);
    }

    public function test_borrowing_dashboard_shows_unique_ids_and_recent_borrowings(): void
    {
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers);
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers);

        $loan = Loan::firstOrFail();
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->getJson(route('dashboard.live', ['after_scan_id' => 0]))
            ->assertOk()
            ->assertJsonPath('recent_borrows.0.record_number', 'BOR-'.str_pad((string) $loan->id, 6, '0', STR_PAD_LEFT))
            ->assertJsonPath('recent_borrows.0.borrower_number', 0)
            ->assertJsonPath('recent_borrows.0.card_uid', $this->borrower->tag_uid)
            ->assertJsonPath('recent_borrows.0.borrower_id', $this->borrower->id)
            ->assertJsonPath('recent_borrows.0.borrowed_at', $loan->borrowed_at->toIso8601String())
            ->assertJsonPath('recent_borrows.0.due_at', $loan->due_at->toIso8601String());

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Borrow an item')
            ->assertSee('Automatic scan')
            ->assertSee('Recent borrowing records')
            ->assertSee('Items in the system')
            ->assertSee('Test Laptop')
            ->assertSee('Add item')
            ->assertSee('Remove')
            ->assertSee('Borrowed:')
            ->assertSee('Due:')
            ->assertSee('Borrower 0')
            ->assertSee('Manual scan fallback')
            ->assertSee('Register borrower card')
            ->assertSee('data-scan-toggle', false);
    }

    public function test_dashboard_shows_borrower_access_status_and_allows_banning_and_unbanning(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Borrowers & access')
            ->assertSee('ID 0')
            ->assertSee('Active')
            ->assertSee('Ban')
            ->assertSee('Manage all borrowers');

        $this->actingAs($admin)
            ->get(route('borrowers.index'))
            ->assertOk()
            ->assertSee('Access')
            ->assertSee('Ban');

        $this->actingAs($admin)
            ->post(route('borrowers.ban', $this->borrower), ['is_banned' => 1])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($this->borrower->fresh()->is_banned);
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Banned')
            ->assertSee('Unban');

        $this->actingAs($admin)
            ->post(route('borrowers.ban', $this->borrower), ['is_banned' => 0])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertFalse($this->borrower->fresh()->is_banned);
    }

    public function test_banned_borrower_cannot_check_out_by_rfid_or_manual_checkout(): void
    {
        $stockItem = Item::create([
            'code' => 'STOCK-BANNED',
            'name' => 'Shared Kit',
            'quantity' => 3,
            'uid' => null,
            'status' => 'available',
            'condition' => 'good',
        ]);
        $this->borrower->update(['is_banned' => true]);

        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('title', 'Borrower banned')
            ->assertJsonPath('state', 'IDLE');

        $this->assertSame(0, Loan::count());
        $this->assertNull($this->device->fresh()->current_borrower_id);

        $this->actingAs(User::factory()->create())
            ->from(route('loans.create'))
            ->post(route('loans.store'), [
                'item_id' => $stockItem->id,
                'borrower_id' => $this->borrower->id,
                'due_at' => now()->addDay()->format('Y-m-d H:i:s'),
            ])
            ->assertRedirect(route('loans.create'))
            ->assertSessionHas('error');

        $this->assertSame(0, Loan::count());
    }

    public function test_banned_borrower_can_return_existing_tagless_stock(): void
    {
        $stockItem = Item::create([
            'code' => 'STOCK-BANNED-RETURN',
            'name' => 'Shared Kit',
            'quantity' => 1,
            'uid' => null,
            'status' => 'available',
            'condition' => 'good',
        ]);
        $loan = Loan::create([
            'item_id' => $stockItem->id,
            'borrower_id' => $this->borrower->id,
            'borrowed_at' => now()->subDay(),
            'due_at' => now()->addDay(),
            'status' => 'active',
        ]);
        $this->borrower->update(['is_banned' => true]);

        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Confirm return')
            ->assertJsonPath('state', 'RETURN_CONFIRMATION_PENDING');

        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Item returned')
            ->assertJsonPath('state', 'IDLE');

        $this->assertSame('returned', $loan->fresh()->status);
    }

    public function test_banning_during_a_reader_session_blocks_the_pending_checkout(): void
    {
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertJsonPath('state', 'AWAITING_ITEM_SCAN');

        $this->borrower->update(['is_banned' => true]);

        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('title', 'Borrower banned')
            ->assertJsonPath('state', 'IDLE');

        $this->assertSame(0, Loan::count());
        $this->assertNull($this->device->fresh()->current_borrower_id);
    }

    public function test_returned_loan_can_be_marked_damaged_without_blocking_undamaged_stock(): void
    {
        $stockItem = Item::create([
            'code' => 'STOCK-DAMAGE',
            'name' => 'Shared Kit',
            'quantity' => 10,
            'uid' => null,
            'status' => 'available',
            'condition' => 'good',
        ]);
        $loan = Loan::create([
            'item_id' => $stockItem->id,
            'borrower_id' => $this->borrower->id,
            'borrowed_at' => now()->subDay(),
            'due_at' => now(),
            'status' => 'active',
        ]);
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('loans.damage', $loan), ['damage_notes' => 'Cracked casing'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->post(route('loans.return', $loan))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->get(route('loans.index', ['status' => 'returned']))
            ->assertOk()
            ->assertSee('Report damage')
            ->assertSee('ID 0')
            ->assertSee($loan->borrowed_at->format('M d, Y H:i'))
            ->assertSee($loan->due_at->format('M d, Y H:i'));

        $this->actingAs($admin)
            ->post(route('loans.damage', $loan), ['damage_notes' => 'Cracked casing'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('loans', [
            'id' => $loan->id,
            'returned_damaged' => true,
            'damage_notes' => 'Cracked casing',
        ]);
        $this->assertSame(1, $stockItem->fresh()->damaged_quantity);
        $this->actingAs($admin)
            ->get(route('loans.index', ['status' => 'returned']))
            ->assertOk()
            ->assertSee('Damaged')
            ->assertSee('Cracked casing');
        $this->assertSame(9, $stockItem->fresh()->availableQuantity());
        $this->assertSame('poor', $stockItem->fresh()->condition);
        $this->assertSame('available', $stockItem->fresh()->status);

        $this->post(route('loans.damage', $loan), ['damage_notes' => 'Duplicate report'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(1, $stockItem->fresh()->damaged_quantity);
    }

    public function test_damaging_the_only_stock_unit_places_the_item_in_maintenance(): void
    {
        $singleItem = Item::create([
            'code' => 'SINGLE-DAMAGE',
            'name' => 'Single Unit',
            'quantity' => 1,
            'uid' => 'DAMAGE000001',
            'status' => 'available',
            'condition' => 'good',
        ]);
        $loan = Loan::create([
            'item_id' => $singleItem->id,
            'borrower_id' => $this->borrower->id,
            'borrowed_at' => now()->subDay(),
            'due_at' => now(),
            'returned_at' => now(),
            'status' => 'returned',
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('loans.damage', $loan), [])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, $singleItem->fresh()->availableQuantity());
        $this->assertSame('maintenance', $singleItem->fresh()->status);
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

    public function test_unknown_card_is_registered_as_a_unique_borrower_when_kiosk_is_idle(): void
    {
        $this->postJson('/api/scans', ['uid' => 'FFFFFFFFFFFF'], $this->headers)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('title', 'Borrower registered')
            ->assertJsonPath('audio_event', 'ON_USER_ID_SCANNED')
            ->assertJsonPath('card_uid', 'FFFFFFFFFFFF')
            ->assertJsonPath('state', 'AWAITING_ITEM_SCAN');

        $event = ScanEvent::latest('created_at')->firstOrFail();
        $this->assertTrue($event->success);
        $this->assertEquals('borrower', $event->kind);
        $this->assertEquals('ON_USER_ID_SCANNED', $event->audio_event);
        $borrower = Borrower::where('tag_uid', 'FFFFFFFFFFFF')->firstOrFail();
        $this->assertSame('guest', $borrower->type);
        $this->assertSame('CARD-FFFFFFFF', $borrower->code);

        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => 'FFFFFFFFFFFF'], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Borrower identified')
            ->assertJsonPath('borrower_id', $borrower->id);

        $this->assertSame(1, Borrower::where('tag_uid', 'FFFFFFFFFFFF')->count());
    }

    public function test_expired_borrower_session_is_cleared_before_registering_a_new_card(): void
    {
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertJsonPath('state', 'AWAITING_ITEM_SCAN');

        $this->travel((int) config('rfid.borrower_session_timeout_seconds') + 1)->seconds();
        $this->postJson('/api/scans', ['uid' => 'FFFFFFFFFFFE'], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Borrower registered')
            ->assertJsonPath('card_uid', 'FFFFFFFFFFFE')
            ->assertJsonPath('state', 'AWAITING_ITEM_SCAN');

        $this->assertDatabaseHas('borrowers', ['tag_uid' => 'FFFFFFFFFFFE', 'type' => 'guest']);
        $this->assertSame(
            Borrower::where('tag_uid', 'FFFFFFFFFFFE')->value('id'),
            $this->device->fresh()->current_borrower_id,
        );
    }

    public function test_registration_forms_prefill_uid_and_prevent_cross_type_duplicates(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('borrowers.create', ['tag_uid' => 'ab:cd-1234']))
            ->assertOk()
            ->assertSee('value="ABCD1234"', false);

        $this->actingAs($admin)
            ->get(route('items.create', ['uid' => 'ab:cd-5678']))
            ->assertOk()
            ->assertSee('value="ABCD5678"', false);

        $this->actingAs($admin)
            ->from(route('items.create'))
            ->post(route('items.store'), [
                'name' => 'Duplicate tag item',
                'uid' => $this->borrower->tag_uid,
                'condition' => 'good',
                'status' => 'available',
            ])
            ->assertSessionHasErrors('uid');

        $this->assertDatabaseMissing('items', ['name' => 'Duplicate tag item']);
    }

    public function test_unknown_item_is_rejected_while_waiting_for_an_item(): void
    {
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertOk();

        $this->postJson('/api/scans', ['uid' => 'FFFFFFFFFFFF'], $this->headers)
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('title', 'New RFID card detected')
            ->assertJsonPath('audio_event', 'ON_SCAN_ERROR')
            ->assertJsonPath('registration_required', true)
            ->assertJsonPath('state', 'AWAITING_ITEM_SCAN');

        $this->assertDatabaseMissing('borrowers', ['tag_uid' => 'FFFFFFFFFFFF']);
        $this->assertEquals($this->borrower->id, $this->device->fresh()->current_borrower_id);
    }

    public function test_same_item_scan_inside_debounce_does_not_confirm_return(): void
    {
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers);
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers);
        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertJsonPath('title', 'Confirm return');

        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Scan ignored')
            ->assertJsonPath('ignored', true)
            ->assertJsonPath('state', 'RETURN_CONFIRMATION_PENDING')
            ->assertJsonPath('message', 'Remove the item from the reader, wait about 2 seconds, then scan it again within the confirmation window.')
            ->assertJsonPath('audio_event', null);

        $this->assertSame('active', Loan::firstOrFail()->status);
        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertJsonPath('title', 'Item returned');
    }

    public function test_wrong_item_keeps_return_confirmation_pending(): void
    {
        $otherItem = Item::create([
            'code' => 'ITM-OTHER',
            'name' => 'Other Test Item',
            'uid' => '041A2B3C4D5E77',
            'status' => 'available',
            'condition' => 'good',
        ]);
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers);
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers);
        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertJsonPath('title', 'Confirm return');

        $this->postJson('/api/scans', ['uid' => $otherItem->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Wrong item scanned')
            ->assertJsonPath('state', 'RETURN_CONFIRMATION_PENDING')
            ->assertJsonPath('audio_event', 'ON_SCAN_ERROR');

        $pendingLoanId = $this->device->fresh()->pending_return_loan_id;
        $this->assertNotNull($pendingLoanId);
        $this->assertSame($this->item->id, Loan::findOrFail($pendingLoanId)->item_id);
        $this->assertSame('borrowed', $this->item->fresh()->status);
        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertJsonPath('title', 'Item returned');
    }

    public function test_expired_return_confirmation_starts_over_and_dashboard_state_resets(): void
    {
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers);
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers);
        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertJsonPath('state', 'RETURN_CONFIRMATION_PENDING');

        $this->travel((int) config('rfid.return_confirm_seconds') + 1)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Confirm return')
            ->assertJsonPath('state', 'RETURN_CONFIRMATION_PENDING');

        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->item->uid], $this->headers)
            ->assertJsonPath('title', 'Item returned');
        $this->assertSame('returned', Loan::firstOrFail()->status);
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

    public function test_dashboard_live_returns_new_audio_events_and_advances_its_cursor(): void
    {
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertJsonPath('audio_event', 'ON_USER_ID_SCANNED');
        $event = ScanEvent::latest('id')->firstOrFail();
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->getJson(route('dashboard.live', ['after_scan_id' => 0]))
            ->assertOk()
            ->assertJsonPath('scan_events.0.id', $event->id)
            ->assertJsonPath('scan_events.0.audio_event', 'ON_USER_ID_SCANNED')
            ->assertJsonPath('scan_cursor', $event->id)
            ->assertJsonPath('station.scan_state', 'AWAITING_ITEM_SCAN');

        $this->actingAs($admin)
            ->getJson(route('dashboard.live', ['after_scan_id' => $event->id]))
            ->assertOk()
            ->assertJsonPath('scan_events', []);
    }

    public function test_dashboard_live_refreshes_borrower_active_loan_count_after_checkout_and_return(): void
    {
        Item::create([
            'code' => 'STOCK-LIVE',
            'name' => 'Shared Kit',
            'quantity' => 3,
            'uid' => null,
            'status' => 'available',
            'condition' => 'good',
        ]);
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertJsonPath('title', 'Checkout complete');

        $admin = User::factory()->create();
        $this->actingAs($admin)
            ->getJson(route('dashboard.live'))
            ->assertOk()
            ->assertJsonPath('active_loans', 1)
            ->assertJsonPath('borrowers.0.id', $this->borrower->id)
            ->assertJsonPath('borrowers.0.active_loans_count', 1);

        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertJsonPath('title', 'Confirm return');
        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertJsonPath('title', 'Item returned');

        $this->actingAs($admin)
            ->getJson(route('dashboard.live'))
            ->assertOk()
            ->assertJsonPath('active_loans', 0)
            ->assertJsonPath('borrowers.0.active_loans_count', 0);
    }
}
