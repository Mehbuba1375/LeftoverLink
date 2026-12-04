<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use App\Models\Food;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    /**
     * Display logged in consumer's favorite food listings.
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        
        $favoriteFoods = $user->favoriteFoods()
            ->with(['user:id,name,address'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->latest('favorites.created_at')
            ->get();

        return view('favorites.index', compact('favoriteFoods'));
    }

    /**
     * Toggle favorite status for a food listing.
     */
    public function toggle(Request $request, Food $food)
    {
        if (!auth()->check()) {
            if ($request->wantsJson()) {
                return response()->json(['message' => 'Please log in to save favorites.', 'redirect' => route('login')], 401);
            }
            return redirect()->route('login');
        }

        $userId = auth()->id();
        $favorite = Favorite::where('user_id', $userId)->where('food_id', $food->id)->first();

        if ($favorite) {
            $favorite->delete();
            $isFavorited = false;
            $message = 'Removed from Favorites.';

            ActivityLogger::log(
                actor: auth()->user(),
                logName: 'favorite',
                event: 'favorite.removed',
                description: "Removed {$food->food_name} from favorites",
                subject: $food,
                context: ['food_id' => $food->id],
                subjectTitle: $food->food_name,
                subjectTypeLabel: 'Food Listing'
            );
        } else {
            Favorite::create([
                'user_id' => $userId,
                'food_id' => $food->id,
            ]);
            $isFavorited = true;
            $message = 'Added to Favorites.';

            ActivityLogger::log(
                actor: auth()->user(),
                logName: 'favorite',
                event: 'favorite.added',
                description: "Added {$food->food_name} to favorites",
                subject: $food,
                context: ['food_id' => $food->id],
                subjectTitle: $food->food_name,
                subjectTypeLabel: 'Food Listing'
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'is_favorited' => $isFavorited,
                'message' => $message,
                'food_id' => $food->id,
            ]);
        }

        return back()->with('success', $message);
    }
}
