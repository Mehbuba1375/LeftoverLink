<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TopbarControlsVisibilityAndProfileTest extends TestCase
{
    use RefreshDatabase;

    private function assertGlobalControlsHiddenWithReservedSpace($response): void
    {
        $response->assertStatus(200)
            ->assertSee('flex-1 flex items-center gap-2 sm:gap-3 min-w-[280px] min-h-[42px]', false)
            ->assertSee('aria-hidden="true"', false)
            ->assertDontSee('Search food by name or provider...')
            ->assertDontSee('$store.marketplace.showFilterDrawer', false)
            ->assertDontSee('aria-label="Sort food listings"', false)
            ->assertDontSee('Sort: Newest First');
    }

    private function assertGlobalControlsVisible($response): void
    {
        $response->assertStatus(200)
            ->assertSee('Search food by name or provider...')
            ->assertSee('$store.marketplace.showFilterDrawer', false)
            ->assertSee('aria-label="Sort food listings"', false)
            ->assertSee('Sort: Newest First')
            ->assertSee('Nearest Listings');
    }

    public function test_global_search_filter_and_sort_are_hidden_only_on_the_nine_specified_pages_and_space_is_reserved(): void
    {
        $provider = User::factory()->create(['role' => 'food_provider']);
        $consumer = User::factory()->create(['role' => 'consumer']);
        $ngo = User::factory()->create(['role' => 'ngo']);

        // 1. Add Food
        $this->assertGlobalControlsHiddenWithReservedSpace(
            $this->actingAs($provider)->get(route('provider.dashboard'))
        );

        // 2. Reservations (Provider)
        $this->assertGlobalControlsHiddenWithReservedSpace(
            $this->actingAs($provider)->get(route('provider.reservations'))
        );

        // 3. Reviews (Provider)
        $this->assertGlobalControlsHiddenWithReservedSpace(
            $this->actingAs($provider)->get(route('provider.reviews'))
        );

        // 4. Reservation History (Consumer)
        $this->assertGlobalControlsHiddenWithReservedSpace(
            $this->actingAs($consumer)->get(route('reservations.history_dashboard'))
        );

        // 5. Sustainability
        $this->assertGlobalControlsHiddenWithReservedSpace(
            $this->get(route('sustainability.index'))
        );

        // 6. NGO Requests
        $this->assertGlobalControlsHiddenWithReservedSpace(
            $this->actingAs($ngo)->get(route('food-requests.index'))
        );

        // 7. Profile Settings (also verifies specified description removal)
        $profileRes = $this->actingAs($consumer)->get(route('profile.edit'));
        $this->assertGlobalControlsHiddenWithReservedSpace($profileRes);
        $profileRes->assertSee('Profile Settings')
            ->assertDontSee('Update personal details, upload profile picture, and change password')
            ->assertSee('Personal Information')
            ->assertSee('Upload Profile Picture')
            ->assertSee('Full Name');

        // Log out back to guest state before checking guest-only auth routes
        $this->post('/logout');

        // 8. Login page
        $this->assertGlobalControlsHiddenWithReservedSpace(
            $this->get(route('login'))
        );

        // 9. Register page
        $this->assertGlobalControlsHiddenWithReservedSpace(
            $this->get(route('register'))
        );
    }

    public function test_global_search_filter_and_sort_remain_visible_on_other_pages(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);

        $this->assertGlobalControlsVisible($this->get(route('home')));
        $this->assertGlobalControlsVisible($this->get(route('marketplace.index')));
        $this->assertGlobalControlsVisible($this->get(route('donations.index')));
        $this->assertGlobalControlsVisible($this->actingAs($consumer)->get(route('favorites.index')));
    }
}
