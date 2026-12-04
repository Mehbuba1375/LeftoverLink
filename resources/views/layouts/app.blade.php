<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-[#FFF9E8]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'LeftoverLink') }} - Rescue Surplus Food</title>

    <!-- Google Fonts: Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Poppins', 'sans-serif'],
                        heading: ['Poppins', 'sans-serif'],
                    },
                    colors: {
                        brand: {
                            green: '#2E7D32',
                            lightGreen: '#66BB6A',
                            cream: '#FFF9E8',
                            card: '#FFFFFF',
                            gray: '#F5F5F5',
                            text: '#222222',
                            muted: '#666666',
                        }
                    }
                }
            }
        }
    </script>

    <!-- FontAwesome, Leaflet & Alpine JS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.store('marketplace', {
                loading: false,
                locationLoading: false,
                locationNotice: '',
                userLocation: null,
                savedUserLocation: @json(auth()->check() && auth()->user()->latitude !== null && auth()->user()->longitude !== null ? ['latitude' => (float) auth()->user()->latitude, 'longitude' => (float) auth()->user()->longitude, 'source' => 'profile'] : null),
                distanceCacheKey: null,
                distanceCache: {},
                showFilterDrawer: false,
                itemsCount: 0,
                foods: [],
                initialized: false,
                filters: {
                    search: '{{ request("search") }}',
                    category: '{{ request("category", "all") }}',
                    type: '{{ request()->is("donations*") ? "donated" : request("type", "all") }}',
                    provider_id: '{{ request("provider_id", "all") }}',
                    min_price: '{{ request("min_price", "") }}',
                    max_price: '{{ request("max_price", "") }}',
                    sort: '{{ request("sort", "latest") }}'
                },
                isMarketplaceRoute(path) {
                    return path === '/' || path === '/marketplace' || path === '/donations' || path === '/favorites';
                },
                isValidCoord(lat, lng) {
                    if (lat === null || lat === undefined || lat === '' || lng === null || lng === undefined || lng === '') {
                        return false;
                    }
                    const nLat = Number(lat);
                    const nLng = Number(lng);
                    return Number.isFinite(nLat) && Number.isFinite(nLng) && nLat >= -90 && nLat <= 90 && nLng >= -180 && nLng <= 180;
                },
                haversineDistanceKm(lat1, lng1, lat2, lng2) {
                    const R = 6371;
                    const dLat = (lat2 - lat1) * Math.PI / 180;
                    const dLng = (lng2 - lng1) * Math.PI / 180;
                    const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                              Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                              Math.sin(dLng / 2) * Math.sin(dLng / 2);
                    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)));
                    return R * c;
                },
                getCachedDistanceKm(item, userLat, userLng) {
                    const key = `${userLat.toFixed(6)},${userLng.toFixed(6)}`;
                    if (this.distanceCacheKey !== key) {
                        this.distanceCacheKey = key;
                        this.distanceCache = {};
                    }
                    if (!this.isValidCoord(item.latitude, item.longitude)) {
                        return null;
                    }
                    const itemLat = Number(item.latitude);
                    const itemLng = Number(item.longitude);
                    const cached = this.distanceCache[item.id];
                    if (cached && cached.lat === itemLat && cached.lng === itemLng) {
                        return cached.distanceKm;
                    }
                    const distanceKm = this.haversineDistanceKm(userLat, userLng, itemLat, itemLng);
                    this.distanceCache[item.id] = { lat: itemLat, lng: itemLng, distanceKm };
                    return distanceKm;
                },
                sortFoodsByNearest(userLat, userLng) {
                    const withDistances = this.foods.map((item) => {
                        const dist = this.getCachedDistanceKm(item, userLat, userLng);
                        return {
                            ...item,
                            distance_km: dist !== null ? Math.round(dist * 100) / 100 : null,
                            _sortDist: dist,
                        };
                    });
                    withDistances.sort((a, b) => {
                        const aHas = a._sortDist !== null;
                        const bHas = b._sortDist !== null;
                        if (aHas !== bHas) return aHas ? -1 : 1;
                        if (aHas && bHas && Math.abs(a._sortDist - b._sortDist) > 1e-9) {
                            return a._sortDist - b._sortDist;
                        }
                        return 0;
                    });
                    this.foods = withDistances.map(({ _sortDist, ...rest }) => rest);
                },
                async resolveUserLocation() {
                    // 1. Reuse existing current session geolocation if already obtained
                    if (this.userLocation && this.userLocation.source === 'geolocation' && this.isValidCoord(this.userLocation.latitude, this.userLocation.longitude)) {
                        this.locationNotice = '';
                        return this.userLocation;
                    }

                    // 2. Request browser geolocation if available
                    if (typeof navigator !== 'undefined' && navigator.geolocation) {
                        this.locationLoading = true;
                        this.locationNotice = '';
                        try {
                            const coords = await new Promise((resolve, reject) => {
                                navigator.geolocation.getCurrentPosition(
                                    (pos) => resolve({
                                        latitude: pos.coords.latitude,
                                        longitude: pos.coords.longitude,
                                        source: 'geolocation'
                                    }),
                                    (err) => reject(err),
                                    { enableHighAccuracy: false, timeout: 8000, maximumAge: 300000 }
                                );
                            });
                            if (this.isValidCoord(coords.latitude, coords.longitude)) {
                                this.userLocation = coords;
                                this.locationNotice = '';
                                return this.userLocation;
                            }
                        } catch (e) {
                            // Fall through to saved profile location fallback
                        } finally {
                            this.locationLoading = false;
                        }
                    }

                    // 3. Fallback to saved profile location if available
                    const saved = this.savedUserLocation || (window.marketplaceCurrentUser && this.isValidCoord(window.marketplaceCurrentUser.latitude, window.marketplaceCurrentUser.longitude)
                        ? { latitude: Number(window.marketplaceCurrentUser.latitude), longitude: Number(window.marketplaceCurrentUser.longitude), source: 'profile' }
                        : null);
                    if (saved && this.isValidCoord(saved.latitude, saved.longitude)) {
                        this.userLocation = saved;
                        this.locationNotice = '';
                        return this.userLocation;
                    }

                    // 4. Denied / unavailable gracefully without faking coordinates
                    this.locationNotice = 'Location access is required for Nearest Listings. Please enable browser location permissions or save your location in your profile.';
                    return null;
                },
                async onSortChange() {
                    if (!this.isMarketplaceRoute(window.location.pathname)) {
                        this.locationNotice = '';
                        return;
                    }
                    if (this.filters.sort === 'nearest') {
                        const coords = await this.resolveUserLocation();
                        if (!coords) {
                            this.loading = false;
                            return;
                        }
                        if (this.initialized) {
                            this.sortFoodsByNearest(coords.latitude, coords.longitude);
                            return;
                        }
                        await this.fetchFilteredFoods(true);
                        return;
                    }
                    this.locationNotice = '';
                    await this.fetchFilteredFoods(true);
                },
                async fetchFilteredFoods(showLoading = true) {
                    const path = window.location.pathname;
                    if (!this.isMarketplaceRoute(path)) {
                        this.loading = false;
                        return;
                    }

                    let userCoords = null;
                    if (this.filters.sort === 'nearest') {
                        userCoords = await this.resolveUserLocation();
                        if (!userCoords) {
                            this.loading = false;
                            return;
                        }
                    } else {
                        this.locationNotice = '';
                    }

                    this.loading = Boolean(showLoading);
                    const params = new URLSearchParams();

                    if (path === '/favorites') {
                        params.append('only_favorites', '1');
                    }

                    if (path === '/donations' || this.filters.type === 'donated') {
                        params.append('is_donation_page', '1');
                        params.append('type', 'donated');
                    } else if (this.filters.type && this.filters.type !== 'all') {
                        params.append('type', this.filters.type);
                    }

                    if (this.filters.search) params.append('search', this.filters.search);
                    if (this.filters.category && this.filters.category !== 'all') params.append('category', this.filters.category);
                    if (this.filters.provider_id && this.filters.provider_id !== 'all') params.append('provider_id', this.filters.provider_id);
                    if (this.filters.min_price) params.append('min_price', this.filters.min_price);
                    if (this.filters.max_price) params.append('max_price', this.filters.max_price);
                    if (this.filters.sort) params.append('sort', this.filters.sort);
                    if (this.filters.sort === 'nearest' && userCoords) {
                        params.append('user_lat', userCoords.latitude);
                        params.append('user_lng', userCoords.longitude);
                    }

                    try {
                        const res = await fetch(`/marketplace/api/search?${params.toString()}`);
                        const json = await res.json();
                        this.foods = json.data || [];
                        this.itemsCount = json.count || 0;
                        this.initialized = true;
                        window.dispatchEvent(new CustomEvent('marketplace-foods-updated', { 
                            detail: { 
                                foods: this.foods, 
                                current_user: json.current_user || null, 
                                providers: json.providers || [] 
                            } 
                        }));
                    } catch (e) {
                        console.error("Search error:", e);
                    } finally {
                        this.loading = false;
                    }
                },
                async toggleFavorite(foodId) {
                    if (!{{ auth()->check() ? 'true' : 'false' }}) {
                        window.location.href = "{{ route('login') }}";
                        return;
                    }

                    try {
                        const res = await fetch(`/favorites/toggle/${foodId}`, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json',
                                'Content-Type': 'application/json'
                            }
                        });

                        if (res.status === 401) {
                            window.location.href = "{{ route('login') }}";
                            return;
                        }

                        const data = await res.json();
                        
                        const item = this.foods.find(f => f.id === foodId);
                        if (item) {
                            item.is_favorited = data.is_favorited;
                        }

                        if (window.location.pathname === '/favorites' && !data.is_favorited) {
                            this.foods = this.foods.filter(f => f.id !== foodId);
                            this.itemsCount = this.foods.length;
                        }
                    } catch (e) {
                        console.error("Favorite toggle error:", e);
                    }
                },
                resetFilters() {
                    const isDonationPage = window.location.pathname === '/donations';
                    this.locationNotice = '';
                    this.filters = {
                        search: '',
                        category: 'all',
                        type: isDonationPage ? 'donated' : 'all',
                        provider_id: 'all',
                        min_price: '',
                        max_price: '',
                        sort: 'latest'
                    };
                    this.fetchFilteredFoods();
                },
                // Shared Reservation Modal State (isolated outside transformed/overflow-hidden cards)
                reserveModalOpen: false,
                reserveItem: null,
                reserveQty: 1,
                reserveDate: '{{ date("Y-m-d") }}',
                reserveTime: '',
                reserveSubmitting: false,
                reserveError: '',
                ngoModalOpen: false,
                ngoItem: null,
                ngoQty: 1,
                ngoDate: '{{ date("Y-m-d") }}',
                ngoTime: '',
                ngoSubmitting: false,
                ngoError: '',
                normalizeTime(val) {
                    if (!val) return '';
                    const match = String(val).match(/(\d{2}:\d{2})/);
                    return match ? match[1] : '';
                },
                openReserveModal(item) {
                    if (!item || !item.id) return;
                    const maxQty = Math.max(1, parseInt(item.quantity, 10) || 1);
                    this.reserveItem = {
                        id: item.id,
                        food_name: item.food_name || 'Food Item',
                        image_url: item.image_url || '{{ asset("images/default-food.png") }}',
                        quantity: maxQty,
                        price: parseFloat(String(item.price || '0').replace(/,/g, '')) || 0,
                        donation_status: Boolean(item.donation_status),
                        pickup_window: item.pickup_window || 'Flexible',
                        pickup_start_time: this.normalizeTime(item.pickup_start_time),
                        pickup_end_time: this.normalizeTime(item.pickup_end_time),
                    };
                    this.reserveQty = 1;
                    this.reserveDate = '{{ date("Y-m-d") }}';
                    this.reserveTime = this.reserveItem.pickup_start_time || '';
                    this.reserveSubmitting = false;
                    this.reserveError = '';
                    this.ngoModalOpen = false;
                    this.reserveModalOpen = true;
                },
                closeReserveModal() {
                    this.reserveModalOpen = false;
                    this.reserveSubmitting = false;
                    this.reserveError = '';
                    this.reserveQty = 1;
                },
                clampReserveQty() {
                    const maxQty = this.reserveItem ? Math.max(1, this.reserveItem.quantity) : 1;
                    let qty = parseInt(this.reserveQty, 10);
                    if (isNaN(qty) || qty < 1) qty = 1;
                    if (qty > maxQty) qty = maxQty;
                    this.reserveQty = qty;
                },
                decrementReserveQty() {
                    this.clampReserveQty();
                    if (this.reserveQty > 1) this.reserveQty--;
                },
                incrementReserveQty() {
                    const maxQty = this.reserveItem ? Math.max(1, this.reserveItem.quantity) : 1;
                    this.clampReserveQty();
                    if (this.reserveQty < maxQty) this.reserveQty++;
                },
                submitReserveForm(event) {
                    if (this.reserveSubmitting) {
                        event.preventDefault();
                        return;
                    }
                    if (!this.reserveItem) {
                        event.preventDefault();
                        this.reserveError = 'No food item selected. Please close and try again.';
                        return;
                    }
                    const rawQty = parseInt(this.reserveQty, 10);
                    if (isNaN(rawQty) || rawQty < 1 || rawQty > this.reserveItem.quantity) {
                        event.preventDefault();
                        this.reserveError = 'Quantity must be between 1 and ' + this.reserveItem.quantity + '.';
                        return;
                    }
                    if (!this.reserveDate || !this.reserveTime) {
                        event.preventDefault();
                        this.reserveError = 'Please choose your preferred meetup date and time.';
                        return;
                    }
                    this.reserveError = '';
                    this.reserveSubmitting = true;
                },
                openNgoModal(item) {
                    if (!item || !item.id) return;
                    const maxQty = Math.max(1, parseInt(item.quantity, 10) || 1);
                    this.ngoItem = {
                        id: item.id,
                        food_name: item.food_name || 'Food Item',
                        quantity: maxQty,
                        pickup_window: item.pickup_window || 'Flexible',
                        pickup_start_time: this.normalizeTime(item.pickup_start_time),
                        pickup_end_time: this.normalizeTime(item.pickup_end_time),
                    };
                    this.ngoQty = 1;
                    this.ngoDate = '{{ date("Y-m-d") }}';
                    this.ngoTime = this.ngoItem.pickup_start_time || '';
                    this.ngoSubmitting = false;
                    this.ngoError = '';
                    this.reserveModalOpen = false;
                    this.ngoModalOpen = true;
                },
                closeNgoModal() {
                    this.ngoModalOpen = false;
                    this.ngoSubmitting = false;
                    this.ngoError = '';
                    this.ngoQty = 1;
                },
                submitNgoForm(event) {
                    if (this.ngoSubmitting) {
                        event.preventDefault();
                        return;
                    }
                    if (!this.ngoItem) {
                        event.preventDefault();
                        this.ngoError = 'No food item selected. Please close and try again.';
                        return;
                    }
                    const rawQty = parseInt(this.ngoQty, 10);
                    if (isNaN(rawQty) || rawQty < 1 || rawQty > this.ngoItem.quantity) {
                        event.preventDefault();
                        this.ngoError = 'Quantity must be between 1 and ' + this.ngoItem.quantity + '.';
                        return;
                    }
                    if (!this.ngoDate || !this.ngoTime) {
                        event.preventDefault();
                        this.ngoError = 'Please choose your preferred pickup date and time.';
                        return;
                    }
                    this.ngoError = '';
                    this.ngoSubmitting = true;
                }
            });
        });
    </script>
    
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <style>
        [x-cloak] { display: none !important; }
        body { font-family: 'Poppins', sans-serif; }
    </style>
