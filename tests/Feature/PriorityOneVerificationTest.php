<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\FoodRequest;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\SSLCommerzService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PriorityOneVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function makeFood(User $provider, array $overrides = []): Food
    {
        return Food::create(array_merge([
            'user_id' => $provider->id,
            'food_name' => 'Surplus Rice Bowl',
            'category' => 'Prepared Meals',
            'quantity' => 5,
            'price' => 150.00,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 8:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '20:00',
            'donation_status' => false,
        ], $overrides));
    }

    // -------------------------------------------------------------------------
    // TASK 1: API Food Endpoints Security (Auth, Roles, Ownership)
    // -------------------------------------------------------------------------

    public function test_public_food_api_read_endpoints_remain_accessible(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $food = $this->makeFood($provider, ['food_name' => 'Public Biryani']);

        $this->getJson('/api/foods')->assertStatus(200);
        $this->getJson('/api/foods/search?search=Biryani')->assertStatus(200)->assertJsonFragment(['food_name' => 'Public Biryani']);
        $this->getJson('/api/foods/' . $food->id)->assertStatus(200)->assertJsonFragment(['food_name' => 'Public Biryani']);
    }

    public function test_mutating_food_api_rejects_unauthenticated_and_unauthorized_roles(): void
    {
        $providerA = User::factory()->create(['role' => 'food_provider']);
        $providerB = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $ngo = User::factory()->create(['role' => 'ngo']);
        $food = $this->makeFood($providerA);

        $payload = [
            'food_name' => 'Blocked Pasta',
            'category' => 'Prepared Meals',
            'quantity' => 3,
            'price' => 100,
            'expiration_time' => now()->addDays(1)->toDateTimeString(),
            'pickup_window' => '12:00 PM - 2:00 PM',
        ];

        // Unauthenticated
        $this->postJson('/api/foods', $payload)->assertStatus(401);
        $this->putJson('/api/foods/' . $food->id, ['food_name' => 'Hacked'])->assertStatus(401);
        $this->deleteJson('/api/foods/' . $food->id)->assertStatus(401);

        // Consumer blocked
        Sanctum::actingAs($consumer);
        $this->postJson('/api/foods', $payload)->assertStatus(403);
        $this->putJson('/api/foods/' . $food->id, ['food_name' => 'Hacked'])->assertStatus(403);
        $this->deleteJson('/api/foods/' . $food->id)->assertStatus(403);

        // NGO blocked
        Sanctum::actingAs($ngo);
        $this->postJson('/api/foods', $payload)->assertStatus(403);

        // Non-owner provider blocked on update/delete
        Sanctum::actingAs($providerB);
        $this->putJson('/api/foods/' . $food->id, ['food_name' => 'Stolen Edit'])->assertStatus(403);
        $this->deleteJson('/api/foods/' . $food->id)->assertStatus(403);
        $this->assertDatabaseHas('foods', ['id' => $food->id, 'food_name' => 'Surplus Rice Bowl']);
    }

    public function test_owner_provider_and_admin_can_mutate_food_via_api_without_user_id_spoofing(): void
    {
        $providerA = User::factory()->create(['role' => 'food_provider']);
        $providerB = User::factory()->create(['role' => 'food_provider']);
        $admin = User::factory()->create(['role' => 'admin']);

        Sanctum::actingAs($providerA);
        $createRes = $this->postJson('/api/foods', [
            'user_id' => $providerB->id, // Attempt to spoof ownership
            'food_name' => 'Provider A Curry',
            'category' => 'Main Courses',
            'quantity' => 4,
            'approximate_weight' => 0.5,
            'price' => 120,
            'donation_status' => false,
            'expiration_time' => now()->addDays(1)->toDateTimeString(),
            'pickup_window' => '1:00 PM - 4:00 PM',
        ]);

        $createRes->assertStatus(201);
        $foodId = $createRes->json('data.id') ?? $createRes->json('id') ?? Food::where('food_name', 'Provider A Curry')->value('id');
        $this->assertDatabaseHas('foods', [
            'id' => $foodId,
            'user_id' => $providerA->id, // Must belong to authenticated creator
            'food_name' => 'Provider A Curry',
        ]);

        // Owner updates
        $this->putJson('/api/foods/' . $foodId, ['food_name' => 'Provider A Special Curry'])
            ->assertStatus(200)
            ->assertJsonFragment(['food_name' => 'Provider A Special Curry']);

        // Admin deletes
        Sanctum::actingAs($admin);
        $this->deleteJson('/api/foods/' . $foodId)->assertStatus(200);
        $this->assertDatabaseMissing('foods', ['id' => $foodId]);
    }

    // -------------------------------------------------------------------------
    // TASK 2 & TASK 4: SSLCommerz Fail-Closed Validation, Mock Isolation & Stock
    // -------------------------------------------------------------------------

    public function test_sslcommerz_validation_fails_closed_on_api_error_or_mismatch_and_restores_stock(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $food = $this->makeFood($provider, ['quantity' => 5, 'price' => 100]);

        $reservation = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 2,
            'status' => Reservation::STATUS_APPROVED,
            'payment_method' => Reservation::PAYMENT_METHOD_SSLCOMMERZ,
            'payment_status' => 'pending',
            'stock_deducted' => true,
            'reserved_at' => now(),
            'approved_at' => now(),
        ]);
        $food->decrement('quantity', 2); // Stock is now 3

        $payment = Payment::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'reservation_id' => $reservation->id,
            'tran_id' => 'TXN_FAILCLOSED_1',
            'amount' => 200.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_PENDING,
            'payment_method' => 'SSLCommerz',
        ]);
        $reservation->update(['payment_id' => $payment->id]);

        // Case 1: SSLCommerz validation API unreachable / 500 -> fails closed, stays approved so consumer can retry or cancel
        Http::fake([
            '*validationserverAPI.php*' => Http::response(['error' => 'Gateway error'], 500),
        ]);

        $res1 = $this->post(route('payment.success'), [
            'tran_id' => 'TXN_FAILCLOSED_1',
            'val_id' => 'VAL_ERR_1',
            'amount' => '200.00',
        ]);

        $res1->assertRedirect(route('reservations.history_dashboard'));
        $res1->assertSessionHas('error');
        $this->assertEquals(Payment::STATUS_FAILED, $payment->fresh()->status);
        $this->assertEquals('failed', $reservation->fresh()->payment_status);
        $this->assertEquals(Reservation::STATUS_APPROVED, $reservation->fresh()->status);
        $this->assertTrue((bool) $reservation->fresh()->stock_deducted);
        $this->assertEquals(3, $food->fresh()->quantity);

        // Provider cannot mark failed-online reservation as completed
        $this->actingAs($provider)->post(route('reservations.complete', $reservation->id))->assertSessionHas('error');
        $this->assertEquals(Reservation::STATUS_APPROVED, $reservation->fresh()->status);

        // Cancelling the reservation explicitly restores stock cleanly ONCE (from 3 -> 5)
        $this->actingAs($consumer)->post(route('reservations.cancel', $reservation->id))->assertSessionHas('success');
        $this->assertEquals(Reservation::STATUS_CANCELLED, $reservation->fresh()->status);
        $this->assertFalse((bool) $reservation->fresh()->stock_deducted);
        $this->assertEquals(5, $food->fresh()->quantity);

        // Replay fail/cancel payment callbacks does NOT alter stock or reservation
        $this->post(route('payment.fail'), ['tran_id' => 'TXN_FAILCLOSED_1']);
        $this->post(route('payment.cancel'), ['tran_id' => 'TXN_FAILCLOSED_1']);
        $this->assertEquals(5, $food->fresh()->quantity);

        // Case 3: Amount mismatch returned by validation API is rejected
        $reservation2 = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 2,
            'status' => Reservation::STATUS_APPROVED,
            'payment_method' => Reservation::PAYMENT_METHOD_SSLCOMMERZ,
            'payment_status' => 'pending',
            'stock_deducted' => true,
            'reserved_at' => now(),
            'approved_at' => now(),
        ]);
        $food->decrement('quantity', 2); // Stock is now 3
        $payment2 = Payment::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'reservation_id' => $reservation2->id,
            'tran_id' => 'TXN_MISMATCH_2',
            'amount' => 200.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_PENDING,
            'payment_method' => 'SSLCommerz',
        ]);
        $reservation2->update(['payment_id' => $payment2->id]);

        Http::fake([
            '*validationserverAPI.php*' => Http::response([
                'status' => 'VALID',
                'tran_id' => 'TXN_MISMATCH_2',
                'amount' => '10.00', // Tampered under-payment
                'currency' => 'BDT',
            ], 200),
        ]);

        $this->post(route('payment.success'), [
            'tran_id' => 'TXN_MISMATCH_2',
            'val_id' => 'VAL_TAMPER',
            'amount' => '10.00',
        ])->assertSessionHas('error');

        $this->assertEquals(Payment::STATUS_FAILED, $payment2->fresh()->status);
        $this->assertEquals('failed', $reservation2->fresh()->payment_status);

        // Case 4: User cancels payment checkout -> keeps reservation approved (retryable / switchable to COD), no extra stock movement
        $this->actingAs($consumer)->post(route('reservations.select-cod', $reservation2->id))->assertSessionHas('success');
        $this->assertEquals(Reservation::PAYMENT_METHOD_COD, $reservation2->fresh()->payment_method);
        $this->assertEquals(3, $food->fresh()->quantity);
    }

    public function test_mock_gateway_is_disabled_by_default_and_isolated_when_enabled(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $food = $this->makeFood($provider, ['quantity' => 5, 'price' => 100]);

        $reservation = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_PENDING_APPROVAL,
            'payment_status' => 'pending',
            'stock_deducted' => true,
            'reserved_at' => now(),
        ]);
        $food->decrement('quantity', 1);

        $payment = Payment::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'reservation_id' => $reservation->id,
            'tran_id' => 'TXN_MOCK_SEC',
            'amount' => 100.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_PENDING,
            'payment_method' => 'SSLCommerz',
        ]);
        $reservation->update(['payment_id' => $payment->id]);

        // Default mock_enabled = false: spoofed mock=true callback must fail closed
        config(['sslcommerz.mock_enabled' => false]);
        Http::fake(['*validationserverAPI.php*' => Http::response(['status' => 'FAILED'], 200)]);

        $this->post(route('payment.success'), [
            'tran_id' => 'TXN_MOCK_SEC',
            'mock' => 'true',
            'val_id' => 'MOCK-SPOOF',
        ])->assertSessionHas('error');
        $this->assertEquals(Payment::STATUS_FAILED, $payment->fresh()->status);

        // Cancel prior pending reservation on $food so consumer can initiate a fresh approved reservation + mock payment cleanly
        $reservation->update(['status' => Reservation::STATUS_CANCELLED, 'stock_deducted' => false]);
        $food->update(['quantity' => 5]);

        // Re-enable explicit non-production mock gateway and initiate a mock payment after approval
        config(['sslcommerz.mock_enabled' => true]);
        Http::fake(['*gwprocess/v4/api.php*' => Http::response(['status' => 'FAILED'], 500)]);

        $approvedRes1 = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_APPROVED,
            'payment_status' => 'unpaid',
            'stock_deducted' => true,
            'reserved_at' => now(),
            'approved_at' => now(),
        ]);

        $initRes = $this->actingAs($consumer)->post(route('payment.pay_reservation', $approvedRes1->id));
        $mockPayment = Payment::where('user_id', $consumer->id)->latest('id')->firstOrFail();
        $initRes->assertRedirect(route('payment.mock_gateway', ['tran_id' => $mockPayment->tran_id]));
        $this->assertEquals('SSLCommerz-Mock', $mockPayment->payment_method);

        // Mock token tamper must fail
        $this->post(route('payment.success'), [
            'tran_id' => $mockPayment->tran_id,
            'mock' => 'true',
            'mock_token' => 'invalid-tampered-signature',
            'val_id' => 'MOCK-VAL',
        ])->assertSessionHas('error');
        $this->assertEquals(Payment::STATUS_FAILED, $mockPayment->fresh()->status);

        // Retire prior failed session and initiate a clean mock retry via travel(11)->seconds() so rapid duplicate guard allows retry
        $this->travel(11)->seconds();
        $initRes2 = $this->actingAs($consumer)->post(route('payment.pay_reservation', $approvedRes1->id));
        $mockPayment2 = Payment::where('user_id', $consumer->id)->latest('id')->firstOrFail();
        $initRes2->assertRedirect(route('payment.mock_gateway', ['tran_id' => $mockPayment2->tran_id]));

        $validToken = app(SSLCommerzService::class)->generateMockToken($mockPayment2->tran_id);
        $this->post(route('payment.success'), [
            'tran_id' => $mockPayment2->tran_id,
            'mock' => 'true',
            'mock_token' => $validToken,
            'card_type' => 'MOCK-BKASH',
            'val_id' => 'MOCK-VAL-OK',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('payments', [
            'id' => $mockPayment2->id,
            'status' => Payment::STATUS_VALIDATED,
            'payment_method' => 'SSLCommerz-Mock',
        ]);

        // Duplicate idempotent replay does not overwrite
        $this->post(route('payment.success'), [
            'tran_id' => $mockPayment2->tran_id,
            'mock' => 'true',
            'mock_token' => 'ignored-on-replay',
            'card_type' => 'OVERWRITE-ATTEMPT',
        ])->assertSessionHas('info');

        $this->assertEquals('MOCK-BKASH', $mockPayment2->fresh()->card_type);
    }

    // -------------------------------------------------------------------------
    // TASK 3: Reservation Workflow, Paid vs Free Routing, Actions & Schedule
    // -------------------------------------------------------------------------

    public function test_marketplace_routes_both_paid_and_free_listings_to_reservation_request_first(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        $paidFood = $this->makeFood($provider, ['food_name' => 'Paid Pasta', 'donation_status' => false, 'price' => 120]);
        $freeFood = $this->makeFood($provider, ['food_name' => 'Free Soup', 'donation_status' => true, 'price' => 0]);

        $resp = $this->actingAs($consumer)->get(route('marketplace.index'));
        $resp->assertStatus(200)
            ->assertSee(route('reservations.store', $paidFood->id), false)
            ->assertSee(route('reservations.store', $freeFood->id), false)
            ->assertDontSee('Proceed to Payment');

        // Direct payment initiation before reservation & approval is rejected
        $this->actingAs($consumer)->post(route('payment.initiate'), [
            'food_id' => $paidFood->id,
            'quantity' => 2,
        ])->assertSessionHas('error');
        $this->assertEquals(5, $paidFood->fresh()->quantity);

        // Step 1 reservation creates pending_approval request without initiating payment
        $this->actingAs($consumer)->post(route('reservations.store', $paidFood->id), [
            'quantity' => 2,
            'preferred_pickup_date' => now()->addDay()->format('Y-m-d'),
            'preferred_pickup_time' => '12:30',
        ])->assertRedirect(route('reservations.history_dashboard'));

        $this->assertEquals(3, $paidFood->fresh()->quantity);
        $this->assertDatabaseHas('reservations', [
            'user_id' => $consumer->id,
            'food_id' => $paidFood->id,
            'quantity' => 2,
            'status' => Reservation::STATUS_PENDING_APPROVAL,
            'payment_status' => 'unpaid',
            'payment_method' => null,
            'stock_deducted' => true,
        ]);
        $this->assertEquals(0, Payment::count());
    }

    public function test_full_reservation_status_lifecycle_transitions_and_authorization(): void
    {
        $providerOwner = User::factory()->create(['role' => 'food_provider']);
        $otherProvider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $food = $this->makeFood($providerOwner, ['quantity' => 6, 'donation_status' => true, 'price' => 0]);

        $this->actingAs($consumer)->post(route('reservations.store', $food->id), [
            'quantity' => 2,
            'preferred_pickup_date' => now()->addDay()->format('Y-m-d'),
            'preferred_pickup_time' => '13:00',
        ])->assertRedirect(route('reservations.history_dashboard'));

        $reservation = Reservation::where('user_id', $consumer->id)->firstOrFail();
        $this->assertEquals(Reservation::STATUS_PENDING_APPROVAL, $reservation->status);
        $this->assertEquals('not_required', $reservation->payment_status);
        $this->assertEquals(4, $food->fresh()->quantity);

        // Non-owner provider cannot approve or reject (403 on JSON, error flash on web)
        $this->actingAs($otherProvider)->postJson(route('reservations.approve', $reservation->id))->assertStatus(403);
        $this->actingAs($otherProvider)->postJson(route('reservations.reject', $reservation->id))->assertStatus(403);

        // Skipping states directly from pending_approval to complete is rejected
        $this->actingAs($providerOwner)->post(route('reservations.complete', $reservation->id))
            ->assertSessionHas('error');
        $this->assertEquals(Reservation::STATUS_PENDING_APPROVAL, $reservation->fresh()->status);

        // Provider proposes a different meetup time BEFORE approval -> awaiting_customer_schedule_approval
        $newDate = now()->addDays(2)->format('Y-m-d');
        $this->actingAs($providerOwner)->post(route('reservations.adjust-schedule', $reservation->id), [
            'adjusted_pickup_date' => $newDate,
            'adjusted_pickup_time' => '15:00',
        ])->assertSessionHas('success');
        $this->assertEquals(Reservation::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL, $reservation->fresh()->status);
        $this->assertEquals('adjusted', $reservation->fresh()->pickup_schedule_status);

        // Provider cannot bypass customer confirmation of adjusted schedule
        $this->actingAs($providerOwner)->post(route('reservations.approve', $reservation->id))->assertSessionHas('error');

        // Other user cannot accept schedule
        $this->actingAs($otherProvider)->postJson(route('reservations.accept-schedule', $reservation->id))->assertStatus(403);
        // Consumer accepts suggested schedule -> moves reservation to approved
        $this->actingAs($consumer)->post(route('reservations.accept-schedule', $reservation->id))->assertSessionHas('success');
        $this->assertEquals(Reservation::STATUS_APPROVED, $reservation->fresh()->status);
        $this->assertEquals('approved', $reservation->fresh()->pickup_schedule_status);

        // Provider cannot alter meetup time after approval
        $this->actingAs($providerOwner)->post(route('reservations.adjust-schedule', $reservation->id), [
            'adjusted_pickup_date' => $newDate,
            'adjusted_pickup_time' => '16:00',
        ])->assertSessionHas('error');

        $this->actingAs($providerOwner)->post(route('reservations.ready', $reservation->id))->assertSessionHas('success');
        $this->assertEquals(Reservation::STATUS_READY_FOR_PICKUP, $reservation->fresh()->status);
        $this->assertNotNull($reservation->fresh()->ready_at);

        $this->actingAs($providerOwner)->post(route('reservations.complete', $reservation->id))->assertSessionHas('success');
        $this->assertEquals(Reservation::STATUS_COMPLETED, $reservation->fresh()->status);
        $this->assertNotNull($reservation->fresh()->completed_at);
        // Completed pickup must NOT restore stock
        $this->assertEquals(4, $food->fresh()->quantity);

        // Second reservation rejected by provider -> restores stock once
        $this->actingAs($consumer)->post(route('reservations.store', $food->id), ['quantity' => 2]);
        $res2 = Reservation::where('user_id', $consumer->id)->latest('id')->firstOrFail();
        $this->assertEquals(2, $food->fresh()->quantity);

        $this->actingAs($providerOwner)->post(route('reservations.reject', $res2->id))->assertSessionHas('success');
        $this->assertEquals(Reservation::STATUS_REJECTED, $res2->fresh()->status);
        $this->assertNotNull($res2->fresh()->rejected_at);
        $this->assertFalse((bool) $res2->fresh()->stock_deducted);
        $this->assertEquals(4, $food->fresh()->quantity);

        // Double cancel/reject does not restore stock again
        $this->actingAs($consumer)->post(route('reservations.cancel', $res2->id))->assertSessionHas('error');
        $this->assertEquals(4, $food->fresh()->quantity);
    }

    public function test_reservation_history_dashboard_displays_failed_payments_and_excludes_from_total_spent(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $food = $this->makeFood($provider, ['price' => 200, 'donation_status' => false]);

        $failedRes = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 2,
            'status' => Reservation::STATUS_CANCELLED,
            'payment_status' => 'failed',
            'reserved_at' => now(),
            'cancelled_at' => now(),
        ]);

        $failedPayment = Payment::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'reservation_id' => $failedRes->id,
            'tran_id' => 'TXN_FAILED_DASH',
            'amount' => 400.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_FAILED,
            'payment_method' => 'SSLCommerz',
            'card_type' => 'SSLCOMMERZ-BKASH',
        ]);
        $failedRes->update(['payment_id' => $failedPayment->id]);

        $resp = $this->actingAs($consumer)->get(route('reservations.history_dashboard'));
        $resp->assertStatus(200)
            ->assertSee('Payment Failed')
            ->assertSee('SSLCOMMERZ-BKASH')
            ->assertSee('TXN_FAILED_DASH')
            ->assertSee('Qty: 2 items')
            ->assertSee('৳0.00'); // Total spent excludes failed payments

        // Navigation links point to reservation history dashboard
        $resp->assertSee(route('reservations.history_dashboard'), false);
    }

    // -------------------------------------------------------------------------
    // TASK 5: NGO Food Requests Stock Consistency, History & Notes Visibility
    // -------------------------------------------------------------------------

    public function test_ngo_request_approval_blocks_overallocation_and_preserves_historical_records(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $ngo1 = User::factory()->create(['role' => 'ngo']);
        $ngo2 = User::factory()->create(['role' => 'ngo']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        // Consumer cannot open /food-requests
        $this->actingAs($consumer)->get(route('food-requests.index'))->assertStatus(403);

        $food = $this->makeFood($provider, [
            'food_name' => 'Bulk Bakery Crate',
            'quantity' => 5,
            'price' => 0,
            'donation_status' => true,
        ]);

        // NGO 1 requests 3 items with notes; NGO 2 concurrently requests 3 items while stock is 5
        $this->actingAs($ngo1)->post(route('food-requests.store', $food->id), [
            'quantity' => 3,
            'notes' => 'Community shelter evening distribution',
        ])->assertSessionHas('success');

        $this->actingAs($ngo2)->post(route('food-requests.store', $food->id), [
            'quantity' => 3,
            'notes' => 'Youth center meal drive',
        ])->assertSessionHas('success');

        // Duplicate concurrent pending request by same NGO is blocked
        $this->actingAs($ngo1)->post(route('food-requests.store', $food->id), [
            'quantity' => 1,
        ])->assertSessionHas('error');

        // Provider Reservations page displays NGO distribution notes
        $this->actingAs($provider)->get(route('provider.reservations'))
            ->assertStatus(200)
            ->assertSee('Community shelter evening distribution')
            ->assertSee('Youth center meal drive');

        // Approving NGO 1 reduces stock from 5 -> 2
        $req1 = FoodRequest::where('user_id', $ngo1->id)->firstOrFail();
        $this->actingAs($provider)->post(route('food-requests.approve', $req1->id))->assertSessionHas('success');
        $this->assertEquals(FoodRequest::STATUS_APPROVED, $req1->fresh()->status);
        $this->assertEquals(2, $food->fresh()->quantity);

        // Approving NGO 2 (qty 3 > remaining 2) must fail cleanly without corrupting stock or deleting req1
        $req2 = FoodRequest::where('user_id', $ngo2->id)->firstOrFail();
        $this->actingAs($provider)->post(route('food-requests.approve', $req2->id))->assertSessionHas('error');
        $this->assertEquals(FoodRequest::STATUS_PENDING, $req2->fresh()->status);
        $this->assertEquals(2, $food->fresh()->quantity);
        $this->assertDatabaseHas('food_requests', ['id' => $req1->id, 'status' => FoodRequest::STATUS_APPROVED]);

        // Rejecting NGO 2 keeps both records; NGO 1 can also submit a new request for remaining stock 2 without hitting unique constraint
        $this->actingAs($provider)->post(route('food-requests.reject', $req2->id))->assertSessionHas('success');
        $this->actingAs($ngo1)->post(route('food-requests.store', $food->id), [
            'quantity' => 2,
            'notes' => 'Second follow-up batch',
        ])->assertSessionHas('success');

        $req3 = FoodRequest::where('user_id', $ngo1->id)->latest('id')->firstOrFail();
        $this->actingAs($provider)->post(route('food-requests.approve', $req3->id))->assertSessionHas('success');

        $this->assertDatabaseHas('food_requests', ['id' => $req1->id, 'status' => FoodRequest::STATUS_APPROVED]);
        $this->assertDatabaseHas('food_requests', ['id' => $req2->id, 'status' => FoodRequest::STATUS_REJECTED]);
        $this->assertDatabaseHas('food_requests', ['id' => $req3->id, 'status' => FoodRequest::STATUS_APPROVED]);
        $this->assertEquals(0, $food->fresh()->quantity);
    }
}
