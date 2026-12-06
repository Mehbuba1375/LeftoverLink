<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilePhotoCloudinaryTest extends TestCase
{
    use RefreshDatabase;

    private function fakePng(string $name = 'avatar.png'): UploadedFile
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

    public function test_consumer_provider_ngo_and_admin_can_upload_replace_and_display_profile_photos_via_cloudinary(): void
    {
        Storage::fake('public');
        $this->configureCloudinary();

        $uploadedCount = 0;
        $deletedPublicIds = [];

        Http::fake(function ($request) use (&$uploadedCount, &$deletedPublicIds) {
            if (str_contains($request->url(), '/image/upload')) {
                $uploadedCount++;

                return Http::response([
                    'secure_url' => "https://res.cloudinary.com/demo-cloud/image/upload/v100{$uploadedCount}/profile-photos/avatar_{$uploadedCount}.png",
                ], 200);
            }

            if (str_contains($request->url(), '/image/destroy')) {
                $deletedPublicIds[] = $request['public_id'] ?? null;

                return Http::response(['result' => 'ok'], 200);
            }

            return Http::response([], 404);
        });

        // 1. Consumer uploads a new profile picture -> stored on Cloudinary, not local disk
        $consumer = User::factory()->create(['role' => 'consumer', 'name' => 'Alice Consumer']);
        $this->actingAs($consumer)->post(route('profile.updateInfo'), [
            'name' => 'Alice Consumer',
            'email' => $consumer->email,
            'phone' => '01711111111',
            'profile_photo' => $this->fakePng('alice.png'),
        ])->assertSessionHas('success');

        $firstUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v1001/profile-photos/avatar_1.png';
        $this->assertSame($firstUrl, $consumer->fresh()->profile_photo);
        $this->assertEmpty(Storage::disk('public')->allFiles('profiles'));

        // Profile page, sidebar, and topbar display Cloudinary URL directly without /storage/ prefix
        $profilePage = $this->actingAs($consumer->fresh())->get(route('profile.edit'));
        $profilePage->assertStatus(200)
            ->assertSee('src="' . $firstUrl . '"', false)
            ->assertDontSee('storage/' . $firstUrl, false);

        $marketplacePage = $this->actingAs($consumer->fresh())->get(route('marketplace.index'));
        $marketplacePage->assertStatus(200)
            ->assertSee('src="' . $firstUrl . '"', false);

        // 2. Consumer replaces profile picture -> new uploaded first, old Cloudinary public_id cleaned up
        $otherConsumer = User::factory()->create([
            'role' => 'consumer',
            'profile_photo' => 'https://res.cloudinary.com/demo-cloud/image/upload/v999/profile-photos/other_user.png',
        ]);

        $this->actingAs($consumer->fresh())->post(route('profile.updateInfo'), [
            'name' => 'Alice Consumer',
            'email' => $consumer->email,
            'phone' => '01711111111',
            'profile_photo' => $this->fakePng('alice2.png'),
        ])->assertSessionHas('success');

        $secondUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v1002/profile-photos/avatar_2.png';
        $this->assertSame($secondUrl, $consumer->fresh()->profile_photo);
        $this->assertSame(['profile-photos/avatar_1'], $deletedPublicIds);
        $this->assertSame(
            'https://res.cloudinary.com/demo-cloud/image/upload/v999/profile-photos/other_user.png',
            $otherConsumer->fresh()->profile_photo
        );

        // 3. Non-photo profile update preserves existing Cloudinary photo
        $this->actingAs($consumer->fresh())->post(route('profile.updateInfo'), [
            'name' => 'Alice Updated',
            'email' => $consumer->email,
            'phone' => '01799999999',
            'address' => 'Banani, Dhaka',
        ])->assertSessionHas('success');

        $this->assertSame('Alice Updated', $consumer->fresh()->name);
        $this->assertSame('01799999999', $consumer->fresh()->phone);
        $this->assertSame($secondUrl, $consumer->fresh()->profile_photo);

        // 4. Food Provider uploads profile picture -> displays in profile & provider profile API popup
        $provider = User::factory()->create(['role' => 'food_provider', 'name' => 'Fresh Bakery']);
        $this->actingAs($provider)->post(route('profile.updateInfo'), [
            'name' => 'Fresh Bakery',
            'email' => $provider->email,
            'phone' => '01722222222',
            'profile_photo' => $this->fakePng('bakery.png'),
        ])->assertSessionHas('success');

        $providerUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v1003/profile-photos/avatar_3.png';
        $this->assertSame($providerUrl, $provider->fresh()->profile_photo);

        $this->getJson(route('marketplace.api.provider', $provider->id))
            ->assertStatus(200)
            ->assertJsonPath('provider.profile_photo_url', $providerUrl);

        // 5. NGO & Admin accounts can upload and display profile pictures
        $ngo = User::factory()->create(['role' => 'ngo', 'name' => 'Hope NGO']);
        $this->actingAs($ngo)->post(route('profile.updateInfo'), [
            'name' => 'Hope NGO',
            'email' => $ngo->email,
            'phone' => '01733333333',
            'profile_photo' => $this->fakePng('ngo.png'),
        ])->assertSessionHas('success');

        $ngoUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v1004/profile-photos/avatar_4.png';
        $this->actingAs($ngo->fresh())->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertSee('src="' . $ngoUrl . '"', false);

        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Site Admin']);
        $this->actingAs($admin)->post(route('profile.updateInfo'), [
            'name' => 'Site Admin',
            'email' => $admin->email,
            'phone' => '01744444444',
            'profile_photo' => $this->fakePng('admin.png'),
        ])->assertSessionHas('success');

        $adminUrl = 'https://res.cloudinary.com/demo-cloud/image/upload/v1005/profile-photos/avatar_5.png';
        $this->actingAs($admin->fresh())->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertSee('src="' . $adminUrl . '"', false);
    }

    public function test_cloudinary_upload_failure_preserves_existing_photo_and_legacy_local_and_default_avatars_work(): void
    {
        Storage::fake('public');
        $this->configureCloudinary();

        // Legacy locally stored photo still renders with asset('storage/...')
        $legacyProvider = User::factory()->create([
            'role' => 'food_provider',
            'name' => 'Legacy Bistro',
            'profile_photo' => 'profiles/legacy-avatar.png',
        ]);

        $this->actingAs($legacyProvider)->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertSee('storage/profiles/legacy-avatar.png', false);

        $this->getJson(route('marketplace.api.provider', $legacyProvider->id))
            ->assertStatus(200)
            ->assertJsonPath('provider.profile_photo_url', asset('storage/profiles/legacy-avatar.png'));

        // Account without a profile picture keeps default initial avatar behavior cleanly
        $noPhotoConsumer = User::factory()->create([
            'role' => 'consumer',
            'name' => 'Zara User',
            'profile_photo' => null,
        ]);

        $this->actingAs($noPhotoConsumer)->get(route('profile.edit'))
            ->assertStatus(200)
            ->assertDontSee('alt="Avatar"', false);

        // Simulated Cloudinary outage must NOT destroy or overwrite existing photo or leak secrets
        Http::fake([
            '*/image/upload*' => Http::response(['error' => ['message' => 'Simulated failure']], 500),
        ]);

        $res = $this->actingAs($legacyProvider)->post(route('profile.updateInfo'), [
            'name' => 'Legacy Bistro',
            'email' => $legacyProvider->email,
            'phone' => '01755555555',
            'profile_photo' => $this->fakePng('broken.png'),
        ]);

        $res->assertSessionHas('error');
        $this->assertStringNotContainsString('test-cloudinary-secret', (string) session('error'));
        $this->assertSame('profiles/legacy-avatar.png', $legacyProvider->fresh()->profile_photo);
        $this->assertEmpty(Storage::disk('public')->allFiles('profiles'));

        // Non-image upload rejected by validation
        $this->actingAs($noPhotoConsumer)->post(route('profile.updateInfo'), [
            'name' => 'Zara User',
            'email' => $noPhotoConsumer->email,
            'phone' => '01766666666',
            'profile_photo' => UploadedFile::fake()->create('script.txt', 10, 'text/plain'),
        ])->assertSessionHasErrors('profile_photo');
    }

    public function test_existing_food_image_cloudinary_upload_remains_unchanged(): void
    {
        $this->configureCloudinary();

        Http::fake([
            '*/image/upload*' => Http::response([
                'secure_url' => 'https://res.cloudinary.com/demo-cloud/image/upload/v2001/food-images/dish.png',
            ], 200),
        ]);

        $provider = User::factory()->create(['role' => 'food_provider']);

        $this->actingAs($provider)->post(route('provider.listings.store'), [
            'food_name' => 'Artisan Pasta',
            'category' => 'Main Courses',
            'quantity' => 3,
            'approximate_weight' => 0.75,
            'price' => 180,
            'expiration_time' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'pickup_start_time' => '10:00',
            'pickup_end_time' => '18:00',
            'donation_status' => false,
            'image' => $this->fakePng('dish.png'),
        ])->assertRedirect(route('provider.dashboard'));

        $food = Food::where('user_id', $provider->id)->latest('id')->firstOrFail();
        $this->assertSame('https://res.cloudinary.com/demo-cloud/image/upload/v2001/food-images/dish.png', $food->image);
        $this->assertSame('https://res.cloudinary.com/demo-cloud/image/upload/v2001/food-images/dish.png', $food->image_url);
    }
}
