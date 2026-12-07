<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\FoodRequest;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeploymentReadinessStageOneFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_food_placeholder_asset_exists_and_is_valid_png(): void
    {
        $path = public_path('images/default-food.png');
        $this->assertFileExists($path);

        $header = file_get_contents($path, false, null, 0, 8);
        $this->assertSame("\x89PNG\r\n\x1a\n", $header);
    }

    public function test_cloudinary_local_and_default_food_image_urls_render_correctly_across_all_views(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider', 'name' => 'Cloud Bistro']);
        $consumer = User::factory()->create(['role' => 'consumer', 'name' => 'Cloud Consumer']);
        $ngo = User::factory()->create(['role' => 'ngo', 'name' => 'Cloud NGO']);

        $cloudinaryUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v101/food-images/pizza.png';
        $localPath = 'food-images/local-pasta.jpg';

        $cloudFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Cloud Pizza',
            'category' => 'Fast Foods',
            'quantity' => 10,
            'approximate_weight' => 0.8,
            'price' => 220,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 8:00 PM',
            'donation_status' => false,
            'image' => $cloudinaryUrl,
        ]);

        $cloudDonation = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Cloud Donation Bread',
            'category' => 'Desserts & Bakery',
            'quantity' => 10,
            'approximate_weight' => 0.6,
            'price' => 0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 8:00 PM',
            'donation_status' => true,
            'image' => $cloudinaryUrl,
        ]);

        $localFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Local Pasta',
            'category' => 'Main Courses',
            'quantity' => 5,
            'approximate_weight' => 0.5,
            'price' => 150,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 8:00 PM',
            'donation_status' => false,
            'image' => $localPath,
        ]);

        $noImageFood = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'No Image Soup',
            'category' => 'Main Courses',
            'quantity' => 4,
            'approximate_weight' => 0.4,
            'price' => 90,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '10:00 AM - 8:00 PM',
            'donation_status' => false,
            'image' => null,
        ]);

        // Favorites SSR grid
        $consumer->favoriteFoods()->attach([$cloudFood->id, $localFood->id, $noImageFood->id]);
        $favRes = $this->actingAs($consumer)->get(route('favorites.index'));
        $favRes->assertStatus(200)
            ->assertSee($cloudinaryUrl, false)
            ->assertSee('storage/' . $localPath, false)
            ->assertSee('images/default-food.png', false)
            ->assertDontSee('storage/' . $cloudinaryUrl, false);

        // Provider dashboard
        $provDash = $this->actingAs($provider)->get(route('provider.dashboard'));
        $provDash->assertStatus(200)
            ->assertSee('src="' . $cloudinaryUrl . '"', false)
            ->assertSee('storage/' . $localPath, false)
            ->assertDontSee('storage/' . $cloudinaryUrl, false);

        // Consumer reservations & history dashboard + Provider reservations (with both reservation & NGO request)
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $cloudFood->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_APPROVED,
            'reserved_at' => now(),
        ]);
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $localFood->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_PENDING_APPROVAL,
            'reserved_at' => now(),
        ]);
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $noImageFood->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_PENDING_APPROVAL,
            'reserved_at' => now(),
        ]);

        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $cloudDonation->id,
            'quantity' => 2,
            'status' => FoodRequest::STATUS_PENDING,
            'pending_lock_key' => $ngo->id . ':' . $cloudDonation->id,
        ]);

        $this->actingAs($consumer)->get(route('reservations.index'))
            ->assertStatus(200)
            ->assertSee('src="' . $cloudinaryUrl . '"', false)
            ->assertSee('storage/' . $localPath, false)
            ->assertDontSee('storage/' . $cloudinaryUrl, false);

        $this->actingAs($consumer)->get(route('reservations.history_dashboard'))
            ->assertStatus(200)
            ->assertSee('src="' . $cloudinaryUrl . '"', false)
            ->assertSee('storage/' . $localPath, false)
            ->assertDontSee('storage/' . $cloudinaryUrl, false);

        $this->actingAs($ngo)->get(route('food-requests.index'))
            ->assertStatus(200)
            ->assertSee('src="' . $cloudinaryUrl . '"', false)
            ->assertDontSee('storage/' . $cloudinaryUrl, false);

        $this->actingAs($provider)->get(route('provider.reservations'))
            ->assertStatus(200)
            ->assertSee('src="' . $cloudinaryUrl . '"', false)
            ->assertSee('storage/' . $localPath, false)
            ->assertDontSee('storage/' . $cloudinaryUrl, false);
    }

    public function test_reservations_indexes_allow_repeat_reservations_and_migrations_rollback_cleanly(): void
    {
        // Standalone FK indexes exist and unique_active_reservation is absent
        $this->assertTrue(Schema::hasIndex('reservations', ['user_id']) || Schema::hasIndex('reservations', 'reservations_user_id_idx'));
        $this->assertTrue(Schema::hasIndex('reservations', ['food_id']) || Schema::hasIndex('reservations', 'reservations_food_id_idx'));
        $this->assertFalse(Schema::hasIndex('reservations', 'unique_active_reservation'));

        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $food = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Repeat Friendly Bowl',
            'category' => 'Main Courses',
            'quantity' => 10,
            'approximate_weight' => 0.5,
            'price' => 100,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '9:00 AM - 9:00 PM',
            'donation_status' => false,
        ]);

        // Repeat historical and active reservations for same consumer + food succeed
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subDay(),
            'completed_at' => now()->subHours(12),
        ]);
        Reservation::create([
            'user_id' => $consumer->id,
            'food_id' => $food->id,
            'quantity' => 1,
            'status' => Reservation::STATUS_COMPLETED,
            'reserved_at' => now()->subHours(6),
            'completed_at' => now()->subHours(2),
        ]);
        $this->assertSame(2, Reservation::where('user_id', $consumer->id)->where('food_id', $food->id)->count());

        // Rollback and re-run the modified migrations cleanly inside isolated test DB
        Artisan::call('migrate:rollback', ['--step' => 7]);
        $this->assertSame(0, Artisan::call('migrate'));
        $this->assertTrue(Schema::hasColumn('reservations', 'stock_deducted'));
        $this->assertTrue(Schema::hasColumn('food_requests', 'pickup_schedule_status'));
        $this->assertFalse(Schema::hasIndex('reservations', 'unique_active_reservation'));
    }
}
