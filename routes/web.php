<?php

use App\Http\Controllers\AdminActivityLogController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\FcmTokenController;
use App\Http\Controllers\FoodRequestController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProviderDashboardController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SustainabilityController;
use Illuminate\Support\Facades\Route;

// Public SSLCommerz Payment Gateway Callback Routes
Route::post('/payment/success', [PaymentController::class, 'success'])->name('payment.success');
Route::post('/payment/fail', [PaymentController::class, 'fail'])->name('payment.fail');
Route::post('/payment/cancel', [PaymentController::class, 'cancel'])->name('payment.cancel');
Route::post('/payment/ipn', [PaymentController::class, 'ipn'])->name('payment.ipn');
Route::get('/payment/mock-gateway/{tran_id}', [PaymentController::class, 'mockGateway'])->name('payment.mock_gateway');

// Public Marketplace Routes
Route::get('/', [MarketplaceController::class, 'index'])->name('home');
Route::get('/marketplace', [MarketplaceController::class, 'index'])->name('marketplace.index');
Route::get('/donations', [MarketplaceController::class, 'donations'])->name('donations.index');
Route::get('/marketplace/api/search', [MarketplaceController::class, 'searchApi'])->name('marketplace.api.search');
Route::get('/marketplace/api/providers/{provider}', [MarketplaceController::class, 'providerProfile'])->whereNumber('provider')->name('marketplace.api.provider');

// Sustainability Dashboard — Module 3 (SM OMER AZAM) — Public, no auth required
Route::get('/sustainability', [SustainabilityController::class, 'index'])->name('sustainability.index');

// Toggle Favorite (Handles guest redirect internally if unauthenticated)
Route::post('/favorites/toggle/{food}', [FavoriteController::class, 'toggle'])->name('favorites.toggle');

// Guest Auth Routes
Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

// Authenticated Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // In-App Notifications (Bell Dropdown)
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

    // Firebase Cloud Messaging (Browser Device Token Management)
    Route::get('/fcm/public-config', [FcmTokenController::class, 'publicConfig'])->name('fcm.public-config');
    Route::post('/fcm/tokens', [FcmTokenController::class, 'store'])->name('fcm.tokens.store');
    Route::delete('/fcm/tokens', [FcmTokenController::class, 'destroy'])->name('fcm.tokens.destroy');

    // Favorites Page
    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');

    // NGO Food Request Routes
    Route::get('/food-requests', [FoodRequestController::class, 'index'])
        ->middleware('role:ngo,admin')
        ->name('food-requests.index');
    Route::post('/foods/{food}/request', [FoodRequestController::class, 'store'])->name('food-requests.store');
    Route::match(['post', 'patch'], '/food-requests/{foodRequest}/approve', [FoodRequestController::class, 'approve'])->name('food-requests.approve');
    Route::match(['post', 'patch'], '/food-requests/{foodRequest}/reject', [FoodRequestController::class, 'reject'])->name('food-requests.reject');
    Route::match(['post', 'patch'], '/food-requests/{foodRequest}/adjust-schedule', [FoodRequestController::class, 'adjustSchedule'])->name('food-requests.adjust-schedule');
    Route::match(['post', 'patch'], '/food-requests/{foodRequest}/accept-schedule', [FoodRequestController::class, 'acceptSchedule'])->name('food-requests.accept-schedule');
    Route::match(['post', 'patch'], '/food-requests/{foodRequest}/ready', [FoodRequestController::class, 'markReadyForPickup'])->name('food-requests.ready');
    Route::match(['post', 'patch'], '/food-requests/{foodRequest}/complete', [FoodRequestController::class, 'complete'])->name('food-requests.complete');
    Route::match(['post', 'patch'], '/food-requests/{foodRequest}/cancel', [FoodRequestController::class, 'cancel'])->name('food-requests.cancel');

    // Reservation Management Routes
    Route::get('/reservations', [ReservationController::class, 'consumerHistory'])->name('reservations.index');
    Route::post('/foods/{food}/reserve', [ReservationController::class, 'store'])->name('reservations.store');
    Route::match(['post', 'patch'], '/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->name('reservations.cancel');
    Route::match(['post', 'patch'], '/reservations/{reservation}/approve', [ReservationController::class, 'approve'])->name('reservations.approve');
    Route::match(['post', 'patch'], '/reservations/{reservation}/reject', [ReservationController::class, 'reject'])->name('reservations.reject');
    Route::match(['post', 'patch'], '/reservations/{reservation}/ready', [ReservationController::class, 'markReadyForPickup'])->name('reservations.ready');
    Route::match(['post', 'patch'], '/reservations/{reservation}/complete', [ReservationController::class, 'complete'])->name('reservations.complete');
    Route::match(['post', 'patch'], '/reservations/{reservation}/provider-cancel', [ReservationController::class, 'providerCancel'])->name('reservations.provider-cancel');
    Route::match(['post', 'patch'], '/reservations/{reservation}/approve-schedule', [ReservationController::class, 'approveSchedule'])->name('reservations.approve-schedule');
    Route::match(['post', 'patch'], '/reservations/{reservation}/adjust-schedule', [ReservationController::class, 'adjustSchedule'])->name('reservations.adjust-schedule');
    Route::match(['post', 'patch'], '/reservations/{reservation}/accept-schedule', [ReservationController::class, 'acceptSchedule'])->name('reservations.accept-schedule');
    Route::match(['post', 'patch'], '/reservations/{reservation}/cash-on-delivery', [ReservationController::class, 'selectCashOnDelivery'])->name('reservations.select-cod');

    // Online SSLCommerz Payment Routes
    Route::post('/payment/initiate', [PaymentController::class, 'initiate'])->name('payment.initiate');
    Route::post('/payment/pay-reservation/{reservation}', [PaymentController::class, 'payReservation'])->name('payment.pay_reservation');

    // Review Submission
    Route::post('/foods/{food}/reviews', [ReviewController::class, 'store'])->name('reviews.store');

    // Profile Management
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('/profile/info', [ProfileController::class, 'updateInfo'])->name('profile.updateInfo');
    Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.updatePassword');

    // Food Provider Routes
    Route::middleware('role:food_provider,admin')->prefix('provider')->name('provider.')->group(function () {
        Route::get('/dashboard', [ProviderDashboardController::class, 'index'])->name('dashboard');
        Route::get('/reservations', [ReservationController::class, 'providerReservations'])->name('reservations');
        Route::get('/reviews', [ProviderDashboardController::class, 'reviews'])->name('reviews');
        Route::get('/listings/create', [ProviderDashboardController::class, 'create'])->name('listings.create');
        Route::post('/listings', [ProviderDashboardController::class, 'store'])->name('listings.store');
        Route::put('/listings/{food}', [ProviderDashboardController::class, 'update'])->name('listings.update');
        Route::delete('/listings/{food}', [ProviderDashboardController::class, 'destroy'])->name('listings.destroy');
    });

    // Admin Routes
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/activity-logs', [AdminActivityLogController::class, 'index'])->name('activity-logs.index');
    });
});
