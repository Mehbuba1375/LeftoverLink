<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateUiAndDonationPopupUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_new_food_listing_page_removes_intro_sentence_and_topbar_controls_while_preserving_form_and_other_pages(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        $createPage = $this->actingAs($provider)->get(route('provider.listings.create'));

        $createPage->assertStatus(200)
            ->assertSee('Add New Food Listing')
            ->assertDontSee('Publish surplus food to reduce waste and help your local community')
            ->assertSee('flex-1 flex items-center gap-2 sm:gap-3 min-w-[280px] min-h-[42px]', false)
            ->assertSee('aria-hidden="true"', false)
            ->assertDontSee('Search food by name or provider...')
            ->assertDontSee('$store.marketplace.showFilterDrawer', false)
            ->assertDontSee('aria-label="Sort food listings"', false)
            ->assertSee('name="food_name"', false)
            ->assertSee('name="description"', false)
            ->assertSee('name="category"', false)
            ->assertSee('name="quantity"', false)
            ->assertSee('name="approximate_weight"', false)
            ->assertSee('name="expiration_time"', false);

        // Creating a food listing still succeeds and validation remains functional
        $this->actingAs($provider)->post(route('provider.listings.store'), [
            'food_name' => 'UI Verification Item',
            'description' => 'Fresh batch',
            'category' => 'Desserts & Bakery',
            'quantity' => 4,
            'approximate_weight' => 0.5,
            'price' => 80,
            'expiration_time' => now()->addDay()->format('Y-m-d\TH:i'),
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '14:00',
            'donation_status' => '0',
        ])->assertRedirect(route('provider.dashboard'));

        $this->assertDatabaseHas('foods', ['food_name' => 'UI Verification Item']);

        // Marketplace, Available Donations, and Favorites retain search, filter, and sort controls
        foreach ([route('home'), route('marketplace.index'), route('donations.index')] as $publicUrl) {
            $this->actingAs($consumer)->get($publicUrl)
                ->assertStatus(200)
                ->assertSee('Search food by name or provider...')
                ->assertSee('$store.marketplace.showFilterDrawer', false)
                ->assertSee('aria-label="Sort food listings"', false);
        }
    }

    public function test_reservation_modal_hides_provider_approval_box_only_for_donation_listings_and_preserves_workflow(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        $donatedFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Donated Community Meal',
            'category' => 'Main Courses',
            'quantity' => 5,
            'approximate_weight' => 0.5,
            'price' => 0,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM – 4:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '16:00',
            'donation_status' => true,
        ]);

        $discountedFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Discounted Pastry Box',
            'category' => 'Desserts & Bakery',
            'quantity' => 5,
            'approximate_weight' => 0.4,
            'price' => 120,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM – 4:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '16:00',
            'donation_status' => false,
        ]);

        $marketplace = $this->actingAs($consumer)->get(route('marketplace.index'));
        $html = $marketplace->assertStatus(200)->getContent();

        // Confirm the entire green informational container is strictly gated behind !donation_status
        $this->assertMatchesRegularExpression(
            '/<template\s+x-if="!\$store\.marketplace\.reserveItem\.donation_status">\s*<div\s+class="px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200[^"]*">.*?Provider Approval Required First.*?Payment method \(Pay Now or Cash on Delivery\) is selected after the provider approves\.<\/p>\s*<\/div>\s*<\/template>/s',
            $html
        );

        // Confirm reservations still submit cleanly for both donated and discounted listings
        $this->actingAs($consumer)->post(route('reservations.store', $donatedFood->id), [
            'quantity' => 1,
            'preferred_pickup_date' => now()->addDay()->format('Y-m-d'),
            'preferred_pickup_time' => '11:00',
        ])->assertSessionHas('success');

        $this->actingAs($consumer)->post(route('reservations.store', $discountedFood->id), [
            'quantity' => 1,
            'preferred_pickup_date' => now()->addDay()->format('Y-m-d'),
            'preferred_pickup_time' => '11:30',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('reservations', [
            'user_id' => $consumer->id,
            'food_id' => $donatedFood->id,
            'status' => Reservation::STATUS_PENDING_APPROVAL,
        ]);
        $this->assertDatabaseHas('reservations', [
            'user_id' => $consumer->id,
            'food_id' => $discountedFood->id,
            'status' => Reservation::STATUS_PENDING_APPROVAL,
        ]);
    }
}
