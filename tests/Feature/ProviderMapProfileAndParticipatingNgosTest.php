<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProviderMapProfileAndParticipatingNgosTest extends TestCase
{
    use RefreshDatabase;

    public function test_map_renders_clickable_provider_popup_and_profile_modal(): void
    {
        $provider = User::factory()->create([
            'role' => 'food_provider',
            'name' => 'Green Bakery Hub',
            'latitude' => 23.8103,
            'longitude' => 90.4125,
        ]);

        Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Morning Bagels',
            'category' => 'Bakery & Pastries',
            'quantity' => 5,
            'price' => 80,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '9:00 AM - 1:00 PM',
            'donation_status' => false,
        ]);

        $res = $this->get(route('marketplace.index'));
        $res->assertStatus(200)
            ->assertSee('window.openProviderProfileModal(', false)
            ->assertSee('providerProfileModalComponent()', false)
            ->assertSee('aria-label="Close provider profile modal"', false)
            ->assertSee('Distance unavailable')
            ->assertSee('No reviews yet');
    }

    public function test_provider_profile_api_returns_public_profile_ratings_listings_and_distance_with_isolation(): void
    {
        $consumer = User::factory()->create([
            'role' => 'consumer',
            'latitude' => 22.3569,
            'longitude' => 91.7832,
        ]);

        $providerA = User::factory()->create([
            'role' => 'food_provider',
            'name' => 'Bistro Alpha',
            'address' => '123 Agrabad Rd, Chattogram',
            'phone' => '+8801700001111',
            'email' => 'private-bistro@example.com',
            'latitude' => 22.3600,
            'longitude' => 91.7900,
        ]);

        $providerB = User::factory()->create([
            'role' => 'food_provider',
            'name' => 'Cafe Beta',
            'latitude' => 23.8103,
            'longitude' => 90.4125,
        ]);

        $activeFoodA = Food::create([
            'user_id' => $providerA->id,
            'food_name' => 'Alpha Brioche Box',
            'category' => 'Bakery & Pastries',
            'quantity' => 4,
            'price' => 120,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 3:00 PM',
            'donation_status' => false,
        ]);

        $donatedFoodA = Food::create([
            'user_id' => $providerA->id,
            'food_name' => 'Alpha Community Soup',
            'category' => 'Prepared Meals',
            'quantity' => 6,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '4:00 PM - 7:00 PM',
            'donation_status' => true,
        ]);

        // Expired and out-of-stock listings for Provider A (must NOT appear as available listings)
        Food::create([
            'user_id' => $providerA->id,
            'food_name' => 'Alpha Expired Pie',
            'category' => 'Bakery & Pastries',
            'quantity' => 3,
            'price' => 50,
            'expiration_time' => now()->subHour(),
            'pickup_window' => '8:00 AM - 9:00 AM',
            'donation_status' => false,
        ]);
        Food::create([
            'user_id' => $providerA->id,
            'food_name' => 'Alpha Sold Out Rolls',
            'category' => 'Bakery & Pastries',
            'quantity' => 0,
            'price' => 50,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '8:00 AM - 9:00 AM',
            'donation_status' => false,
        ]);

        // Provider B listing & review (must NOT mix into Provider A!)
        $foodB = Food::create([
            'user_id' => $providerB->id,
            'food_name' => 'Beta Secret Cake',
            'category' => 'Bakery & Pastries',
            'quantity' => 5,
            'price' => 200,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '1:00 PM - 5:00 PM',
            'donation_status' => false,
        ]);

        $r1 = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $activeFoodA->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subDay(),
            'completed_at' => now(),
        ]);
        $r2 = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $donatedFoodA->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subDay(),
            'completed_at' => now(),
        ]);
        $rB = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $foodB->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subDay(),
            'completed_at' => now(),
        ]);

        Review::create(['user_id' => $consumer->id, 'food_id' => $activeFoodA->id, 'reservation_id' => $r1->id, 'rating' => 5, 'comment' => 'Great!']);
        Review::create(['user_id' => $consumer->id, 'food_id' => $donatedFoodA->id, 'reservation_id' => $r2->id, 'rating' => 3, 'comment' => 'Good']);
        Review::create(['user_id' => $consumer->id, 'food_id' => $foodB->id, 'reservation_id' => $rB->id, 'rating' => 1, 'comment' => 'Unrelated']);

        $res = $this->actingAs($consumer)->getJson(route('marketplace.api.provider', $providerA->id));
        $res->assertStatus(200)
            ->assertJsonPath('provider.id', $providerA->id)
            ->assertJsonPath('provider.name', 'Bistro Alpha')
            ->assertJsonPath('provider.address', '123 Agrabad Rd, Chattogram')
            ->assertJsonPath('provider.reviews_count', 2)
            ->assertJsonPath('provider.average_rating', 4)
            ->assertJsonMissing(['email' => 'private-bistro@example.com'])
            ->assertJsonMissing(['phone' => '+8801700001111']);

        // Distance (~0.8 km between (22.3569, 91.7832) and (22.3600, 91.7900))
        $distanceKm = $res->json('provider.distance_km');
        $this->assertNotNull($distanceKm);
        $this->assertGreaterThan(0.5, $distanceKm);
        $this->assertLessThan(1.2, $distanceKm);

        $listingNames = collect($res->json('listings'))->pluck('food_name')->all();
        $this->assertContains('Alpha Brioche Box', $listingNames);
        $this->assertContains('Alpha Community Soup', $listingNames);
        $this->assertNotContains('Alpha Expired Pie', $listingNames);
        $this->assertNotContains('Alpha Sold Out Rolls', $listingNames);
        $this->assertNotContains('Beta Secret Cake', $listingNames);

        // Provider with no reviews & guest without coordinates -> 0 reviews, null distance
        $resNoLoc = $this->getJson(route('marketplace.api.provider', User::factory()->create(['role' => 'food_provider', 'latitude' => null, 'longitude' => null])->id));
        $resNoLoc->assertStatus(200)
            ->assertJsonPath('provider.reviews_count', 0)
            ->assertJsonPath('provider.distance_km', null);

        // Non-provider user ID or missing ID must fail safely with 404
        $this->getJson(route('marketplace.api.provider', $consumer->id))->assertStatus(404);
        $this->getJson('/marketplace/api/providers/999999')->assertStatus(404);
    }

    public function test_sustainability_dashboard_counts_only_registered_ngos_and_updates_dynamically(): void
    {
        User::factory()->create(['role' => 'consumer']);
        User::factory()->create(['role' => 'food_provider']);
        User::factory()->create(['role' => 'admin']);
        $ngo1 = User::factory()->create(['role' => 'ngo']);
        User::factory()->create(['role' => 'ngo']);

        $res1 = $this->get(route('sustainability.index'));
        $res1->assertStatus(200)
            ->assertSee('Total Participating NGOs')
            ->assertViewHas('stats', fn(array $stats) => $stats['participating_ngos'] === 2);

        // Register a new NGO -> count increases to 3
        $this->post('/register', [
            'name' => 'New Hope NGO',
            'email' => 'newhope-ngo@example.com',
            'phone' => '+8801711112222',
            'role' => 'ngo',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $res2 = $this->get(route('sustainability.index'));
        $res2->assertStatus(200)
            ->assertViewHas('stats', fn(array $stats) => $stats['participating_ngos'] === 3);

        // Removing an NGO updates count back to 2
        $ngo1->delete();
        $res3 = $this->get(route('sustainability.index'));
        $res3->assertStatus(200)
            ->assertViewHas('stats', fn(array $stats) => $stats['participating_ngos'] === 2);
    }
}
