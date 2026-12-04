<?php

namespace App\Http\Controllers;

use App\Models\Food;
use App\Services\ActivityLogger;
use App\Services\CloudinaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProviderDashboardController extends Controller
{
    /**
     * Display Food Provider Management Dashboard.
     */
    public function index()
    {
        $user = auth()->user();
        $listings = Food::where('user_id', $user->id)
            ->latest()
            ->get();

        $ngoRequests = \App\Models\FoodRequest::whereHas('food', fn($q) => $q->where('user_id', $user->id))
            ->with(['food', 'user'])
            ->latest()
            ->get();

        $incomingReservations = \App\Models\Reservation::whereHas('food', fn($q) => $q->where('user_id', $user->id))
            ->with(['food', 'user'])
            ->latest('reserved_at')
            ->get();

        $reviews = $user->reviewsReceived()
            ->with(['user', 'food'])
            ->latest()
            ->get();

        $stats = [
            'total' => $listings->count(),
            'active' => $listings->filter(fn($f) => $f->quantity > 0 && $f->expiration_time > now())->count(),
            'expired' => $listings->filter(fn($f) => $f->expiration_time <= now())->count(),
            'out_of_stock' => $listings->filter(fn($f) => $f->quantity == 0)->count(),
            'ngo_requests_total' => $ngoRequests->count(),
            'ngo_requests_pending' => $ngoRequests->where('status', \App\Models\FoodRequest::STATUS_PENDING)->count(),
            'reservations_total' => $incomingReservations->count(),
            'reservations_active' => $incomingReservations->whereIn('status', \App\Models\Reservation::ACTIVE_STATUSES)->count(),
            'average_rating' => $user->average_rating,
            'reviews_count' => $user->reviews_count,
        ];

        return view('provider.dashboard', compact('listings', 'stats', 'ngoRequests', 'incomingReservations', 'reviews'));
    }

    /**
     * Show reviews received on the logged-in food provider's listings.
     */
    public function reviews()
    {
        $user = auth()->user();

        $reviews = $user->reviewsReceived()
            ->with(['user', 'food'])
            ->latest()
            ->get();

        $stats = [
            'average_rating' => $user->average_rating,
            'reviews_count' => $user->reviews_count,
        ];

        return view('provider.reviews', compact('reviews', 'stats'));
    }

    /**
     * Show form to create a new food listing.
     */
    public function create()
    {
        return view('provider.create');
    }

    /**
     * Store new food listing from Provider Dashboard.
     */
    public function store(Request $request)
    {
        // Sanitize donation_status boolean input
        $request->merge([
            'donation_status' => filter_var($request->input('donation_status'), FILTER_VALIDATE_BOOLEAN)
        ]);

        $validated = $request->validate([
            'food_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => ['required', 'string', Rule::in(Food::CATEGORIES)],
            'quantity' => 'required|integer|min:1',
            'approximate_weight' => 'required|numeric|gt:0|max:99999.999',
            'price' => 'required|numeric|min:0',
            'expiration_time' => 'required|date',
            'pickup_start_time' => 'required|date_format:H:i',
            'pickup_end_time' => 'required|date_format:H:i|after:pickup_start_time',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'donation_status' => 'required|boolean',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ], [
            'category.in' => 'Please select a valid food category.',
            'approximate_weight.gt' => 'The approximate weight must be greater than zero.',
            'pickup_end_time.after' => 'The last pickup time must be later than the starting pickup time.',
        ]);

        $startFormatted = \Carbon\Carbon::parse($validated['pickup_start_time'])->format('g:i A');
        $endFormatted = \Carbon\Carbon::parse($validated['pickup_end_time'])->format('g:i A');
        $validated['pickup_window'] = "{$startFormatted} – {$endFormatted}";

        $validated['user_id'] = auth()->id();

        if ($request->hasFile('image')) {
            $cloudinaryService = app(CloudinaryService::class);
            $cloudinaryUrl = $cloudinaryService->upload($request->file('image'));
            if ($cloudinaryUrl) {
                $validated['image'] = $cloudinaryUrl;
            } else {
                $path = $request->file('image')->store('food-images', 'public');
                $validated['image'] = $path;
            }
        }

        // If donation, set price to 0
        if ($validated['donation_status']) {
            $validated['price'] = 0;
        }

        $food = Food::create($validated);

        ActivityLogger::log(
            actor: auth()->user(),
            logName: 'food',
            event: 'food.created',
            description: "Created food listing: {$food->food_name}",
            subject: $food,
            attributes: $food->only(['food_name', 'category', 'quantity', 'approximate_weight', 'price', 'donation_status', 'pickup_window']),
            subjectTitle: $food->food_name,
            subjectTypeLabel: 'Food Listing'
        );

        return redirect()->route('provider.dashboard')
            ->with('success', 'Food listing published successfully!');
    }

    /**
     * Update food listing.
     */
    public function update(Request $request, Food $food)
    {
        if ($food->user_id !== auth()->id() && !auth()->user()->isAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $request->merge([
            'donation_status' => filter_var($request->input('donation_status'), FILTER_VALIDATE_BOOLEAN)
        ]);

        $validated = $request->validate([
            'food_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => ['required', 'string', Rule::in(Food::CATEGORIES)],
            'quantity' => 'required|integer|min:0',
            'approximate_weight' => 'required|numeric|gt:0|max:99999.999',
            'price' => 'required|numeric|min:0',
            'expiration_time' => 'required|date',
            'pickup_start_time' => 'required|date_format:H:i',
            'pickup_end_time' => 'required|date_format:H:i|after:pickup_start_time',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'donation_status' => 'required|boolean',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ], [
            'category.in' => 'Please select a valid food category.',
            'approximate_weight.gt' => 'The approximate weight must be greater than zero.',
            'pickup_end_time.after' => 'The last pickup time must be later than the starting pickup time.',
        ]);

        $startFormatted = \Carbon\Carbon::parse($validated['pickup_start_time'])->format('g:i A');
        $endFormatted = \Carbon\Carbon::parse($validated['pickup_end_time'])->format('g:i A');
        $validated['pickup_window'] = "{$startFormatted} – {$endFormatted}";

        if ($request->hasFile('image')) {
            $cloudinaryService = app(CloudinaryService::class);
            if ($food->image) {
                if (str_starts_with($food->image, 'http://') || str_starts_with($food->image, 'https://')) {
                    $cloudinaryService->deleteByUrl($food->image);
                } elseif (Storage::disk('public')->exists($food->image)) {
                    Storage::disk('public')->delete($food->image);
                }
            }

            $cloudinaryUrl = $cloudinaryService->upload($request->file('image'));
            if ($cloudinaryUrl) {
                $validated['image'] = $cloudinaryUrl;
            } else {
                $path = $request->file('image')->store('food-images', 'public');
                $validated['image'] = $path;
            }
        }

        if ($validated['donation_status']) {
            $validated['price'] = 0;
        }

        $oldSnapshot = $food->only(['food_name', 'description', 'category', 'quantity', 'approximate_weight', 'price', 'donation_status', 'pickup_window']);

        $food->update($validated);

        $newSnapshot = $food->only(['food_name', 'description', 'category', 'quantity', 'approximate_weight', 'price', 'donation_status', 'pickup_window']);
        $changedOld = [];
        $changedNew = [];
        foreach ($newSnapshot as $key => $value) {
            if (($oldSnapshot[$key] ?? null) != $value) {
                $changedOld[$key] = $oldSnapshot[$key] ?? null;
                $changedNew[$key] = $value;
            }
        }

        ActivityLogger::log(
            actor: auth()->user(),
            logName: 'food',
            event: 'food.updated',
            description: "Updated food listing: {$food->food_name}",
            subject: $food,
            old: $changedOld,
            attributes: $changedNew,
            subjectTitle: $food->food_name,
            subjectTypeLabel: 'Food Listing'
        );

        return redirect()->route('provider.dashboard')
            ->with('success', 'Food listing updated successfully!');
    }

    /**
     * Delete food listing.
     */
    public function destroy(Food $food)
    {
        if ($food->user_id !== auth()->id() && !auth()->user()->isAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        if ($food->image) {
            if (str_starts_with($food->image, 'http://') || str_starts_with($food->image, 'https://')) {
                app(CloudinaryService::class)->deleteByUrl($food->image);
            } elseif (Storage::disk('public')->exists($food->image)) {
                Storage::disk('public')->delete($food->image);
            }
        }

        $deletedFood = clone $food;
        $deletedAttrs = $food->only(['food_name', 'category', 'quantity', 'approximate_weight', 'price', 'donation_status']);

        $food->delete();

        ActivityLogger::log(
            actor: auth()->user(),
            logName: 'food',
            event: 'food.deleted',
            description: "Deleted food listing: {$deletedFood->food_name}",
            subject: $deletedFood,
            old: $deletedAttrs,
            subjectTitle: $deletedFood->food_name,
            subjectTypeLabel: 'Food Listing'
        );

        return redirect()->route('provider.dashboard')
            ->with('success', 'Food listing deleted successfully.');
    }
}
