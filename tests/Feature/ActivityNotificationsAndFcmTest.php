<?php

namespace Tests\Feature;

use App\Models\FcmToken;
use App\Models\Food;
use App\Models\FoodRequest;
use App\Models\Reservation;
use App\Models\User;
use App\Services\FcmPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Mockery;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ActivityNotificationsAndFcmTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_activity_logging_records_provider_consumer_and_ngo_actions_with_role_changes_and_admin_access_control(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $provider = User::factory()->create(['role' => 'food_provider', 'name' => 'Green Bakery']);
        $consumer = User::factory()->create(['role' => 'consumer', 'name' => 'Amina Consumer']);
        $ngo = User::factory()->create(['role' => 'ngo', 'name' => 'Care NGO']);

        // 1. Provider creates, updates, and deletes a food listing
        $this->actingAs($provider)->post(route('provider.listings.store'), [
            'food_name' => 'Surplus Bread Box',
            'description' => 'Fresh baked loaves',
            'category' => 'Desserts & Bakery',
            'quantity' => 10,
            'approximate_weight' => 0.5,
            'price' => 120,
            'expiration_time' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '16:00',
            'donation_status' => '0',
        ])->assertRedirect(route('provider.dashboard'));

        $paidFood = Food::where('food_name', 'Surplus Bread Box')->firstOrFail();

        $this->actingAs($provider)->put(route('provider.listings.update', $paidFood->id), [
            'food_name' => 'Surplus Bread Box XL',
            'description' => 'Updated description',
            'category' => 'Desserts & Bakery',
            'quantity' => 12,
            'approximate_weight' => 0.75,
            'price' => 140,
            'expiration_time' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '16:00',
            'donation_status' => '0',
        ])->assertRedirect(route('provider.dashboard'));

        $this->assertDatabaseHas('activity_log', ['event' => 'food.created', 'causer_id' => $provider->id]);
        $updateLog = Activity::where('event', 'food.updated')->where('subject_id', $paidFood->id)->firstOrFail();
        $this->assertSame('food_provider', $updateLog->properties['causer_role']);
        $this->assertSame('Surplus Bread Box', $updateLog->properties['old']['food_name']);
        $this->assertSame('Surplus Bread Box XL', $updateLog->properties['attributes']['food_name']);

        // Temporary listing deleted -> historical deletion activity stays intact
        $tempFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Temporary Donut Tray',
            'category' => 'Desserts & Bakery',
            'quantity' => 3,
            'approximate_weight' => 0.3,
            'price' => 50,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM - 4:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '16:00',
            'donation_status' => false,
        ]);
        $this->actingAs($provider)->delete(route('provider.listings.destroy', $tempFood->id))->assertRedirect(route('provider.dashboard'));
        $deleteLog = Activity::where('event', 'food.deleted')->where('subject_id', $tempFood->id)->firstOrFail();
        $this->assertSame('Temporary Donut Tray', $deleteLog->properties['subject_title']);

        // 2. Consumer favorites & reserves food, provider approves/ready/completes, and cancellation
        $this->actingAs($consumer)->post(route('favorites.toggle', $paidFood->id))->assertRedirect();
        $this->actingAs($consumer)->post(route('favorites.toggle', $paidFood->id))->assertRedirect();
        $this->assertSame(1, Activity::where('event', 'favorite.added')->where('causer_id', $consumer->id)->count());
        $this->assertSame(1, Activity::where('event', 'favorite.removed')->where('causer_id', $consumer->id)->count());

        $this->actingAs($consumer)->post(route('reservations.store', $paidFood->id), [
            'quantity' => 2,
            'preferred_pickup_date' => now()->addDay()->format('Y-m-d'),
            'preferred_pickup_time' => '11:00',
        ])->assertRedirect(route('reservations.history_dashboard'));
        $reservation = Reservation::firstOrFail();

        $this->actingAs($provider)->post(route('reservations.approve', $reservation->id));
        $this->actingAs($provider)->post(route('reservations.ready', $reservation->id));
        $reservation->update(['payment_method' => Reservation::PAYMENT_METHOD_COD]);
        $this->actingAs($provider)->post(route('reservations.complete', $reservation->id));

        foreach (['reservation.created', 'reservation.approved', 'reservation.ready_for_pickup', 'reservation.completed'] as $event) {
            $this->assertSame(1, Activity::where('event', $event)->where('subject_id', $reservation->id)->count(), "Expected exactly 1 log for {$event}");
        }

        // 3. NGO submits request, provider adjusts schedule, NGO accepts
        $donatedFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Donated Meal Packs',
            'category' => 'Main Courses',
            'quantity' => 10,
            'approximate_weight' => 0.5,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 6:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '18:00',
            'donation_status' => true,
        ]);

        $this->actingAs($ngo)->post(route('food-requests.store', $donatedFood->id), [
            'quantity' => 4,
            'preferred_pickup_date' => now()->addDay()->format('Y-m-d'),
            'preferred_pickup_time' => '12:00',
        ]);
        $ngoReq = FoodRequest::firstOrFail();

        $this->actingAs($provider)->post(route('food-requests.adjust-schedule', $ngoReq->id), [
            'adjusted_pickup_date' => now()->addDay()->format('Y-m-d'),
            'adjusted_pickup_time' => '14:00',
        ]);
        $this->actingAs($ngo)->post(route('food-requests.accept-schedule', $ngoReq->id));

        $this->assertDatabaseHas('activity_log', ['event' => 'food_request.created', 'causer_id' => $ngo->id]);
        $this->assertDatabaseHas('activity_log', ['event' => 'food_request.schedule_adjusted', 'causer_id' => $provider->id]);
        $this->assertDatabaseHas('activity_log', ['event' => 'food_request.schedule_accepted', 'causer_id' => $ngo->id]);

        // Sensitive data never stored in properties
        foreach (Activity::all() as $entry) {
            $json = json_encode($entry->properties);
            $this->assertStringNotContainsString($consumer->email, $json);
            $this->assertStringNotContainsString('password', $json);
        }

        // 4. Access control & Admin filtering UI
        auth()->logout();
        $this->get(route('admin.activity-logs.index'))->assertRedirect(route('login'));
        $this->actingAs($consumer)->get(route('admin.activity-logs.index'))->assertStatus(403);
        $this->actingAs($provider)->get(route('admin.activity-logs.index'))->assertStatus(403);
        $this->actingAs($ngo)->get(route('admin.activity-logs.index'))->assertStatus(403);

        $adminPage = $this->actingAs($admin)->get(route('admin.activity-logs.index', ['role' => 'ngo']));
        $adminPage->assertStatus(200)
            ->assertSee('Platform Activity Logs')
            ->assertSee('Donated Meal Packs')
            ->assertDontSee('Temporary Donut Tray');
    }

    public function test_in_app_notifications_bell_workflow_ownership_and_events(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $otherConsumer = User::factory()->create(['role' => 'consumer']);
        $ngo = User::factory()->create(['role' => 'ngo']);

        $food = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Warm Focaccia',
            'category' => 'Desserts & Bakery',
            'quantity' => 10,
            'approximate_weight' => 0.4,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '9:00 AM - 6:00 PM',
            'pickup_start_time' => '09:00',
            'pickup_end_time' => '18:00',
            'donation_status' => true,
        ]);

        // Consumer reserves -> provider notified
        $this->actingAs($consumer)->post(route('reservations.store', $food->id), [
            'quantity' => 2,
            'preferred_pickup_date' => now()->addDay()->format('Y-m-d'),
            'preferred_pickup_time' => '11:00',
        ]);
        $reservation = Reservation::firstOrFail();

        $this->assertSame(1, $provider->unreadNotifications()->count());
        $this->assertSame(0, $consumer->unreadNotifications()->count());

        // Provider approves, marks ready, completes -> consumer receives 3 DB notifications
        $this->actingAs($provider)->post(route('reservations.approve', $reservation->id));
        $this->travel(1)->seconds();
        $this->actingAs($provider)->post(route('reservations.ready', $reservation->id));
        $this->travel(1)->seconds();
        $this->actingAs($provider)->post(route('reservations.complete', $reservation->id));
        $this->travelBack();
        $this->assertSame(3, $consumer->fresh()->unreadNotifications()->count());

        // Topbar renders existing bell icon cleanly with unread count badge
        $consumerMarketplace = $this->actingAs($consumer)->get(route('marketplace.index'));
        $consumerMarketplace->assertStatus(200)
            ->assertSee('aria-label="Notifications"', false)
            ->assertSee('unreadCount: 3', false)
            ->assertSee('Reservation Completed');

        // JSON notifications endpoint returns consumer's notifications newest first, never otherConsumer's
        $listRes = $this->actingAs($consumer)->getJson(route('notifications.index'));
        $listRes->assertStatus(200)
            ->assertJsonPath('unread_count', 3)
            ->assertJsonCount(3, 'notifications');
        $this->assertSame('Reservation Completed', $listRes->json('notifications.0.title'));

        $this->actingAs($otherConsumer)->getJson(route('notifications.index'))
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 0)
            ->assertJsonCount(0, 'notifications');

        // Ownership enforcement: otherConsumer cannot mark consumer's notification as read
        $targetNotificationId = $consumer->notifications()->first()->id;
        $this->actingAs($otherConsumer)->postJson(route('notifications.read', $targetNotificationId))
            ->assertStatus(404);
        $this->assertSame(3, $consumer->fresh()->unreadNotifications()->count());

        // Owner marks one notification as read and gets destination URL
        $this->actingAs($consumer)->postJson(route('notifications.read', $targetNotificationId))
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 2)
            ->assertJsonPath('action_url', route('reservations.history_dashboard'));

        // Mark all as read clears remaining unread count
        $this->actingAs($consumer)->postJson(route('notifications.read-all'))
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 0);
        $this->assertSame(0, $consumer->fresh()->unreadNotifications()->count());

        // NGO workflow triggers provider & NGO notifications cleanly
        $this->actingAs($ngo)->post(route('food-requests.store', $food->id), [
            'quantity' => 2,
            'preferred_pickup_date' => now()->addDay()->format('Y-m-d'),
            'preferred_pickup_time' => '12:00',
        ]);
        $ngoReq = FoodRequest::firstOrFail();
        $this->actingAs($provider)->post(route('food-requests.approve', $ngoReq->id));
        $this->assertSame(1, $ngo->fresh()->unreadNotifications()->count());

        // Pickup reminder command dispatches in-app notification cleanly without Twilio/SMS
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_APPROVED,
            'approved_pickup_date' => now()->addDay()->toDateString(),
            'reserved_at' => now()->subHour(),
            'approved_at' => now(),
        ]);
        $exit = Artisan::call('app:send-pickup-reminders');
        $this->assertSame(0, $exit);
        $this->assertSame(1, $consumer->fresh()->unreadNotifications()->count());
    }

    public function test_fcm_token_management_security_delivery_and_non_blocking_failure_handling(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $otherUser = User::factory()->create(['role' => 'consumer']);

        // 1. Multiple devices & duplicate protection
        $this->actingAs($consumer)->postJson(route('fcm.tokens.store'), ['token' => 'device-token-1', 'device_label' => 'Chrome Desktop'])
            ->assertStatus(200)
            ->assertJsonPath('active_devices_count', 1)
            ->assertJsonPath('registered_token_hash', hash('sha256', 'device-token-1'));

        $this->actingAs($consumer)->postJson(route('fcm.tokens.store'), ['token' => 'device-token-1', 'device_label' => 'Chrome Desktop'])
            ->assertStatus(200)
            ->assertJsonPath('active_devices_count', 1);

        $this->actingAs($consumer)->postJson(route('fcm.tokens.store'), ['token' => 'device-token-2', 'device_label' => 'Mobile Browser'])
            ->assertStatus(200)
            ->assertJsonPath('active_devices_count', 2);

        // Other user cannot delete consumer's token and sees zero registered hashes for their own account
        $this->actingAs($otherUser)->deleteJson(route('fcm.tokens.destroy'), ['token' => 'device-token-1'])
            ->assertStatus(200)
            ->assertJsonPath('removed', false);
        $this->assertDatabaseHas('fcm_tokens', ['token' => 'device-token-1', 'user_id' => $consumer->id]);

        $this->actingAs($otherUser)->getJson(route('fcm.public-config'))
            ->assertStatus(200)
            ->assertJsonPath('active_devices_count', 0)
            ->assertJsonCount(0, 'registered_token_hashes');

        // Logging out MUST preserve the user's registered browser/device tokens in DB (Problem B fix)
        $this->actingAs($consumer)->post('/logout', ['fcm_token' => 'device-token-2'])
            ->assertRedirect(route('marketplace.index'));
        $this->assertDatabaseHas('fcm_tokens', ['token' => 'device-token-1', 'user_id' => $consumer->id]);
        $this->assertDatabaseHas('fcm_tokens', ['token' => 'device-token-2', 'user_id' => $consumer->id]);

        // Account switch while logged out: another user logging in sees disabled state and cannot claim consumer's tokens
        $this->actingAs($otherUser)->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertSee('Registered devices:', false)
            ->assertDontSee(hash('sha256', 'device-token-1'), false);
        $this->assertDatabaseHas('fcm_tokens', ['token' => 'device-token-1', 'user_id' => $consumer->id]);

        // Re-logging in as original consumer restores token hashes and user-scoped storage key
        $this->actingAs($consumer)->post('/logout');
        $this->actingAs($consumer)->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertSee('const AUTH_USER_ID = ' . $consumer->id . ';', false)
            ->assertSee('leftoverlink_fcm_token_user_${AUTH_USER_ID}', false)
            ->assertSee(hash('sha256', 'device-token-1'), false)
            ->assertSee('syncExistingRegistration', false);

        // Explicit "Disable on This Browser" unregisters ONLY that browser token, keeping user's other device
        $this->actingAs($consumer)->deleteJson(route('fcm.tokens.destroy'), ['token' => 'device-token-2'])
            ->assertStatus(200)
            ->assertJsonPath('removed', true)
            ->assertJsonPath('active_devices_count', 1);
        $this->assertDatabaseMissing('fcm_tokens', ['token' => 'device-token-2']);
        $this->assertDatabaseHas('fcm_tokens', ['token' => 'device-token-1', 'user_id' => $consumer->id]);

        // Token rotation via previous_token replaces old token for same user without creating duplicates
        FcmToken::create(['user_id' => $otherUser->id, 'token' => 'other-user-token']);
        $this->actingAs($consumer)->postJson(route('fcm.tokens.store'), [
            'token' => 'device-token-1-rotated',
            'previous_token' => 'device-token-1',
        ])
            ->assertStatus(200)
            ->assertJsonPath('active_devices_count', 1)
            ->assertJsonPath('registered_token_hash', hash('sha256', 'device-token-1-rotated'));
        $this->assertDatabaseMissing('fcm_tokens', ['token' => 'device-token-1']);
        $this->assertDatabaseHas('fcm_tokens', ['token' => 'device-token-1-rotated', 'user_id' => $consumer->id]);

        // Cross-user protection: previous_token cannot delete another user's token
        $this->actingAs($consumer)->postJson(route('fcm.tokens.store'), [
            'token' => 'device-token-1-rotated',
            'previous_token' => 'other-user-token',
        ])->assertStatus(200);
        $this->assertDatabaseHas('fcm_tokens', ['token' => 'other-user-token', 'user_id' => $otherUser->id]);

        // Restore expected token name for downstream assertions in this test
        $this->actingAs($consumer)->postJson(route('fcm.tokens.store'), [
            'token' => 'device-token-1',
            'previous_token' => 'device-token-1-rotated',
        ])->assertStatus(200)->assertJsonPath('active_devices_count', 1);

        // 2. Public config endpoint never exposes private server credentials
        config([
            'firebase.projects.app.credentials' => 'C:\\secret\\firebase-private-adminsdk.json',
            'firebase.web' => [
                'api_key' => 'AIzaPublicKeyExample',
                'auth_domain' => 'leftoverlink.firebaseapp.com',
                'project_id' => 'leftoverlink-demo',
                'storage_bucket' => 'leftoverlink-demo.appspot.com',
                'messaging_sender_id' => '1234567890',
                'app_id' => '1:1234567890:web:abc',
                'vapid_key' => 'BPuBLicVapidKey',
            ],
        ]);
        $cfgRes = $this->actingAs($consumer)->getJson(route('fcm.public-config'));
        $cfgRes->assertStatus(200)
            ->assertJsonPath('configured', true)
            ->assertJsonPath('config.projectId', 'leftoverlink-demo')
            ->assertJsonPath('active_devices_count', 1)
            ->assertJsonPath('registered_token_hashes.0', hash('sha256', 'device-token-1'));
        $this->assertStringNotContainsString('firebase-private-adminsdk.json', $cfgRes->getContent());

        // Profile page displays Browser Push Notifications settings card safely without auto-prompting
        $this->actingAs($consumer)->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertSee('Browser Push Notifications')
            ->assertSee('Enable Browser Notifications')
            ->assertSee('isWebConfigured: true,', false)
            ->assertSee('firebase-app-compat.js', false)
            ->assertSee('firebase-messaging-compat.js', false)
            ->assertSee('AIzaPublicKeyExample', false)
            ->assertSee('BPuBLicVapidKey', false);

        // Missing VAPID key disables web push configuration cleanly rather than failing later on enable
        config(['firebase.web.vapid_key' => '']);
        $this->actingAs($consumer)->getJson(route('fcm.public-config'))
            ->assertStatus(200)
            ->assertJsonPath('configured', false);

        // When web config is empty, profile page disables Firebase web config cleanly without crashing
        config(['firebase.web' => []]);
        $this->actingAs($consumer)->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertSee('isWebConfigured: false,', false)
            ->assertDontSee('firebase-app-compat.js', false);

        // Service worker file exists cleanly
        $this->assertFileExists(public_path('firebase-messaging-sw.js'));

        // 3. Mocked FCM multicast cleans up invalid tokens cleanly
        FcmToken::create(['user_id' => $consumer->id, 'token' => 'stale-token-xyz']);
        FcmToken::create(['user_id' => $provider->id, 'token' => 'provider-only-token']);
        $mockMessaging = Mockery::mock(Messaging::class);
        $report = MulticastSendReport::withItems([
            \Kreait\Firebase\Messaging\SendReport::success(
                \Kreait\Firebase\Messaging\MessageTarget::with('token', 'device-token-1'),
                ['name' => 'projects/demo/messages/1']
            ),
            \Kreait\Firebase\Messaging\SendReport::failure(
                \Kreait\Firebase\Messaging\MessageTarget::with('token', 'stale-token-xyz'),
                new \Kreait\Firebase\Exception\Messaging\NotFound('Requested entity was not found.')
            ),
        ]);
        $mockMessaging->shouldReceive('sendMulticast')->once()->andReturn($report);
        $this->app->instance(Messaging::class, $mockMessaging);

        $sent = app(FcmPushService::class)->sendToUser(
            $consumer,
            'Reservation Approved',
            'Your food pickup was approved.',
            'reservation.approved',
            'Reservation',
            1,
            route('reservations.history_dashboard')
        );
        $this->assertTrue($sent);
        $this->assertDatabaseMissing('fcm_tokens', ['token' => 'stale-token-xyz']);
        $this->assertDatabaseHas('fcm_tokens', ['token' => 'device-token-1']);

        // 4. Real reservation approval executes FCM push synchronously even when QUEUE_CONNECTION=database (Problem A fix)
        config(['queue.default' => 'database']);
        $food = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Resilient Bread',
            'category' => 'Desserts & Bakery',
            'quantity' => 5,
            'approximate_weight' => 0.5,
            'price' => 0,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM - 6:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '18:00',
            'donation_status' => true,
        ]);
        $approvedRes = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_PENDING_APPROVAL,
            'reserved_at' => now(),
        ]);

        $syncMessaging = Mockery::mock(Messaging::class);
        $syncReport = MulticastSendReport::withItems([
            \Kreait\Firebase\Messaging\SendReport::success(
                \Kreait\Firebase\Messaging\MessageTarget::with('token', 'device-token-1'),
                ['name' => 'projects/demo/messages/2']
            ),
        ]);
        $syncMessaging->shouldReceive('sendMulticast')
            ->once()
            ->withArgs(function ($message, $tokens) {
                return $tokens === ['device-token-1'];
            })
            ->andReturn($syncReport);
        $this->app->instance(Messaging::class, $syncMessaging);

        $this->actingAs($provider)->post(route('reservations.approve', $approvedRes->id))
            ->assertSessionHas('success');
        $this->assertSame(Reservation::STATUS_APPROVED, $approvedRes->fresh()->status);
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('jobs')->count());
        $this->assertGreaterThanOrEqual(1, $consumer->fresh()->unreadNotifications()->count());

        // 5. FCM exception NEVER blocks reservation approval or database notification!
        $failingMessaging = Mockery::mock(Messaging::class);
        $failingMessaging->shouldReceive('sendMulticast')->andThrow(new \RuntimeException('Simulated FCM outage'));
        $this->app->instance(Messaging::class, $failingMessaging);

        $res = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_PENDING_APPROVAL,
            'reserved_at' => now(),
        ]);

        $this->actingAs($provider)->post(route('reservations.approve', $res->id))
            ->assertSessionHas('success');
        $this->assertSame(Reservation::STATUS_APPROVED, $res->fresh()->status);
        $this->assertGreaterThanOrEqual(2, $consumer->fresh()->unreadNotifications()->count());
    }

    public function test_provider_profile_omits_reviews_card_while_dedicated_provider_reviews_page_remains_intact(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider', 'name' => 'Sunny Kitchen']);
        $consumer = User::factory()->create(['role' => 'consumer', 'name' => 'Nadia Reviewer']);

        $food = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Garlic Naan Box',
            'category' => 'Main Courses',
            'quantity' => 5,
            'approximate_weight' => 0.6,
            'price' => 90,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 6:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '18:00',
            'donation_status' => false,
        ]);

        $reservation = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subHour(),
            'completed_at' => now(),
        ]);

        $this->actingAs($consumer)->post(route('reviews.store', $food->id), [
            'reservation_id' => $reservation->id,
            'rating' => 5,
            'comment' => 'Warm and delicious packaging!',
        ])->assertRedirect();

        // Provider Profile page omits the redundant reviews display card while keeping profile settings & notifications card
        $this->actingAs($provider)->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertSee('Profile Settings')
            ->assertSee('Browser Push Notifications')
            ->assertDontSee('Provider Rating & Customer Reviews')
            ->assertDontSee('Warm and delicious packaging!');

        // Dedicated Provider Reviews page and rating stats remain completely intact
        $this->actingAs($provider)->get(route('provider.reviews'))
            ->assertStatus(200)
            ->assertSee('Customer Reviews &amp; Feedback', false)
            ->assertSee('Garlic Naan Box')
            ->assertSee('Warm and delicious packaging!')
            ->assertSee('5.0 / 5.0');
    }

    public function test_topbar_polling_profile_status_message_removals_and_https_webpush_link(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);
        FcmToken::create(['user_id' => $consumer->id, 'token' => 'poll-test-token']);

        // 1. Authenticated pages include periodic in-app notification polling and visibility refresh
        $this->actingAs($consumer)->get(route('marketplace.index'))
            ->assertStatus(200)
            ->assertSee('initNotifications()', false)
            ->assertSee('visibilitychange', false)
            ->assertSee(route('notifications.index'), false);

        // 2. Profile page omits the two removed status messages while retaining push controls
        $this->actingAs($consumer)->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertSee('Browser Push Notifications')
            ->assertSee('Enable Browser Notifications')
            ->assertSee('Disable on This Browser')
            ->assertSee('Registered devices:')
            ->assertDontSee('Active on this browser. Your preference persists across logins.')
            ->assertDontSee('Browser push notifications enabled for this device.');

        // 3. FcmPushService attaches webpush.fcm_options.link only for HTTPS URLs and omits non-HTTPS links
        $capturedPayloads = [];
        $mockMessaging = Mockery::mock(Messaging::class);
        $mockMessaging->shouldReceive('sendMulticast')
            ->twice()
            ->withArgs(function ($message) use (&$capturedPayloads) {
                $capturedPayloads[] = json_decode(json_encode($message), true);
                return true;
            })
            ->andReturn(MulticastSendReport::withItems([
                \Kreait\Firebase\Messaging\SendReport::success(
                    \Kreait\Firebase\Messaging\MessageTarget::with('token', 'poll-test-token'),
                    ['name' => 'projects/demo/messages/3']
                ),
            ]));
        $this->app->instance(Messaging::class, $mockMessaging);

        $service = app(FcmPushService::class);
        $service->sendToUser(
            $consumer,
            'Relative Link Test',
            'Should omit non-HTTPS fcm_options.link.',
            'test.relative',
            null,
            null,
            '/reservations'
        );
        $service->sendToUser(
            $consumer,
            'HTTPS Link Test',
            'Should include HTTPS fcm_options.link.',
            'test.https',
            null,
            null,
            'https://leftoverlink-4ckg.onrender.com/reservations'
        );

        $this->assertArrayNotHasKey('webpush', $capturedPayloads[0]);
        $this->assertSame('/reservations', $capturedPayloads[0]['data']['action_url']);
        $this->assertSame(
            'https://leftoverlink-4ckg.onrender.com/reservations',
            $capturedPayloads[1]['webpush']['fcm_options']['link'] ?? null
        );
    }

    public function test_unauthenticated_401_guard_diagnostics_panel_and_sw_duplicate_guard(): void
    {
        // 1. Unauthenticated requests to notifications & FCM endpoints fail cleanly with 401 JSON
        $this->getJson(route('notifications.index', ['page' => 1]))->assertStatus(401);
        $this->postJson(route('fcm.tokens.store'), ['token' => 'unauth-token'])->assertStatus(401);

        // Guest pages disable polling cleanly while authenticated pages stop polling on 401/419
        $this->get(route('marketplace.index'))
            ->assertStatus(200)
            ->assertSee('isAuthenticated: false', false)
            ->assertSee('stopPolling()', false);

        $user = User::factory()->create(['role' => 'consumer']);
        $this->actingAs($user)->get(route('marketplace.index'))
            ->assertStatus(200)
            ->assertSee('isAuthenticated: true', false)
            ->assertSee("credentials: 'same-origin'", false)
            ->assertSee('res.status === 401 || res.status === 419', false);

        // 2. Profile page renders the 5 compact diagnostic statuses without leaking secrets/tokens
        $this->actingAs($user)->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertSee('Notification Diagnostics')
            ->assertSee('Browser notification permission')
            ->assertSee('Firebase configuration')
            ->assertSee('Service worker')
            ->assertSee('FCM token')
            ->assertSee('Backend registration')
            ->assertSee('getDiagnostics', false)
            ->assertDontSee('Active on this browser. Your preference persists across logins.')
            ->assertDontSee('Browser push notifications enabled for this device.');

        // 3. Server credential diagnostics detects missing vs valid service-account credentials safely
        config(['firebase.projects.app.credentials' => '/nonexistent/path/missing.json']);
        $missingDiag = FcmPushService::serverCredentialDiagnostics();
        $this->assertFalse($missingDiag['valid']);
        $this->assertSame('file_not_found', $missingDiag['reason']);

        config([
            'firebase.web.project_id' => 'leftoverlink-f77e7',
            'firebase.projects.app.credentials' => json_encode([
                'type' => 'service_account',
                'project_id' => 'leftoverlink-f77e7',
                'private_key' => "-----BEGIN PRIVATE KEY-----\nTEST\n-----END PRIVATE KEY-----\n",
                'client_email' => 'firebase-adminsdk@leftoverlink-f77e7.iam.gserviceaccount.com',
            ]),
        ]);
        $okDiag = FcmPushService::serverCredentialDiagnostics();
        $this->assertTrue($okDiag['valid']);
        $this->assertTrue($okDiag['project_id_matches_web']);
        $this->assertArrayNotHasKey('private_key', $okDiag);

        // 4. Service worker skips manual showNotification when payload.notification is already present
        $swSource = file_get_contents(public_path('firebase-messaging-sw.js'));
        $this->assertIsString($swSource);
        $this->assertStringContainsString('if (payload && payload.notification)', $swSource);
        $this->assertStringContainsString('self.registration.showNotification', $swSource);
    }

    public function test_public_config_server_readiness_and_cross_browser_live_sync_hooks(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);
        $provider = User::factory()->create(['role' => 'food_provider']);

        // 1. Public config endpoint surfaces safe server_configured / server_status_reason without secrets
        config([
            'firebase.web.project_id' => 'leftoverlink-f77e7',
            'firebase.projects.app.credentials' => json_encode([
                'type' => 'service_account',
                'project_id' => 'different-firebase-project',
                'private_key' => "-----BEGIN PRIVATE KEY-----\nTEST\n-----END PRIVATE KEY-----\n",
                'client_email' => 'firebase-adminsdk@different-firebase-project.iam.gserviceaccount.com',
            ]),
        ]);
        $this->actingAs($consumer)->getJson(route('fcm.public-config'))
            ->assertStatus(200)
            ->assertJsonPath('server_configured', false)
            ->assertJsonPath('server_status_reason', 'project_mismatch');

        config([
            'firebase.projects.app.credentials' => json_encode([
                'type' => 'service_account',
                'project_id' => 'leftoverlink-f77e7',
                'private_key' => "-----BEGIN PRIVATE KEY-----\nTEST\n-----END PRIVATE KEY-----\n",
                'client_email' => 'firebase-adminsdk@leftoverlink-f77e7.iam.gserviceaccount.com',
            ]),
        ]);
        $this->actingAs($consumer)->getJson(route('fcm.public-config'))
            ->assertStatus(200)
            ->assertJsonPath('server_configured', true)
            ->assertJsonPath('server_status_reason', 'ok');

        // 2. Profile displays Server Firebase Admin diagnostic status
        $this->actingAs($consumer)->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertSee('Server Firebase Admin')
            ->assertSee('leftoverlink-main-content', false);

        // 3. Authenticated marketplace & provider dashboards include automatic cross-browser sync hooks
        $this->actingAs($consumer)->get(route('marketplace.index'))
            ->assertStatus(200)
            ->assertSee('silentRefreshFoods()', false)
            ->assertSee('leftoverlink-notifications-changed', false)
            ->assertSee('syncLivePageData()', false);

        $this->actingAs($provider)->get(route('provider.reservations'))
            ->assertStatus(200)
            ->assertSee('id="leftoverlink-main-content"', false)
            ->assertSee('isLiveDashboardPath', false)
            ->assertSee('syncLivePageData()', false);

        // 4. Runtime private storage fallback resolves Render Secret File copy safely and start.sh prepares 0400 www-data copy
        $runtimeCopyPath = storage_path('app/private/test-runtime-firebase-creds.json');
        @mkdir(dirname($runtimeCopyPath), 0775, true);
        file_put_contents($runtimeCopyPath, json_encode([
            'type' => 'service_account',
            'project_id' => 'leftoverlink-f77e7',
            'private_key' => "-----BEGIN PRIVATE KEY-----\nTEST\n-----END PRIVATE KEY-----\n",
            'client_email' => 'firebase-adminsdk@leftoverlink-f77e7.iam.gserviceaccount.com',
        ]));

        try {
            config([
                'firebase.web.project_id' => 'leftoverlink-f77e7',
                'firebase.projects.app.credentials' => '/etc/secrets/test-runtime-firebase-creds.json',
            ]);
            $fallbackDiag = FcmPushService::serverCredentialDiagnostics();
            $this->assertTrue($fallbackDiag['valid']);
            $this->assertTrue($fallbackDiag['project_id_matches_web']);
            $this->assertSame('ok', $fallbackDiag['reason']);
        } finally {
            @unlink($runtimeCopyPath);
        }

        $startSh = file_get_contents(base_path('docker/start.sh'));
        $this->assertIsString($startSh);
        $this->assertStringContainsString('/etc/secrets/*', $startSh);
        $this->assertStringContainsString('chown www-data:www-data "$RUNTIME_FIREBASE_CREDENTIALS"', $startSh);
        $this->assertStringContainsString('chmod 400 "$RUNTIME_FIREBASE_CREDENTIALS"', $startSh);
    }
}
