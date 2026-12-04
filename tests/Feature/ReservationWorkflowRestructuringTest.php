<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReservationWorkflowRestructuringTest extends TestCase
{
    use RefreshDatabase;

    private function makeFood(User $provider, array $overrides = []): Food
    {
        return Food::create(array_merge([
            'user_id' => $provider->id,
            'food_name' => 'Handmade Kacchi Platter',
            'category' => 'Prepared Meals',
            'quantity' => 5,
            'price' => 220.00,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 8:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '20:00',
            'donation_status' => false,
        ], $overrides));
    }

    public function test_scenario_a_normal_approval_with_cash_on_delivery_lifecycle(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $customer = User::factory()->create(['role' => 'consumer']);
        $food = $this->makeFood($provider, ['quantity' => 5, 'price' => 220]);

        $meetupDate = now()->addDay()->format('Y-m-d');

        // Step 1: Customer reserves food -> pending_approval, unpaid, stock held
        $this->actingAs($customer)->post(route('reservations.store', $food->id), [
            'quantity' => 2,
            'preferred_pickup_date' => $meetupDate,
            'preferred_pickup_time' => '12:30',
        ])->assertRedirect(route('reservations.history_dashboard'))
          ->assertSessionHas('success');

        $reservation = Reservation::where('user_id', $customer->id)->firstOrFail();
        $this->assertEquals(Reservation::STATUS_PENDING_APPROVAL, $reservation->status);
        $this->assertEquals('unpaid', $reservation->payment_status);
        $this->assertNull($reservation->payment_method);
        $this->assertNull($reservation->approved_pickup_date);
        $this->assertEquals(3, $food->fresh()->quantity);
        $this->assertEquals(0, Payment::count());

        // Customer cannot select payment method before provider approval
        $this->actingAs($customer)->post(route('reservations.select-cod', $reservation->id))
            ->assertSessionHas('error');
        $this->actingAs($customer)->post(route('payment.pay_reservation', $reservation->id))
            ->assertSessionHas('error');

        // Provider cannot complete a pending reservation
        $this->actingAs($provider)->post(route('reservations.complete', $reservation->id))
            ->assertSessionHas('error');

        // Step 2 Option A: Provider approves directly without changing meetup time
        $this->actingAs($provider)->post(route('reservations.approve', $reservation->id))
            ->assertSessionHas('success');

        $reservation->refresh();
        $this->assertEquals(Reservation::STATUS_APPROVED, $reservation->status);
        $this->assertEquals($meetupDate, $reservation->approved_pickup_date->format('Y-m-d'));
        $this->assertEquals('12:30', \Carbon\Carbon::parse($reservation->approved_pickup_time)->format('H:i'));
        $this->assertEquals(3, $food->fresh()->quantity); // Stock not deducted a second time

        // Customer sees payment selection options on Reservation History
        $this->actingAs($customer)->get(route('reservations.history_dashboard'))
            ->assertStatus(200)
            ->assertSee('Approved — Payment Required')
            ->assertSee('Pay Now')
            ->assertSee('Cash on Delivery');

        // Provider still cannot mark completed before customer picks payment method
        $this->actingAs($provider)->post(route('reservations.complete', $reservation->id))
            ->assertSessionHas('error');

        // Step 4 Option B: Customer chooses Cash on Delivery (NOT marked paid, no SSLCommerz initiated)
        $this->actingAs($customer)->post(route('reservations.select-cod', $reservation->id))
            ->assertSessionHas('success');

        $reservation->refresh();
        $this->assertEquals(Reservation::STATUS_APPROVED, $reservation->status);
        $this->assertEquals(Reservation::PAYMENT_METHOD_COD, $reservation->payment_method);
        $this->assertEquals('unpaid', $reservation->payment_status);
        $this->assertEquals(0, Payment::count());
        $this->assertEquals(3, $food->fresh()->quantity);

        $this->actingAs($customer)->get(route('reservations.history_dashboard'))
            ->assertStatus(200)
            ->assertSee('Approved — Payment Pending on Pickup')
            ->assertSee('Cash on Delivery — Due on Pickup')
            ->assertDontSee('Paid via SSLCommerz');

        // Step 5: Provider marks Cash on Delivery reservation as Completed
        $this->actingAs($provider)->post(route('reservations.complete', $reservation->id))
            ->assertSessionHas('success');

        $reservation->refresh();
        $this->assertEquals(Reservation::STATUS_COMPLETED, $reservation->status);
        $this->assertNotNull($reservation->completed_at);
        $this->assertEquals(3, $food->fresh()->quantity); // Completed never restores stock

        // Step 6: Customer sees completion
        $this->actingAs($customer)->get(route('reservations.history_dashboard'))
            ->assertStatus(200)
            ->assertSee('Completed');
    }

    public function test_scenario_b_changed_meetup_time_requires_customer_approval_and_locks_after_approval(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $customer = User::factory()->create(['role' => 'consumer']);
        $food = $this->makeFood($provider, ['quantity' => 4, 'price' => 180]);

        $originalDate = now()->addDay()->format('Y-m-d');
        $proposedDate1 = now()->addDays(2)->format('Y-m-d');
        $proposedDate2 = now()->addDays(3)->format('Y-m-d');

        $this->actingAs($customer)->post(route('reservations.store', $food->id), [
            'quantity' => 1,
            'preferred_pickup_date' => $originalDate,
            'preferred_pickup_time' => '11:00',
        ]);

        $reservation = Reservation::where('user_id', $customer->id)->firstOrFail();

        // Provider proposes meetup time #1
        $this->actingAs($provider)->post(route('reservations.adjust-schedule', $reservation->id), [
            'adjusted_pickup_date' => $proposedDate1,
            'adjusted_pickup_time' => '14:00',
        ])->assertSessionHas('success');

        $reservation->refresh();
        $staleToken = $reservation->schedule_proposal_token;
        $this->assertEquals(Reservation::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL, $reservation->status);

        // Provider cannot approve or mark complete before customer accepts the proposed time
        $this->actingAs($provider)->post(route('reservations.approve', $reservation->id))->assertSessionHas('error');
        $this->actingAs($provider)->post(route('reservations.approve-schedule', $reservation->id))->assertSessionHas('error');
        $this->actingAs($provider)->post(route('reservations.complete', $reservation->id))->assertSessionHas('error');
        $this->assertEquals(Reservation::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL, $reservation->fresh()->status);

        // Customer cannot choose payment yet while awaiting meetup confirmation
        $this->actingAs($customer)->post(route('reservations.select-cod', $reservation->id))->assertSessionHas('error');

        // Provider replaces proposal with proposal #2
        $this->travel(2)->seconds();
        $this->actingAs($provider)->post(route('reservations.adjust-schedule', $reservation->id), [
            'adjusted_pickup_date' => $proposedDate2,
            'adjusted_pickup_time' => '16:30',
        ])->assertSessionHas('success');
        $reservation->refresh();
        $latestToken = $reservation->schedule_proposal_token;
        $this->assertNotEquals($staleToken, $latestToken);

        // Customer sees original time, latest proposed time, and Approve Meetup Time button
        $this->actingAs($customer)->get(route('reservations.history_dashboard'))
            ->assertStatus(200)
            ->assertSee('Awaiting Your Meetup Time Approval')
            ->assertSee('Original Requested:')
            ->assertSee('Provider Proposed:')
            ->assertSee('Approve Meetup Time');

        // Stale proposal token must be rejected
        $this->actingAs($customer)->post(route('reservations.accept-schedule', $reservation->id), [
            'schedule_proposed_at' => $staleToken,
        ])->assertSessionHas('error');
        $this->assertEquals(Reservation::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL, $reservation->fresh()->status);

        // Provider cannot approve on customer's behalf (403)
        $this->actingAs($provider)->post(route('reservations.accept-schedule', $reservation->id))->assertStatus(403);

        // Customer approves the latest proposed meetup time -> reservation becomes approved
        $this->actingAs($customer)->post(route('reservations.accept-schedule', $reservation->id), [
            'schedule_proposed_at' => $latestToken,
        ])->assertSessionHas('success');

        $reservation->refresh();
        $this->assertEquals(Reservation::STATUS_APPROVED, $reservation->status);
        $this->assertEquals('approved', $reservation->pickup_schedule_status);
        $this->assertEquals($originalDate, $reservation->preferred_pickup_date->format('Y-m-d'));
        $this->assertEquals($proposedDate2, $reservation->approved_pickup_date->format('Y-m-d'));
        $this->assertEquals('16:30', \Carbon\Carbon::parse($reservation->approved_pickup_time)->format('H:i'));

        // Provider cannot modify meetup time after approval
        $this->actingAs($provider)->post(route('reservations.adjust-schedule', $reservation->id), [
            'adjusted_pickup_date' => $proposedDate2,
            'adjusted_pickup_time' => '17:00',
        ])->assertSessionHas('error');

        // Customer chooses payment method cleanly after approval
        $this->actingAs($customer)->post(route('reservations.select-cod', $reservation->id))
            ->assertSessionHas('success');
        $this->assertEquals(Reservation::PAYMENT_METHOD_COD, $reservation->fresh()->payment_method);
    }

    public function test_scenario_c_and_d_online_payment_after_approval_failure_retry_and_switching_to_cod(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $customer = User::factory()->create(['role' => 'consumer']);
        $food = $this->makeFood($provider, ['quantity' => 5, 'price' => 150]);

        $this->actingAs($customer)->post(route('reservations.store', $food->id), [
            'quantity' => 2,
            'preferred_pickup_date' => now()->addDay()->format('Y-m-d'),
            'preferred_pickup_time' => '12:00',
        ]);
        $reservation = Reservation::where('user_id', $customer->id)->firstOrFail();
        $this->assertEquals(3, $food->fresh()->quantity);

        $paymentSequence = 0;
        Http::fake([
            '*validationserverAPI.php*' => function ($request) use (&$paymentSequence) {
                $valId = $request->data()['val_id'] ?? '';
                $tranId = $valId === 'VAL_ROGUE' ? 'TXN_ROGUE_UNAPPROVED' : (Payment::latest('id')->value('tran_id') ?? '');
                return Http::response([
                    'status' => 'VALID',
                    'tran_id' => $tranId,
                    'val_id' => $valId,
                    'amount' => '300.00',
                    'currency' => 'BDT',
                    'card_type' => 'SSLCOMMERZ-VISA',
                ], 200);
            },
            '*gwprocess/v4/api.php*' => Http::response([
                'status' => 'SUCCESS',
                'GatewayPageURL' => 'https://sandbox.sslcommerz.com/gwprocess/v4/pay/session1',
            ], 200),
        ]);

        // Rule 11: Unapproved reservation payment callback can never approve or pay a pending reservation
        $roguePayment = Payment::create([
            'user_id' => $customer->id,
            'food_id' => $food->id,
            'reservation_id' => $reservation->id,
            'tran_id' => 'TXN_ROGUE_UNAPPROVED',
            'amount' => 300.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_PENDING,
            'payment_method' => 'SSLCommerz',
        ]);
        $this->post(route('payment.success'), [
            'tran_id' => 'TXN_ROGUE_UNAPPROVED',
            'val_id' => 'VAL_ROGUE',
            'amount' => '300.00',
        ])->assertSessionHas('error');
        $this->assertEquals(Reservation::STATUS_PENDING_APPROVAL, $reservation->fresh()->status);
        $this->assertEquals('unpaid', $reservation->fresh()->payment_status);

        // Provider approves reservation -> now Pay Now works without double deducting stock
        $this->actingAs($provider)->post(route('reservations.approve', $reservation->id))->assertSessionHas('success');

        $this->actingAs($customer)->post(route('payment.pay_reservation', $reservation->id))
            ->assertRedirect('https://sandbox.sslcommerz.com/gwprocess/v4/pay/session1');

        // Rapid duplicate Pay Now click within 10s must NOT create duplicate pending payment
        $this->actingAs($customer)->post(route('payment.pay_reservation', $reservation->id))
            ->assertSessionHas('error');
        $this->assertEquals(1, Payment::where('reservation_id', $reservation->id)->where('status', Payment::STATUS_PENDING)->count());
        $this->assertEquals(3, $food->fresh()->quantity);

        // Scenario D: Payment fails -> reservation stays approved, payment_status = failed, provider cannot complete
        $payment1 = Payment::where('reservation_id', $reservation->id)->latest('id')->firstOrFail();
        $this->post(route('payment.fail'), ['tran_id' => $payment1->tran_id])
            ->assertRedirect(route('reservations.history_dashboard'));

        $reservation->refresh();
        $this->assertEquals(Reservation::STATUS_APPROVED, $reservation->status);
        $this->assertEquals('failed', $reservation->payment_status);
        $this->assertEquals(3, $food->fresh()->quantity);
        $this->actingAs($provider)->post(route('reservations.complete', $reservation->id))->assertSessionHas('error');

        // Switching from failed online payment to COD and back to Pay Now never deducts stock twice
        $this->actingAs($customer)->post(route('reservations.select-cod', $reservation->id))->assertSessionHas('success');
        $this->assertEquals(3, $food->fresh()->quantity);
        $this->assertEquals(Reservation::PAYMENT_METHOD_COD, $reservation->fresh()->payment_method);

        // Customer retries Pay Now safely after timeout/failure -> validated payment completes cleanly
        $this->actingAs($customer)->post(route('payment.pay_reservation', $reservation->id))
            ->assertRedirect('https://sandbox.sslcommerz.com/gwprocess/v4/pay/session1');
        $payment2 = Payment::where('reservation_id', $reservation->id)->latest('id')->firstOrFail();
        $this->assertEquals(3, $food->fresh()->quantity); // Still 3, never double deducted

        $this->post(route('payment.success'), [
            'tran_id' => $payment2->tran_id,
            'val_id' => 'VAL_PAID_OK',
            'amount' => '300.00',
        ])->assertRedirect(route('reservations.history_dashboard'))
          ->assertSessionHas('success');

        $reservation->refresh();
        $this->assertEquals('paid', $reservation->payment_status);
        $this->assertEquals(Reservation::PAYMENT_METHOD_SSLCOMMERZ, $reservation->payment_method);

        // Customer sees Payment Successful; Provider can now mark Completed
        $this->actingAs($customer)->get(route('reservations.history_dashboard'))
            ->assertStatus(200)
            ->assertSee('Approved — Payment Successful')
            ->assertSee('Paid via SSLCommerz');

        $this->actingAs($provider)->post(route('reservations.complete', $reservation->id))
            ->assertSessionHas('success');
        $this->assertEquals(Reservation::STATUS_COMPLETED, $reservation->fresh()->status);
        $this->assertEquals(3, $food->fresh()->quantity);
    }

    public function test_scenario_e_and_f_stock_protection_permissions_and_modal_stability_across_marketplace_and_favorites(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $customer1 = User::factory()->create(['role' => 'consumer']);
        $customer2 = User::factory()->create(['role' => 'consumer']);

        $limitedFood = $this->makeFood($provider, [
            'food_name' => "O'Brien's Bakery Box",
            'quantity' => 2,
            'price' => 100,
        ]);

        // Scenario E: Limited stock prevention (Customer 1 takes all 2; Customer 2 is rejected cleanly)
        $this->actingAs($customer1)->post(route('reservations.store', $limitedFood->id), ['quantity' => 2])
            ->assertRedirect(route('reservations.history_dashboard'));
        $this->assertEquals(0, $limitedFood->fresh()->quantity);

        $this->actingAs($customer2)->post(route('reservations.store', $limitedFood->id), ['quantity' => 1])
            ->assertSessionHas('error');
        $this->assertEquals(0, $limitedFood->fresh()->quantity);

        $res1 = Reservation::where('user_id', $customer1->id)->firstOrFail();

        // Authorization rules on all endpoints
        $this->actingAs($customer1)->post(route('reservations.approve', $res1->id))->assertStatus(403);
        $this->actingAs($customer1)->post(route('reservations.reject', $res1->id))->assertStatus(403);
        $this->actingAs($customer1)->post(route('reservations.complete', $res1->id))->assertStatus(403);
        $this->actingAs($customer2)->post(route('reservations.cancel', $res1->id))->assertStatus(403);
        $this->actingAs($customer2)->post(route('reservations.select-cod', $res1->id))->assertStatus(403);
        $this->actingAs($customer2)->post(route('payment.pay_reservation', $res1->id))->assertStatus(403);

        // Cancel restores stock exactly once; repeat cancel/reject does not double restore
        $this->actingAs($customer1)->post(route('reservations.cancel', $res1->id))->assertSessionHas('success');
        $this->assertEquals(2, $limitedFood->fresh()->quantity);
        $this->actingAs($customer1)->post(route('reservations.cancel', $res1->id))->assertSessionHas('error');
        $this->actingAs($provider)->post(route('reservations.reject', $res1->id))->assertSessionHas('error');
        $this->assertEquals(2, $limitedFood->fresh()->quantity);

        // Scenario F: Marketplace and Favorites render shared viewport-level modal outside food cards with clean reset & double-submit protection
        $customer1->favoriteFoods()->attach($limitedFood->id);

        foreach ([route('marketplace.index'), route('favorites.index')] as $url) {
            $page = $this->actingAs($customer2)->get($url);
            $page->assertStatus(200)
                ->assertSee('reserveModalOpen', false)
                ->assertSee('openReserveModal', false)
                ->assertSee('submitReserveForm', false)
                ->assertSee('reserveSubmitting', false)
                ->assertSee('Provider Approval Required First');
        }
    }
}
