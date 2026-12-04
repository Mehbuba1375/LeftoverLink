<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UiLayoutChangesTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_layout_map_controls_and_radius_selector(): void
    {
        $provider = User::factory()->create([
            'role' => 'food_provider',
            'latitude' => 23.8103,
            'longitude' => 90.4125,
        ]);
        $consumer = User::factory()->create([
            'role' => 'consumer',
            'latitude' => 23.7900,
            'longitude' => 90.4000,
        ]);

        Food::create([
            'user_id' => $provider->id,
            'food_name' => 'UI Check Pasta',
            'category' => 'Prepared Meals',
            'quantity' => 5,
            'price' => 120,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 6:00 PM',
            'donation_status' => false,
        ]);

        $response = $this->actingAs($consumer)->get(route('home'));

        $response->assertStatus(200)
            ->assertDontSee('Available Surplus Donations &amp; Meals', false)
            ->assertDontSee('Browse surplus food from local restaurants and bakeries')
            ->assertDontSee('Interactive Food Provider Locations Map')
            ->assertDontSee('View Interactive Map')
            ->assertDontSee('Map of Food Provider Locations')
            ->assertDontSee('Food Provider Locations')
            ->assertDontSee('within 10')
            ->assertSee('w-full bg-white rounded-xl shadow-xs border border-gray-100 px-5 py-4', false)
            ->assertSee('-mt-3 sm:-mt-7', false)
            ->assertSee('Showing <strong', false)
            ->assertSee('items')
            ->assertSee('id="map-radius-select"', false)
            ->assertSee('setRadius($event.target.value)', false)
            ->assertSee('<option value="10" selected>10 km</option>', false)
            ->assertSee('<option value="20">20 km</option>', false)
            ->assertSee('<option value="30">30 km</option>', false)
            ->assertSee('Food Provider Map');
    }

    public function test_donations_page_layout_map_controls_and_donated_only_items(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Free Community Soup',
            'category' => 'Prepared Meals',
            'quantity' => 4,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '11:00 AM - 3:00 PM',
            'donation_status' => true,
        ]);

        Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Paid Commercial Combo',
            'category' => 'Prepared Meals',
            'quantity' => 4,
            'price' => 250,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '11:00 AM - 3:00 PM',
            'donation_status' => false,
        ]);

        $response = $this->actingAs($consumer)->get(route('donations.index'));

        $response->assertStatus(200)
            ->assertDontSee('Available Community Donations')
            ->assertDontSee('Browse free surplus food donations published by local restaurants')
            ->assertDontSee('Interactive Food Provider Locations Map')
            ->assertDontSee('Map of Food Provider Locations')
            ->assertDontSee('Food Provider Locations')
            ->assertDontSee('Paid Commercial Combo')
            ->assertSee('w-full bg-white rounded-xl shadow-xs border border-gray-100 px-5 py-4', false)
            ->assertSee('-mt-3 sm:-mt-7', false)
            ->assertSee('Free Community Soup')
            ->assertSee('id="map-radius-select"', false)
            ->assertSee('<option value="10" selected>10 km</option>', false)
            ->assertSee('<option value="20">20 km</option>', false)
            ->assertSee('<option value="30">30 km</option>', false)
            ->assertSee('Food Provider Map');
    }

    public function test_favorites_page_keeps_smaller_heading_and_removes_description(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        $food = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Saved Muffin Box',
            'category' => 'Bakery & Pastries',
            'quantity' => 3,
            'price' => 90,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '12:00 PM - 5:00 PM',
            'donation_status' => false,
        ]);
        $consumer->favoriteFoods()->attach($food->id);

        $response = $this->actingAs($consumer)->get(route('favorites.index'));

        $response->assertStatus(200)
            ->assertSee('Your Saved Favorite Listings')
            ->assertSee('<h1 class="text-2xl font-heading font-extrabold text-[#222222]">Your Saved Favorite Listings</h1>', false)
            ->assertDontSee('Quick access to surplus meals and donations you have favorited')
            ->assertSee('Saved Muffin Box');
    }

    public function test_customer_reservation_history_removes_green_intro_box_and_keeps_data(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $food = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'History Check Burger',
            'category' => 'Prepared Meals',
            'quantity' => 5,
            'price' => 140,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '1:00 PM - 6:00 PM',
            'donation_status' => false,
        ]);

        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_APPROVED,
            'payment_status' => 'unpaid',
            'reserved_at' => now(),
            'approved_at' => now(),
        ]);

        $response = $this->actingAs($consumer)->get(route('reservations.history_dashboard'));

        $response->assertStatus(200)
            ->assertDontSee('from-[#1B4D3E] via-[#2E7D32] to-[#4CAF50]', false)
            ->assertDontSee('View your complete reservation histories, completed pickups, cancelled orders, and verified payment records in one central interface.')
            ->assertSee('History Check Burger')
            ->assertSee('Approved — Payment Required')
            ->assertSee('Pay Now')
            ->assertSee('Cash on Delivery');
    }

    public function test_sustainability_dashboard_keeps_heading_and_removes_description(): void
    {
        $response = $this->get(route('sustainability.index'));

        $response->assertStatus(200)
            ->assertSee('Sustainability Dashboard')
            ->assertDontSee('Monitor our collective environmental impact and food rescue statistics')
            ->assertSee('Meals Rescued');
    }
}
