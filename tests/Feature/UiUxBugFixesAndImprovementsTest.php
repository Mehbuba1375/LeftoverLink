<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\FoodRequest;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UiUxBugFixesAndImprovementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_toasts_auto_dismiss_at_3000ms_without_close_button_and_bell_has_no_loading_text(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);

        $response = $this->actingAs($consumer)
            ->withSession([
                'success' => 'Reservation saved cleanly.',
                'error' => 'Sample error toast.',
                'warning' => 'Sample warning toast.',
                'info' => 'Sample info toast.',
            ])
            ->get(route('marketplace.index'));

        $response->assertStatus(200)
            ->assertSee('Reservation saved cleanly.')
            ->assertSee('Sample error toast.')
            ->assertSee('Sample warning toast.')
            ->assertSee('Sample info toast.')
            ->assertSee('setTimeout(() => show = false, 3000)', false)
            ->assertSee('clearTimeout(timer)', false)
            // Modals keep their close buttons while toast blocks do not include close buttons
            ->assertSee('aria-label="Close food details modal"', false)
            ->assertSee('aria-label="Close provider profile modal"', false)
            // Part 2: Bell dropdown has no loading text while preserving empty state & fetch
            ->assertDontSee('Loading notifications...')
            ->assertSee('No notifications yet')
            ->assertSee('fetchNotifications(', false);

        // Extract the Flash Toast container HTML block and confirm zero fa-xmark close buttons inside toasts
        $html = $response->getContent();
        $start = strpos($html, '<!-- Flash Toast Notifications');
        $end = strpos($html, '<!-- Page Main Content View');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $toastBlock = substr($html, $start, $end - $start);
        $this->assertStringNotContainsString('fa-xmark', $toastBlock);
        $this->assertSame(4, substr_count($toastBlock, 'setTimeout(() => show = false, 3000)'));
    }

    public function test_sustainability_monthly_chart_renders_with_proper_flex_height_and_improved_breakdown(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $ngo = User::factory()->create(['role' => 'ngo']);

        // Empty data state renders gracefully
        $emptyRes = $this->get(route('sustainability.index'));
        $emptyRes->assertStatus(200)
            ->assertSee('Monthly Food Rescue Activity')
            ->assertSee('No completed food rescue activity recorded during this period yet.')
            ->assertSee('Rescued Share Breakdown')
            ->assertSee('Total Transactions');

        $food = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Wholegrain Loaves',
            'category' => 'Desserts & Bakery',
            'quantity' => 20,
            'approximate_weight' => 0.5,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 6:00 PM',
            'donation_status' => true,
        ]);

        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 5,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subDays(2),
            'completed_at' => now(),
        ]);

        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $food->id,
            'quantity' => 3,
            'status' => FoodRequest::STATUS_COMPLETED,
            'approved_at' => now()->subDays(1),
            'completed_at' => now()->subMonth(),
        ]);

        $res = $this->get(route('sustainability.index'));
        $res->assertStatus(200)
            // Concrete plot height and h-full bar wrappers prevent 0px percentage collapse
            ->assertSee('h-52 relative border-l border-b border-gray-200', false)
            ->assertSee('flex-1 h-full flex flex-col items-center justify-end group relative', false)
            ->assertSee(now()->format('M Y'))
            ->assertSee(now()->subMonth()->format('M Y'))
            ->assertSee('meals rescued', false)
            // Highlighted Total Transactions & percentages in Rescued Share Breakdown (1 pickup / 1 NGO = 50% each)
            ->assertSee('Completed pickups &amp; collections', false)
            ->assertSee('50%');
    }

    public function test_food_cards_include_address_clickable_provider_and_food_details_popup_across_pages(): void
    {
        $provider = User::factory()->create([
            'role' => 'food_provider',
            'name' => 'Harvest Bistro',
            'address' => 'Road 11, Banani, Dhaka',
            'latitude' => 23.7937,
            'longitude' => 90.4066,
        ]);
        $consumer = User::factory()->create(['role' => 'consumer']);

        $discountedFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Spiced Chicken Bento',
            'description' => 'Freshly cooked grilled chicken with steamed jasmine rice and slaw.',
            'category' => 'Main Courses',
            'quantity' => 6,
            'approximate_weight' => 0.65,
            'price' => 180.00,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '12:00 PM - 5:00 PM',
            'pickup_start_time' => '12:00',
            'pickup_end_time' => '17:00',
            'donation_status' => false,
        ]);

        $reservation = Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $discountedFood->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subHour(),
            'completed_at' => now(),
        ]);

        Review::create([
            'user_id' => $consumer->id,
            'food_id' => $discountedFood->id,
            'reservation_id' => $reservation->id,
            'rating' => 5,
            'comment' => 'Great portion!',
        ]);

        $consumer->favoriteFoods()->attach($discountedFood->id);

        foreach ([route('home'), route('marketplace.index'), route('favorites.index')] as $url) {
            $page = $this->actingAs($consumer)->get($url);
            $page->assertStatus(200)
                ->assertSee('Spiced Chicken Bento')
                ->assertSee('Harvest Bistro')
                ->assertSee('Road 11, Banani, Dhaka')
                ->assertSee('window.openProviderProfileModal(', false)
                ->assertSee('$store.marketplace.openFoodDetailModal(', false)
                ->assertSee('aria-label="Close food details modal"', false)
                ->assertSee('Approximate Weight');
        }

        $apiRes = $this->actingAs($consumer)->getJson(route('marketplace.api.search'));
        $apiRes->assertStatus(200)
            ->assertJsonPath('data.0.food_name', 'Spiced Chicken Bento')
            ->assertJsonPath('data.0.description', 'Freshly cooked grilled chicken with steamed jasmine rice and slaw.')
            ->assertJsonPath('data.0.provider_address', 'Road 11, Banani, Dhaka')
            ->assertJsonPath('data.0.formatted_weight', '0.65')
            ->assertJsonPath('data.0.reviews_count', 1);
    }

    public function test_provider_sidebar_compaction_profile_menu_label_ngo_redirect_and_dropdown_styles(): void
    {
        $password = 'secret123';
        $provider = User::factory()->create(['role' => 'food_provider', 'password' => Hash::make($password)]);
        $ngo = User::factory()->create(['role' => 'ngo', 'password' => Hash::make($password)]);
        $consumer = User::factory()->create(['role' => 'consumer', 'password' => Hash::make($password)]);

        // Provider sees compact sidebar & "Add Food" in profile menu (never "Add Food (Dashboard)")
        $providerPage = $this->actingAs($provider)->get(route('provider.reservations'));
        $providerPage->assertStatus(200)
            ->assertSee('px-3.5 py-2 rounded-2xl', false)
            ->assertSee('space-y-1', false)
            ->assertDontSee('Add Food (Dashboard)')
            ->assertSee('Add Food')
            ->assertSee('Reservations')
            ->assertSee('Reviews')
            // Scrollbar hiding and select chevron CSS rules present
            ->assertSee('scrollbar-width: none;', false)
            ->assertSee('select:not([multiple]):not([size])', false)
            ->assertSee('background-position: right 0.85rem center;', false);

        // Consumer & NGO sidebars remain unchanged (standard px-4 py-3)
        $this->actingAs($consumer)->get(route('marketplace.index'))
            ->assertStatus(200)
            ->assertSee('px-4 py-3 rounded-2xl', false)
            ->assertDontSee('px-3.5 py-2 rounded-2xl', false);

        $this->actingAs($ngo)->get(route('donations.index'))
            ->assertStatus(200)
            ->assertSee('px-4 py-3 rounded-2xl', false)
            ->assertDontSee('px-3.5 py-2 rounded-2xl', false);

        $this->post('/logout');

        // NGO login redirects directly to Available Donations by default
        $this->post('/login', [
            'email' => $ngo->email,
            'password' => $password,
        ])->assertRedirect(route('donations.index'));
    }

    public function test_additional_ui_polish_and_monthly_sustainability_data_accuracy(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider', 'name' => 'Cheese Bakery']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $ngo = User::factory()->create(['role' => 'ngo']);

        $donated = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Warm Brioche Loaf',
            'category' => 'Desserts & Bakery',
            'quantity' => 10,
            'approximate_weight' => 0.5,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '9:00 AM - 6:00 PM',
            'donation_status' => true,
        ]);

        // Completed reservation (included) vs incomplete reservations (excluded)
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $donated->id,
            'quantity' => 3,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subDay(),
            'completed_at' => now(),
        ]);
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $donated->id,
            'quantity' => 5,
            'status' => Reservation::STATUS_APPROVED,
            'reserved_at' => now()->subHour(),
        ]);
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $donated->id,
            'quantity' => 4,
            'status' => Reservation::STATUS_CANCELLED,
            'reserved_at' => now()->subHour(),
        ]);

        // Completed NGO request last month (included) vs pending/rejected (excluded)
        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $donated->id,
            'quantity' => 6,
            'status' => FoodRequest::STATUS_COMPLETED,
            'approved_at' => now()->startOfMonth()->subMonth(),
            'completed_at' => now()->startOfMonth()->subMonth()->addDays(2),
        ]);
        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $donated->id,
            'quantity' => 7,
            'status' => FoodRequest::STATUS_PENDING,
        ]);

        // 1. Food cards & pages: provider popup loading removed, food name hover preserved + amber hover, cheesy yellow tags & compact filters
        foreach ([route('home'), route('marketplace.index'), route('donations.index')] as $refUrl) {
            $refPage = $this->actingAs($consumer)->get($refUrl);
            $refPage->assertStatus(200)
                ->assertDontSee('Loading provider profile and food listings...')
                ->assertSee('group-hover:text-[#2E7D32] hover:!text-[#D97706]', false)
                ->assertSee('group-hover/provider:text-[#D97706]', false)
                // Restored previous "Showing X items", "X items left", Radius dropdown, and Home/Donations card styles
                ->assertSee('<strong class="text-[#222222]"', false)
                ->assertSee('h-9 px-3 bg-[#F5F5F5] border border-gray-200 rounded-full text-xs font-semibold text-[#222222]', false)
                ->assertSee('text-[11px] font-medium px-2 py-0.5 rounded-md bg-[#F5F5F5] text-[#222222]', false)
                ->assertSee('bg-white rounded-xl shadow-xs border border-gray-100', false)
                // Topbar navigation glitch fixes & early x-cloak + immediate map icon + SSR hydration
                ->assertSee('<style>[x-cloak] { display: none !important; }</style>', false)
                ->assertSee('x-show="$store.marketplace.filters.search" x-cloak', false)
                ->assertSee('bg-white text-[#222222] border border-[#EFE5CD] hover:bg-[#F5EED8] rounded-full', false)
                ->assertSee('<i class="fa-solid fa-map"', false)
                ->assertSee('window.__initialMarketplaceState =', false)
                ->assertSee('bg-[#FACC15] text-[#422006]', false)
                ->assertSee('text-[#CA8A04]', false)
                ->assertSee('px-4 py-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs', false)
                // Reference spacing on Home & Available Donations preserved
                ->assertSee('flex-1 p-4 sm:p-8', false);
        }

        // Verify N+1 elimination on multiple food listings via single aggregate subquery instead of 2N review queries
        for ($idx = 1; $idx <= 5; $idx++) {
            Food::create([
                'user_id' => $provider->id,
                'food_name' => "Extra Dish {$idx}",
                'category' => 'Main Courses',
                'quantity' => 4,
                'approximate_weight' => 0.4,
                'price' => 90,
                'expiration_time' => now()->addDays(2),
                'pickup_window' => '10:00 AM - 6:00 PM',
                'donation_status' => false,
            ]);
        }
        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->actingAs($consumer)->get(route('marketplace.index'))->assertStatus(200);
        $queries = \Illuminate\Support\Facades\DB::getQueryLog();
        \Illuminate\Support\Facades\DB::disableQueryLog();
        $perFoodReviewQueries = array_filter($queries, fn($q) => str_contains($q['query'], 'from "reviews" where "reviews"."food_id" ='));
        $this->assertCount(0, $perFoodReviewQueries);

        // 2. Non-marketplace pages adjust top main padding upward without altering Home or Available Donations
        $favoritesPage = $this->actingAs($consumer)->get(route('favorites.index'));
        $favoritesPage->assertStatus(200)
            ->assertSee('px-4 pb-4 pt-1 sm:px-8 sm:pb-8 sm:pt-1', false)
            ->assertSee('group-hover/provider:text-[#D97706]', false)
            ->assertSee('px-4 py-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs', false);

        $profilePage = $this->actingAs($consumer)->get(route('profile.edit'));
        $profilePage->assertStatus(200)
            ->assertSee('px-4 pb-4 pt-1 sm:px-8 sm:pb-8 sm:pt-1', false)
            ->assertDontSee('max-w-3xl mx-auto py-6 space-y-6', false)
            ->assertSee('Browser Push Notifications')
            ->assertSee('Enable Browser Notifications')
            ->assertDontSee('Browser notification permission is required to receive real-time alerts when you are away from LeftoverLink.')
            ->assertSee('await navigator.serviceWorker.ready', false)
            ->assertSee('if (!webConfig.vapidKey)', false);

        $providerCreate = $this->actingAs($provider)->get(route('provider.listings.create'));
        $providerCreate->assertStatus(200)
            ->assertSee('px-4 pb-4 pt-1 sm:px-8 sm:pb-8 sm:pt-1', false)
            ->assertDontSee('max-w-3xl mx-auto py-6 space-y-6', false);

        // 3. Monthly Food Rescue Activity reflects ONLY genuine completed DB transactions
        $susPage = $this->get(route('sustainability.index'));
        $susPage->assertStatus(200)
            ->assertSee('px-4 pb-4 pt-1 sm:px-8 sm:pb-8 sm:pt-1', false);

        $monthlyData = $susPage->viewData('monthlyData');
        $this->assertCount(6, $monthlyData);
        $this->assertSame(9, array_sum(array_column($monthlyData, 'meals')));
        $this->assertSame(6, $monthlyData[4]['meals']);
        $this->assertSame(3, $monthlyData[5]['meals']);
        $this->assertSame(0, $monthlyData[0]['meals']);
    }

    public function test_favorites_page_distinguishes_zero_favorites_from_empty_search_results(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider', 'name' => 'Golden Oven']);
        $userWithNone = User::factory()->create(['role' => 'consumer']);
        $userWithFavorites = User::factory()->create(['role' => 'consumer']);

        $food1 = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Brioche Croissant Pack',
            'category' => 'Desserts & Bakery',
            'quantity' => 5,
            'approximate_weight' => 0.4,
            'price' => 110,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '9:00 AM - 6:00 PM',
            'donation_status' => false,
        ]);
        $food2 = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Herb Roast Bowl',
            'category' => 'Main Courses',
            'quantity' => 4,
            'approximate_weight' => 0.5,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 5:00 PM',
            'donation_status' => true,
        ]);

        // Test 1: User with ZERO favorites keeps "No Favorite Listings Yet" visible even after Alpine initialization
        $emptyFavPage = $this->actingAs($userWithNone)->get(route('favorites.index'));
        $emptyFavPage->assertStatus(200)
            ->assertSee('window.__initialTotalFavoritesCount = 0;', false)
            ->assertSee('No Favorite Listings Yet')
            ->assertSee('href="' . route('home') . '" class="inline-flex items-center gap-2 px-6 py-3 bg-[#2E7D32]', false)
            ->assertDontSee('href="' . route('donations.index') . '" class="inline-flex items-center gap-2 px-6 py-3 bg-[#2E7D32]', false)
            ->assertSee('Browse Listings')
            ->assertSee('($store.marketplace.totalFavoritesCount ?? 0) === 0', false)
            ->assertSee('$store.marketplace.foods.length === 0 && ($store.marketplace.totalFavoritesCount ?? 0) > 0', false);

        $this->actingAs($userWithNone)->get(route('home'))->assertStatus(200);

        $this->actingAs($userWithNone)
            ->getJson('/marketplace/api/search?only_favorites=1')
            ->assertStatus(200)
            ->assertJsonPath('count', 0)
            ->assertJsonPath('total_favorites_count', 0)
            ->assertJsonCount(0, 'data');

        // Test 2 & 3: User with saved favorites
        $userWithFavorites->favoriteFoods()->attach([$food1->id, $food2->id]);

        $favPage = $this->actingAs($userWithFavorites)->get(route('favorites.index'));
        $favPage->assertStatus(200)
            ->assertSee('window.__initialTotalFavoritesCount = 2;', false)
            ->assertSee('Brioche Croissant Pack')
            ->assertSee('Herb Roast Bowl')
            ->assertSee('($store.marketplace.totalFavoritesCount ?? 2) > 0', false);

        // Unmatched search among existing favorites -> count=0 but total_favorites_count=2 (triggers "No Matching Favorite Listings")
        $this->actingAs($userWithFavorites)
            ->getJson('/marketplace/api/search?only_favorites=1&search=DoesNotExistAnywhere')
            ->assertStatus(200)
            ->assertJsonPath('count', 0)
            ->assertJsonPath('total_favorites_count', 2)
            ->assertJsonCount(0, 'data');

        // Matching search -> returns only matching item while preserving total_favorites_count=2
        $this->actingAs($userWithFavorites)
            ->getJson('/marketplace/api/search?only_favorites=1&search=Brioche')
            ->assertStatus(200)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('total_favorites_count', 2)
            ->assertJsonPath('data.0.food_name', 'Brioche Croissant Pack');

        // Clearing search restores both favorite listings cleanly
        $this->actingAs($userWithFavorites)
            ->getJson('/marketplace/api/search?only_favorites=1')
            ->assertStatus(200)
            ->assertJsonPath('count', 2)
            ->assertJsonPath('total_favorites_count', 2);
    }
}
