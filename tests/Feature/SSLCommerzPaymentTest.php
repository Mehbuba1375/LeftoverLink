<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SSLCommerzPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected User $consumer;
    protected User $provider;
    protected Food $paidFood;

    protected function setUp(): void
    {
        parent::setUp();

        $this->consumer = User::factory()->create([
            'role' => 'consumer',
            'email' => 'consumer@example.com',
        ]);

        $this->provider = User::factory()->create([
            'role' => 'food_provider',
            'email' => 'provider@example.com',
        ]);

        $this->paidFood = Food::create([
            'user_id' => $this->provider->id,
            'food_name' => 'Discounted Gourmet Meal',
            'quantity' => 10,
            'price' => 250.00,
            'donation_status' => false,
            'category' => 'Cooked Meals',
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '12:00 PM - 06:00 PM',
        ]);
    }

    public function test_consumer_can_initiate_sslcommerz_payment()
    {
        // Step 1: Consumer submits reservation (unpaid, pending_approval)
        $this->actingAs($this->consumer)->post(route('reservations.store', $this->paidFood->id), [
            'quantity' => 2,
            'preferred_pickup_date' => now()->addDay()->format('Y-m-d'),
            'preferred_pickup_time' => '14:00',
            'notes' => 'Please pack securely',
        ])->assertRedirect(route('reservations.history_dashboard'));

        $reservation = Reservation::where('user_id', $this->consumer->id)->latest('id')->firstOrFail();

        // Step 2: Payment is blocked before provider approval
        $this->actingAs($this->consumer)
            ->post(route('payment.pay_reservation', $reservation->id))
            ->assertSessionHas('error');
        $this->assertEquals(0, Payment::count());

        // Step 3: Provider approves reservation
        $this->actingAs($this->provider)
            ->post(route('reservations.approve', $reservation->id))
            ->assertSessionHas('success');

        // Step 4: Consumer selects Pay Now after approval
        Http::fake([
            '*gwprocess/v4/api.php*' => Http::response([
                'status' => 'SUCCESS',
                'GatewayPageURL' => 'https://sandbox.sslcommerz.com/gwprocess/v4/pay/ssl-test',
            ], 200),
        ]);

        $response = $this->actingAs($this->consumer)
            ->post(route('payment.pay_reservation', $reservation->id));

        $response->assertRedirect('https://sandbox.sslcommerz.com/gwprocess/v4/pay/ssl-test');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'user_id' => $this->consumer->id,
            'food_id' => $this->paidFood->id,
            'quantity' => 2,
            'payment_method' => Reservation::PAYMENT_METHOD_SSLCOMMERZ,
            'payment_status' => 'pending',
        ]);

        $this->assertDatabaseHas('payments', [
            'user_id' => $this->consumer->id,
            'food_id' => $this->paidFood->id,
            'reservation_id' => $reservation->id,
            'amount' => 500.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_PENDING,
            'payment_method' => 'SSLCommerz',
        ]);
    }

    public function test_sslcommerz_success_callback_validates_payment()
    {
        $reservation = Reservation::create([
            'user_id' => $this->consumer->id,
            'food_id' => $this->paidFood->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_RESERVED,
            'payment_status' => 'pending',
            'reserved_at' => now(),
        ]);

        $payment = Payment::create([
            'user_id' => $this->consumer->id,
            'food_id' => $this->paidFood->id,
            'reservation_id' => $reservation->id,
            'tran_id' => 'TXN_TEST_12345',
            'amount' => 250.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_PENDING,
            'payment_method' => 'SSLCommerz',
        ]);

        $reservation->update(['payment_id' => $payment->id]);

        Http::fake([
            '*validationserverAPI.php*' => Http::response([
                'status' => 'VALID',
                'tran_id' => 'TXN_TEST_12345',
                'val_id' => 'VAL_99887766',
                'amount' => '250.00',
                'currency' => 'BDT',
                'card_type' => 'SSLCOMMERZ-BKASH',
                'card_no' => '017****1234',
                'bank_tran_id' => 'BANK_889900',
            ], 200),
        ]);

        $response = $this->post(route('payment.success'), [
            'tran_id' => 'TXN_TEST_12345',
            'val_id' => 'VAL_99887766',
            'amount' => 250.00,
            'card_type' => 'SSLCOMMERZ-BKASH',
            'card_no' => '017****1234',
            'bank_tran_id' => 'BANK_889900',
        ]);

        $response->assertRedirect(route('reservations.history_dashboard'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('payments', [
            'tran_id' => 'TXN_TEST_12345',
            'val_id' => 'VAL_99887766',
            'status' => Payment::STATUS_VALIDATED,
            'card_type' => 'SSLCOMMERZ-BKASH',
        ]);

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'payment_status' => 'paid',
        ]);
    }

    public function test_sslcommerz_fail_callback_updates_status()
    {
        $payment = Payment::create([
            'user_id' => $this->consumer->id,
            'food_id' => $this->paidFood->id,
            'tran_id' => 'TXN_FAIL_001',
            'amount' => 250.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_PENDING,
            'payment_method' => 'SSLCommerz',
        ]);

        $response = $this->post(route('payment.fail'), [
            'tran_id' => 'TXN_FAIL_001',
        ]);

        $response->assertRedirect(route('reservations.history_dashboard'));
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('payments', [
            'tran_id' => 'TXN_FAIL_001',
            'status' => Payment::STATUS_FAILED,
        ]);
    }

    public function test_sslcommerz_cancel_callback_updates_status()
    {
        $payment = Payment::create([
            'user_id' => $this->consumer->id,
            'food_id' => $this->paidFood->id,
            'tran_id' => 'TXN_CANCEL_001',
            'amount' => 250.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_PENDING,
            'payment_method' => 'SSLCommerz',
        ]);

        $response = $this->post(route('payment.cancel'), [
            'tran_id' => 'TXN_CANCEL_001',
        ]);

        $response->assertRedirect(route('reservations.history_dashboard'));
        $response->assertSessionHas('info');

        $this->assertDatabaseHas('payments', [
            'tran_id' => 'TXN_CANCEL_001',
            'status' => Payment::STATUS_CANCELLED,
        ]);
    }

    public function test_reservation_history_dashboard_renders_sslcommerz_payment_records()
    {
        $reservation = Reservation::create([
            'user_id' => $this->consumer->id,
            'food_id' => $this->paidFood->id,
            'quantity' => 2,
            'status' => Reservation::STATUS_COMPLETED,
            'payment_status' => 'paid',
            'reserved_at' => now(),
            'completed_at' => now(),
        ]);

        $payment = Payment::create([
            'user_id' => $this->consumer->id,
            'food_id' => $this->paidFood->id,
            'reservation_id' => $reservation->id,
            'tran_id' => 'TXN_DASHBOARD_1',
            'val_id' => 'VAL_SSL_777',
            'amount' => 500.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_VALIDATED,
            'card_type' => 'SSLCOMMERZ-VISA',
            'pay_time' => now(),
        ]);

        $reservation->update(['payment_id' => $payment->id]);

        $response = $this->actingAs($this->consumer)
            ->get(route('reservations.history_dashboard'));

        $response->assertStatus(200);
        $response->assertSee('TXN_DASHBOARD_1', false);
        $response->assertSee('Paid via SSLCommerz', false);
    }

    public function test_cookieless_sslcommerz_callbacks_preserve_existing_authenticated_browser_session(): void
    {
        config(['session.driver' => 'database']);
        $cookieName = (string) config('session.cookie', 'laravel-session');

        // 1. Consumer logs in normally and receives an authenticated session cookie
        $loginRes = $this->post('/login', [
            'email' => $this->consumer->email,
            'password' => 'password',
        ]);
        $loginRes->assertRedirect();
        $sessionCookie = collect($loginRes->headers->getCookies())
            ->first(fn($c) => $c->getName() === $cookieName);
        $this->assertNotNull($sessionCookie, 'Expected login to issue session cookie.');
        $authCookieValue = $sessionCookie->getValue();

        // Create approved reservation for consumer
        $reservation = Reservation::create([
            'user_id' => $this->consumer->id,
            'food_id' => $this->paidFood->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_APPROVED,
            'payment_status' => 'unpaid',
            'stock_deducted' => true,
            'reserved_at' => now(),
            'approved_at' => now(),
        ]);

        // 2. Initiate SSLCommerz payment using authenticated session cookie
        Http::fake(function ($request) use ($reservation) {
            if (str_contains($request->url(), 'gwprocess/v4/api.php')) {
                return Http::response([
                    'status' => 'SUCCESS',
                    'GatewayPageURL' => 'https://sandbox.sslcommerz.com/gwprocess/v4/pay/session-keep',
                ], 200);
            }

            if (str_contains($request->url(), 'validationserverAPI.php')) {
                $latestPayment = Payment::where('reservation_id', $reservation->id)->latest('id')->first();
                return Http::response([
                    'status' => 'VALID',
                    'tran_id' => $latestPayment?->tran_id,
                    'val_id' => 'VAL_KEEP_123',
                    'amount' => '250.00',
                    'currency' => 'BDT',
                    'card_type' => 'SSLCOMMERZ-VISA',
                ], 200);
            }

            return Http::response([], 404);
        });

        $resetInMemoryAuthAndSession = static function (): void {
            auth()->forgetGuards();
            app('session.store')->replace([]);
        };

        $resetInMemoryAuthAndSession();
        $initRes = $this->call(
            'POST',
            route('payment.pay_reservation', $reservation->id),
            [],
            [$cookieName => $authCookieValue]
        );
        $initRes->assertRedirect('https://sandbox.sslcommerz.com/gwprocess/v4/pay/session-keep');

        $payment = Payment::where('reservation_id', $reservation->id)->latest('id')->firstOrFail();

        // Reset in-memory state before simulating cross-site POST without session cookie
        $resetInMemoryAuthAndSession();

        // 3. Simulate cross-site POST /payment/success from SSLCommerz WITHOUT browser session cookie (SameSite=Lax)
        $successRes = $this->call('POST', route('payment.success'), [
            'tran_id' => $payment->tran_id,
            'val_id' => 'VAL_KEEP_123',
            'amount' => '250.00',
            'card_type' => 'SSLCOMMERZ-VISA',
        ], []);

        $successRes->assertRedirect(route('reservations.history_dashboard'));

        // Critical: response MUST NOT emit Set-Cookie for laravel-session to overwrite the consumer's logged-in cookie!
        $returnedSessionCookies = collect($successRes->headers->getCookies())
            ->filter(fn($c) => $c->getName() === $cookieName);
        $this->assertCount(0, $returnedSessionCookies);

        // Payment validated server-to-server cleanly
        $this->assertEquals(Payment::STATUS_VALIDATED, $payment->fresh()->status);
        $this->assertEquals('paid', $reservation->fresh()->payment_status);

        // 4. Simulate browser following 302 redirect (top-level GET sends preserved SameSite=Lax cookie)
        $resetInMemoryAuthAndSession();
        $dashRes = $this->call('GET', route('reservations.history_dashboard'), [], [$cookieName => $authCookieValue]);
        $dashRes->assertStatus(200);
        $dashRes->assertSee($this->consumer->name, false);
        $dashRes->assertSee($payment->tran_id, false);
        $dashRes->assertSee('Paid via SSLCommerz', false);

        // 5. Refreshing the returned page keeps consumer logged in
        $resetInMemoryAuthAndSession();
        $refreshRes = $this->call('GET', route('reservations.history_dashboard'), [], [$cookieName => $authCookieValue]);
        $refreshRes->assertStatus(200);
        $refreshRes->assertSee($payment->tran_id, false);

        // 6. Fail & Cancel cookieless POST callbacks also never overwrite session cookie; IPN requires no cookie
        $pendingFail = Payment::create([
            'user_id' => $this->consumer->id,
            'food_id' => $this->paidFood->id,
            'reservation_id' => $reservation->id,
            'tran_id' => 'TXN_COOKIELESS_FAIL',
            'amount' => 250.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_PENDING,
            'payment_method' => 'SSLCommerz',
        ]);
        $resetInMemoryAuthAndSession();
        $failRes = $this->call('POST', route('payment.fail'), ['tran_id' => $pendingFail->tran_id], []);
        $failRes->assertRedirect(route('reservations.history_dashboard'));
        $this->assertCount(0, collect($failRes->headers->getCookies())->filter(fn($c) => $c->getName() === $cookieName));

        $pendingCancel = Payment::create([
            'user_id' => $this->consumer->id,
            'food_id' => $this->paidFood->id,
            'reservation_id' => $reservation->id,
            'tran_id' => 'TXN_COOKIELESS_CANCEL',
            'amount' => 250.00,
            'currency' => 'BDT',
            'status' => Payment::STATUS_PENDING,
            'payment_method' => 'SSLCommerz',
        ]);
        $resetInMemoryAuthAndSession();
        $cancelRes = $this->call('POST', route('payment.cancel'), ['tran_id' => $pendingCancel->tran_id], []);
        $cancelRes->assertRedirect(route('reservations.history_dashboard'));
        $this->assertCount(0, collect($cancelRes->headers->getCookies())->filter(fn($c) => $c->getName() === $cookieName));

        // Server-to-server IPN works without browser session cookie
        $resetInMemoryAuthAndSession();
        $ipnRes = $this->call('POST', route('payment.ipn'), ['tran_id' => 'MISSING_TXN_IPN'], []);
        $ipnRes->assertStatus(404);
        $this->assertCount(0, collect($ipnRes->headers->getCookies())->filter(fn($c) => $c->getName() === $cookieName));

        // 7. Authorization isolation & unauthenticated access remain strictly enforced
        $otherConsumer = User::factory()->create(['role' => 'consumer']);
        $this->actingAs($otherConsumer)
            ->post(route('payment.pay_reservation', $reservation->id))
            ->assertStatus(403);

        $this->post('/logout');
        $resetInMemoryAuthAndSession();
        $this->call('GET', route('reservations.history_dashboard'), [], [])
            ->assertRedirect(route('login'));
    }
}
