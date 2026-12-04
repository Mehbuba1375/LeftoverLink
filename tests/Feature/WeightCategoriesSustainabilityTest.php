<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\FoodRequest;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WeightCategoriesSustainabilityTest extends TestCase
{
    use RefreshDatabase;

    private function baseListingPayload(array $overrides = []): array
    {
        return array_merge([
            'food_name' => 'Chicken Biryani',
            'description' => 'Freshly cooked fragrant biryani.',
            'category' => 'Main Courses',
            'quantity' => 10,
            'approximate_weight' => '0.5',
            'price' => '150.00',
            'expiration_time' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'pickup_start_time' => '12:00',
            'pickup_end_time' => '15:00',
            'donation_status' => '0',
        ], $overrides);
    }

    public function test_food_listing_creation_validates_and_stores_decimal_approximate_weight(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);

        // Valid decimal weights supported (e.g. 0.25, 0.5, 1.0, 2.5)
        foreach (['0.25', '0.5', '1.0', '2.5'] as $weight) {
            $res = $this->actingAs($provider)->post(
                route('provider.listings.store'),
                $this->baseListingPayload([
                    'food_name' => "Weight Item {$weight}",
                    'approximate_weight' => $weight,
                ])
            );

            $res->assertRedirect(route('provider.dashboard'));
            $food = Food::where('food_name', "Weight Item {$weight}")->firstOrFail();
            $this->assertEquals((float) $weight, $food->approximate_weight);
        }

        // Missing weight is rejected
        $this->actingAs($provider)->post(
            route('provider.listings.store'),
            collect($this->baseListingPayload())->except('approximate_weight')->all()
        )->assertSessionHasErrors(['approximate_weight']);

        // Zero weight is rejected
        $this->actingAs($provider)->post(
            route('provider.listings.store'),
            $this->baseListingPayload(['approximate_weight' => '0'])
        )->assertSessionHasErrors(['approximate_weight']);

        // Negative weight is rejected
        $this->actingAs($provider)->post(
            route('provider.listings.store'),
            $this->baseListingPayload(['approximate_weight' => '-1.5'])
        )->assertSessionHasErrors(['approximate_weight']);

        // Non-numeric text weight is rejected
        $this->actingAs($provider)->post(
            route('provider.listings.store'),
            $this->baseListingPayload(['approximate_weight' => 'half kilo'])
        )->assertSessionHasErrors(['approximate_weight']);

        // API store endpoint also enforces required > 0 weight
        Sanctum::actingAs($provider);
        $this->postJson('/api/foods', [
            'food_name' => 'API Invalid Weight',
            'category' => 'Main Courses',
            'quantity' => 3,
            'price' => 50,
            'donation_status' => false,
            'expiration_time' => now()->addDay()->toDateTimeString(),
            'approximate_weight' => 0,
        ])->assertStatus(422)->assertJsonValidationErrors(['approximate_weight']);
    }

    public function test_edit_form_displays_and_updates_description_and_weight_safely_including_null_weight_records(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);

        $foodWithWeight = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Artisan Loaf',
            'description' => "Existing bakery note with 'quotes'",
            'category' => 'Desserts & Bakery',
            'quantity' => 6,
            'approximate_weight' => 0.75,
            'price' => 90,
            'expiration_time' => now()->addDays(1),
            'pickup_window' => '10:00 AM – 2:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '14:00',
            'donation_status' => false,
        ]);

        // Historical record with missing weight (null) and legacy unmappable category
        $legacyFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Historical Dish',
            'description' => 'Old listing without weight',
            'category' => 'Prepared Meals',
            'quantity' => 4,
            'approximate_weight' => null,
            'price' => 60,
            'expiration_time' => now()->addDays(1),
            'pickup_window' => '10:00 AM – 2:00 PM',
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '14:00',
            'donation_status' => false,
        ]);

        $dashboard = $this->actingAs($provider)->get(route('provider.dashboard'));
        $dashboard->assertStatus(200)
            ->assertSee('name="description"', false)
            ->assertSee('name="approximate_weight"', false)
            ->assertSee('0.75')
            ->assertSee('Weight not specified')
            ->assertSee('Approx. weight: 0.75 kg / unit')
            ->assertSee('Old listing without weight');

        // Updating with invalid weight (<= 0 or missing) fails validation
        $this->actingAs($provider)->put(
            route('provider.listings.update', $foodWithWeight->id),
            $this->baseListingPayload(['approximate_weight' => 0, 'category' => 'Desserts & Bakery'])
        )->assertSessionHasErrors(['approximate_weight']);

        // Updating description and weight succeeds
        $this->actingAs($provider)->put(
            route('provider.listings.update', $foodWithWeight->id),
            $this->baseListingPayload([
                'food_name' => 'Artisan Loaf Updated',
                'description' => 'Updated fresh ingredients note',
                'category' => 'Desserts & Bakery',
                'quantity' => 8,
                'approximate_weight' => 1.25,
                'price' => 110,
            ])
        )->assertRedirect(route('provider.dashboard'));

        $foodWithWeight->refresh();
        $this->assertSame('Artisan Loaf Updated', $foodWithWeight->food_name);
        $this->assertSame('Updated fresh ingredients note', $foodWithWeight->description);
        $this->assertEquals(1.25, $foodWithWeight->approximate_weight);
        $this->assertSame(8, $foodWithWeight->quantity);

        // Legacy record can also be updated cleanly once valid weight & category are provided
        $this->actingAs($provider)->put(
            route('provider.listings.update', $legacyFood->id),
            $this->baseListingPayload([
                'food_name' => 'Historical Dish Fixed',
                'description' => 'Now includes weight & category',
                'category' => 'Main Courses',
                'approximate_weight' => 0.4,
            ])
        )->assertRedirect(route('provider.dashboard'));

        $this->assertDatabaseHas('foods', [
            'id' => $legacyFood->id,
            'category' => 'Main Courses',
            'approximate_weight' => 0.4,
            'description' => 'Now includes weight & category',
        ]);
    }

    public function test_all_nine_categories_render_validate_save_and_filter_properly(): void
    {
        $expectedCategories = [
            'Desserts & Bakery',
            'Beverages',
            'Combos & Platters',
            'Main Courses',
            'Fast Foods',
            'Appetizers & Starters',
            'Fresh Produce',
            'Snacks & Confectionery',
            'Dairy & Refrigerated',
        ];

        $this->assertSame($expectedCategories, Food::CATEGORIES);

        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);

        // Forms & filters expose all 9 categories
        foreach ([
            $this->actingAs($provider)->get(route('provider.listings.create')),
            $this->actingAs($provider)->get(route('provider.dashboard')),
            $this->actingAs($consumer)->get(route('marketplace.index')),
            $this->actingAs($consumer)->get(route('donations.index')),
            $this->actingAs($consumer)->get(route('favorites.index')),
        ] as $response) {
            $response->assertStatus(200);
            foreach ($expectedCategories as $cat) {
                $response->assertSee($cat);
            }
        }

        // Old/invalid category rejected by validation
        $this->actingAs($provider)->post(
            route('provider.listings.store'),
            $this->baseListingPayload(['category' => 'Prepared Meals'])
        )->assertSessionHasErrors(['category']);

        $this->actingAs($provider)->post(
            route('provider.listings.store'),
            $this->baseListingPayload(['category' => 'Bakery & Pastries'])
        )->assertSessionHasErrors(['category']);

        // Every one of the 9 categories saves and filters cleanly via Marketplace & Donations APIs
        foreach ($expectedCategories as $idx => $cat) {
            $name = "Category Item {$idx}";
            $this->actingAs($provider)->post(
                route('provider.listings.store'),
                $this->baseListingPayload([
                    'food_name' => $name,
                    'category' => $cat,
                    'donation_status' => '1',
                    'price' => '0',
                    'approximate_weight' => '0.5',
                ])
            )->assertRedirect(route('provider.dashboard'));

            $searchRes = $this->getJson('/marketplace/api/search?category=' . urlencode($cat));
            $searchRes->assertStatus(200)
                ->assertJsonCount(1, 'data')
                ->assertJsonFragment(['food_name' => $name, 'category' => $cat]);

            $donationSearchRes = $this->getJson('/marketplace/api/search?is_donation_page=1&type=donated&category=' . urlencode($cat));
            $donationSearchRes->assertStatus(200)
                ->assertJsonCount(1, 'data')
                ->assertJsonFragment(['food_name' => $name]);
        }
    }

    public function test_legacy_category_migration_maps_clear_categories_and_preserves_unmappable_rows_safely(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);

        $bakery = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Croissant Box',
            'category' => 'Bakery & Pastries',
            'quantity' => 5,
            'price' => 50,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM - 2:00 PM',
            'donation_status' => false,
        ]);
        $dairy = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Fresh Milk',
            'category' => 'Dairy & Eggs',
            'quantity' => 5,
            'price' => 50,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM - 2:00 PM',
            'donation_status' => false,
        ]);
        $ambiguous = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Cheese Burger',
            'category' => 'Prepared Meals',
            'quantity' => 5,
            'price' => 0,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM - 2:00 PM',
            'donation_status' => true,
        ]);
        $other = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Mystery Bundle',
            'category' => 'Other',
            'quantity' => 2,
            'price' => 40,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '10:00 AM - 2:00 PM',
            'donation_status' => false,
        ]);

        $migration = require database_path('migrations/2026_12_04_000004_migrate_legacy_food_categories.php');
        $migration->up();

        $this->assertSame('Desserts & Bakery', $bakery->fresh()->category);
        $this->assertSame('Dairy & Refrigerated', $dairy->fresh()->category);
        // Unclear categories remain preserved without deletion or arbitrary reassignment
        $this->assertSame('Prepared Meals', $ambiguous->fresh()->category);
        $this->assertSame('Other', $other->fresh()->category);
        $this->assertSame(4, DB::table('foods')->count());
    }

    public function test_sustainability_dashboard_uses_actual_weight_transaction_quantities_and_category_factors_without_fabricating(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $ngo = User::factory()->create(['role' => 'ngo']);

        // Prompt example listings (quantities available are intentionally higher than completed transaction quantities)
        $biryani = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Chicken Biryani',
            'category' => 'Main Courses',
            'quantity' => 10,
            'approximate_weight' => 0.5,
            'price' => 120,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '12:00 PM - 5:00 PM',
            'donation_status' => false,
        ]);
        $vegRice = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Vegetable Rice',
            'category' => 'Combos & Platters',
            'quantity' => 20,
            'approximate_weight' => 0.3,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '12:00 PM - 5:00 PM',
            'donation_status' => true,
        ]);
        $bread = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Bread',
            'category' => 'Desserts & Bakery',
            'quantity' => 30,
            'approximate_weight' => 0.25,
            'price' => 40,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '12:00 PM - 5:00 PM',
            'donation_status' => false,
        ]);
        $legacyNoWeight = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Old Bakery Item',
            'category' => 'Desserts & Bakery',
            'quantity' => 10,
            'approximate_weight' => null,
            'price' => 30,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '12:00 PM - 5:00 PM',
            'donation_status' => false,
        ]);

        // Completed consumer reservation: Biryani 4 * 0.5 kg = 2.0 kg
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $biryani->id,
            'quantity' => 4,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subHours(2),
            'completed_at' => now(),
        ]);

        // Completed NGO collection request: Veg Rice 5 * 0.3 kg = 1.5 kg
        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $vegRice->id,
            'quantity' => 5,
            'status' => FoodRequest::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        // Completed consumer reservation: Bread 8 * 0.25 kg = 2.0 kg
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $bread->id,
            'quantity' => 8,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subHours(2),
            'completed_at' => now(),
        ]);

        // Completed reservation on legacy missing-weight food (must be excluded from kg without crashing or guessing 0.5)
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $legacyNoWeight->id,
            'quantity' => 6,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subHours(2),
            'completed_at' => now(),
        ]);

        // Incomplete / cancelled / rejected transactions MUST be excluded
        foreach ([
            Reservation::STATUS_PENDING_APPROVAL,
            Reservation::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL,
            Reservation::STATUS_APPROVED,
            Reservation::STATUS_READY_FOR_PICKUP,
            Reservation::STATUS_RESERVED,
            Reservation::STATUS_CANCELLED,
            Reservation::STATUS_REJECTED,
        ] as $status) {
            Reservation::create([
                'user_id' => $consumer->id,
                'food_id' => $biryani->id,
                'quantity' => 9,
                'status' => $status,
                'reserved_at' => now(),
            ]);
        }

        foreach ([
            FoodRequest::STATUS_PENDING,
            FoodRequest::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL,
            FoodRequest::STATUS_APPROVED,
            FoodRequest::STATUS_READY_FOR_PICKUP,
            FoodRequest::STATUS_CANCELLED,
            FoodRequest::STATUS_REJECTED,
        ] as $status) {
            FoodRequest::create([
                'user_id' => $ngo->id,
                'food_id' => $vegRice->id,
                'quantity' => 9,
                'status' => $status,
            ]);
        }

        // 1. Real configured + partial estimate verification:
        //    Main Courses (2.0 kg: 7.0 CO2e, 3600 L) + Desserts & Bakery (2.0 kg: 3.8 CO2e, 3216 L)
        //    Combos & Platters (1.5 kg) excluded cleanly as unavailable without fabricating values
        $res = $this->get(route('sustainability.index'));
        $res->assertStatus(200)
            ->assertSee('Total Participating NGOs')
            ->assertSee('Rescued Share Breakdown')
            ->assertSee('10.8')
            ->assertSee('kg CO₂e')
            ->assertSee('6,816')
            ->assertSee('litres')
            ->assertSee('Partial estimate')
            ->assertSee('Combos &amp; Platters', false);

        $stats = $res->viewData('stats');
        $this->assertEquals(5.5, $stats['food_waste_reduced_kg']);
        $this->assertEquals(23, $stats['total_meals_rescued']); // 4 + 5 + 8 + 6 (completed meals only)
        $this->assertSame(1, $stats['missing_weight_excluded_count']);
        $this->assertSame(1, $stats['participating_ngos']);
        $this->assertEquals(10.8, $stats['co2_prevented']);
        $this->assertEquals(6816, $stats['water_saved']);
        $this->assertTrue($stats['co2_is_partial']);
        $this->assertTrue($stats['water_is_partial']);
        $this->assertSame(['Combos & Platters'], $stats['co2_excluded_categories']);
        $this->assertSame(['Combos & Platters'], $stats['water_excluded_categories']);
        $this->assertEquals(1.5, $stats['co2_uncovered_weight_kg']);
        $this->assertEquals(1.5, $stats['water_uncovered_weight_kg']);

        // Category breakdown separates weights and impacts accurately per stored category
        $this->assertEquals(2.0, $stats['category_breakdown']['Main Courses']['weight_kg']);
        $this->assertEquals(7.0, $stats['category_breakdown']['Main Courses']['co2_prevented_kg']);
        $this->assertEquals(3600, $stats['category_breakdown']['Main Courses']['water_saved_liters']);
        $this->assertEquals(1.5, $stats['category_breakdown']['Combos & Platters']['weight_kg']);
        $this->assertNull($stats['category_breakdown']['Combos & Platters']['co2_prevented_kg']);
        $this->assertNull($stats['category_breakdown']['Combos & Platters']['water_saved_liters']);
        $this->assertEquals(2.0, $stats['category_breakdown']['Desserts & Bakery']['weight_kg']);
        $this->assertEquals(3.8, $stats['category_breakdown']['Desserts & Bakery']['co2_prevented_kg']);
        $this->assertEquals(3216, $stats['category_breakdown']['Desserts & Bakery']['water_saved_liters']);

        // 2. Same food rescued by BOTH consumer and NGO counts each completed transaction once without double counting,
        //    and prompt's exact Main Courses 0.5 kg * 4 = 2.0 kg example calculates 7.0 kg CO2e & 3600 litres cleanly.
        Reservation::query()->delete();
        FoodRequest::query()->delete();

        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $biryani->id,
            'quantity' => 4,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subHour(),
            'completed_at' => now(),
        ]);
        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $biryani->id,
            'quantity' => 2,
            'status' => FoodRequest::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        $dualStats = $this->get(route('sustainability.index'))->assertStatus(200)->viewData('stats');
        $this->assertEquals(3.0, $dualStats['food_waste_reduced_kg']); // (4 + 2) * 0.5 kg
        $this->assertEquals(10.5, $dualStats['co2_prevented']); // 3.0 * 3.5
        $this->assertEquals(5400, $dualStats['water_saved']); // 3.0 * 1800
        $this->assertFalse($dualStats['co2_is_partial']);
    }

    public function test_sustainability_dashboard_handles_zero_completed_and_unavailable_only_categories_safely(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $ngo = User::factory()->create(['role' => 'ngo']);

        // Case A: Zero completed transactions -> 0.0 kg CO2e and 0 litres
        $emptyRes = $this->get(route('sustainability.index'));
        $emptyRes->assertStatus(200)
            ->assertSee('0.0')
            ->assertSee('kg CO₂e')
            ->assertSee('litres');
        $emptyStats = $emptyRes->viewData('stats');
        $this->assertEquals(0.0, $emptyStats['food_waste_reduced_kg']);
        $this->assertEquals(0.0, $emptyStats['co2_prevented']);
        $this->assertSame(0, $emptyStats['water_saved']);

        // Case B: Completed rescues exclusively in an unavailable-factor category -> Unavailable without fabrication
        $combo = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Party Platter',
            'category' => 'Combos & Platters',
            'quantity' => 10,
            'approximate_weight' => 0.75,
            'price' => 0,
            'expiration_time' => now()->addDay(),
            'pickup_window' => '12:00 PM - 5:00 PM',
            'donation_status' => true,
        ]);

        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $combo->id,
            'quantity' => 2,
            'status' => FoodRequest::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        $unavailableRes = $this->get(route('sustainability.index'));
        $unavailableRes->assertStatus(200)
            ->assertSee('Unavailable')
            ->assertSee('Factors unavailable for: Combos &amp; Platters', false);
        $unavailableStats = $unavailableRes->viewData('stats');
        $this->assertEquals(1.5, $unavailableStats['food_waste_reduced_kg']);
        $this->assertNull($unavailableStats['co2_prevented']);
        $this->assertNull($unavailableStats['water_saved']);
    }
}
