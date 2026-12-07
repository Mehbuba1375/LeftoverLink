<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\User;
use App\Services\CloudinaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiFoodCloudinaryTest extends TestCase
{
    use RefreshDatabase;

    private function fakePng(string $name = 'dish.png'): UploadedFile
    {
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent($name, $pngBytes);
    }

    private function configureCloudinary(): void
    {
        config([
            'services.cloudinary.cloud_name' => 'demo-cloud',
            'services.cloudinary.api_key' => '123456789',
            'services.cloudinary.api_secret' => 'test-cloudinary-secret',
            'services.cloudinary.upload_preset' => 'leftoverlink',
        ]);
    }

    private function clearCloudinaryConfig(): void
    {
        config([
            'services.cloudinary.cloud_name' => null,
            'services.cloudinary.api_key' => null,
            'services.cloudinary.api_secret' => null,
            'services.cloudinary.upload_preset' => null,
        ]);

        // Isolate from real .env CLOUDINARY_* values by binding an unconfigured instance in the test container.
        $this->app->instance(CloudinaryService::class, new class extends CloudinaryService
        {
            public function __construct()
            {
                $this->cloudName = '';
                $this->apiKey = '';
                $this->apiSecret = '';
                $this->uploadPreset = '';
                $this->enabled = false;
            }
        });
    }

    private function makeProvider(): User
    {
        return User::factory()->create([
            'role' => 'food_provider',
            'name' => 'API Provider',
        ]);
    }

    private function makeFood(User $provider, array $overrides = []): Food
    {
        return Food::create(array_merge([
            'user_id' => $provider->id,
            'food_name' => 'Surplus Rice Bowl',
            'description' => 'Fresh surplus meal box',
            'category' => 'Main Courses',
            'quantity' => 5,
            'approximate_weight' => 0.5,
            'price' => 140.00,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '4:00 PM - 7:00 PM',
            'donation_status' => false,
            'image' => null,
        ], $overrides));
    }

    public function test_cloudinary_configured_store_saves_https_url_and_does_not_store_locally(): void
    {
        Storage::fake('public');
        $this->configureCloudinary();

        $expectedUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v3001/food-images/api-dish.png';

        Http::fake([
            '*/image/upload*' => Http::response([
                'secure_url' => $expectedUrl,
            ], 200),
        ]);

        $provider = $this->makeProvider();
        Sanctum::actingAs($provider);

        $response = $this->postJson('/api/foods', [
            'food_name' => 'Cloudinary API Biryani',
            'description' => 'Fresh chicken biryani',
            'category' => 'Main Courses',
            'quantity' => 6,
            'approximate_weight' => 0.8,
            'price' => 180,
            'expiration_time' => now()->addDays(2)->toDateTimeString(),
            'pickup_window' => '5:00 PM - 8:00 PM',
            'donation_status' => 0,
            'image' => $this->fakePng('biryani.png'),
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'message',
                'data' => ['id', 'user_id', 'food_name', 'image', 'user' => ['id', 'name']],
            ])
            ->assertJsonPath('message', 'Food listing created successfully.')
            ->assertJsonPath('data.food_name', 'Cloudinary API Biryani')
            ->assertJsonPath('data.image', $expectedUrl);

        $food = Food::latest('id')->firstOrFail();
        $this->assertSame($expectedUrl, $food->image);
        $this->assertSame($expectedUrl, $food->image_url);
        $this->assertEmpty(Storage::disk('public')->allFiles('food-images'));
    }

    public function test_cloudinary_configured_failed_store_returns_502_and_does_not_create_food_record(): void
    {
        Storage::fake('public');
        $this->configureCloudinary();

        Http::fake([
            '*/image/upload*' => Http::response(['error' => ['message' => 'Cloudinary down']], 500),
        ]);

        $provider = $this->makeProvider();
        Sanctum::actingAs($provider);

        $response = $this->postJson('/api/foods', [
            'food_name' => 'Failed Upload Pasta',
            'category' => 'Main Courses',
            'quantity' => 3,
            'approximate_weight' => 0.4,
            'price' => 100,
            'expiration_time' => now()->addDays(2)->toDateTimeString(),
            'pickup_window' => '4:00 PM - 7:00 PM',
            'donation_status' => 0,
            'image' => $this->fakePng('pasta.png'),
        ]);

        $response->assertStatus(502)
            ->assertJsonPath('message', 'Unable to upload food image right now. Please try again.');

        $this->assertStringNotContainsString('test-cloudinary-secret', $response->getContent());
        $this->assertDatabaseCount('foods', 0);
        $this->assertEmpty(Storage::disk('public')->allFiles('food-images'));
    }

    public function test_cloudinary_configured_update_replaces_url_and_deletes_old_cloudinary_image(): void
    {
        Storage::fake('public');
        $this->configureCloudinary();

        $oldUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v3001/food-images/old_dish.png';
        $newUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v3002/food-images/new_dish.png';
        $deletedPublicIds = [];

        Http::fake(function ($request) use ($newUrl, &$deletedPublicIds) {
            if (str_contains($request->url(), '/image/upload')) {
                return Http::response(['secure_url' => $newUrl], 200);
            }
            if (str_contains($request->url(), '/image/destroy')) {
                $deletedPublicIds[] = $request['public_id'] ?? null;

                return Http::response(['result' => 'ok'], 200);
            }

            return Http::response([], 404);
        });

        $provider = $this->makeProvider();
        $food = $this->makeFood($provider, ['image' => $oldUrl]);

        Sanctum::actingAs($provider);

        $response = $this->putJson("/api/foods/{$food->id}", [
            'food_name' => 'Updated Dish',
            'image' => $this->fakePng('new_dish.png'),
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('message', 'Food updated successfully.')
            ->assertJsonPath('data.food_name', 'Updated Dish')
            ->assertJsonPath('data.image', $newUrl);

        $this->assertSame($newUrl, $food->fresh()->image);
        $this->assertSame(['food-images/old_dish'], $deletedPublicIds);
        $this->assertEmpty(Storage::disk('public')->allFiles('food-images'));
    }

    public function test_cloudinary_configured_failed_update_preserves_existing_image_and_returns_502(): void
    {
        Storage::fake('public');
        $this->configureCloudinary();

        $existingUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v3001/food-images/keep_me.png';
        $destroyCalled = false;

        Http::fake(function ($request) use (&$destroyCalled) {
            if (str_contains($request->url(), '/image/upload')) {
                return Http::response(['error' => ['message' => 'Upload timeout']], 503);
            }
            if (str_contains($request->url(), '/image/destroy')) {
                $destroyCalled = true;

                return Http::response(['result' => 'ok'], 200);
            }

            return Http::response([], 404);
        });

        $provider = $this->makeProvider();
        $food = $this->makeFood($provider, ['food_name' => 'Original Dish', 'image' => $existingUrl]);

        Sanctum::actingAs($provider);

        $response = $this->putJson("/api/foods/{$food->id}", [
            'food_name' => 'Should Not Save',
            'image' => $this->fakePng('broken.png'),
        ]);

        $response->assertStatus(502)
            ->assertJsonPath('message', 'Unable to upload food image right now. Your previous food image has been preserved.');

        $this->assertFalse($destroyCalled);
        $this->assertSame($existingUrl, $food->fresh()->image);
        $this->assertSame('Original Dish', $food->fresh()->food_name);
        $this->assertEmpty(Storage::disk('public')->allFiles('food-images'));
    }

    public function test_update_without_replacement_image_preserves_existing_image(): void
    {
        $this->configureCloudinary();
        Http::fake();

        $existingUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v3001/food-images/stable.png';
        $provider = $this->makeProvider();
        $food = $this->makeFood($provider, ['image' => $existingUrl]);

        Sanctum::actingAs($provider);

        $response = $this->patchJson("/api/foods/{$food->id}", [
            'food_name' => 'Renamed Without Image',
            'quantity' => 9,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('message', 'Food updated successfully.')
            ->assertJsonPath('data.food_name', 'Renamed Without Image')
            ->assertJsonPath('data.image', $existingUrl);

        Http::assertNothingSent();
        $this->assertSame($existingUrl, $food->fresh()->image);
    }

    public function test_update_deletes_legacy_local_image_after_successful_cloudinary_replacement(): void
    {
        Storage::fake('public');
        $this->configureCloudinary();

        $legacyPath = $this->fakePng('legacy.jpg')->store('food-images', 'public');
        Storage::disk('public')->assertExists($legacyPath);

        $newUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v3005/food-images/migrated.png';
        $destroyCalled = false;

        Http::fake(function ($request) use ($newUrl, &$destroyCalled) {
            if (str_contains($request->url(), '/image/upload')) {
                return Http::response(['secure_url' => $newUrl], 200);
            }
            if (str_contains($request->url(), '/image/destroy')) {
                $destroyCalled = true;
            }

            return Http::response([], 404);
        });

        $provider = $this->makeProvider();
        $food = $this->makeFood($provider, ['image' => $legacyPath]);

        Sanctum::actingAs($provider);

        $response = $this->putJson("/api/foods/{$food->id}", [
            'image' => $this->fakePng('migrated.png'),
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.image', $newUrl);

        $this->assertFalse($destroyCalled);
        Storage::disk('public')->assertMissing($legacyPath);
        $this->assertSame($newUrl, $food->fresh()->image);
    }

    public function test_destroy_handles_cloudinary_url_without_touching_local_disk(): void
    {
        Storage::fake('public');
        $this->configureCloudinary();

        $cloudinaryUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v3009/food-images/delete_me.png';
        $deletedPublicIds = [];

        Http::fake(function ($request) use (&$deletedPublicIds) {
            if (str_contains($request->url(), '/image/destroy')) {
                $deletedPublicIds[] = $request['public_id'] ?? null;

                return Http::response(['result' => 'ok'], 200);
            }

            return Http::response([], 404);
        });

        $provider = $this->makeProvider();
        $food = $this->makeFood($provider, ['image' => $cloudinaryUrl]);

        Sanctum::actingAs($provider);

        $response = $this->deleteJson("/api/foods/{$food->id}");

        $response->assertStatus(200)
            ->assertExactJson(['message' => 'Food deleted successfully.']);

        $this->assertDatabaseMissing('foods', ['id' => $food->id]);
        $this->assertSame(['food-images/delete_me'], $deletedPublicIds);
    }

    public function test_destroy_handles_legacy_local_path_without_calling_cloudinary_destroy(): void
    {
        Storage::fake('public');
        $this->configureCloudinary();

        $legacyPath = $this->fakePng('legacy-delete.jpg')->store('food-images', 'public');
        Storage::disk('public')->assertExists($legacyPath);

        Http::fake();

        $provider = $this->makeProvider();
        $food = $this->makeFood($provider, ['image' => $legacyPath]);

        Sanctum::actingAs($provider);

        $response = $this->deleteJson("/api/foods/{$food->id}");

        $response->assertStatus(200)
            ->assertExactJson(['message' => 'Food deleted successfully.']);

        $this->assertDatabaseMissing('foods', ['id' => $food->id]);
        Storage::disk('public')->assertMissing($legacyPath);
        Http::assertNothingSent();
    }

    public function test_cloudinary_unconfigured_store_and_update_use_local_public_storage(): void
    {
        Storage::fake('public');
        $this->clearCloudinaryConfig();
        Http::fake();

        $provider = $this->makeProvider();
        Sanctum::actingAs($provider);

        $storeRes = $this->postJson('/api/foods', [
            'food_name' => 'Local Dev Food',
            'category' => 'Main Courses',
            'quantity' => 4,
            'approximate_weight' => 0.5,
            'price' => 110,
            'expiration_time' => now()->addDays(2)->toDateTimeString(),
            'pickup_window' => '2:00 PM - 5:00 PM',
            'donation_status' => 0,
            'image' => $this->fakePng('local-first.png'),
        ]);

        $storeRes->assertStatus(201)
            ->assertJsonPath('message', 'Food listing created successfully.');

        $foodId = $storeRes->json('data.id');
        $firstLocalPath = $storeRes->json('data.image');
        $this->assertStringStartsWith('food-images/', $firstLocalPath);
        Storage::disk('public')->assertExists($firstLocalPath);

        $updateRes = $this->putJson("/api/foods/{$foodId}", [
            'image' => $this->fakePng('local-second.png'),
        ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('message', 'Food updated successfully.');

        $secondLocalPath = $updateRes->json('data.image');
        $this->assertNotSame($firstLocalPath, $secondLocalPath);
        $this->assertStringStartsWith('food-images/', $secondLocalPath);
        Storage::disk('public')->assertMissing($firstLocalPath);
        Storage::disk('public')->assertExists($secondLocalPath);
        Http::assertNothingSent();
    }

    public function test_update_cleans_up_new_cloudinary_image_best_effort_when_database_save_fails(): void
    {
        $this->configureCloudinary();

        $oldUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v3001/food-images/original_keep.png';
        $newUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v3010/food-images/orphan_candidate.png';
        $deletedPublicIds = [];

        Http::fake(function ($request) use ($newUrl, &$deletedPublicIds) {
            if (str_contains($request->url(), '/image/upload')) {
                return Http::response(['secure_url' => $newUrl], 200);
            }
            if (str_contains($request->url(), '/image/destroy')) {
                $deletedPublicIds[] = $request['public_id'] ?? null;

                return Http::response(['result' => 'ok'], 200);
            }

            return Http::response([], 404);
        });

        $provider = $this->makeProvider();
        $food = $this->makeFood($provider, ['image' => $oldUrl]);

        Sanctum::actingAs($provider);

        Food::updating(function () {
            throw new \RuntimeException('Simulated DB update error');
        });

        try {
            $response = $this->putJson("/api/foods/{$food->id}", [
                'image' => $this->fakePng('orphan.png'),
            ]);
        } finally {
            Food::flushEventListeners();
        }

        $response->assertStatus(500);
        $this->assertSame(['food-images/orphan_candidate'], $deletedPublicIds);
        $this->assertSame($oldUrl, $food->fresh()->image);
    }

    public function test_cloudinary_unconfigured_local_storage_failure_preserves_data_and_previous_image(): void
    {
        Storage::fake('public');
        $this->clearCloudinaryConfig();
        Http::fake();

        $existingPath = $this->fakePng('existing-local.png')->store('food-images', 'public');
        Storage::disk('public')->assertExists($existingPath);

        $failingDisk = \Mockery::mock(Storage::disk('public'))->makePartial();
        $failingDisk->shouldReceive('putFileAs')->andReturn(false);
        $failingDisk->shouldNotReceive('delete');
        Storage::set('public', $failingDisk);

        $provider = $this->makeProvider();
        Sanctum::actingAs($provider);

        $storeRes = $this->postJson('/api/foods', [
            'food_name' => 'Failed Local Store',
            'category' => 'Main Courses',
            'quantity' => 3,
            'approximate_weight' => 0.5,
            'price' => 120,
            'expiration_time' => now()->addDays(2)->toDateTimeString(),
            'pickup_window' => '3:00 PM - 6:00 PM',
            'donation_status' => 0,
            'image' => $this->fakePng('new-local.png'),
        ]);

        $storeRes->assertStatus(500)
            ->assertJsonPath('message', 'Unable to upload food image right now. Please try again.');
        $this->assertDatabaseCount('foods', 0);

        $food = $this->makeFood($provider, [
            'food_name' => 'Preserved Local Food',
            'image' => $existingPath,
        ]);

        $updateRes = $this->putJson("/api/foods/{$food->id}", [
            'food_name' => 'Should Not Update',
            'image' => $this->fakePng('failed-replacement.png'),
        ]);

        $updateRes->assertStatus(500)
            ->assertJsonPath('message', 'Unable to upload food image right now. Your previous food image has been preserved.');

        $this->assertSame($existingPath, $food->fresh()->image);
        $this->assertSame('Preserved Local Food', $food->fresh()->food_name);
        Storage::disk('public')->assertExists($existingPath);
        Http::assertNothingSent();
    }
}
