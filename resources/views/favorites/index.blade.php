@extends('layouts.app')

@section('content')
<script>
    window.__initialTotalFavoritesCount = {{ count($favoriteFoods) }};
</script>
<div x-init="$store.marketplace.fetchFilteredFoods(false)" class="space-y-4 pb-12">

    <!-- Page Title & Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-gray-200/60 pb-2">
        <div>
            <h1 class="text-2xl font-heading font-extrabold text-[#222222]">Your Saved Favorite Listings</h1>
        </div>

        <div class="flex items-center gap-2">
            <span class="text-xs text-[#666666]">
                Total Favorites: <strong class="text-[#222222]" x-text="$store.marketplace.initialized ? $store.marketplace.itemsCount : {{ count($favoriteFoods) }}">{{ count($favoriteFoods) }}</strong>
            </span>
        </div>
    </div>

    <!-- Filter Drawer Panel (Toggled via Topbar Filter Button) -->
    <div x-show="$store.marketplace.showFilterDrawer" x-cloak class="bg-white rounded-xl shadow-xs border border-gray-100 px-4 py-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <!-- Category Filter -->
        <div>
            <label class="block text-[11px] font-semibold text-[#222222] mb-0.5">Category</label>
            <select x-model="$store.marketplace.filters.category" @change="$store.marketplace.fetchFilteredFoods()" class="w-full px-3 py-1.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
                <option value="all">All Categories</option>
                @foreach(\App\Models\Food::CATEGORIES as $cat)
                    <option value="{{ $cat }}">{{ $cat }}</option>
                @endforeach
            </select>
        </div>

        <!-- Listing Type Filter -->
        <div>
            <label class="block text-[11px] font-semibold text-[#222222] mb-0.5">Listing Type</label>
            <select x-model="$store.marketplace.filters.type" @change="$store.marketplace.fetchFilteredFoods()" class="w-full px-3 py-1.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
                <option value="all">All Types</option>
                <option value="discounted">Discounted Sale</option>
                <option value="donated">Free Donation</option>
            </select>
        </div>

        <!-- Provider Filter -->
        <div>
            <label class="block text-[11px] font-semibold text-[#222222] mb-0.5">Food Provider</label>
            <select x-model="$store.marketplace.filters.provider_id" @change="$store.marketplace.fetchFilteredFoods()" class="w-full px-3 py-1.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
                <option value="all">All Providers</option>
                @foreach(\App\Models\User::where('role', 'food_provider')->select('id', 'name')->get() as $prov)
                    <option value="{{ $prov->id }}">{{ $prov->name }}</option>
                @endforeach
            </select>
        </div>

        <!-- Price Range Filter -->
        <div>
            <label class="block text-[11px] font-semibold text-[#222222] mb-0.5">Price Range (BDT ৳)</label>
            <div class="flex items-center gap-2">
                <input type="number" x-model="$store.marketplace.filters.min_price" @input.debounce.400ms="$store.marketplace.fetchFilteredFoods()" placeholder="Min" class="w-full px-3 py-1.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
                <span class="text-gray-400">-</span>
                <input type="number" x-model="$store.marketplace.filters.max_price" @input.debounce.400ms="$store.marketplace.fetchFilteredFoods()" placeholder="Max" class="w-full px-3 py-1.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
            </div>
        </div>

        <div class="sm:col-span-2 lg:col-span-4 flex justify-end">
            <button @click="$store.marketplace.resetFilters()" class="px-4 py-1.5 bg-[#F5F5F5] hover:bg-gray-200 text-[#222222] font-medium rounded-full text-xs transition-colors">
                Reset All Filters
            </button>
        </div>
    </div>

    <!-- Nearest Listings Location Status / Permission Notice -->
    <div x-show="$store.marketplace.locationLoading || $store.marketplace.locationNotice" x-cloak class="rounded-xl px-4 py-2.5 text-xs flex items-center justify-between gap-3 border" :class="$store.marketplace.locationNotice ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-emerald-50 border-emerald-200 text-[#2E7D32]'">
        <div class="flex items-center gap-2">
            <i class="fa-solid" :class="$store.marketplace.locationLoading ? 'fa-spinner fa-spin' : 'fa-location-crosshairs'"></i>
            <span x-text="$store.marketplace.locationLoading ? 'Detecting your location for Nearest Listings...' : $store.marketplace.locationNotice"></span>
        </div>
        <button type="button" x-show="$store.marketplace.locationNotice" @click="$store.marketplace.locationNotice = ''" aria-label="Dismiss location notice" class="text-amber-700 hover:text-amber-900">
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <!-- Loading Indicator -->
    <div x-show="$store.marketplace.loading" x-cloak class="text-center py-12 space-y-3">
        <i class="fa-solid fa-circle-notch fa-spin text-2xl text-[#2E7D32]"></i>
        <p class="text-xs text-[#666666]">Fetching favorite food listings...</p>
    </div>

    <!-- Client-Side Reactive Food Cards Grid (When Alpine initialized) -->
    <template x-if="$store.marketplace.initialized">
        <div>
            <div x-show="!$store.marketplace.loading && $store.marketplace.foods.length > 0" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                <template x-for="item in $store.marketplace.foods" :key="item.id">
                    <div class="bg-white rounded-xl shadow-xs border border-gray-100 overflow-hidden flex flex-col hover:-translate-y-1 hover:shadow-md transition-all duration-300 group">
                        
                        <!-- Food Image Banner -->
                        <div class="relative h-48 bg-gray-100 overflow-hidden shrink-0">
                            <img :src="item.image_url" :alt="item.food_name" class="w-full h-full object-cover rounded-t-xl group-hover:scale-105 transition-transform duration-500">

                            <!-- Badges -->
                            <div class="absolute top-3 left-3 flex flex-wrap gap-1.5">
                                <span x-show="item.donation_status" class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#FACC15] text-[#422006] shadow-xs">
                                    <i class="fa-solid fa-hand-holding-heart mr-1"></i> Donation
                                </span>
                                <span x-show="!item.donation_status" class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#2E7D32] text-white shadow-xs">
                                    <i class="fa-solid fa-tags mr-1"></i> Discounted
                                </span>
                                <span x-show="item.is_expired" class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-[#EF4444] text-white shadow-xs">
                                    Expired
                                </span>
                                <span x-show="!item.is_expired && item.quantity <= 0" class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-500 text-white shadow-xs">
                                    Out of Stock
                                </span>
                            </div>

                            <!-- Favorite Button -->
                            <button @click="$store.marketplace.toggleFavorite(item.id)" 
                                    :title="item.is_favorited ? 'Remove from Favorites' : 'Add to Favorites'"
                                    class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/90 backdrop-blur-xs flex items-center justify-center transition-all duration-300 hover:scale-110 shadow-xs z-10">
                                <i :class="item.is_favorited ? 'fa-solid fa-heart text-[#EF4444] scale-110' : 'fa-regular fa-heart text-[#666666] hover:text-[#EF4444]'" class="text-sm transition-transform"></i>
                            </button>

                            <!-- Category Badge -->
                            <div class="absolute bottom-2 left-3">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-black/60 text-white backdrop-blur-xs" x-text="item.category"></span>
                            </div>
                        </div>

                        <!-- Card Details -->
                        <div class="p-5 flex-1 flex flex-col justify-between space-y-4">
                            
                            <div class="space-y-1.5">
                                <!-- Clickable Food Title (Opens Food Details Modal) -->
                                <h3 class="font-heading font-bold text-base text-[#222222] leading-snug">
                                    <button type="button"
                                            @click.stop.prevent="$store.marketplace.openFoodDetailModal(item)"
                                            class="text-left w-full line-clamp-1 group-hover:text-[#2E7D32] hover:!text-[#D97706] hover:underline decoration-[#D97706]/60 underline-offset-2 transition-colors duration-200 cursor-pointer focus:outline-none"
                                            x-text="item.food_name"></button>
                                </h3>

                                <!-- Clickable Provider Name & Rating -->
                                <div class="flex items-center justify-between text-xs text-[#666666]">
                                    <button type="button"
                                            @click.stop.prevent="window.openProviderProfileModal(item.provider_id || item.user_id, item.distance_km ?? null)"
                                            class="group/provider flex items-center gap-1.5 truncate max-w-[170px] text-left hover:text-[#D97706] hover:underline decoration-[#D97706]/60 underline-offset-2 transition-colors duration-200 cursor-pointer focus:outline-none">
                                        <i class="fa-solid fa-store text-[#2E7D32] shrink-0"></i>
                                        <span class="truncate font-medium text-[#222222] group-hover/provider:text-[#D97706] transition-colors duration-200" x-text="item.provider_name"></span>
                                    </button>

                                    <!-- Dynamic Rating -->
                                    <template x-if="item.reviews_count > 0">
                                        <span class="flex items-center gap-1 text-amber-500 font-semibold text-[11px]">
                                            <i class="fa-solid fa-star"></i>
                                            <span x-text="Number(item.average_rating).toFixed(1)"></span>
                                            <span class="text-gray-400 font-normal" x-text="'(' + item.reviews_count + ')'"></span>
                                        </span>
                                    </template>
                                    <template x-if="!item.reviews_count || item.reviews_count === 0">
                                        <span class="text-[11px] text-gray-400 font-medium italic">No reviews yet</span>
                                    </template>
                                </div>
                            </div>

                            <!-- Details List -->
                            <div class="space-y-2 text-xs text-[#666666] border-t border-gray-100 pt-3">
                                <div class="flex items-center justify-between">
                                    <span class="text-base font-heading font-bold text-[#2E7D32]">
                                        <span x-show="!item.donation_status">৳<span x-text="item.price"></span></span>
                                        <span x-show="item.donation_status" class="text-[#CA8A04]">FREE</span>
                                    </span>
                                    <span class="text-[11px] font-medium px-2 py-0.5 rounded-md bg-[#F5F5F5] text-[#222222]" x-text="item.quantity + ' items left'"></span>
                                </div>

                                <div class="flex items-center gap-1.5 text-[11px]">
                                    <i class="fa-solid fa-clock text-[#666666]"></i>
                                    <span class="truncate">Expires: <strong class="text-[#222222] font-medium" x-text="item.expiration_time"></strong></span>
                                </div>

                                <div class="flex items-center gap-1.5 text-[11px]">
                                    <i class="fa-solid fa-calendar-day text-[#666666]"></i>
                                    <span class="truncate">Pickup: <strong class="text-[#222222] font-medium" x-text="item.pickup_window"></strong></span>
                                </div>

                                <div class="flex items-center gap-1.5 text-[11px]">
                                    <i class="fa-solid fa-location-dot text-[#2E7D32] shrink-0"></i>
                                    <template x-if="item.provider_address">
                                        <span class="truncate" :title="item.provider_address">Location: <strong class="text-[#222222] font-medium" x-text="item.provider_address"></strong></span>
                                    </template>
                                    <template x-if="!item.provider_address">
                                        <span class="truncate text-gray-400 italic">Location unavailable</span>
                                    </template>
                                </div>
                            </div>

                            <!-- Action Buttons -->
                            <div class="pt-1 space-y-2">
                                <template x-if="item.is_expired || item.quantity <= 0">
                                    <button disabled class="w-full py-2.5 bg-[#F5F5F5] text-[#666666] text-xs font-medium rounded-full cursor-not-allowed text-center">
                                        Unavailable
                                    </button>
                                </template>
                                <template x-if="!item.is_expired && item.quantity > 0">
                                    <div>
                                        @guest
                                            <a href="{{ route('login') }}" class="block w-full py-2.5 bg-[#EF4444] hover:bg-[#DC2626] text-white text-xs font-medium rounded-full text-center shadow-md shadow-[#EF4444]/20 hover:scale-105 transition-all">
                                                Reserve Food
                                            </a>
                                        @else
                                            @if(auth()->user()->isNgo())
                                                <template x-if="item.donation_status">
                                                    <div>
                                                        <button type="button" @click.stop.prevent="$store.marketplace.openNgoModal(item)" class="block w-full py-2.5 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-medium rounded-full text-center shadow-md shadow-[#2E7D32]/20 hover:scale-105 transition-all">
                                                            <i class="fa-solid fa-hand-holding-heart mr-1"></i> Request Collection
                                                        </button>
                                                    </div>
                                                </template>
                                                <template x-if="!item.donation_status">
                                                    <div>
                                                        <template x-if="(item.user_id || item.provider_id) !== {{ auth()->id() }}">
                                                            <button type="button"
                                                                    @click.stop.prevent="$store.marketplace.openReserveModal(item)"
                                                                    class="block w-full py-2.5 bg-[#EF4444] hover:bg-[#DC2626] text-white text-xs font-medium rounded-full text-center shadow-md shadow-[#EF4444]/20 hover:scale-105 transition-all">
                                                                Reserve Food
                                                            </button>
                                                        </template>
                                                        <template x-if="(item.user_id || item.provider_id) === {{ auth()->id() }}">
                                                            <button type="button" onclick="alert('You cannot reserve your own food listing.')" class="block w-full py-2.5 bg-[#EF4444] hover:bg-[#DC2626] text-white text-xs font-medium rounded-full text-center shadow-md shadow-[#EF4444]/20 hover:scale-105 transition-all">
                                                                Reserve Food
                                                            </button>
                                                        </template>
                                                    </div>
                                                </template>
                                            @else
                                                <!-- Reserve Food Button (Dispatches to shared viewport-level modal) -->
                                                <template x-if="(item.user_id || item.provider_id) !== {{ auth()->id() }}">
                                                    <button type="button"
                                                            @click.stop.prevent="$store.marketplace.openReserveModal(item)"
                                                            class="block w-full py-2.5 bg-[#EF4444] hover:bg-[#DC2626] text-white text-xs font-medium rounded-full text-center shadow-md shadow-[#EF4444]/20 hover:scale-105 transition-all">
                                                        Reserve Food
                                                    </button>
                                                </template>
                                                <template x-if="(item.user_id || item.provider_id) === {{ auth()->id() }}">
                                                    <button type="button" onclick="alert('You cannot reserve your own food listing.')" class="block w-full py-2.5 bg-[#EF4444] hover:bg-[#DC2626] text-white text-xs font-medium rounded-full text-center shadow-md shadow-[#EF4444]/20 hover:scale-105 transition-all">
                                                        Reserve Food
                                                    </button>
                                                </template>
                                            @endif
                                        @endguest
                                    </div>
                                </template>
                            </div>

                        </div>
                    </div>
                </template>
            </div>

            <!-- No Filter Matches Empty State (Only shown when user actually has favorite listings) -->
            <div x-show="!$store.marketplace.loading && $store.marketplace.foods.length === 0 && ($store.marketplace.totalFavoritesCount ?? {{ count($favoriteFoods) }}) > 0" class="bg-white rounded-xl border border-gray-100 p-12 text-center space-y-4 max-w-xl mx-auto my-8 shadow-xs">
                <div class="w-16 h-16 rounded-full bg-red-50 text-[#EF4444] flex items-center justify-center mx-auto text-2xl">
                    <i class="fa-solid fa-heart"></i>
                </div>
                <div class="space-y-1">
                    <h3 class="text-lg font-bold text-[#222222]">No Matching Favorite Listings</h3>
                    <p class="text-xs text-[#666666]">No favorite food items match your current search query or filter selection.</p>
                </div>
                <div class="pt-2">
                    <button type="button" @click="$store.marketplace.resetFilters()" class="inline-flex items-center gap-2 px-6 py-2.5 bg-[#F5F5F5] hover:bg-gray-200 text-[#222222] text-xs font-medium rounded-full transition-colors">
                        <i class="fa-solid fa-rotate-left"></i> Reset Filters
                    </button>
                </div>
            </div>
        </div>
    </template>

    <!-- Server-Side Fallback Grid (Before Alpine initializes) -->
    @if(count($favoriteFoods) > 0)
        <div x-show="!$store.marketplace.initialized" class="space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                @foreach($favoriteFoods as $food)
                    <x-food-card :item="[
                        'id' => $food->id,
                        'user_id' => $food->user_id,
                        'provider_id' => $food->user_id,
                        'food_name' => $food->food_name,
                        'description' => $food->description,
                        'category' => $food->category,
                        'quantity' => $food->quantity,
                        'approximate_weight' => $food->approximate_weight,
                        'formatted_weight' => $food->formatted_approximate_weight,
                        'price' => $food->price,
                        'expiration_time' => $food->expiration_time ? $food->expiration_time->format('M d, Y h:i A') : 'N/A',
                        'expiration_time_raw' => $food->expiration_time,
                        'pickup_window' => $food->pickup_window,
                        'pickup_start_time' => $food->pickup_start_time ? \Carbon\Carbon::parse($food->pickup_start_time)->format('H:i') : null,
                        'pickup_end_time' => $food->pickup_end_time ? \Carbon\Carbon::parse($food->pickup_end_time)->format('H:i') : null,
                        'donation_status' => $food->donation_status,
                        'image_url' => $food->image ? asset('storage/' . $food->image) : asset('images/default-food.png'),
                        'provider_name' => $food->user ? $food->user->name : 'Food Provider',
                        'provider_address' => $food->user ? $food->user->address : null,
                        'average_rating' => $food->average_rating,
                        'reviews_count' => $food->reviews_count,
                        'is_favorited' => true,
                    ]" />
                @endforeach
            </div>
        </div>
    @endif

    <!-- Empty State When User Has Zero Saved Favorite Listings (Remains visible before & after Alpine initializes) -->
    <div x-show="(!$store.marketplace.initialized && {{ count($favoriteFoods) }} === 0) || ($store.marketplace.initialized && !$store.marketplace.loading && ($store.marketplace.totalFavoritesCount ?? {{ count($favoriteFoods) }}) === 0)"
         @if(count($favoriteFoods) > 0) x-cloak @endif
         class="bg-white rounded-xl border border-gray-100 p-12 text-center space-y-4 max-w-xl mx-auto my-8 shadow-xs">
        <div class="w-16 h-16 rounded-full bg-red-50 text-[#EF4444] flex items-center justify-center mx-auto text-2xl">
            <i class="fa-solid fa-heart"></i>
        </div>
        <div class="space-y-1">
            <h3 class="text-lg font-bold text-[#222222]">No Favorite Listings Yet</h3>
            <p class="text-xs text-[#666666]">Start exploring food listings and save your favorite items for quick access.</p>
        </div>
        <div class="pt-2">
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2 px-6 py-3 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-medium rounded-full shadow-md shadow-[#2E7D32]/20 hover:scale-105 transition-all">
                <i class="fa-solid fa-compass"></i> Browse Listings
            </a>
        </div>
    </div>

</div>
@endsection
