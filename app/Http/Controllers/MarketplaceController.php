<?php

namespace App\Http\Controllers;

use App\Models\Food;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class MarketplaceController extends Controller
{
    /**
     * Display Consumer Marketplace with search & multi-filtering.
     */
    public function index(Request $request)
    {
        $query = Food::available()
            ->with(['user:id,name,address'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews');

        $foods = $this->getFilteredPaginatedFoods($query, $request);

        $categories = Food::CATEGORIES;

        $providers = User::where('role', 'food_provider')->select('id', 'name')->get();
        $isDonationPage = false;

        $currentUser = auth()->check() && auth()->user()->latitude && auth()->user()->longitude ? [
            'id' => auth()->id(),
            'name' => auth()->user()->name,
            'latitude' => (float)auth()->user()->latitude,
            'longitude' => (float)auth()->user()->longitude,
        ] : null;

        $providerLocations = User::where('role', 'food_provider')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['id', 'name', 'latitude', 'longitude'])
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'latitude' => (float)$p->latitude,
                    'longitude' => (float)$p->longitude,
                ];
            })->values()->toArray();

        $userFavoriteIds = auth()->check() ? auth()->user()->favoriteFoods()->pluck('foods.id')->all() : [];
        $initialMarketplaceState = $this->buildInitialMarketplaceState($foods, $request, $userFavoriteIds, false);

        return view('marketplace.index', compact('foods', 'categories', 'providers', 'isDonationPage', 'currentUser', 'providerLocations', 'userFavoriteIds', 'initialMarketplaceState'));
    }

    /**
     * Display Available Donations page (Restricted strictly to donated listings).
     */
    public function donations(Request $request)
    {
        $request->merge(['is_donation_page' => '1', 'type' => 'donated']);

        $query = Food::available()
            ->where('donation_status', true)
            ->with(['user:id,name,address'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews');

        $foods = $this->getFilteredPaginatedFoods($query, $request);

        $categories = Food::CATEGORIES;

        $providers = User::where('role', 'food_provider')->select('id', 'name')->get();
        $isDonationPage = true;

        $currentUser = auth()->check() && auth()->user()->latitude && auth()->user()->longitude ? [
            'id' => auth()->id(),
            'name' => auth()->user()->name,
            'latitude' => (float)auth()->user()->latitude,
            'longitude' => (float)auth()->user()->longitude,
        ] : null;

        $providerLocations = User::where('role', 'food_provider')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['id', 'name', 'latitude', 'longitude'])
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'latitude' => (float)$p->latitude,
                    'longitude' => (float)$p->longitude,
                ];
            })->values()->toArray();

        $userFavoriteIds = auth()->check() ? auth()->user()->favoriteFoods()->pluck('foods.id')->all() : [];
        $initialMarketplaceState = $this->buildInitialMarketplaceState($foods, $request, $userFavoriteIds, true);

        return view('marketplace.index', compact('foods', 'categories', 'providers', 'isDonationPage', 'currentUser', 'providerLocations', 'userFavoriteIds', 'initialMarketplaceState'));
    }

    /**
     * Live search API for real-time dynamic filtering.
     */
    public function searchApi(Request $request)
    {
        if ($request->boolean('only_favorites')) {
            if (!auth()->check()) {
                return response()->json([
                    'count' => 0,
                    'total_favorites_count' => 0,
                    'data' => [],
                    'current_user' => null,
                    'providers' => [],
                ]);
            }
            $query = auth()->user()->favoriteFoods()->with(['user:id,name,phone,address'])->withAvg('reviews', 'rating')->withCount('reviews');
        } else {
            $query = Food::available()->with(['user:id,name,phone,address'])->withAvg('reviews', 'rating')->withCount('reviews');
        }

        $this->applyFilters($query, $request, skipSort: true);

        $sort = $request->input('sort', 'latest');
        $userCoords = $this->resolveUserCoordinates($request);
        $locationRequired = $sort === 'nearest' && $userCoords === null;

        if ($sort === 'nearest' && $userCoords !== null) {
            $foodCollection = $this->sortModelsByNearest(
                $query->get(),
                $userCoords['latitude'],
                $userCoords['longitude']
            );
        } else {
            $this->applySorting($query, $request, $sort === 'nearest' ? 'latest' : $sort);
            $foodCollection = $query->get();
        }

        $userFavoriteIds = auth()->check() ? auth()->user()->favoriteFoods()->pluck('foods.id')->toArray() : [];

        $foods = $foodCollection->map(fn($food) => $this->serializeFoodForMarketplace($food, $userFavoriteIds, $userCoords))->values();

        $currentUser = auth()->check() ? [
            'id' => auth()->id(),
            'name' => auth()->user()->name,
            'latitude' => auth()->user()->latitude ? (float)auth()->user()->latitude : null,
            'longitude' => auth()->user()->longitude ? (float)auth()->user()->longitude : null,
        ] : null;

        $providerLocations = User::where('role', 'food_provider')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['id', 'name', 'latitude', 'longitude'])
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'latitude' => (float)$p->latitude,
                    'longitude' => (float)$p->longitude,
                ];
            });

        return response()->json([
            'count' => $foods->count(),
            'total_favorites_count' => count($userFavoriteIds),
            'data' => $foods,
            'current_user' => $currentUser,
            'providers' => $providerLocations,
            'location_required' => $locationRequired,
        ]);
    }

    /**
     * Build immediate SSR hydration state when all matching foods fit on the initial page
     * so initial page render avoids a redundant /marketplace/api/search waterfall.
     */
    private function buildInitialMarketplaceState($foods, Request $request, array $userFavoriteIds, bool $isDonationPage): ?array
    {
        if (!($foods instanceof LengthAwarePaginator) || $foods->hasMorePages()) {
            return null;
        }

        if ($request->filled('search')
            || ($request->filled('category') && $request->input('category') !== 'all')
            || ($request->filled('provider_id') && $request->input('provider_id') !== 'all')
            || $request->filled('min_price')
            || $request->filled('max_price')
            || ($request->filled('sort') && $request->input('sort') !== 'latest')
            || (!$isDonationPage && $request->filled('type') && $request->input('type') !== 'all')
        ) {
            return null;
        }

        $userCoords = $this->resolveUserCoordinates($request);
        $serialized = $foods->getCollection()
            ->map(fn($food) => $this->serializeFoodForMarketplace($food, $userFavoriteIds, $userCoords))
            ->values()
            ->all();

        return [
            'path' => '/' . ltrim($request->path(), '/'),
            'count' => count($serialized),
            'data' => $serialized,
        ];
    }

    /**
     * Format a Food model into the marketplace card/modal payload cleanly without N+1 queries.
     */
    private function serializeFoodForMarketplace(Food $food, array $userFavoriteIds, ?array $userCoords): array
    {
        $lat = $this->isValidLatitude($food->latitude) ? (float) $food->latitude : null;
        $lng = $this->isValidLongitude($food->longitude) ? (float) $food->longitude : null;
        $distanceKm = ($userCoords !== null && $lat !== null && $lng !== null)
            ? round($this->haversineDistanceKm($userCoords['latitude'], $userCoords['longitude'], $lat, $lng), 2)
            : null;

        return [
            'id' => $food->id,
            'food_name' => $food->food_name,
            'description' => $food->description,
            'category' => $food->category,
            'quantity' => $food->quantity,
            'approximate_weight' => $food->approximate_weight !== null ? (float) $food->approximate_weight : null,
            'formatted_weight' => $food->formatted_approximate_weight,
            'price' => number_format($food->price, 2),
            'expiration_time' => $food->expiration_time ? $food->expiration_time->format('M d, Y h:i A') : null,
            'expiration_time_raw' => $food->expiration_time ? $food->expiration_time->toIso8601String() : null,
            'is_expired' => $food->expiration_time ? $food->expiration_time->isPast() : false,
            'pickup_window' => $food->pickup_window,
            'pickup_start_time' => $food->pickup_start_time ? \Carbon\Carbon::parse($food->pickup_start_time)->format('H:i') : null,
            'pickup_end_time' => $food->pickup_end_time ? \Carbon\Carbon::parse($food->pickup_end_time)->format('H:i') : null,
            'donation_status' => (bool)$food->donation_status,
            'image_url' => $food->image_url,
            'provider_name' => $food->user ? $food->user->name : 'Food Provider',
            'provider_address' => $food->user ? $food->user->address : null,
            'provider_id' => $food->user_id,
            'user_id' => $food->user_id,
            'average_rating' => $food->average_rating,
            'reviews_count' => $food->reviews_count,
            'is_favorited' => in_array($food->id, $userFavoriteIds),
            'latitude' => $lat,
            'longitude' => $lng,
            'distance_km' => $distanceKm,
        ];
    }

    /**
     * Public Food Provider profile summary, ratings, and active listings for the map modal.
     */
    public function providerProfile(Request $request, int $provider)
    {
        $providerUser = User::where('id', $provider)
            ->where('role', 'food_provider')
            ->first(['id', 'name', 'profile_photo', 'address', 'latitude', 'longitude']);

        if (!$providerUser) {
            return response()->json(['message' => 'Food provider not found.'], 404);
        }

        $reviewStats = $providerUser->reviewsReceived()
            ->selectRaw('COUNT(*) as reviews_count, AVG(reviews.rating) as average_rating')
            ->first();

        $reviewsCount = (int) ($reviewStats->reviews_count ?? 0);
        $averageRating = $reviewsCount > 0 ? round((float) $reviewStats->average_rating, 1) : 0.0;

        $listings = Food::where('user_id', $providerUser->id)
            ->available()
            ->latest()
            ->get()
            ->map(function (Food $food) {
                return [
                    'id' => $food->id,
                    'food_name' => $food->food_name,
                    'description' => $food->description,
                    'category' => $food->category,
                    'quantity' => (int) $food->quantity,
                    'approximate_weight' => $food->approximate_weight !== null ? (float) $food->approximate_weight : null,
                    'price' => number_format((float) $food->price, 2),
                    'expiration_time' => $food->expiration_time ? $food->expiration_time->format('M d, Y h:i A') : null,
                    'pickup_window' => $food->pickup_window,
                    'donation_status' => (bool) $food->donation_status,
                    'image_url' => $food->image_url,
                ];
            })->values();

        $userCoords = $this->resolveUserCoordinates($request);
        $pLat = $this->isValidLatitude($providerUser->latitude) ? (float) $providerUser->latitude : null;
        $pLng = $this->isValidLongitude($providerUser->longitude) ? (float) $providerUser->longitude : null;
        $distanceKm = ($userCoords !== null && $pLat !== null && $pLng !== null)
            ? round($this->haversineDistanceKm($userCoords['latitude'], $userCoords['longitude'], $pLat, $pLng), 1)
            : null;

        return response()->json([
            'provider' => [
                'id' => $providerUser->id,
                'name' => $providerUser->name,
                'profile_photo_url' => $providerUser->profile_photo ? asset('storage/' . $providerUser->profile_photo) : null,
                'address' => $providerUser->address,
                'latitude' => $pLat,
                'longitude' => $pLng,
                'average_rating' => $averageRating,
                'reviews_count' => $reviewsCount,
                'distance_km' => $distanceKm,
            ],
            'listings' => $listings,
        ]);
    }

    /**
     * Paginate matching foods while sorting the full filtered dataset first for nearest sorting.
     */
    private function getFilteredPaginatedFoods($query, Request $request, int $perPage = 12)
    {
        $this->applyFilters($query, $request, skipSort: true);

        $sort = $request->input('sort', 'latest');
        $userCoords = $this->resolveUserCoordinates($request);

        if ($sort === 'nearest' && $userCoords !== null) {
            $candidates = (clone $query)
                ->select('foods.id', 'foods.latitude', 'foods.longitude', 'foods.created_at')
                ->get();

            $sortedCandidates = $this->sortModelsByNearest(
                $candidates,
                $userCoords['latitude'],
                $userCoords['longitude']
            );

            $orderedIds = $sortedCandidates->pluck('id')->all();
            $total = count($orderedIds);
            $page = LengthAwarePaginator::resolveCurrentPage();
            $pageIds = array_slice($orderedIds, ($page - 1) * $perPage, $perPage);

            if (empty($pageIds)) {
                $items = collect();
            } else {
                $fetched = (clone $query)->whereIn('foods.id', $pageIds)->get()->keyBy('id');
                $items = collect($pageIds)->map(fn($id) => $fetched->get($id))->filter()->values();
            }

            return (new LengthAwarePaginator($items, $total, $perPage, $page, [
                'path' => $request->url(),
            ]))->withQueryString();
        }

        $this->applySorting($query, $request, $sort === 'nearest' ? 'latest' : $sort);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Private helper to apply search, filters, and optional sorting to query.
     */
    private function applyFilters($query, Request $request, bool $skipSort = false)
    {
        // Enforce donation_status = true if on donations page or type = donated
        if ($request->boolean('is_donation_page') || $request->type === 'donated') {
            $query->where('foods.donation_status', true);
        } elseif ($request->filled('type') && $request->type === 'discounted') {
            $query->where('foods.donation_status', false);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('foods.food_name', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($uq) use ($search) {
                      $uq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('category') && $request->category !== 'all') {
            $query->where('foods.category', $request->category);
        }

        if ($request->filled('min_price')) {
            $query->where('foods.price', '>=', $request->min_price);
        }

        if ($request->filled('max_price')) {
            $query->where('foods.price', '<=', $request->max_price);
        }

        if ($request->filled('provider_id') && $request->provider_id !== 'all') {
            $query->where('foods.user_id', $request->provider_id);
        }

        if (!$skipSort) {
            $this->applySorting($query, $request, $request->input('sort', 'latest'));
        }
    }

    /**
     * Apply SQL-based sorting for non-distance sort options.
     */
    private function applySorting($query, Request $request, string $sort): void
    {
        match ($sort) {
            'oldest' => $query->orderBy('foods.created_at', 'asc'),
            'price_low' => $query->orderBy('foods.price', 'asc'),
            'price_high' => $query->orderBy('foods.price', 'desc'),
            'expiring_soon' => $query->orderBy('foods.expiration_time', 'asc'),
            default => $request->boolean('only_favorites')
                ? $query->orderBy('favorites.created_at', 'desc')
                : $query->orderBy('foods.created_at', 'desc'),
        };
    }

    /**
     * Resolve user coordinates from request (browser geolocation) or saved user profile.
     * Never invents or hardcodes coordinates.
     */
    private function resolveUserCoordinates(Request $request): ?array
    {
        $reqLat = $request->input('user_lat');
        $reqLng = $request->input('user_lng');

        if ($this->isValidLatitude($reqLat) && $this->isValidLongitude($reqLng)) {
            return [
                'latitude' => (float) $reqLat,
                'longitude' => (float) $reqLng,
            ];
        }

        if (auth()->check()) {
            $user = auth()->user();
            if ($this->isValidLatitude($user->latitude) && $this->isValidLongitude($user->longitude)) {
                return [
                    'latitude' => (float) $user->latitude,
                    'longitude' => (float) $user->longitude,
                ];
            }
        }

        return null;
    }

    private function isValidLatitude($lat): bool
    {
        return $lat !== null && $lat !== '' && is_numeric($lat) && (float) $lat >= -90.0 && (float) $lat <= 90.0;
    }

    private function isValidLongitude($lng): bool
    {
        return $lng !== null && $lng !== '' && is_numeric($lng) && (float) $lng >= -180.0 && (float) $lng <= 180.0;
    }

    /**
     * Sort a collection of Food models by Haversine distance ascending,
     * placing listings with missing/invalid coordinates after valid ones.
     */
    private function sortModelsByNearest($models, float $userLat, float $userLng)
    {
        return $models->sort(function ($a, $b) use ($userLat, $userLng) {
            $aValid = $this->isValidLatitude($a->latitude) && $this->isValidLongitude($a->longitude);
            $bValid = $this->isValidLatitude($b->latitude) && $this->isValidLongitude($b->longitude);

            if ($aValid !== $bValid) {
                return $aValid ? -1 : 1;
            }

            if ($aValid && $bValid) {
                $distA = $this->haversineDistanceKm($userLat, $userLng, (float) $a->latitude, (float) $a->longitude);
                $distB = $this->haversineDistanceKm($userLat, $userLng, (float) $b->latitude, (float) $b->longitude);
                if (abs($distA - $distB) > 1e-9) {
                    return $distA <=> $distB;
                }
            }

            $timeA = $a->created_at ? $a->created_at->getTimestamp() : 0;
            $timeB = $b->created_at ? $b->created_at->getTimestamp() : 0;
            if ($timeA !== $timeB) {
                return $timeB <=> $timeA;
            }

            return $b->id <=> $a->id;
        })->values();
    }

    /**
     * Calculate great-circle distance in kilometers using the Haversine formula.
     */
    private function haversineDistanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return $earthRadiusKm * $c;
    }
}
