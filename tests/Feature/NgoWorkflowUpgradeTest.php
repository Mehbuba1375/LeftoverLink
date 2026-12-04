<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\FoodRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NgoWorkflowUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_ngo_sees_only_request_collection_on_donations_while_other_roles_and_non_donations_keep_reserve(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $ngo = User::factory()->create(['role' => 'ngo']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        $donatedFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Free Community Soup Pot',
            'category' => 'Prepared Meals',
            'quantity' => 12,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 2:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '14:00',
            'donation_status' => true,
        ]);

        $paidFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Discounted Pasta Tray',
            'category' => 'Prepared Meals',
            'quantity' => 8,
            'price' => 95,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 2:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '14:00',
            'donation_status' => false,
        ]);

        // NGO on donations page (only donated listings) renders SSR cards with Request Collection and gates Alpine Reserve Food strictly to !item.donation_status
        $ngoDonations = $this->actingAs($ngo)->get(route('donations.index'));
        $ngoDonations->assertStatus(200)
            ->assertSee('Request Collection')
            ->assertSee('<template x-if="item.donation_status">', false)
            ->assertSee('<template x-if="!item.donation_status">', false);

        // Extract Server-Side Fallback Render block for /donations and confirm Reserve Food never appears there for NGOs
        $content = $ngoDonations->getContent();
        $ssrBlock = substr($content, strpos($content, '<!-- Server-Side Fallback Render'));
        $this->assertStringContainsString('Request Collection', $ssrBlock);
        $this->assertStringNotContainsString('Reserve Food', $ssrBlock);

        // NGO viewing single donated SSR card component sees Request Collection only
        $donatedCardHtml = $this->actingAs($ngo)->blade(
            '<x-food-card :item="$item" />',
            ['item' => [
                'id' => $donatedFood->id,
                'user_id' => $donatedFood->user_id,
                'food_name' => $donatedFood->food_name,
                'category' => $donatedFood->category,
                'quantity' => $donatedFood->quantity,
                'price' => $donatedFood->price,
                'expiration_time' => 'Tomorrow',
                'expiration_time_raw' => $donatedFood->expiration_time,
                'pickup_window' => $donatedFood->pickup_window,
                'pickup_start_time' => '10:00',
                'pickup_end_time' => '14:00',
                'donation_status' => true,
                'image_url' => $donatedFood->image_url,
                'provider_name' => $provider->name,
            ]]
        );
        $donatedCardHtml->assertSee('Request Collection')->assertDontSee('Reserve Food');

        // NGO viewing paid/discounted SSR card keeps Reserve Food and does NOT show Request Collection
        $paidCardHtml = $this->actingAs($ngo)->blade(
            '<x-food-card :item="$item" />',
            ['item' => [
                'id' => $paidFood->id,
                'user_id' => $paidFood->user_id,
                'food_name' => $paidFood->food_name,
                'category' => $paidFood->category,
                'quantity' => $paidFood->quantity,
                'price' => $paidFood->price,
                'expiration_time' => 'Tomorrow',
                'expiration_time_raw' => $paidFood->expiration_time,
                'pickup_window' => $paidFood->pickup_window,
                'pickup_start_time' => '10:00',
                'pickup_end_time' => '14:00',
                'donation_status' => false,
                'image_url' => $paidFood->image_url,
                'provider_name' => $provider->name,
            ]]
        );
        $paidCardHtml->assertSee('Reserve Food')->assertDontSee('Request Collection');

        // Regular Consumer viewing donated listing retains Reserve Food
        $consumerDonations = $this->actingAs($consumer)->get(route('donations.index'));
        $consumerDonations->assertStatus(200)
            ->assertSee('Reserve Food')
            ->assertDontSee('Request Collection');

        // NGO request modal includes Preferred Pickup Date & Time in exact order between Select Quantity and Organization Notes
        $ngoHome = $this->actingAs($ngo)->get(route('marketplace.index'));
        $ngoHome->assertStatus(200)
            ->assertSeeInOrder([
                'Select Quantity',
                'Preferred Pickup Date',
                'Preferred Pickup Time',
                'Organization Message / Notes (Optional)',
            ]);
    }

    public function test_ngo_direct_approval_and_two_party_changed_schedule_and_completion_lifecycle(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $otherProvider = User::factory()->create(['role' => 'food_provider']);
        $ngo = User::factory()->create(['role' => 'ngo', 'name' => 'Care Shelter NGO']);
        $otherNgo = User::factory()->create(['role' => 'ngo']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        $food1 = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Bakery Surplus Box',
            'category' => 'Bakery & Pastries',
            'quantity' => 15,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '9:00 AM - 5:00 PM',
            'pickup_start_time' => '09:00',
            'pickup_end_time' => '17:00',
            'donation_status' => true,
        ]);

        $food2 = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Vegetable Crate',
            'category' => 'Fresh Produce',
            'quantity' => 12,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '9:00 AM - 5:00 PM',
            'pickup_start_time' => '09:00',
            'pickup_end_time' => '17:00',
            'donation_status' => true,
        ]);

        $preferredDate = now()->addDay()->format('Y-m-d');

        // 1. Out-of-window pickup time is rejected
        $this->actingAs($ngo)->postJson(route('food-requests.store', $food1->id), [
            'quantity' => 5,
            'preferred_pickup_date' => $preferredDate,
            'preferred_pickup_time' => '21:00',
        ])->assertStatus(422);

        // 2. NGO submits valid collection request #1 with preferred date/time -> stored as pending without stock deduction
        $this->actingAs($ngo)->post(route('food-requests.store', $food1->id), [
            'quantity' => 5,
            'preferred_pickup_date' => $preferredDate,
            'preferred_pickup_time' => '11:30',
            'notes' => 'Shelter afternoon meal prep',
        ])->assertRedirect(route('food-requests.index'));

        $req1 = FoodRequest::where('food_id', $food1->id)->firstOrFail();
        $this->assertEquals(FoodRequest::STATUS_PENDING, $req1->status);
        $this->assertFalse($req1->stock_deducted);
        $this->assertEquals($preferredDate, $req1->preferred_pickup_date->format('Y-m-d'));
        $this->assertEquals('11:30', substr($req1->preferred_pickup_time, 0, 5));
        $this->assertEquals(15, $food1->fresh()->quantity);

        // Completion blocked while pending
        $this->actingAs($provider)->patchJson(route('food-requests.complete', $req1->id))->assertStatus(422);

        // 3. Provider proposes different pickup schedule on req1 -> awaiting_ngo_schedule_approval (NOT approved!)
        $proposedDate = now()->addDays(1)->format('Y-m-d');
        $this->actingAs($provider)->post(route('food-requests.adjust-schedule', $req1->id), [
            'adjusted_pickup_date' => $proposedDate,
            'adjusted_pickup_time' => '15:00',
        ])->assertSessionHas('success');

        $req1->refresh();
        $this->assertEquals(FoodRequest::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL, $req1->status);
        $this->assertEquals($preferredDate, $req1->preferred_pickup_date->format('Y-m-d'));
        $this->assertEquals('15:00', substr($req1->proposed_pickup_time, 0, 5));
        $this->assertNull($req1->approved_pickup_date);
        $this->assertFalse($req1->stock_deducted);

        // Provider cannot bypass NGO confirmation via approve or complete while awaiting NGO confirmation
        $this->actingAs($provider)->postJson(route('food-requests.approve', $req1->id))->assertStatus(422);
        $this->actingAs($provider)->patchJson(route('food-requests.complete', $req1->id))->assertStatus(422);

        // Other NGO and Consumer cannot confirm another NGO's schedule
        $this->actingAs($otherNgo)->postJson(route('food-requests.accept-schedule', $req1->id))->assertStatus(403);
        $this->actingAs($consumer)->postJson(route('food-requests.accept-schedule', $req1->id))->assertStatus(403);
        $this->actingAs($otherProvider)->postJson(route('food-requests.adjust-schedule', $req1->id), [
            'adjusted_pickup_date' => $proposedDate,
            'adjusted_pickup_time' => '16:00',
        ])->assertStatus(403);

        // NGO dashboard displays both original & proposed schedules + Approve Changed Pickup Time
        $this->actingAs($ngo)->get(route('food-requests.index'))
            ->assertStatus(200)
            ->assertSee('Approve Changed Pickup Time')
            ->assertSee('Provider Suggested a Different Pickup Schedule')
            ->assertDontSee('NGO Food Collection Requests')
            ->assertDontSee('Track all food donation requests submitted by your organization')
            ->assertDontSee('Browse Donated Food');

        // 4. Submitting NGO confirms changed pickup time -> approved, stock decremented once, confirmed schedule stored
        $this->actingAs($ngo)->post(route('food-requests.accept-schedule', $req1->id), [
            'schedule_proposed_at' => $req1->schedule_proposal_token,
        ])->assertSessionHas('success');

        $req1->refresh();
        $this->assertEquals(FoodRequest::STATUS_APPROVED, $req1->status);
        $this->assertTrue($req1->stock_deducted);
        $this->assertEquals(10, $food1->fresh()->quantity);
        $this->assertEquals('15:00', substr($req1->approved_pickup_time, 0, 5));

        // Duplicate confirmation prevented
        $this->actingAs($ngo)->postJson(route('food-requests.accept-schedule', $req1->id))->assertStatus(422);

        // 5. Provider marks req1 Ready for Pickup -> then Completed
        $this->actingAs($provider)->patch(route('food-requests.ready', $req1->id))->assertSessionHas('success');
        $this->assertEquals(FoodRequest::STATUS_READY_FOR_PICKUP, $req1->fresh()->status);

        $this->actingAs($provider)->patch(route('food-requests.complete', $req1->id))->assertSessionHas('success');
        $req1->refresh();
        $this->assertEquals(FoodRequest::STATUS_COMPLETED, $req1->status);
        $this->assertNotNull($req1->completed_at);
        // Stock remains 10 (completion does not re-deduct or alter stock)
        $this->assertEquals(10, $food1->fresh()->quantity);

        // 6. Direct approval path on req2 (provider accepts NGO preferred schedule directly without extra confirmation)
        $this->actingAs($ngo)->post(route('food-requests.store', $food2->id), [
            'quantity' => 3,
            'preferred_pickup_date' => $preferredDate,
            'preferred_pickup_time' => '13:00',
        ]);
        $req2 = FoodRequest::where('food_id', $food2->id)->firstOrFail();

        $this->actingAs($provider)->post(route('food-requests.approve', $req2->id))->assertSessionHas('success');
        $req2->refresh();
        $this->assertEquals(FoodRequest::STATUS_APPROVED, $req2->status);
        $this->assertEquals($preferredDate, $req2->approved_pickup_date->format('Y-m-d'));
        $this->assertEquals('13:00', substr($req2->approved_pickup_time, 0, 5));
        $this->assertEquals(9, $food2->fresh()->quantity);
    }

    public function test_ngo_requests_dashboard_calculates_items_rescued_from_completed_quantities_only_and_provider_ui_removes_intro(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $ngoA = User::factory()->create(['role' => 'ngo', 'name' => 'NGO Alpha']);
        $ngoB = User::factory()->create(['role' => 'ngo', 'name' => 'NGO Beta']);

        $food = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Community Rice Sacks',
            'category' => 'Groceries & Snacks',
            'quantity' => 30,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 4:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '16:00',
            'donation_status' => true,
        ]);

        // Completed collections for NGO A: 5 + 3 = 8 items rescued
        FoodRequest::create([
            'user_id' => $ngoA->id,
            'food_id' => $food->id,
            'quantity' => 5,
            'stock_deducted' => true,
            'status' => FoodRequest::STATUS_COMPLETED,
            'approved_at' => now()->subHours(5),
            'completed_at' => now()->subHours(2),
        ]);
        FoodRequest::create([
            'user_id' => $ngoA->id,
            'food_id' => $food->id,
            'quantity' => 3,
            'stock_deducted' => true,
            'status' => FoodRequest::STATUS_COMPLETED,
            'approved_at' => now()->subHours(4),
            'completed_at' => now()->subHour(),
        ]);

        // Uncollected / non-completed statuses for NGO A (must be EXCLUDED from Items Rescued!)
        FoodRequest::create([
            'user_id' => $ngoA->id,
            'food_id' => $food->id,
            'quantity' => 10,
            'status' => FoodRequest::STATUS_PENDING,
        ]);
        FoodRequest::create([
            'user_id' => $ngoA->id,
            'food_id' => $food->id,
            'quantity' => 7,
            'stock_deducted' => true,
            'status' => FoodRequest::STATUS_APPROVED,
            'approved_at' => now(),
        ]);
        FoodRequest::create([
            'user_id' => $ngoA->id,
            'food_id' => $food->id,
            'quantity' => 4,
            'status' => FoodRequest::STATUS_REJECTED,
            'rejected_at' => now(),
        ]);
        FoodRequest::create([
            'user_id' => $ngoA->id,
            'food_id' => $food->id,
            'quantity' => 6,
            'status' => FoodRequest::STATUS_CANCELLED,
            'cancelled_at' => now(),
        ]);

        // Completed collection belonging to NGO B (must NOT leak into NGO A's Items Rescued!)
        FoodRequest::create([
            'user_id' => $ngoB->id,
            'food_id' => $food->id,
            'quantity' => 9,
            'stock_deducted' => true,
            'status' => FoodRequest::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        $ngoRes = $this->actingAs($ngoA)->get(route('food-requests.index'));
        $ngoRes->assertStatus(200)
            ->assertViewHas('stats', fn(array $stats) => $stats['items_rescued'] === 8 && $stats['completed'] === 2 && $stats['total'] === 6)
            ->assertSee('Items Rescued')
            ->assertSeeInOrder(['Items Rescued', '8'])
            ->assertDontSee('NGO Food Collection Requests')
            ->assertDontSee('Track all food donation requests submitted by your organization')
            ->assertDontSee('Browse Donated Food');

        // Provider Reservations page removes NGO introductory box while showing NGO statistics & workflow controls
        $providerRes = $this->actingAs($provider)->get(route('provider.reservations'));
        $providerRes->assertStatus(200)
            ->assertViewHas('ngoStats', fn(array $ngoStats) => $ngoStats['total'] === 7 && $ngoStats['completed'] === 3 && $ngoStats['active'] === 2)
            ->assertDontSee('Review and approve food collection requests submitted by partner NGOs')
            ->assertSee('Total NGO Requests')
            ->assertSee('Awaiting NGO Time')
            ->assertSee('Change Pickup Time')
            ->assertSee('NGO Alpha');
    }

    public function test_ui_refinements_ngo_tab_persistence_table_columns_and_sustainability_ngo_donations(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $ngo = User::factory()->create(['role' => 'ngo', 'name' => 'Rescue Helpers NGO']);

        $food = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Surplus Lentil Packs',
            'category' => 'Snacks & Confectionery',
            'quantity' => 20,
            'approximate_weight' => 0.5,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '9:00 AM - 5:00 PM',
            'pickup_start_time' => '09:00',
            'pickup_end_time' => '17:00',
            'donation_status' => true,
        ]);

        // 1. Submit NGO request with long multi-line note -> propose changed time -> check rounded-lg button on NGO Requests page
        $longNote = 'We will distribute all portions across three neighborhood shelters before 8 PM tonight with insulated carriers.';
        $this->actingAs($ngo)->post(route('food-requests.store', $food->id), [
            'quantity' => 5,
            'preferred_pickup_date' => now()->addDay()->format('Y-m-d'),
            'preferred_pickup_time' => '10:00',
            'notes' => $longNote,
        ]);
        $req = FoodRequest::firstOrFail();

        // Validation error on adjust-schedule preserves NGO tab in session
        $this->actingAs($provider)->from('/provider/reservations?tab=ngo')
            ->post(route('food-requests.adjust-schedule', $req->id), [
                'redirect_tab' => 'ngo',
                'adjusted_pickup_date' => '2020-01-01',
                'adjusted_pickup_time' => '12:00',
            ])
            ->assertRedirect('/provider/reservations?tab=ngo')
            ->assertSessionHas('provider_reservations_tab', 'ngo')
            ->assertSessionHasErrors(['adjusted_pickup_date']);

        // Valid schedule proposal preserves NGO tab and displays rounded-lg Approve Changed Pickup Time button
        $this->actingAs($provider)->from('/provider/reservations?tab=ngo')
            ->post(route('food-requests.adjust-schedule', $req->id), [
                'redirect_tab' => 'ngo',
                'adjusted_pickup_date' => now()->addDay()->format('Y-m-d'),
                'adjusted_pickup_time' => '12:00',
            ])
            ->assertRedirect('/provider/reservations?tab=ngo')
            ->assertSessionHas('provider_reservations_tab', 'ngo');

        $ngoHtml = $this->actingAs($ngo)->get(route('food-requests.index'))->assertStatus(200)->getContent();
        $this->assertMatchesRegularExpression('/rounded-lg[^>]*>[^<]*<i[^>]*><\/i>\s*Approve Changed Pickup Time/s', $ngoHtml);

        // NGO accepts proposed schedule -> now Approved (still NOT counted in Sustainability NGO Charity Donations!)
        $this->actingAs($ngo)->post(route('food-requests.accept-schedule', $req->id))->assertSessionHas('success');
        $this->assertEquals(FoodRequest::STATUS_APPROVED, $req->fresh()->status);

        // Before completion: Sustainability NGO Charity Donations = 0 (approved != collected!)
        $beforeStats = $this->get(route('sustainability.index'))->assertStatus(200)->viewData('stats');
        $this->assertSame(0, $beforeStats['ngo_donations']);
        $this->assertSame(0, $beforeStats['total_meals_rescued']);

        // Inspect Provider Reservations page with ?tab=ngo:
        // - requestTab defaults to 'ngo'
        // - Incoming Food Reservations has NO Notes header
        // - Incoming NGO Collection Requests wraps full notes cleanly & has NO Ready for Pickup button
        $providerPage = $this->actingAs($provider)->get('/provider/reservations?tab=ngo');
        $providerPage->assertStatus(200)
            ->assertSee("requestTab: 'ngo'", false)
            ->assertSee('whitespace-normal break-words', false)
            ->assertSee($longNote)
            ->assertDontSee('food-requests/' . $req->id . '/ready');

        $html = $providerPage->getContent();
        $resSectionStart = strpos($html, '3A. Incoming Food Reservations Panel');
        $ngoSectionStart = strpos($html, '3B. Incoming NGO Collection Requests Panel');
        $resSectionHtml = substr($html, $resSectionStart, $ngoSectionStart - $resSectionStart);
        $this->assertStringNotContainsString('>Notes<', $resSectionHtml);

        // Provider completes approved NGO request directly (without requiring Ready for Pickup) and stays on NGO tab
        $this->actingAs($provider)->from('/provider/reservations?tab=ngo')
            ->patch(route('food-requests.complete', $req->id), ['redirect_tab' => 'ngo'])
            ->assertRedirect('/provider/reservations?tab=ngo')
            ->assertSessionHas('provider_reservations_tab', 'ngo');
        $this->assertEquals(FoodRequest::STATUS_COMPLETED, $req->fresh()->status);

        // After completion: Sustainability Dashboard renders Waste Reduced SVG image AND counts 1 NGO Charity Donation (5 meals rescued)!
        $afterRes = $this->get(route('sustainability.index'));
        $afterRes->assertStatus(200)
            ->assertSee('waste-reduced.svg')
            ->assertSee('NGO Charity Donations');
        $afterStats = $afterRes->viewData('stats');
        $this->assertSame(1, $afterStats['ngo_donations']);
        $this->assertSame(5, $afterStats['total_meals_rescued']);
        $this->assertSame(2.5, $afterStats['food_waste_reduced_kg']);
    }
}
