@props(['item'])

@php
    $isExpired = isset($item['expiration_time_raw']) && \Carbon\Carbon::parse($item['expiration_time_raw'])->isPast();
    $isOutOfStock = isset($item['quantity']) && $item['quantity'] <= 0;
    $reviewsCount = $item['reviews_count'] ?? 0;
    $avgRating = $item['average_rating'] ?? 0.0;
    $foodId = $item['id'] ?? 0;
    $providerId = $item['provider_id'] ?? ($item['user_id'] ?? 0);
    $isFavorited = !empty($item['is_favorited']) || (auth()->check() && $foodId && auth()->user()->favoriteFoods->contains($foodId));
    $detailPayload = [
        'id' => $foodId,
        'user_id' => $item['user_id'] ?? $providerId,
        'provider_id' => $providerId,
        'provider_name' => $item['provider_name'] ?? 'Food Provider',
        'provider_address' => $item['provider_address'] ?? null,
        'distance_km' => $item['distance_km'] ?? null,
        'food_name' => $item['food_name'] ?? 'Food Listing',
        'description' => $item['description'] ?? null,
        'category' => $item['category'] ?? 'General',
        'image_url' => $item['image_url'] ?? asset('images/default-food.png'),
        'approximate_weight' => $item['approximate_weight'] ?? null,
        'formatted_weight' => $item['formatted_weight'] ?? null,
        'expiration_time' => $item['expiration_time'] ?? 'Not specified',
        'average_rating' => (float) $avgRating,
        'reviews_count' => (int) $reviewsCount,
        'pickup_window' => $item['pickup_window'] ?? 'Flexible',
        'quantity' => (int) ($item['quantity'] ?? 0),
        'donation_status' => !empty($item['donation_status']),
        'price' => $item['price'] ?? 0,
        'is_expired' => $isExpired,
    ];
@endphp

