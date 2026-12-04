<?php

use App\Models\Food;

return [
    /*
    |--------------------------------------------------------------------------
    | Category-Specific Environmental Conversion Factors
    |--------------------------------------------------------------------------
    |
    | Centralized lifecycle-assessment (LCA) conversion factors for the nine
    | LeftoverLink food categories.
    |
    | Units:
    |   - co2_kg_per_kg: kg CO2e prevented per kg of rescued food
    |   - water_liters_per_kg: litres of water saved per kg of rescued food
    |
    | Important Methodological Notes & Limitations:
    |   1. These values represent avoided upstream agricultural, processing,
    |      and retail cradle-to-market footprints based on established peer-
    |      reviewed and institutional LCA benchmarks (not direct real-time sensors).
    |   2. Food categories are broad (e.g., Main Courses spans plant-based and
    |      animal-protein dishes). Therefore each configured figure is a
    |      conservative representative category average, not an exact item measurement.
    |   3. Water factors consistently use Water Footprint Network global total
    |      virtual water averages (green + blue + grey water) where available.
    |   4. Categories that serve primarily as arbitrary menu-bundle or format
    |      groupings without reliable category-level LCA data ("Combos & Platters",
    |      "Appetizers & Starters") intentionally remain null ('unavailable')
    |      rather than fabricating values. Partial estimates clearly disclose
    |      excluded categories on the Sustainability Dashboard.
    |
    */
    'category_factors' => [
        'Desserts & Bakery' => [
            'co2_kg_per_kg' => 1.9,
            'co2_unit' => 'kg CO2e/kg',
            'water_liters_per_kg' => 1608,
            'water_unit' => 'litres/kg',
            'status' => 'configured',
            'source' => 'CO2e: WRAP / Clune et al. (2017) & Poore & Nemecek (2018) baked goods range (0.9–3.0 kg CO2e/kg). Water: Mekonnen & Hoekstra (2011), Water Footprint Network (wheat bread global average = 1,608 L/kg).',
            'notes' => 'Representative avoided upstream estimate: midpoint across standard bread (~1.2) and sweet baked pastries/cakes (~2.6) for CO2e; conservative wheat-bread water footprint baseline (high-butter/chocolate desserts can exceed this).',
        ],
        'Beverages' => [
            'co2_kg_per_kg' => 0.6,
            'co2_unit' => 'kg CO2e/kg',
            'water_liters_per_kg' => 675,
            'water_unit' => 'litres/kg',
            'status' => 'configured',
            'source' => 'CO2e: ADEME Agribalyse v3.2 ready-to-drink beverages (fruit juices 0.6–1.0; soft drinks 0.3–0.7 kg CO2e/kg). Water: Mekonnen & Hoekstra / Water Footprint Network (sweetened soft drinks ~350 L/kg; fruit juice ~1,000 L/kg).',
            'notes' => 'Representative avoided upstream estimate for ready-to-drink liquid beverages (~1 kg/L density assumption), averaging pure fruit juices and soft drinks. Excludes dry unbrewed coffee beans or tea leaves.',
        ],
        'Combos & Platters' => [
            'co2_kg_per_kg' => null,
            'co2_unit' => 'kg CO2e/kg',
            'water_liters_per_kg' => null,
            'water_unit' => 'litres/kg',
            'status' => 'unavailable',
            'source' => null,
            'notes' => 'Unavailable: bundle/platter menu format mixes heterogeneous items (e.g., meat, grains, sides, drinks) without fixed weight ratios; no defensible single LCA category factor exists.',
        ],
        'Main Courses' => [
            'co2_kg_per_kg' => 3.5,
            'co2_unit' => 'kg CO2e/kg',
            'water_liters_per_kg' => 1800,
            'water_unit' => 'litres/kg',
            'status' => 'configured',
            'source' => 'CO2e: WRAP / Our World in Data (Poore & Nemecek, 2018) prepared/ready meal benchmarks (vegetarian/mixed 2.5–3.5; poultry meals 3.5–5.0 kg CO2e/kg). Water: Mekonnen & Hoekstra (2011/2012), Water Footprint Network constituent blend (rice 2,497; wheat 1,623; vegetables 322; chicken 4,325 L/kg).',
            'notes' => 'Conservative representative prepared-meal estimate assuming mixed grain/vegetable + moderate poultry share; ruminant-meat (beef/lamb) main courses carry substantially higher footprints.',
        ],
        'Fast Foods' => [
            'co2_kg_per_kg' => 4.5,
            'co2_unit' => 'kg CO2e/kg',
            'water_liters_per_kg' => 1700,
            'water_unit' => 'litres/kg',
            'status' => 'configured',
            'source' => 'CO2e: ADEME Agribalyse v3.2 & Our World in Data / Clark et al. (pizzas, burgers, commercial sandwiches 3.5–7.4 kg CO2e/kg). Water: Water Footprint Network Margherita pizza benchmark (1,200–1,260 L per ~0.725 kg pizza ≈ 1,700 L/kg).',
            'notes' => 'Conservative composite fast-food average (cheese/poultry/veg pizza, wraps, burgers); heavy beef-patty items carry much higher footprints than this baseline.',
        ],
        'Appetizers & Starters' => [
            'co2_kg_per_kg' => null,
            'co2_unit' => 'kg CO2e/kg',
            'water_liters_per_kg' => null,
            'water_unit' => 'litres/kg',
            'status' => 'unavailable',
            'source' => null,
            'notes' => 'Unavailable: menu-course grouping spans vastly different food types (vegetable salads/soups, fried pastries, seafood/cheese starters); no credible universal LCA factor applies.',
        ],
        'Fresh Produce' => [
            'co2_kg_per_kg' => 0.7,
            'co2_unit' => 'kg CO2e/kg',
            'water_liters_per_kg' => 642,
            'water_unit' => 'litres/kg',
            'status' => 'configured',
            'source' => 'CO2e: Poore & Nemecek (2018), Science / Our World in Data (field vegetables 0.4–1.0; fruits 0.3–1.3 kg CO2e/kg). Water: Mekonnen & Hoekstra (2011), Water Footprint Network category averages (Vegetables 322 L/kg; Fruits 962 L/kg -> midpoint 642 L/kg).',
            'notes' => 'Conservative unweighted blend of fresh fruits and field vegetables; heated-greenhouse and air-freighted produce items sit above this estimate.',
        ],
        'Snacks & Confectionery' => [
            'co2_kg_per_kg' => 2.8,
            'co2_unit' => 'kg CO2e/kg',
            'water_liters_per_kg' => 1500,
            'water_unit' => 'litres/kg',
            'status' => 'configured',
            'source' => 'CO2e: Clune et al. (2017) & Poore & Nemecek (2018) savory snacks/biscuits (1.5–4.0 kg CO2e/kg) and sugar (1.8–3.2). Water: Water Footprint Network processed potato/grain snack range (1,000–2,000 L/kg) & sugar.',
            'notes' => 'Representative midpoint for savory grain/potato snacks, biscuits, and sugar confectionery; excludes pure dark-chocolate items which are upper outliers.',
        ],
        'Dairy & Refrigerated' => [
            'co2_kg_per_kg' => 3.2,
            'co2_unit' => 'kg CO2e/kg',
            'water_liters_per_kg' => 1020,
            'water_unit' => 'litres/kg',
            'status' => 'configured',
            'source' => 'CO2e: Poore & Nemecek (2018), Science / Our World in Data (cow milk = 3.15 kg CO2e/kg). Water: Mekonnen & Hoekstra (2012), Water Footprint Network (cow milk = 1,020 L/kg).',
            'notes' => 'Conservative fluid-dairy baseline anchored to whole milk/yogurt; concentrated dairy products such as hard cheese (23.88 kg CO2e/kg; 5,060 L/kg) and butter are higher.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Previously Used Generic Reference Assumptions (Not Applied Automatically)
    |--------------------------------------------------------------------------
    |
    | Retained strictly as documentation of earlier project-wide averages.
    | They are NOT substituted for unavailable categories.
    |
    */
    'legacy_reference_factors' => [
        'co2_kg_per_kg' => [
            'value' => 2.5,
            'source' => 'EPA/FAO general food waste estimate (previously used in SustainabilityController)',
        ],
        'water_liters_per_kg' => [
            'value' => 1000,
            'source' => 'Water Footprint Network general food estimate (previously used in SustainabilityController)',
        ],
    ],

    'canonical_categories' => Food::CATEGORIES,
];
