<?php
use App\Http\Controllers\FoodController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Public read-only food browsing and search endpoints
Route::get('foods/search', [FoodController::class, 'search'])->name('foods.search');
Route::get('foods', [FoodController::class, 'index'])->name('foods.index');
Route::get('foods/{food}', [FoodController::class, 'show'])->name('foods.show');

// Authenticated Food Provider / Admin mutation endpoints
Route::middleware(['auth:sanctum', 'role:food_provider,admin'])->group(function () {
    Route::post('foods', [FoodController::class, 'store'])->name('foods.store');
    Route::match(['put', 'patch'], 'foods/{food}', [FoodController::class, 'update'])->name('foods.update');
    Route::delete('foods/{food}', [FoodController::class, 'destroy'])->name('foods.destroy');
});
