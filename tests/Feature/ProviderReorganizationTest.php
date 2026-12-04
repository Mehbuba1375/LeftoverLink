<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\FoodRequest;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProviderReorganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_food_page_shows_only_stats_and_listings_without_moved_sections(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $otherProvider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $ngo = User::factory()->create(['role' => 'ngo']);

        $food = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Provider Artisanal Bread',
            'category' => 'Bakery',
            'quantity' => 8,
            'price' => 45,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM - 2:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '14:00',
            'donation_status' => true,
        ]);

        Food::create([
            'user_id' => $otherProvider->id,
            'food_name' => 'Other Provider Pasta',
            'category' => 'Prepared Meals',
            'quantity' => 5,
            'price' => 60,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '12:00 PM - 3:00 PM',
            'pickup_start_time' => '12:00',
            'pickup_end_time' => '15:00',
            'donation_status' => false,
        ]);

        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subHour(),
            'completed_at' => now(),
        ]);

        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $food->id,
            'quantity' => 2,
            'status' => FoodRequest::STATUS_PENDING,
            'notes' => 'Evening soup kitchen pickup',
        ]);

        Review::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'rating' => 5,
            'comment' => 'Warm fresh bread and smooth pickup!',
        ]);

        $response = $this->actingAs($provider)->get(route('provider.dashboard'));

        $response->assertStatus(200)
            ->assertSee('Total Listings')
            ->assertSee('Active & Available', false)
            ->assertSee('Out of Stock')
            ->assertSee('Expired Listings')
            ->assertSee('Your Food Listings')
            ->assertSee('Provider Artisanal Bread')
            ->assertSee('Create Listing')
            ->assertDontSee('Other Provider Pasta')
            ->assertDontSee('Add Food — Provider Listing Management')
            ->assertDontSee('Manage surplus food listings, update inventory, and create new food rescue items')
            ->assertDontSee('Incoming Food Reservations')
            ->assertDontSee('Incoming NGO Collection Requests')
            ->assertDontSee('Customer Reviews & Feedback')
            ->assertDontSee('Evening soup kitchen pickup')
            ->assertDontSee('Warm fresh bread and smooth pickup!');
    }

    public function test_provider_sidebar_contains_add_food_reservations_and_reviews_with_proper_active_states(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        // Provider views Add Food page -> Add Food is highlighted, Reservations & Reviews are not
        $dashboardResponse = $this->actingAs($provider)->get(route('provider.dashboard'));
        $dashboardResponse->assertStatus(200)
            ->assertSeeInOrder(['Add Food', 'Reservations', 'Reviews'])
            ->assertSee(route('provider.dashboard'))
            ->assertSee(route('provider.reservations'))
            ->assertSee(route('provider.reviews'));

        // Provider views Reservations page
        $reservationsResponse = $this->actingAs($provider)->get(route('provider.reservations'));
        $reservationsResponse->assertStatus(200)
            ->assertSeeInOrder(['Add Food', 'Reservations', 'Reviews']);

        // Ensure Add Food link does not match provider.reservations* or provider.reviews* in sidebar
        $html = $reservationsResponse->getContent();
        $this->assertMatchesRegularExpression(
            '/<a href="' . preg_quote(route('provider.dashboard'), '/') . '"\s+class="[^"]*text-\[#222222\][^"]*">/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<a href="' . preg_quote(route('provider.reservations'), '/') . '"\s+class="[^"]*bg-\[#2E7D32\] text-white[^"]*">/',
            $html
        );

        // Consumer sidebar must remain untouched without provider-only links
        $consumerHome = $this->actingAs($consumer)->get(route('home'));
        $consumerHome->assertStatus(200)
            ->assertSee('Reservation History')
            ->assertSee('Favorites')
            ->assertDontSee(route('provider.dashboard'))
            ->assertDontSee(route('provider.reservations'))
            ->assertDontSee(route('provider.reviews'));
    }

    public function test_provider_reservations_page_separates_reservations_and_ngo_requests_and_isolates_by_provider(): void
    {
        $providerA = User::factory()->create(['role' => 'food_provider']);
        $providerB = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer', 'name' => 'Consumer Alice']);
        $ngo = User::factory()->create(['role' => 'ngo', 'name' => 'Hope NGO']);

        $foodA = Food::create([
            'user_id' => $providerA->id,
            'food_name' => 'Provider A Rice Bowl',
            'category' => 'Prepared Meals',
            'quantity' => 10,
            'price' => 50,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '11:00 AM - 2:00 PM',
            'pickup_start_time' => '11:00',
            'pickup_end_time' => '14:00',
            'donation_status' => true,
        ]);

        $foodB = Food::create([
            'user_id' => $providerB->id,
            'food_name' => 'Provider B Cake',
            'category' => 'Bakery',
            'quantity' => 10,
            'price' => 80,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '2:00 PM - 5:00 PM',
            'pickup_start_time' => '14:00',
            'pickup_end_time' => '17:00',
            'donation_status' => true,
        ]);

        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $foodA->id,
            'quantity' => 2,
            'status' => Reservation::STATUS_PENDING_APPROVAL,
            'reserved_at' => now(),
            'notes' => 'Consumer A pickup note',
        ]);

        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $foodA->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL,
            'reserved_at' => now()->subMinute(),
            'notes' => 'Awaiting customer schedule confirmation',
        ]);

        // Historical / terminal consumer reservations (must NOT count in active badge)
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $foodA->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subDay(),
            'completed_at' => now()->subHours(12),
            'notes' => 'Completed historical pickup',
        ]);
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $foodA->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_CANCELLED,
            'reserved_at' => now()->subDays(2),
            'cancelled_at' => now()->subDays(2),
            'notes' => 'Cancelled pickup',
        ]);
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $foodA->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_REJECTED,
            'reserved_at' => now()->subDays(3),
            'rejected_at' => now()->subDays(3),
            'notes' => 'Rejected pickup',
        ]);

        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $foodB->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_PENDING_APPROVAL,
            'reserved_at' => now(),
            'notes' => 'Other provider secret reservation',
        ]);

        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $foodA->id,
            'quantity' => 4,
            'status' => FoodRequest::STATUS_PENDING,
            'notes' => 'Hope NGO community lunch distribution',
        ]);

        // Terminal NGO requests (must NOT count in active badge)
        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $foodA->id,
            'quantity' => 2,
            'status' => FoodRequest::STATUS_COMPLETED,
            'approved_at' => now()->subHours(5),
            'completed_at' => now()->subHours(2),
            'notes' => 'Completed NGO collection',
        ]);
        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $foodA->id,
            'quantity' => 1,
            'status' => FoodRequest::STATUS_REJECTED,
            'rejected_at' => now()->subHours(6),
            'notes' => 'Rejected NGO collection',
        ]);

        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $foodB->id,
            'quantity' => 3,
            'status' => FoodRequest::STATUS_PENDING,
            'notes' => 'Other provider secret NGO note',
        ]);

        $response = $this->actingAs($providerA)->get(route('provider.reservations'));

        $response->assertStatus(200)
            ->assertViewHas('stats', fn(array $stats) => $stats['active'] === 2 && $stats['total'] === 5)
            ->assertViewHas('ngoStats', fn(array $ngoStats) => $ngoStats['active'] === 1 && $ngoStats['total'] === 3)
            ->assertSee("requestTab: 'reservations'", false)
            ->assertDontSee('Manage incoming consumer food reservations and partner NGO collection requests')
            ->assertDontSee('Back to Add Food')
            ->assertDontSee('Search reservations by food item, requester name, contact, or notes...')
            ->assertDontSee('Search food by name or provider...')
            ->assertSeeInOrder(['Incoming Food Reservations', '2', 'Incoming NGO Collection Requests', '1'])
            ->assertSee('Provider A Rice Bowl')
            ->assertSee('Consumer Alice')
            ->assertSee('Hope NGO')
            ->assertSee('Hope NGO community lunch distribution')
            ->assertSee('Approve Reservation')
            ->assertDontSee('Provider B Cake')
            ->assertDontSee('Other provider secret reservation')
            ->assertDontSee('Other provider secret NGO note');
    }

    public function test_provider_reviews_page_displays_only_logged_in_providers_reviews_and_blocks_non_providers(): void
    {
        $providerA = User::factory()->create(['role' => 'food_provider']);
        $providerB = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer', 'name' => 'Reviewer Sam']);
        $ngo = User::factory()->create(['role' => 'ngo']);

        $foodA = Food::create([
            'user_id' => $providerA->id,
            'food_name' => 'Provider A Croissant',
            'category' => 'Bakery',
            'quantity' => 6,
            'price' => 40,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '9:00 AM - 12:00 PM',
            'pickup_start_time' => '09:00',
            'pickup_end_time' => '12:00',
            'donation_status' => false,
        ]);

        $foodB = Food::create([
            'user_id' => $providerB->id,
            'food_name' => 'Provider B Salad',
            'category' => 'Fresh Produce',
            'quantity' => 6,
            'price' => 50,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '1:00 PM - 4:00 PM',
            'pickup_start_time' => '13:00',
            'pickup_end_time' => '16:00',
            'donation_status' => false,
        ]);

        Review::create([
            'user_id' => $consumer->id,
            'food_id' => $foodA->id,
            'rating' => 5,
            'comment' => 'Provider A croissants were super crispy!',
        ]);

        Review::create([
            'user_id' => $consumer->id,
            'food_id' => $foodB->id,
            'rating' => 2,
            'comment' => 'Provider B secret review text',
        ]);

        $this->actingAs($providerA)->get(route('provider.reviews'))
            ->assertStatus(200)
            ->assertSee('Customer Reviews &amp; Feedback', false)
            ->assertDontSee('Ratings and feedback submitted by consumers after completing food pickups')
            ->assertSee('5.0 / 5.0')
            ->assertSee('Reviewer Sam')
            ->assertSee('Provider A Croissant')
            ->assertSee('Provider A croissants were super crispy!')
            ->assertDontSee('Provider B Salad')
            ->assertDontSee('Provider B secret review text');

        // Role protection checks
        $this->actingAs($consumer)->get(route('provider.reviews'))->assertStatus(403);
        $this->actingAs($ngo)->get(route('provider.reviews'))->assertStatus(403);
    }

    public function test_loading_screen_does_not_flash_on_provider_pages_or_initial_marketplace_paint(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        $this->actingAs($provider)->get(route('provider.dashboard'))
            ->assertStatus(200)
            ->assertDontSee('Fetching available food listings...')
            ->assertSee('this.loading = false', false);

        $this->actingAs($provider)->get(route('provider.reservations'))
            ->assertStatus(200)
            ->assertDontSee('Fetching available food listings...');

        $this->actingAs($provider)->get(route('provider.reviews'))
            ->assertStatus(200)
            ->assertDontSee('Fetching available food listings...');

        $this->actingAs($consumer)->get(route('home'))
            ->assertStatus(200)
            ->assertSee('x-init="$store.marketplace.fetchFilteredFoods(false)"', false)
            ->assertSee('x-show="$store.marketplace.loading" x-cloak', false);

        $this->actingAs($consumer)->get(route('favorites.index'))
            ->assertStatus(200)
            ->assertSee('x-init="$store.marketplace.fetchFilteredFoods(false)"', false)
            ->assertSee('x-show="$store.marketplace.loading" x-cloak', false);
    }
}
