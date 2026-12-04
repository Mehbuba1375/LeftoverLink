<?php

namespace App\Http\Controllers;

use App\Models\Food;
use App\Models\FoodRequest;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Http\Request;

class SustainabilityController extends Controller
{
    /**
     * Display the Sustainability Dashboard with platform impact statistics.
     *
     * Shows total meals rescued, food waste reduced, estimated environmental
     * impact based on completed food transactions, and monthly trends.
     */
    public function index()
    {
        // ─── Core Metrics ───────────────────────────────────────

        // Total completed reservations (successful consumer pickups)
        $completedReservations = Reservation::with('food')
            ->where('status', Reservation::STATUS_COMPLETED)
            ->get();
        $completedCount = $completedReservations->count();
        $completedQuantity = $completedReservations->sum('quantity');

        // Total completed NGO food requests (confirmed donated food collections)
        $completedNgoRequests = FoodRequest::with('food')
            ->where('status', FoodRequest::STATUS_COMPLETED)
            ->get();
        $completedNgoCount = $completedNgoRequests->count();
        $completedNgoQuantity = $completedNgoRequests->sum('quantity');

        // Total meals rescued = completed reservation quantities + completed NGO donation quantities
        $totalMealsRescued = $completedQuantity + $completedNgoQuantity;

        // Accumulate measured rescued food weight strictly by category from completed transactions
        $categoryTotals = [];
        $missingWeightExcludedCount = 0;
        $missingWeightExcludedQuantity = 0;

        foreach ([$completedReservations, $completedNgoRequests] as $transactions) {
            foreach ($transactions as $transaction) {
                $food = $transaction->food;

                if (!$food || $food->approximate_weight === null || (float) $food->approximate_weight <= 0) {
                    $missingWeightExcludedCount++;
                    $missingWeightExcludedQuantity += (int) $transaction->quantity;
                    continue;
                }

                $category = trim((string) $food->category) !== '' ? $food->category : 'Uncategorized';
                $transactionWeightKg = (float) $food->approximate_weight * (int) $transaction->quantity;

                if (!isset($categoryTotals[$category])) {
                    $categoryTotals[$category] = [
                        'weight_kg' => 0.0,
                        'quantity' => 0,
                        'transactions' => 0,
                    ];
                }

                $categoryTotals[$category]['weight_kg'] += $transactionWeightKg;
                $categoryTotals[$category]['quantity'] += (int) $transaction->quantity;
                $categoryTotals[$category]['transactions']++;
            }
        }

        // Compute category-by-category sustainability metrics before summing overall totals
        $factorMap = config('sustainability.category_factors', []);
        $hasAnyConfiguredCo2Factor = collect($factorMap)->contains(
            fn($cfg) => isset($cfg['co2_kg_per_kg']) && is_numeric($cfg['co2_kg_per_kg'])
        );
        $hasAnyConfiguredWaterFactor = collect($factorMap)->contains(
            fn($cfg) => isset($cfg['water_liters_per_kg']) && is_numeric($cfg['water_liters_per_kg'])
        );

        $foodWasteReducedKg = 0.0;
        $totalCo2Prevented = 0.0;
        $totalWaterSaved = 0.0;
        $co2UncoveredWeightKg = 0.0;
        $waterUncoveredWeightKg = 0.0;
        $co2ExcludedCategories = [];
        $waterExcludedCategories = [];
        $hasRescuedCategoryWithCo2 = false;
        $hasRescuedCategoryWithWater = false;
        $categoryBreakdown = [];

        foreach ($categoryTotals as $category => $totals) {
            $categoryWeightRaw = $totals['weight_kg'];
            $categoryWeightKg = round($categoryWeightRaw, 3);
            $foodWasteReducedKg += $categoryWeightRaw;

            $factors = $factorMap[$category] ?? null;
            $co2Factor = ($factors && isset($factors['co2_kg_per_kg']) && is_numeric($factors['co2_kg_per_kg']))
                ? (float) $factors['co2_kg_per_kg']
                : null;
            $waterFactor = ($factors && isset($factors['water_liters_per_kg']) && is_numeric($factors['water_liters_per_kg']))
                ? (float) $factors['water_liters_per_kg']
                : null;

            $categoryCo2 = null;
            if ($co2Factor !== null) {
                $rawCategoryCo2 = $categoryWeightRaw * $co2Factor;
                $categoryCo2 = round($rawCategoryCo2, 3);
                $totalCo2Prevented += $rawCategoryCo2;
                $hasRescuedCategoryWithCo2 = true;
            } else {
                $co2UncoveredWeightKg += $categoryWeightRaw;
                $co2ExcludedCategories[] = $category;
            }

            $categoryWater = null;
            if ($waterFactor !== null) {
                $rawCategoryWater = $categoryWeightRaw * $waterFactor;
                $categoryWater = round($rawCategoryWater, 1);
                $totalWaterSaved += $rawCategoryWater;
                $hasRescuedCategoryWithWater = true;
            } else {
                $waterUncoveredWeightKg += $categoryWeightRaw;
                $waterExcludedCategories[] = $category;
            }

            $categoryBreakdown[$category] = [
                'category' => $category,
                'weight_kg' => $categoryWeightKg,
                'quantity' => $totals['quantity'],
                'transactions' => $totals['transactions'],
                'co2_kg_per_kg' => $co2Factor,
                'water_liters_per_kg' => $waterFactor,
                'co2_prevented_kg' => $categoryCo2,
                'water_saved_liters' => $categoryWater,
                'factor_status' => $factors['status'] ?? 'unavailable',
                'source' => $factors['source'] ?? null,
            ];
        }

        $foodWasteReducedKg = round($foodWasteReducedKg, 3);

        $co2Prevented = $foodWasteReducedKg > 0
            ? ($hasRescuedCategoryWithCo2 ? round($totalCo2Prevented, 2) : null)
            : ($hasAnyConfiguredCo2Factor ? 0.0 : null);

        $waterSaved = $foodWasteReducedKg > 0
            ? ($hasRescuedCategoryWithWater ? (int) round($totalWaterSaved) : null)
            : ($hasAnyConfiguredWaterFactor ? 0 : null);

        // Community members served (unique consumers + NGOs with completed transactions)
        $consumerIds = $completedReservations->pluck('user_id')->unique();
        $ngoIds = $completedNgoRequests->pluck('user_id')->unique();
        $communityMembers = $consumerIds->merge($ngoIds)->unique()->count();

        // Active food providers (providers with at least one active listing)
        $activeProviders = Food::available()
            ->distinct('user_id')
            ->count('user_id');

        // Total participating NGOs (distinct registered users with role 'ngo')
        $participatingNgos = User::where('role', 'ngo')->count();

        // Total transactions
        $totalTransactions = $completedCount + $completedNgoCount;

        // ─── Monthly Trends (Last 6 Months) ─────────────────────

        $monthlyData = [];
        $currentMonthStart = now()->startOfMonth();
        for ($i = 5; $i >= 0; $i--) {
            $monthStart = $currentMonthStart->copy()->subMonths($i)->startOfMonth();
            $monthEnd = $monthStart->copy()->endOfMonth();
            $monthLabel = $monthStart->format('M Y');

            $monthReservations = Reservation::where('status', Reservation::STATUS_COMPLETED)
                ->whereBetween('completed_at', [$monthStart, $monthEnd])
                ->sum('quantity');

            $monthRequests = FoodRequest::where('status', FoodRequest::STATUS_COMPLETED)
                ->whereBetween('completed_at', [$monthStart, $monthEnd])
                ->sum('quantity');

            $monthlyData[] = [
                'label' => $monthLabel,
                'short_label' => $monthStart->format('M'),
                'meals' => (int) ($monthReservations + $monthRequests),
            ];
        }

        $maxMonthlyMeals = max(array_column($monthlyData, 'meals') ?: [1]);

        // ─── Pass to View ───────────────────────────────────────

        $stats = [
            'total_meals_rescued' => $totalMealsRescued,
            'food_waste_reduced_kg' => $foodWasteReducedKg,
            'co2_prevented' => $co2Prevented,
            'water_saved' => $waterSaved,
            'missing_weight_excluded_count' => $missingWeightExcludedCount,
            'missing_weight_excluded_quantity' => $missingWeightExcludedQuantity,
            'co2_uncovered_weight_kg' => round($co2UncoveredWeightKg, 3),
            'water_uncovered_weight_kg' => round($waterUncoveredWeightKg, 3),
            'co2_is_partial' => $hasRescuedCategoryWithCo2 && !empty($co2ExcludedCategories),
            'water_is_partial' => $hasRescuedCategoryWithWater && !empty($waterExcludedCategories),
            'co2_excluded_categories' => $co2ExcludedCategories,
            'water_excluded_categories' => $waterExcludedCategories,
            'category_breakdown' => $categoryBreakdown,
            'community_members' => $communityMembers,
            'active_providers' => $activeProviders,
            'participating_ngos' => $participatingNgos,
            'total_transactions' => $totalTransactions,
            'completed_pickups' => $completedCount,
            'ngo_donations' => $completedNgoCount,
        ];

        return view('sustainability.dashboard', compact('stats', 'monthlyData', 'maxMonthlyMeals'));
    }
}
