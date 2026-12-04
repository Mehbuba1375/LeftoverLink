<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DefaultLandingHistoryAndNearestListingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_based_login_redirection_sends_food_provider_to_reservations_and_preserves_intended_and_other_roles(): void
    {
        $password = 'secret123';

        $provider = User::factory()->create([
            'role' => 'food_provider',
            'password' => Hash::make($password),
        ]);
        $consumer = User::factory()->create([
            'role' => 'consumer',
            'password' => Hash::make($password),
        ]);
        $admin = User::factory()->create([
            'role' => 'admin',
            'password' => Hash::make($password),
        ]);

        // Food Provider default landing -> Reservations page
        $this->post('/login', [
            'email' => $provider->email,
            'password' => $password,
        ])->assertRedirect(route('provider.reservations'));

        // Reservations page defaults to Incoming Food Reservations and keeps Add Food sidebar link
        $this->actingAs($provider)->get(route('provider.reservations'))
            ->assertStatus(200)
            ->assertSee("requestTab: 'reservations'", false)
            ->assertSee(route('provider.dashboard'))
            ->assertSee('Add Food');

        $this->post('/logout');

        // Explicit intended protected URL is respected for Food Provider
        $this->get(route('provider.listings.create'))->assertRedirect(route('login'));
        $this->post('/login', [
            'email' => $provider->email,
            'password' => $password,
        ])->assertRedirect(route('provider.listings.create'));

        $this->post('/logout');

        // Consumer default landing unchanged
        $this->post('/login', [
            'email' => $consumer->email,
            'password' => $password,
        ])->assertRedirect(route('marketplace.index'));

        $this->post('/logout');

        // Admin default landing unchanged
        $this->post('/login', [
            'email' => $admin->email,
            'password' => $password,
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_reservation_history_removes_search_and_status_filter_while_preserving_data_and_balanced_tabs(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider', 'name' => 'Green Kitchen']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        $food = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Sourdough Surprise Bag',
            'category' => 'Bakery & Pastries',
            'quantity' => 5,
            'price' => 120.00,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '3:00 PM - 6:00 PM',
            'donation_status' => false,
        ]);

        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_APPROVED,
            'payment_method' => Reservation::PAYMENT_METHOD_COD,
            'payment_status' => 'unpaid',
            'reserved_at' => now(),
        ]);

        $response = $this->actingAs($consumer)->get(route('reservations.history_dashboard'));

        $response->assertStatus(200)
            ->assertDontSee('Search by food name or provider...')
            ->assertDontSee('Filter: All Statuses')
            ->assertDontSee('statusFilter')
            ->assertSee('grid grid-cols-2 lg:grid-cols-4', false)
            ->assertSee('Overview History')
            ->assertSee('Completed Pickups')
            ->assertSee('Cancelled Pickups')
            ->assertSee('Payment Records')
            ->assertSee('Sourdough Surprise Bag')
            ->assertSee('Green Kitchen');
    }

    public function test_nearest_listings_option_exists_and_sorts_by_haversine_distance_with_missing_coords_last(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        // User in Chittagong (~22.3569, 91.7832) - explicitly NOT Dhaka
        $consumer = User::factory()->create([
            'role' => 'consumer',
            'latitude' => 22.3569,
            'longitude' => 91.7832,
        ]);

        $farFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Far Listing Dhaka',
            'category' => 'Prepared Meals',
            'quantity' => 4,
            'price' => 100,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM - 2:00 PM',
            'donation_status' => false,
            'latitude' => 23.8103,
            'longitude' => 90.4125,
        ]);

        $noCoordsFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'No Coordinates Soup',
            'category' => 'Prepared Meals',
            'quantity' => 4,
            'price' => 90,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM - 2:00 PM',
            'donation_status' => false,
            'latitude' => null,
            'longitude' => null,
        ]);

        $midFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Medium Distance Meal',
            'category' => 'Prepared Meals',
            'quantity' => 4,
            'price' => 110,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM - 2:00 PM',
            'donation_status' => false,
            'latitude' => 22.4500,
            'longitude' => 91.8500,
        ]);

        $nearFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Closest Cafe Box',
            'category' => 'Prepared Meals',
            'quantity' => 4,
            'price' => 130,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM - 2:00 PM',
            'donation_status' => false,
            'latitude' => 22.3600,
            'longitude' => 91.7850,
        ]);

        // Sort dropdown contains Nearest Listings alongside all existing sort options
        $pageRes = $this->actingAs($consumer)->get(route('marketplace.index'));
        $pageRes->assertStatus(200)
            ->assertSee('<option value="latest">Sort: Newest First</option>', false)
            ->assertSee('<option value="oldest">Sort: Oldest First</option>', false)
            ->assertSee('<option value="price_low">Sort: Lowest Price</option>', false)
            ->assertSee('<option value="price_high">Sort: Highest Price</option>', false)
            ->assertSee('<option value="expiring_soon">Sort: Expiring Soon</option>', false)
            ->assertSee('<option value="nearest">Sort: Nearest Listings</option>', false);

        // Using saved user location via search API
        $apiRes = $this->actingAs($consumer)->getJson(route('marketplace.api.search', ['sort' => 'nearest']));
        $apiRes->assertStatus(200)
            ->assertJsonPath('location_required', false);

        $orderedNames = collect($apiRes->json('data'))->pluck('food_name')->all();
        $this->assertSame([
            'Closest Cafe Box',
            'Medium Distance Meal',
            'Far Listing Dhaka',
            'No Coordinates Soup',
        ], $orderedNames);

        // Missing coordinates item must retain null distance_km (no invented coordinates)
        $lastItem = collect($apiRes->json('data'))->last();
        $this->assertNull($lastItem['distance_km']);
        $this->assertNull($lastItem['latitude']);

        // Passing explicit browser geolocation coordinates overrides saved location priority
        // User physically located in Dhaka (23.8103, 90.4125) -> Dhaka listing must now be first!
        $geoApiRes = $this->actingAs($consumer)->getJson(route('marketplace.api.search', [
            'sort' => 'nearest',
            'user_lat' => 23.8103,
            'user_lng' => 90.4125,
        ]));
        $geoApiRes->assertStatus(200);
        $this->assertSame('Far Listing Dhaka', $geoApiRes->json('data.0.food_name'));
        $this->assertSame(0, (int) $geoApiRes->json('data.0.distance_km'));
        $this->assertSame('No Coordinates Soup', collect($geoApiRes->json('data'))->last()['food_name']);
    }

    public function test_nearest_listings_works_with_filters_pagination_and_missing_user_location(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $userWithoutLocation = User::factory()->create([
            'role' => 'consumer',
            'latitude' => null,
            'longitude' => null,
        ]);

        // Create 14 items further away first/newer, then 1 item VERY close created earlier so page 1 must pick it up
        for ($i = 1; $i <= 13; $i++) {
            Food::create([
                'user_id' => $provider->id,
                'food_name' => "Distant Dish {$i}",
                'category' => 'Prepared Meals',
                'quantity' => 3,
                'price' => 100,
                'expiration_time' => now()->addDays(2),
                'pickup_window' => '12:00 PM - 3:00 PM',
                'donation_status' => false,
                'latitude' => 23.8000 + ($i * 0.05),
                'longitude' => 90.4000 + ($i * 0.05),
                'created_at' => now()->subMinutes(1),
            ]);
        }

        Food::create([
            'user_id' => $provider->id,
            'food_name' => 'No Coords Bakery Item',
            'category' => 'Bakery & Pastries',
            'quantity' => 3,
            'price' => 50,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '12:00 PM - 3:00 PM',
            'donation_status' => true,
            'latitude' => null,
            'longitude' => null,
        ]);

        // Closest Prepared Meal created earlier (so default latest would put it on page 2!)
        Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Ultra Near Meal',
            'category' => 'Prepared Meals',
            'quantity' => 3,
            'price' => 80,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '12:00 PM - 3:00 PM',
            'donation_status' => false,
            'latitude' => 22.3570,
            'longitude' => 91.7833,
            'created_at' => now()->subDays(5),
        ]);

        // Page 1 with category filter + nearest sort -> Ultra Near Meal MUST be on page 1!
        $pageOne = $this->get(route('marketplace.index', [
            'sort' => 'nearest',
            'category' => 'Prepared Meals',
            'user_lat' => 22.3569,
            'user_lng' => 91.7832,
            'page' => 1,
        ]));
        $pageOne->assertStatus(200)
            ->assertSee('Ultra Near Meal')
            ->assertDontSee('No Coords Bakery Item');

        // Page 2 contains remaining further items
        $pageTwo = $this->get(route('marketplace.index', [
            'sort' => 'nearest',
            'category' => 'Prepared Meals',
            'user_lat' => 22.3569,
            'user_lng' => 91.7832,
            'page' => 2,
        ]));
        $pageTwo->assertStatus(200)
            ->assertSee('Distant Dish 13')
            ->assertDontSee('Ultra Near Meal');

        // When user denies / has no location, API fails gracefully with location_required = true and no fake distances
        $missingLocRes = $this->actingAs($userWithoutLocation)->getJson(route('marketplace.api.search', ['sort' => 'nearest']));
        $missingLocRes->assertStatus(200)
            ->assertJsonPath('location_required', true);
        $this->assertNull($missingLocRes->json('data.0.distance_km'));
    }
}
