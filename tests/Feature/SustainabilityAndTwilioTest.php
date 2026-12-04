<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\FoodRequest;
use App\Models\Reservation;
use App\Models\User;
use App\Services\TwilioSmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SustainabilityAndTwilioTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test guests can publicly view the sustainability dashboard.
     */
    public function test_guest_can_view_public_sustainability_dashboard()
    {
        $response = $this->get('/sustainability');
        $response->assertStatus(200);
    }

    /**
     * Test authenticated user can access sustainability dashboard and statistics are correct.
     */
    public function test_user_can_view_sustainability_dashboard()
    {
        $user = User::factory()->create(['role' => 'consumer']);
        $provider = User::factory()->create(['role' => 'food_provider']);
        $ngo = User::factory()->create(['role' => 'ngo']);

        // Create completed food reservation transaction
        $food1 = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Pizza Slice',
            'category' => 'Fast Foods',
            'quantity' => 10,
            'approximate_weight' => 0.5,
            'price' => 120.0,
            'expiration_time' => now()->addDays(2),
            'pickup_window' => '4:00 PM - 7:00 PM',
            'donation_status' => false,
        ]);

        $reservation = Reservation::create([
            'user_id' => $user->id,
            'food_id' => $food1->id,
            'quantity' => 4,
            'status' => Reservation::STATUS_COMPLETED,
            'completed_at' => now(),
            'reserved_at' => now()->subHour(),
        ]);

        // Create approved NGO donation food request transaction
        $food2 = Food::create([
            'user_id' => $provider->id,
            'food_name' => 'Vegetable Curry Box',
            'category' => 'Main Courses',
            'quantity' => 15,
            'approximate_weight' => 0.5,
            'price' => 0.0,
            'expiration_time' => now()->addDays(1),
            'pickup_window' => '6:00 PM - 8:00 PM',
            'donation_status' => true,
        ]);

        $ngoRequest = FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $food2->id,
            'quantity' => 6,
            'status' => FoodRequest::STATUS_COMPLETED,
            'approved_at' => now()->subHour(),
            'completed_at' => now(),
        ]);

        // Uncollected / non-completed NGO requests must NOT be counted as rescued donations
        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $food2->id,
            'quantity' => 5,
            'status' => FoodRequest::STATUS_APPROVED,
            'approved_at' => now(),
        ]);
        FoodRequest::create([
            'user_id' => $ngo->id,
            'food_id' => $food2->id,
            'quantity' => 3,
            'status' => FoodRequest::STATUS_PENDING,
        ]);

        // Access dashboard
        $response = $this->actingAs($user)->get('/sustainability');

        $response->assertStatus(200);
        $response->assertViewHas('stats');
        
        $stats = $response->viewData('stats');

        // Verify calculations:
        // total_meals_rescued = 4 (completed reservation) + 6 (completed request) = 10
        $this->assertEquals(10, $stats['total_meals_rescued']);

        // food_waste_reduced_kg = (4 * 0.5) + (6 * 0.5) = 5.0 kg from stored listing weights
        $this->assertEquals(5.0, $stats['food_waste_reduced_kg']);

        // Fast Foods (2.0 kg * 4.5 = 9.0) + Main Courses (3.0 kg * 3.5 = 10.5) = 19.5 kg CO2e
        $this->assertEquals(19.5, $stats['co2_prevented']);
        // Fast Foods (2.0 kg * 1700 = 3400) + Main Courses (3.0 kg * 1800 = 5400) = 8800 litres
        $this->assertEquals(8800, $stats['water_saved']);
        $this->assertFalse($stats['co2_is_partial']);
        $this->assertFalse($stats['water_is_partial']);
        $response->assertSee('kg CO₂e')->assertSee('litres');

        // community_members = 2 (consumer $user, and ngo $ngo)
        $this->assertEquals(2, $stats['community_members']);
    }

    /**
     * Test Twilio SMS service configuration toggles.
     */
    public function test_twilio_sms_service_deactivates_when_disabled()
    {
        config(['twilio.enabled' => false]);
        
        $smsService = new TwilioSmsService();
        $sent = $smsService->sendSms('+8801700000000', 'Test message');
        
        $this->assertFalse($sent);
    }

    /**
     * Test pickup reminder Artisan command runs successfully.
     */
    public function test_pickup_reminders_command_executes()
    {
        // Assert no error is thrown when running the reminders command
        $exitCode = Artisan::call('app:send-pickup-reminders');
        $this->assertEquals(0, $exitCode);
    }
}