<div x-data="{ favorited: {{ $isFavorited ? 'true' : 'false' }} }" class="bg-white rounded-xl shadow-xs border border-gray-100/90 overflow-hidden flex flex-col hover:-translate-y-1 hover:shadow-md transition-all duration-300 group">
    
    <!-- Food Image Banner -->
    <div class="relative h-44 bg-gray-100 overflow-hidden shrink-0">
        <img src="{{ $item['image_url'] ?? asset('images/default-food.png') }}" 
             alt="{{ $item['food_name'] ?? 'Food item' }}" 
             decoding="async"
             class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">

        <!-- Top Badges -->
        <div class="absolute top-3 left-3 flex flex-wrap gap-1.5">
            @if(!empty($item['donation_status']))
                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#FACC15] text-[#422006] shadow-xs">
                    <i class="fa-solid fa-hand-holding-heart mr-1"></i> Donation
                </span>
            @else
                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#2E7D32] text-white shadow-xs">
                    <i class="fa-solid fa-tags mr-1"></i> Discounted
                </span>
            @endif

            @if($isExpired)
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#EF4444] text-white">Expired</span>
            @elseif($isOutOfStock)
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white">Out of Stock</span>
            @endif
        </div>

        <!-- Favorite Heart Icon Button -->
        @auth
            <form action="{{ route('favorites.toggle', $foodId) }}" method="POST" @submit.prevent="
                favorited = !favorited;
                $store.marketplace.toggleFavorite({{ $foodId }});
            " class="inline">
                @csrf
                <button type="submit" 
                        title="Toggle Favorite"
                        class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/90 backdrop-blur-xs flex items-center justify-center transition-all duration-300 hover:scale-110 shadow-xs z-10">
                    <i :class="favorited ? 'fa-solid fa-heart text-[#EF4444] scale-110' : 'fa-regular fa-heart text-[#666666] hover:text-[#EF4444]'" class="text-sm transition-transform"></i>
                </button>
            </form>
        @else
            <a href="{{ route('login') }}" 
               title="Log in to save favorites"
               class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/90 backdrop-blur-xs flex items-center justify-center text-[#666666] hover:text-[#EF4444] transition-all duration-300 hover:scale-110 shadow-xs z-10">
                <i class="fa-regular fa-heart text-sm"></i>
            </a>
        @endauth

        <!-- Category Badge -->
        <div class="absolute bottom-2 left-3">
            <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-black/60 text-white backdrop-blur-xs">
                {{ $item['category'] ?? 'General' }}
            </span>
        </div>
    </div>

    <!-- Card Details -->
    <div class="p-4 flex-1 flex flex-col justify-between space-y-3">
        
        <div class="space-y-1.5">
            <!-- Clickable Food Title (Opens Food Details Modal) -->
            <h3 class="font-heading font-bold text-base text-[#222222] leading-snug">
                <button type="button"
                        @click.stop.prevent="$store.marketplace.openFoodDetailModal({{ \Illuminate\Support\Js::from($detailPayload) }})"
                        class="text-left w-full line-clamp-1 group-hover:text-[#2E7D32] hover:!text-[#D97706] hover:underline decoration-[#D97706]/60 underline-offset-2 transition-colors duration-200 cursor-pointer focus:outline-none">
                    {{ $item['food_name'] ?? 'Food Listing' }}
                </button>
            </h3>

            <!-- Clickable Provider Name & Dynamic Food Rating -->
            <div class="flex items-center justify-between text-xs text-[#666666]">
                <button type="button"
                        @click.stop.prevent="window.openProviderProfileModal({{ (int) $providerId }}, {{ isset($item['distance_km']) && $item['distance_km'] !== null ? (float) $item['distance_km'] : 'null' }})"
                        class="group/provider flex items-center gap-1.5 truncate max-w-[160px] text-left hover:text-[#D97706] hover:underline decoration-[#D97706]/60 underline-offset-2 transition-colors duration-200 cursor-pointer focus:outline-none">
                    <i class="fa-solid fa-store text-[#2E7D32] shrink-0"></i>
                    <span class="truncate font-medium text-[#222222] group-hover/provider:text-[#D97706] transition-colors duration-200">{{ $item['provider_name'] ?? 'Food Provider' }}</span>
                </button>

                <!-- Rating -->
                @if($reviewsCount > 0)
                    <span class="flex items-center gap-1 text-amber-500 font-semibold text-[11px]">
                        <i class="fa-solid fa-star"></i> {{ number_format($avgRating, 1) }} <span class="text-gray-400 font-normal">({{ $reviewsCount }})</span>
                    </span>
                @else
                    <span class="text-[11px] text-gray-400 font-medium italic">No reviews yet</span>
                @endif
            </div>
        </div>

        <!-- Details Grid -->
        <div class="space-y-1.5 text-xs text-[#666666] border-t border-gray-100 pt-2.5">
            <!-- Price & Quantity -->
            <div class="flex items-center justify-between">
                <span class="text-sm font-heading font-bold text-[#2E7D32]">
                    @if(!empty($item['donation_status']))
                        <span class="text-[#CA8A04]">FREE</span>
                    @else
                        ৳{{ number_format($item['price'] ?? 0, 2) }}
                    @endif
                </span>
                <span class="text-[11px] font-medium px-2 py-0.5 rounded-md bg-[#F5F5F5] text-[#222222]">
                    {{ $item['quantity'] ?? 0 }} items left
                </span>
            </div>

            <!-- Expiration Time -->
            <div class="flex items-center gap-1.5 text-[11px]">
                <i class="fa-solid fa-clock text-[#666666]"></i>
                <span class="truncate">Expires: <strong class="text-[#222222] font-medium">{{ $item['expiration_time'] ?? 'N/A' }}</strong></span>
            </div>

            <!-- Pickup Window -->
            <div class="flex items-center gap-1.5 text-[11px]">
                <i class="fa-solid fa-calendar-day text-[#666666]"></i>
                <span class="truncate">Pickup: <strong class="text-[#222222] font-medium">{{ $item['pickup_window'] ?? 'Flexible' }}</strong></span>
            </div>

            <!-- Provider Location / Address -->
            <div class="flex items-center gap-1.5 text-[11px]">
                <i class="fa-solid fa-location-dot text-[#2E7D32] shrink-0"></i>
                @if(!empty($item['provider_address']))
                    <span class="truncate" title="{{ $item['provider_address'] }}">Location: <strong class="text-[#222222] font-medium">{{ $item['provider_address'] }}</strong></span>
                @else
                    <span class="truncate text-gray-400 italic">Location unavailable</span>
                @endif
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="pt-1 space-y-2">
            @if($isExpired || $isOutOfStock)
                <button disabled class="w-full py-2.5 bg-[#F5F5F5] text-[#666666] text-xs font-medium rounded-full cursor-not-allowed text-center">
                    Unavailable
                </button>
            @else
                @guest
                    <a href="{{ route('login') }}" class="block w-full py-2.5 bg-[#EF4444] hover:bg-[#DC2626] text-white text-xs font-medium rounded-full text-center shadow-md shadow-[#EF4444]/20 hover:scale-105 transition-all">
                        Reserve Food
                    </a>
                @else
                    @if(auth()->user()->isNgo() && !empty($item['donation_status']))
                        {{-- NGOs viewing donated listings see ONLY Request Collection --}}
                        <button type="button"
                                @click.stop.prevent="$store.marketplace.openNgoModal({{ \Illuminate\Support\Js::from(['id' => $item['id'] ?? 0, 'food_name' => $item['food_name'] ?? 'Food Item', 'quantity' => (int) ($item['quantity'] ?? 1), 'pickup_window' => $item['pickup_window'] ?? 'Flexible', 'pickup_start_time' => $item['pickup_start_time'] ?? '', 'pickup_end_time' => $item['pickup_end_time'] ?? '']) }})"
                                class="block w-full py-2.5 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-medium rounded-full text-center shadow-md shadow-[#2E7D32]/20 hover:scale-105 transition-all">
                            <i class="fa-solid fa-hand-holding-heart mr-1"></i> Request Collection
                        </button>
                    @else
                        {{-- Reserve Food Button (Dispatches to shared viewport-level modal) --}}
                        @if(($item['user_id'] ?? null) !== auth()->id())
                            @php
                                $modalPayload = [
                                    'id' => $item['id'] ?? 0,
                                    'food_name' => $item['food_name'] ?? 'Food Item',
                                    'image_url' => $item['image_url'] ?? asset('images/default-food.png'),
                                    'quantity' => (int) ($item['quantity'] ?? 1),
                                    'price' => (float) ($item['price'] ?? 0),
                                    'donation_status' => !empty($item['donation_status']),
                                    'pickup_window' => $item['pickup_window'] ?? 'Flexible',
                                    'pickup_start_time' => $item['pickup_start_time'] ?? '',
                                    'pickup_end_time' => $item['pickup_end_time'] ?? '',
                                ];
                            @endphp
                            <button type="button"
                                    data-food-id="{{ $item['id'] ?? '' }}"
                                    data-reserve-url="{{ route('reservations.store', $item['id']) }}"
                                    @click.stop.prevent="$store.marketplace.openReserveModal({{ \Illuminate\Support\Js::from($modalPayload) }})"
                                    class="block w-full py-2.5 bg-[#EF4444] hover:bg-[#DC2626] text-white text-xs font-medium rounded-full text-center shadow-md shadow-[#EF4444]/20 hover:scale-105 transition-all">
                                Reserve Food
                            </button>
                        @else
                            <button type="button" onclick="alert('You cannot reserve your own food listing.')" class="block w-full py-2.5 bg-[#EF4444] hover:bg-[#DC2626] text-white text-xs font-medium rounded-full text-center shadow-md shadow-[#EF4444]/20 hover:scale-105 transition-all">
                                Reserve Food
                            </button>
                        @endif
                    @endif
                @endguest
            @endif
        </div>

    </div>
</div>
