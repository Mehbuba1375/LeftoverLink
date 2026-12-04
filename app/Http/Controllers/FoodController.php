<?php

namespace App\Http\Controllers;

use App\Models\Food;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class FoodController extends Controller
{
    /**
     * Display all available food listings.
     */
    public function index()
    {
        return response()->json(Food::available()->with('user:id,name,phone')->latest()->get());
    }

    /**
     * Search endpoint for food items.
     */
    public function search(Request $request)
    {
        $query = Food::available()->with('user:id,name,phone');

        if ($request->filled('food_name')) {
            $query->where('food_name', 'like', '%' . $request->food_name . '%');
        }

        if ($request->filled('provider_name')) {
            $search = $request->provider_name;
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%');
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('donation_status')) {
            $query->where('donation_status', filter_var($request->donation_status, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('min_price')) {
            $query->where('price', '>=', $request->min_price);
        }

        if ($request->filled('max_price')) {
            $query->where('price', '<=', $request->max_price);
        }

        return response()->json($query->get());
    }

    /**
     * Store a new food listing.
     */
    public function store(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }
        if (!$user->isProvider() && !$user->isAdmin()) {
            return response()->json(['message' => 'Only food providers or administrators can create food listings.'], 403);
        }

        $validated = $request->validate([
            'food_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => ['required', 'string', Rule::in(Food::CATEGORIES)],
            'quantity' => 'required|integer|min:1',
            'approximate_weight' => 'required|numeric|gt:0|max:99999.999',
            'price' => 'required|numeric|min:0',
            'expiration_time' => 'required|date|after:now',
            'pickup_start_time' => 'nullable|date_format:H:i',
            'pickup_end_time' => 'nullable|date_format:H:i|after:pickup_start_time',
            'pickup_window' => 'nullable|string|max:255',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'donation_status' => 'required|boolean',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ], [
            'category.in' => 'Please select a valid food category.',
            'approximate_weight.gt' => 'The approximate weight must be greater than zero.',
        ]);

        if (!empty($validated['pickup_start_time']) && !empty($validated['pickup_end_time'])) {
            $startFormatted = \Carbon\Carbon::parse($validated['pickup_start_time'])->format('g:i A');
            $endFormatted = \Carbon\Carbon::parse($validated['pickup_end_time'])->format('g:i A');
            $validated['pickup_window'] = "{$startFormatted} – {$endFormatted}";
        }

        $validated['user_id'] = $user->id;

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('food-images', 'public');
            $validated['image'] = $path;
        }

        if ($validated['donation_status']) {
            $validated['price'] = 0;
        }

        $food = Food::create($validated);

        ActivityLogger::log(
            actor: $user,
            logName: 'food',
            event: 'food.created',
            description: "Created food listing: {$food->food_name}",
            subject: $food,
            attributes: $food->only(['food_name', 'category', 'quantity', 'approximate_weight', 'price', 'donation_status', 'pickup_window']),
            subjectTitle: $food->food_name,
            subjectTypeLabel: 'Food Listing'
        );

        return response()->json([
            'message' => 'Food listing created successfully.',
            'data' => $food->load('user:id,name')
        ], 201);
    }

    /**
     * Display single food item.
     */
    public function show($id)
    {
        $food = Food::with('user:id,name,phone,address')->find($id);

        if (!$food) {
            return response()->json(['message' => 'Food not found.'], 404);
        }

        return response()->json($food);
    }

    /**
     * Update food item.
     */
    public function update(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $food = Food::find($id);

        if (!$food) {
            return response()->json(['message' => 'Food not found.'], 404);
        }

        if (!$user->isProvider() && !$user->isAdmin()) {
            return response()->json(['message' => 'Unauthorized action.'], 403);
        }

        if ((int) $food->user_id !== (int) $user->id && !$user->isAdmin()) {
            return response()->json(['message' => 'Unauthorized action.'], 403);
        }

        $validated = $request->validate([
            'food_name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'category' => ['sometimes', 'required', 'string', Rule::in(Food::CATEGORIES)],
            'quantity' => 'sometimes|required|integer|min:0',
            'approximate_weight' => 'sometimes|required|numeric|gt:0|max:99999.999',
            'price' => 'sometimes|required|numeric|min:0',
            'expiration_time' => 'sometimes|required|date',
            'pickup_window' => 'sometimes|required|string|max:255',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'donation_status' => 'sometimes|required|boolean',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ], [
            'category.in' => 'Please select a valid food category.',
            'approximate_weight.gt' => 'The approximate weight must be greater than zero.',
        ]);

        if ($request->hasFile('image')) {
            if ($food->image && Storage::disk('public')->exists($food->image)) {
                Storage::disk('public')->delete($food->image);
            }
            $path = $request->file('image')->store('food-images', 'public');
            $validated['image'] = $path;
        }

        if (isset($validated['donation_status']) && $validated['donation_status']) {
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
            actor: $user,
            logName: 'food',
            event: 'food.updated',
            description: "Updated food listing: {$food->food_name}",
            subject: $food,
            old: $changedOld,
            attributes: $changedNew,
            subjectTitle: $food->food_name,
            subjectTypeLabel: 'Food Listing'
        );

        return response()->json([
            'message' => 'Food updated successfully.',
            'data' => $food
        ]);
    }

    /**
     * Delete food item.
     */
    public function destroy($id)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $food = Food::find($id);

        if (!$food) {
            return response()->json(['message' => 'Food not found.'], 404);
        }

        if (!$user->isProvider() && !$user->isAdmin()) {
            return response()->json(['message' => 'Unauthorized action.'], 403);
        }

        if ((int) $food->user_id !== (int) $user->id && !$user->isAdmin()) {
            return response()->json(['message' => 'Unauthorized action.'], 403);
        }

        if ($food->image && Storage::disk('public')->exists($food->image)) {
            Storage::disk('public')->delete($food->image);
        }

        $deletedFood = clone $food;
        $deletedAttrs = $food->only(['food_name', 'category', 'quantity', 'approximate_weight', 'price', 'donation_status']);

        $food->delete();

        ActivityLogger::log(
            actor: $user,
            logName: 'food',
            event: 'food.deleted',
            description: "Deleted food listing: {$deletedFood->food_name}",
            subject: $deletedFood,
            old: $deletedAttrs,
            subjectTitle: $deletedFood->food_name,
            subjectTypeLabel: 'Food Listing'
        );

        return response()->json(['message' => 'Food deleted successfully.']);
    }
}