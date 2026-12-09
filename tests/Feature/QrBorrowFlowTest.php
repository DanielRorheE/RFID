<?php

namespace Tests\Feature;

use App\Models\Borrower;
use App\Models\Device;
use App\Models\Item;
use App\Models\Loan;
use App\Models\QrCheckoutRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrBorrowFlowTest extends TestCase
{
    use RefreshDatabase;

    private Device $device;

    private Borrower $borrower;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = Device::create([
            'code' => 'QR-KIOSK',
            'name' => 'QR Kiosk',
            'token_hash' => hash('sha256', config('rfid.device_token')),
            'mode' => 'borrow',
        ]);
        $this->headers = ['X-Device-Token' => config('rfid.device_token')];
        $this->borrower = Borrower::create([
            'code' => 'QR-BORROWER',
            'name' => 'QR Borrower',
            'tag_uid' => 'B2000000000042',
            'type' => 'student',
        ]);
    }

    public function test_public_catalog_lists_only_available_items_without_login(): void
    {
        Item::create([
            'code' => 'QR-AVAILABLE',
            'name' => 'Available Projector',
            'quantity' => 2,
            'uid' => 'ITEM-AVAILABLE',
            'status' => 'available',
        ]);
        Item::create([
            'code' => 'QR-MAINTENANCE',
            'name' => 'Unavailable Projector',
            'quantity' => 1,
            'uid' => 'ITEM-MAINTENANCE',
            'status' => 'maintenance',
        ]);

        $this->get(route('qr-borrow.index'))
            ->assertOk()
            ->assertSee('Available Projector')
            ->assertDontSee('Unavailable Projector')
            ->assertSee('Confirm selection');
    }

    public function test_dashboard_qr_uses_the_configured_public_app_url(): void
    {
        config()->set('app.url', 'https://borrow.example.test');

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('https://borrow.example.test/borrow')
            ->assertSee('data-qr-code', false);
    }

    public function test_confirmed_multi_item_selection_is_checked_out_by_borrower_card(): void
    {
        $kit = Item::create([
            'code' => 'QR-KIT',
            'name' => 'Shared Kit',
            'quantity' => 3,
            'uid' => null,
            'status' => 'available',
        ]);
        $camera = Item::create([
            'code' => 'QR-CAMERA',
            'name' => 'Camera',
            'quantity' => 1,
            'uid' => 'CAMERA-QR-UID',
            'status' => 'available',
        ]);

        $this->post(route('qr-borrow.store'), [
            'items' => [$kit->id => 2, $camera->id => 1],
        ])->assertRedirect();
        $checkout = QrCheckoutRequest::firstOrFail();
        $this->assertSame('pending', $checkout->status);

        $this->get(route('qr-borrow.status-page', $checkout->token))
            ->assertOk()
            ->assertSee('scan your registered borrower ID')
            ->assertSee('Shared Kit')
            ->assertSee('Camera');

        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Checkout complete')
            ->assertJsonPath('borrower_id', $this->borrower->id)
            ->assertJsonPath('items.0.quantity', 2)
            ->assertJsonPath('items.1.quantity', 1)
            ->assertJsonPath('state', 'IDLE');

        $this->assertSame(3, Loan::where('borrower_id', $this->borrower->id)->where('status', 'active')->count());
        $this->assertSame(1, $kit->fresh()->availableQuantity());
        $this->assertSame(0, $camera->fresh()->availableQuantity());
        $this->assertSame('completed', $checkout->fresh()->status);
        $this->assertSame(48, (int) Loan::firstOrFail()->borrowed_at->diffInHours(Loan::firstOrFail()->due_at));

        $this->getJson(route('qr-borrow.status', $checkout->token))
            ->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('borrower', $this->borrower->name)
            ->assertJsonPath('items.0.name', 'Shared Kit');
    }

    public function test_qr_checkout_requires_a_registered_unbanned_borrower_card(): void
    {
        $item = Item::create([
            'code' => 'QR-BANNED',
            'name' => 'Shared Kit',
            'quantity' => 2,
            'uid' => null,
            'status' => 'available',
        ]);
        $this->post(route('qr-borrow.store'), ['items' => [$item->id => 1]]);
        $checkout = QrCheckoutRequest::firstOrFail();

        $this->postJson('/api/scans', ['uid' => 'FFFFFFFFFFFF'], $this->headers)
            ->assertOk()
            ->assertJsonPath('title', 'Scan registered borrower ID');
        $this->assertSame('pending', $checkout->fresh()->status);
        $this->assertSame(0, Loan::count());

        $this->borrower->update(['is_banned' => true]);
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertJsonPath('title', 'Borrower banned');
        $this->assertSame('pending', $checkout->fresh()->status);
        $this->assertSame(0, Loan::count());
    }

    public function test_qr_checkout_does_not_prevent_banned_borrower_from_returning_tagless_stock(): void
    {
        $selectedItem = Item::create([
            'code' => 'QR-SELECTED',
            'name' => 'Projector',
            'quantity' => 1,
            'uid' => 'PROJECTOR-QR',
            'status' => 'available',
        ]);
        $borrowedItem = Item::create([
            'code' => 'QR-RETURN',
            'name' => 'Shared Kit',
            'quantity' => 1,
            'uid' => null,
            'status' => 'borrowed',
        ]);
        $loan = Loan::create([
            'item_id' => $borrowedItem->id,
            'borrower_id' => $this->borrower->id,
            'borrowed_at' => now()->subDay(),
            'due_at' => now()->addDay(),
            'status' => 'active',
        ]);
        $this->borrower->update(['is_banned' => true]);
        $this->post(route('qr-borrow.store'), ['items' => [$selectedItem->id => 1]])->assertRedirect();

        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertJsonPath('title', 'Confirm return')
            ->assertJsonPath('state', 'RETURN_CONFIRMATION_PENDING');
        $this->travel(2)->seconds();
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertJsonPath('title', 'Item returned')
            ->assertJsonPath('state', 'IDLE');

        $this->assertSame('returned', $loan->fresh()->status);
        $this->assertSame(0, Loan::where('item_id', $selectedItem->id)->count());
    }

    public function test_pending_checkout_blocks_a_second_cart_and_fails_if_stock_changes(): void
    {
        $item = Item::create([
            'code' => 'QR-RACE',
            'name' => 'Shared Kit',
            'quantity' => 1,
            'uid' => null,
            'status' => 'available',
        ]);
        $this->post(route('qr-borrow.store'), ['items' => [$item->id => 1]])->assertRedirect();

        $this->from(route('qr-borrow.index'))
            ->post(route('qr-borrow.store'), ['items' => [$item->id => 1]])
            ->assertRedirect(route('qr-borrow.index'))
            ->assertSessionHasErrors('items');
        $this->assertSame(1, QrCheckoutRequest::where('status', 'pending')->count());

        $checkout = QrCheckoutRequest::firstOrFail();
        $item->update(['status' => 'maintenance']);
        $this->postJson('/api/scans', ['uid' => $this->borrower->tag_uid], $this->headers)
            ->assertJsonPath('title', 'Selected item unavailable')
            ->assertJsonPath('state', 'IDLE');

        $this->assertSame(0, Loan::count());
        $this->assertSame('failed', $checkout->fresh()->status);
        $this->getJson(route('qr-borrow.status', $checkout->token))
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('message', 'One or more selected items are no longer available. Please select items again.');
    }

    public function test_unconfirmed_qr_checkout_expires_after_five_minutes(): void
    {
        $item = Item::create([
            'code' => 'QR-EXPIRES',
            'name' => 'Shared Kit',
            'quantity' => 1,
            'uid' => null,
            'status' => 'available',
        ]);
        $this->post(route('qr-borrow.store'), ['items' => [$item->id => 1]])->assertRedirect();
        $checkout = QrCheckoutRequest::firstOrFail();

        $this->travel(6)->minutes();
        $this->getJson(route('qr-borrow.status', $checkout->token))
            ->assertOk()
            ->assertJsonPath('status', 'expired');
        $this->assertSame('expired', $checkout->fresh()->status);
    }

    public function test_qr_checkout_rejects_cart_quantities_over_the_twenty_unit_limit(): void
    {
        $item = Item::create([
            'code' => 'QR-LIMIT',
            'name' => 'Cable',
            'quantity' => 25,
            'uid' => null,
            'status' => 'available',
        ]);

        $this->from(route('qr-borrow.index'))
            ->post(route('qr-borrow.store'), ['items' => [$item->id => 21]])
            ->assertRedirect(route('qr-borrow.index'))
            ->assertSessionHasErrors();

        $this->assertSame(0, QrCheckoutRequest::count());
    }
}