</head>
<body class="h-full bg-[#FFF9E8] text-[#222222] antialiased selection:bg-[#2E7D32] selection:text-white">

    <div x-data class="flex min-h-screen">
        <!-- Permanent Left Sidebar Component (~250px) -->
        <x-sidebar />

        <!-- Main Workspace (Topbar + Page Content) -->
        <div class="flex-1 flex flex-col min-w-0 bg-[#FFF9E8]">
            
            <!-- Fixed Top Horizontal Navigation Bar -->
            <x-topbar />

            <!-- Flash Notifications -->
            <div class="max-w-7xl mx-auto px-4 sm:px-8 mt-4 w-full">
                @if (session('success'))
                    <div x-data="{ show: true }" x-show="show" class="p-4 rounded-xl bg-[#22C55E]/10 border border-[#22C55E]/20 text-[#2E7D32] flex items-center justify-between shadow-xs">
                        <div class="flex items-center gap-3 text-sm font-medium">
                            <i class="fa-solid fa-circle-check text-base"></i>
                            <span>{{ session('success') }}</span>
                        </div>
                        <button @click="show = false" class="text-[#2E7D32]/60 hover:text-[#2E7D32]"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                @endif

                @if (session('error'))
                    <div x-data="{ show: true }" x-show="show" class="p-4 rounded-xl bg-[#EF4444]/10 border border-[#EF4444]/20 text-[#EF4444] flex items-center justify-between shadow-xs mb-2">
                        <div class="flex items-center gap-3 text-sm font-medium">
                            <i class="fa-solid fa-circle-exclamation text-base"></i>
                            <span>{{ session('error') }}</span>
                        </div>
                        <button @click="show = false" class="text-[#EF4444]/60 hover:text-[#EF4444]"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                @endif

                @if (session('info'))
                    <div x-data="{ show: true }" x-show="show" class="p-4 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 flex items-center justify-between shadow-xs mb-2">
                        <div class="flex items-center gap-3 text-sm font-medium">
                            <i class="fa-solid fa-circle-info text-base"></i>
                            <span>{{ session('info') }}</span>
                        </div>
                        <button @click="show = false" class="text-blue-500 hover:text-blue-700"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                @endif

                @if ($errors->any())
                    <div x-data="{ show: true }" x-show="show" class="p-4 rounded-xl bg-[#EF4444]/10 border border-[#EF4444]/20 text-[#EF4444] flex items-start justify-between shadow-xs mb-2">
                        <div class="text-xs font-medium space-y-1">
                            @foreach ($errors->all() as $error)
                                <div class="flex items-center gap-2"><i class="fa-solid fa-circle-exclamation"></i><span>{{ $error }}</span></div>
                            @endforeach
                        </div>
                        <button @click="show = false" class="text-[#EF4444]/60 hover:text-[#EF4444]"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                @endif
            </div>

            <!-- Page Main Content View -->
            <main class="flex-1 p-4 sm:p-8">
                @yield('content')
            </main>
        </div>
    </div>

    <!-- Shared Viewport-Level Reservation Modal (Outside transformed/overflow-hidden food cards) -->
    <div x-data
         x-show="$store.marketplace.reserveModalOpen"
         x-cloak
         @keydown.escape.window="$store.marketplace.closeReserveModal()"
         @click.self="$store.marketplace.closeReserveModal()"
         class="fixed inset-0 z-50 overflow-y-auto bg-black/40 backdrop-blur-xs flex items-center justify-center p-4">
        <template x-if="$store.marketplace.reserveItem">
            <div @click.stop class="bg-white max-w-sm w-full p-6 rounded-2xl shadow-2xl space-y-4 text-left">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3 gap-3">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <img :src="$store.marketplace.reserveItem.image_url" :alt="$store.marketplace.reserveItem.food_name" class="w-10 h-10 rounded-lg object-cover shrink-0 bg-gray-100">
                        <div class="min-w-0">
                            <h3 class="text-base font-heading font-bold text-[#222222] truncate">Reserve <span x-text="$store.marketplace.reserveItem.food_name"></span></h3>
                            <p class="text-[11px] font-semibold" :class="$store.marketplace.reserveItem.donation_status ? 'text-[#F59E0B]' : 'text-[#2E7D32]'" x-text="$store.marketplace.reserveItem.donation_status ? 'FREE Donation' : ('৳' + Number($store.marketplace.reserveItem.price).toFixed(2) + ' per item')"></p>
                        </div>
                    </div>
                    <button type="button" @click="$store.marketplace.closeReserveModal()" class="text-[#666666] hover:text-[#222222] shrink-0"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <form :action="'/foods/' + $store.marketplace.reserveItem.id + '/reserve'"
                      method="POST"
                      @submit="$store.marketplace.submitReserveForm($event)"
                      class="space-y-4">
                    @csrf

                    <template x-if="$store.marketplace.reserveError">
                        <div class="px-3 py-2 rounded-xl bg-red-50 border border-red-200 text-xs text-red-600 font-medium" x-text="$store.marketplace.reserveError"></div>
                    </template>

                    <div>
                        <label class="block text-xs font-semibold text-[#222222] mb-1">Select Quantity (Available: <span x-text="$store.marketplace.reserveItem.quantity"></span>)</label>
                        <div class="flex items-center gap-3">
                            <button type="button" @click="$store.marketplace.decrementReserveQty()" class="w-9 h-9 rounded-lg bg-[#F5F5F5] hover:bg-gray-200 text-[#222222] font-bold">-</button>
                            <input type="number" name="quantity" x-model.number="$store.marketplace.reserveQty" @change="$store.marketplace.clampReserveQty()" min="1" :max="$store.marketplace.reserveItem.quantity" required class="w-20 text-center py-2 bg-[#F5F5F5] border border-gray-200 rounded-lg text-sm font-bold text-[#222222]">
                            <button type="button" @click="$store.marketplace.incrementReserveQty()" class="w-9 h-9 rounded-lg bg-[#F5F5F5] hover:bg-gray-200 text-[#222222] font-bold">+</button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#222222] mb-1">Preferred Pickup Date</label>
                        <input type="date" name="preferred_pickup_date" x-model="$store.marketplace.reserveDate" min="{{ date('Y-m-d') }}" required class="w-full px-3 py-2 bg-[#F5F5F5] border border-gray-200 rounded-xl text-xs text-[#222222]">
                    </div>

                    <div>
                        <div class="flex justify-between items-center mb-1">
                            <label class="block text-xs font-semibold text-[#222222]">Preferred Pickup Time</label>
                            <span class="text-[10px] text-[#2E7D32] font-medium" x-text="'Window: ' + $store.marketplace.reserveItem.pickup_window"></span>
                        </div>
                        <input type="time" name="preferred_pickup_time" x-model="$store.marketplace.reserveTime" :min="$store.marketplace.reserveItem.pickup_start_time || '00:00'" :max="$store.marketplace.reserveItem.pickup_end_time || '23:59'" required class="w-full px-3 py-2 bg-[#F5F5F5] border border-gray-200 rounded-xl text-xs text-[#222222]">
                    </div>

                    <template x-if="!$store.marketplace.reserveItem.donation_status">
                        <div class="px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-[11px] text-emerald-800 space-y-0.5">
                            <div class="flex items-center justify-between font-semibold">
                                <span>Provider Approval Required First</span>
                                <span x-show="!$store.marketplace.reserveItem.donation_status && $store.marketplace.reserveItem.price > 0"
                                      x-text="'Est. ৳' + ($store.marketplace.reserveItem.price * ($store.marketplace.reserveQty || 1)).toFixed(2)"></span>
                            </div>
                            <p class="text-[10px] text-emerald-700">Payment method (Pay Now or Cash on Delivery) is selected after the provider approves.</p>
                        </div>
                    </template>

                    <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                        <button type="button" @click="$store.marketplace.closeReserveModal()" class="px-4 py-2 bg-[#F5F5F5] text-[#222222] text-xs font-medium rounded-full">Cancel</button>
                        <button type="submit"
                                :disabled="$store.marketplace.reserveSubmitting"
                                :class="$store.marketplace.reserveSubmitting ? 'opacity-60 cursor-not-allowed' : 'hover:bg-[#DC2626]'"
                                class="px-5 py-2 bg-[#EF4444] text-white text-xs font-medium rounded-full shadow-md transition-all"
                                x-text="$store.marketplace.reserveSubmitting ? 'Submitting...' : 'Confirm Reservation'"></button>
                    </div>
                </form>
            </div>
        </template>
    </div>

    <!-- Shared Viewport-Level NGO Request Modal -->
    <div x-data
         x-show="$store.marketplace.ngoModalOpen"
         x-cloak
         @keydown.escape.window="$store.marketplace.closeNgoModal()"
         @click.self="$store.marketplace.closeNgoModal()"
         class="fixed inset-0 z-50 overflow-y-auto bg-black/40 backdrop-blur-xs flex items-center justify-center p-4">
        <template x-if="$store.marketplace.ngoItem">
            <div @click.stop class="bg-white max-w-sm w-full p-6 rounded-2xl shadow-2xl space-y-4 text-left">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h3 class="text-base font-heading font-bold text-[#222222]">Request Donation: <span x-text="$store.marketplace.ngoItem.food_name"></span></h3>
                    <button type="button" @click="$store.marketplace.closeNgoModal()" class="text-[#666666] hover:text-[#222222]"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form :action="'/foods/' + $store.marketplace.ngoItem.id + '/request'"
                      method="POST"
                      @submit="$store.marketplace.submitNgoForm($event)"
                      class="space-y-4">
                    @csrf
                    <template x-if="$store.marketplace.ngoError">
                        <div class="p-2.5 rounded-xl bg-red-50 border border-red-200 text-red-700 text-[11px] font-medium" x-text="$store.marketplace.ngoError"></div>
                    </template>

                    <div>
                        <label class="block text-xs font-semibold text-[#222222] mb-1">Select Quantity (Available: <span x-text="$store.marketplace.ngoItem.quantity"></span>)</label>
                        <div class="flex items-center gap-3">
                            <button type="button" @click="if($store.marketplace.ngoQty > 1) $store.marketplace.ngoQty--" class="w-9 h-9 rounded-lg bg-[#F5F5F5] hover:bg-gray-200 text-[#222222] font-bold">-</button>
                            <input type="number" name="quantity" x-model.number="$store.marketplace.ngoQty" min="1" :max="$store.marketplace.ngoItem.quantity" required class="w-20 text-center py-2 bg-[#F5F5F5] border border-gray-200 rounded-lg text-sm font-bold text-[#222222]">
                            <button type="button" @click="if($store.marketplace.ngoQty < $store.marketplace.ngoItem.quantity) $store.marketplace.ngoQty++" class="w-9 h-9 rounded-lg bg-[#F5F5F5] hover:bg-gray-200 text-[#222222] font-bold">+</button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#222222] mb-1">Preferred Pickup Date</label>
                        <input type="date" name="preferred_pickup_date" x-model="$store.marketplace.ngoDate" min="{{ date('Y-m-d') }}" required class="w-full px-3 py-2 bg-[#F5F5F5] border border-gray-200 rounded-xl text-xs text-[#222222]">
                    </div>

                    <div>
                        <div class="flex justify-between items-center mb-1">
                            <label class="block text-xs font-semibold text-[#222222]">Preferred Pickup Time</label>
                            <span class="text-[10px] text-[#2E7D32] font-medium" x-text="'Window: ' + $store.marketplace.ngoItem.pickup_window"></span>
                        </div>
                        <input type="time" name="preferred_pickup_time" x-model="$store.marketplace.ngoTime" :min="$store.marketplace.ngoItem.pickup_start_time || '00:00'" :max="$store.marketplace.ngoItem.pickup_end_time || '23:59'" required class="w-full px-3 py-2 bg-[#F5F5F5] border border-gray-200 rounded-xl text-xs text-[#222222]">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#222222] mb-1">Organization Message / Notes (Optional)</label>
                        <textarea name="notes" rows="2" placeholder="Describe distribution plan or notes for donor..." class="w-full px-3 py-2 bg-[#F5F5F5] border border-gray-200 rounded-xl text-xs text-[#222222]"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                        <button type="button" @click="$store.marketplace.closeNgoModal()" class="px-4 py-2 bg-[#F5F5F5] text-[#222222] text-xs font-medium rounded-full">Cancel</button>
                        <button type="submit" :disabled="$store.marketplace.ngoSubmitting" class="px-5 py-2 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-medium rounded-full shadow-md" x-text="$store.marketplace.ngoSubmitting ? 'Submitting...' : 'Submit Request'"></button>
                    </div>
                </form>
            </div>
        </template>
    </div>

</body>
</html>
