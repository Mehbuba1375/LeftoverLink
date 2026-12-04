<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Unambiguous legacy category mappings to the 9 canonical food categories.
     *
     * Ambiguous categories (e.g. "Prepared Meals", "Cooked Meals",
     * "Groceries & Snacks", "Other") are intentionally excluded so records
     * are preserved without silently assigning an arbitrary category.
     */
    private const LEGACY_CATEGORY_MAP = [
        'Bakery & Pastries' => 'Desserts & Bakery',
        'Bakery' => 'Desserts & Bakery',
        'Dairy & Eggs' => 'Dairy & Refrigerated',
        'Produce' => 'Fresh Produce',
    ];

    private const CANONICAL_CATEGORIES = [
        'Desserts & Bakery',
        'Beverages',
        'Combos & Platters',
        'Main Courses',
        'Fast Foods',
        'Appetizers & Starters',
        'Fresh Produce',
        'Snacks & Confectionery',
        'Dairy & Refrigerated',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::LEGACY_CATEGORY_MAP as $legacyCategory => $newCategory) {
            DB::table('foods')
                ->where('category', $legacyCategory)
                ->update(['category' => $newCategory]);
        }

        // Safely detect and log any remaining unmappable/non-canonical categories without deleting or altering them.
        $unmappableRows = DB::table('foods')
            ->whereNotIn('category', self::CANONICAL_CATEGORIES)
            ->select('id', 'food_name', 'category')
            ->get();

        if ($unmappableRows->isNotEmpty()) {
            Log::warning('[CategoryMigration] Preserved unmappable legacy food categories for explicit review.', [
                'count' => $unmappableRows->count(),
                'records' => $unmappableRows->map(fn($row) => [
                    'id' => $row->id,
                    'food_name' => $row->food_name,
                    'category' => $row->category,
                ])->values()->all(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Reverse only 1-to-1 mapped categories safely.
        DB::table('foods')->where('category', 'Desserts & Bakery')->update(['category' => 'Bakery & Pastries']);
        DB::table('foods')->where('category', 'Dairy & Refrigerated')->update(['category' => 'Dairy & Eggs']);
    }
};
