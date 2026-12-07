<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-[#FFF9E8]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'LeftoverLink') }} - Rescue Surplus Food</title>

    <!-- Hide x-cloak elements synchronously before deferred scripts/CSS execute -->
    <style>[x-cloak] { display: none !important; }</style>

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
                silentRefreshing: false,
                lastFoodsSignature: null,
                locationLoading: false,
                locationNotice: '',
                userLocation: null,
                savedUserLocation: @json(auth()->check() && auth()->user()->latitude !== null && auth()->user()->longitude !== null ? ['latitude' => (float) auth()->user()->latitude, 'longitude' => (float) auth()->user()->longitude, 'source' => 'profile'] : null),
                distanceCacheKey: null,
                distanceCache: {},
                showFilterDrawer: false,
                itemsCount: 0,
                totalFavoritesCount: (typeof window !== 'undefined' && typeof window.__initialTotalFavoritesCount === 'number') ? window.__initialTotalFavoritesCount : null,
                foods: [],
                initialized: false,
                _ssrHydrated: false,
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

                    if (
                        showLoading === false &&
                        !this._ssrHydrated &&
                        window.__initialMarketplaceState &&
                        window.__initialMarketplaceState.path === path &&
                        this.filters.sort === 'latest' &&
                        !this.filters.search &&
                        this.filters.category === 'all' &&
                        this.filters.provider_id === 'all' &&
                        !this.filters.min_price &&
                        !this.filters.max_price &&
                        (path !== '/donations' || this.filters.type === 'donated') &&
                        (path === '/donations' || this.filters.type === 'all')
                    ) {
                        this._ssrHydrated = true;
                        this.foods = window.__initialMarketplaceState.data || [];
                        this.itemsCount = window.__initialMarketplaceState.count || 0;
                        this.initialized = true;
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
                        const res = await fetch(`/marketplace/api/search?${params.toString()}`, {
                            cache: 'no-store',
                            headers: { 'Accept': 'application/json' }
                        });
                        const json = await res.json();
                        this.foods = json.data || [];
                        this.itemsCount = json.count || 0;
                        this.lastFoodsSignature = JSON.stringify(
                            this.foods.map((f) => [f.id, f.quantity, f.price, f.updated_at || '', Boolean(f.is_expired), Boolean(f.is_favorited)])
                        );
                        if (typeof json.total_favorites_count === 'number') {
                            this.totalFavoritesCount = json.total_favorites_count;
                        }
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
                async silentRefreshFoods() {
                    const path = window.location.pathname;
                    if (!this.isMarketplaceRoute(path)) return;
                    if (document.visibilityState !== 'visible') return;
                    if (this.loading || this.silentRefreshing) return;
                    if (this.reserveModalOpen || this.ngoModalOpen || this.foodDetailModalOpen) return;

                    const activeEl = document.activeElement;
                    if (activeEl && ['INPUT', 'TEXTAREA', 'SELECT'].includes(activeEl.tagName)) return;

                    let userCoords = null;
                    if (this.filters.sort === 'nearest') {
                        if (this.userLocation && this.isValidCoord(this.userLocation.latitude, this.userLocation.longitude)) {
                            userCoords = this.userLocation;
                        } else {
                            return;
                        }
                    }

                    const params = new URLSearchParams();
                    if (path === '/favorites') params.append('only_favorites', '1');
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

                    this.silentRefreshing = true;
                    try {
                        const res = await fetch(`/marketplace/api/search?${params.toString()}`, {
                            cache: 'no-store',
                            credentials: 'same-origin',
                            headers: { 'Accept': 'application/json' }
                        });
                        if (!res.ok) return;
                        const json = await res.json();
                        const nextFoods = Array.isArray(json.data) ? json.data : [];
                        const nextSig = JSON.stringify(
                            nextFoods.map((f) => [f.id, f.quantity, f.price, f.updated_at || '', Boolean(f.is_expired), Boolean(f.is_favorited)])
                        );
                        if (nextSig === this.lastFoodsSignature) {
                            return;
                        }
                        this.lastFoodsSignature = nextSig;
                        this.foods = nextFoods;
                        this.itemsCount = json.count || nextFoods.length;
                        if (typeof json.total_favorites_count === 'number') {
                            this.totalFavoritesCount = json.total_favorites_count;
                        }
                        this.initialized = true;
                        window.dispatchEvent(new CustomEvent('marketplace-foods-updated', {
                            detail: {
                                foods: this.foods,
                                current_user: json.current_user || null,
                                providers: json.providers || []
                            }
                        }));
                    } catch (e) {
                        // Ignore silent background refresh errors
                    } finally {
                        this.silentRefreshing = false;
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
                            if (typeof this.totalFavoritesCount === 'number') {
                                this.totalFavoritesCount = Math.max(0, this.totalFavoritesCount - 1);
                            }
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
                },
                // Shared Food Details Modal State (Informational popup triggered from food card titles)
                foodDetailModalOpen: false,
                foodDetailItem: null,
                formatFoodWeight(weight) {
                    if (weight === null || weight === undefined || weight === '') return 'Not specified';
                    const num = Number(weight);
                    if (!Number.isFinite(num) || num <= 0) return 'Not specified';
                    return parseFloat(num.toFixed(3)) + ' kg';
                },
                openFoodDetailModal(item) {
                    if (!item || !item.id) return;
                    const weightDisplay = item.formatted_weight
                        ? (item.formatted_weight + ' kg')
                        : this.formatFoodWeight(item.approximate_weight);
                    this.foodDetailItem = {
                        id: item.id,
                        user_id: item.user_id || item.provider_id || null,
                        provider_id: item.provider_id || item.user_id || null,
                        provider_name: item.provider_name || 'Food Provider',
                        provider_address: item.provider_address || null,
                        distance_km: (item.distance_km !== null && item.distance_km !== undefined) ? item.distance_km : null,
                        food_name: item.food_name || 'Food Listing',
                        description: item.description ? String(item.description).trim() : '',
                        category: item.category || 'General',
                        image_url: item.image_url || '{{ asset("images/default-food.png") }}',
                        approximate_weight_display: weightDisplay,
                        expiration_time: item.expiration_time || 'Not specified',
                        average_rating: Number(item.average_rating || 0),
                        reviews_count: parseInt(item.reviews_count || 0, 10) || 0,
                        pickup_window: item.pickup_window || 'Flexible',
                        quantity: parseInt(item.quantity ?? 0, 10) || 0,
                        donation_status: Boolean(item.donation_status),
                        price: parseFloat(String(item.price || '0').replace(/,/g, '')) || 0,
                        price_formatted: (item.price !== undefined && item.price !== null) ? String(item.price) : '0.00',
                        is_expired: Boolean(item.is_expired),
                    };
                    this.reserveModalOpen = false;
                    this.ngoModalOpen = false;
                    this.foodDetailModalOpen = true;
                },
                closeFoodDetailModal() {
                    this.foodDetailModalOpen = false;
                }
            });
        });
    </script>
    
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <style>
        [x-cloak] { display: none !important; }
        body { font-family: 'Poppins', sans-serif; }

        /* Hide visual scrollbars cleanly across the app while keeping scrolling functional */
        * {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        *::-webkit-scrollbar {
            display: none;
            width: 0;
            height: 0;
        }

        /* Consistent native dropdown chevron alignment inside right padding */
        select:not([multiple]):not([size]) {
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='2.2' stroke='%23666666'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19.5 8.25l-7.5 7.5-7.5-7.5'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.85rem center;
            background-size: 0.85rem 0.85rem;
            padding-right: 2.35rem !important;
        }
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

            <!-- Flash Toast Notifications (Auto-dismiss cleanly after 3000ms without close button) -->
            <div class="max-w-7xl mx-auto px-4 sm:px-8 mt-4 w-full space-y-2">
                @if (session('success'))
                    <div x-data="{ show: true, timer: null }"
                         x-init="clearTimeout(timer); timer = setTimeout(() => show = false, 3000)"
                         x-show="show"
                         x-transition.opacity.duration.300ms
                         class="p-4 rounded-xl bg-[#22C55E]/10 border border-[#22C55E]/20 text-[#2E7D32] flex items-center shadow-xs">
                        <div class="flex items-center gap-3 text-sm font-medium">
                            <i class="fa-solid fa-circle-check text-base shrink-0"></i>
                            <span>{{ session('success') }}</span>
                        </div>
                    </div>
                @endif

                @if (session('error'))
                    <div x-data="{ show: true, timer: null }"
                         x-init="clearTimeout(timer); timer = setTimeout(() => show = false, 3000)"
                         x-show="show"
                         x-transition.opacity.duration.300ms
                         class="p-4 rounded-xl bg-[#EF4444]/10 border border-[#EF4444]/20 text-[#EF4444] flex items-center shadow-xs">
                        <div class="flex items-center gap-3 text-sm font-medium">
                            <i class="fa-solid fa-circle-exclamation text-base shrink-0"></i>
                            <span>{{ session('error') }}</span>
                        </div>
                    </div>
                @endif

                @if (session('warning'))
                    <div x-data="{ show: true, timer: null }"
                         x-init="clearTimeout(timer); timer = setTimeout(() => show = false, 3000)"
                         x-show="show"
                         x-transition.opacity.duration.300ms
                         class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 flex items-center shadow-xs">
                        <div class="flex items-center gap-3 text-sm font-medium">
                            <i class="fa-solid fa-triangle-exclamation text-base shrink-0"></i>
                            <span>{{ session('warning') }}</span>
                        </div>
                    </div>
                @endif

                @if (session('info'))
                    <div x-data="{ show: true, timer: null }"
                         x-init="clearTimeout(timer); timer = setTimeout(() => show = false, 3000)"
                         x-show="show"
                         x-transition.opacity.duration.300ms
                         class="p-4 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 flex items-center shadow-xs">
                        <div class="flex items-center gap-3 text-sm font-medium">
                            <i class="fa-solid fa-circle-info text-base shrink-0"></i>
                            <span>{{ session('info') }}</span>
                        </div>
                    </div>
                @endif

                @if ($errors->any())
                    <div x-data="{ show: true, timer: null }"
                         x-init="clearTimeout(timer); timer = setTimeout(() => show = false, 3000)"
                         x-show="show"
                         x-transition.opacity.duration.300ms
                         class="p-4 rounded-xl bg-[#EF4444]/10 border border-[#EF4444]/20 text-[#EF4444] flex items-start shadow-xs">
                        <div class="text-xs font-medium space-y-1">
                            @foreach ($errors->all() as $error)
                                <div class="flex items-center gap-2"><i class="fa-solid fa-circle-exclamation shrink-0"></i><span>{{ $error }}</span></div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <!-- Page Main Content View (Match Home & Available Donations top spacing across other pages) -->
            @php
                $isMarketplaceReferencePage = request()->routeIs('home', 'marketplace.index', 'donations.index');
            @endphp
            <main id="leftoverlink-main-content" class="flex-1 {{ $isMarketplaceReferencePage ? 'p-4 sm:p-8' : 'px-4 pb-4 pt-1 sm:px-8 sm:pb-8 sm:pt-1' }}">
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
                            <p class="text-[11px] font-semibold" :class="$store.marketplace.reserveItem.donation_status ? 'text-[#CA8A04]' : 'text-[#2E7D32]'" x-text="$store.marketplace.reserveItem.donation_status ? 'FREE Donation' : ('৳' + Number($store.marketplace.reserveItem.price).toFixed(2) + ' per item')"></p>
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

    <!-- Shared Viewport-Level Food Details Modal (Informational Popup from Food Card Titles) -->
    <div x-data
         x-show="$store.marketplace.foodDetailModalOpen"
         x-cloak
         @keydown.escape.window="$store.marketplace.closeFoodDetailModal()"
         @click.self="$store.marketplace.closeFoodDetailModal()"
         class="fixed inset-0 z-[9998] overflow-y-auto bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
        <template x-if="$store.marketplace.foodDetailItem">
            <div @click.stop class="bg-white w-full max-w-lg max-h-[90vh] rounded-2xl shadow-2xl border border-gray-100 flex flex-col overflow-hidden text-left">
                <!-- Prominent Food Image Header -->
                <div class="relative h-48 sm:h-52 bg-gray-100 shrink-0">
                    <img :src="$store.marketplace.foodDetailItem.image_url"
                         :alt="$store.marketplace.foodDetailItem.food_name"
                         class="w-full h-full object-cover">

                    <div class="absolute top-3 left-3 flex flex-wrap gap-1.5">
                        <span x-show="$store.marketplace.foodDetailItem.donation_status"
                              class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#FACC15] text-[#422006] shadow-xs">
                            <i class="fa-solid fa-hand-holding-heart mr-1"></i> Donation
                        </span>
                        <span x-show="!$store.marketplace.foodDetailItem.donation_status"
                              class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#2E7D32] text-white shadow-xs">
                            <i class="fa-solid fa-tags mr-1"></i> Discounted
                        </span>
                        <span x-show="$store.marketplace.foodDetailItem.is_expired"
                              class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-[#EF4444] text-white shadow-xs">
                            Expired
                        </span>
                    </div>

                    <button type="button"
                            @click="$store.marketplace.closeFoodDetailModal()"
                            aria-label="Close food details modal"
                            class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/90 hover:bg-white text-[#222222] flex items-center justify-center shadow-sm transition-colors">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>

                    <div class="absolute bottom-2.5 left-3">
                        <span class="px-2.5 py-0.5 rounded-md text-[10px] font-semibold bg-black/65 text-white backdrop-blur-xs"
                              x-text="$store.marketplace.foodDetailItem.category"></span>
                    </div>
                </div>

                <!-- Scrollable Food Information Body -->
                <div class="p-5 sm:p-6 overflow-y-auto space-y-4 flex-1">
                    <!-- Top Row: Food Name (Left) + Average Food Rating (Upper-Right Corner) -->
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="text-lg sm:text-xl font-heading font-extrabold text-[#222222] leading-snug break-words"
                                x-text="$store.marketplace.foodDetailItem.food_name"></h3>
                            <p class="text-xs text-[#666666] mt-0.5 flex items-center gap-1.5">
                                <i class="fa-solid fa-store text-[#2E7D32]"></i>
                                <span class="font-medium text-[#222222]" x-text="$store.marketplace.foodDetailItem.provider_name"></span>
                            </p>
                        </div>

                        <!-- Average Food Reviews/Rating (Upper-right corner of info section) -->
                        <div class="shrink-0 text-right">
                            <template x-if="$store.marketplace.foodDetailItem.reviews_count > 0">
                                <div class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-amber-50 border border-amber-200/80 text-amber-600 text-xs font-bold">
                                    <i class="fa-solid fa-star text-amber-500"></i>
                                    <span x-text="Number($store.marketplace.foodDetailItem.average_rating).toFixed(1)"></span>
                                    <span class="text-[10px] font-medium text-[#666666]"
                                          x-text="'(' + $store.marketplace.foodDetailItem.reviews_count + ')'"></span>
                                </div>
                            </template>
                            <template x-if="!$store.marketplace.foodDetailItem.reviews_count || $store.marketplace.foodDetailItem.reviews_count === 0">
                                <span class="inline-block px-2.5 py-1 rounded-xl bg-gray-100 text-[11px] text-[#666666] font-medium italic">
                                    No reviews yet
                                </span>
                            </template>
                        </div>
                    </div>

                    <!-- Description Underneath -->
                    <div class="bg-[#FFF9E8]/60 border border-[#EFE5CD]/80 rounded-xl p-3.5">
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-[#666666] mb-1">Description</span>
                        <p class="text-xs sm:text-sm text-[#444444] leading-relaxed whitespace-pre-line"
                           x-text="$store.marketplace.foodDetailItem.description ? $store.marketplace.foodDetailItem.description : 'No description provided.'"></p>
                    </div>

                    <!-- Organized Listing Metadata Grid -->
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div class="bg-[#F9FAF9] border border-gray-100 rounded-xl p-3">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-[#666666]">Price</span>
                            <p class="mt-0.5 text-sm font-heading font-bold"
                               :class="$store.marketplace.foodDetailItem.donation_status ? 'text-[#CA8A04]' : 'text-[#2E7D32]'"
                               x-text="$store.marketplace.foodDetailItem.donation_status ? 'FREE (৳0.00)' : ('৳' + Number($store.marketplace.foodDetailItem.price).toFixed(2))"></p>
                        </div>

                        <div class="bg-[#F9FAF9] border border-gray-100 rounded-xl p-3">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-[#666666]">Listing Type</span>
                            <p class="mt-0.5 font-semibold text-[#222222]"
                               x-text="$store.marketplace.foodDetailItem.donation_status ? 'Free Donation' : 'Discounted Listing'"></p>
                        </div>

                        <div class="bg-[#F9FAF9] border border-gray-100 rounded-xl p-3">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-[#666666]">Available Quantity</span>
                            <p class="mt-0.5 font-semibold text-[#222222]"
                               x-text="$store.marketplace.foodDetailItem.quantity + ($store.marketplace.foodDetailItem.quantity === 1 ? ' item left' : ' items left')"></p>
                        </div>

                        <div class="bg-[#F9FAF9] border border-gray-100 rounded-xl p-3">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-[#666666]">Approximate Weight</span>
                            <p class="mt-0.5 font-semibold text-[#222222]"
                               x-text="$store.marketplace.foodDetailItem.approximate_weight_display"></p>
                        </div>

                        <div class="bg-[#F9FAF9] border border-gray-100 rounded-xl p-3">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-[#666666]">Expiry Date</span>
                            <p class="mt-0.5 font-semibold text-[#222222]"
                               x-text="$store.marketplace.foodDetailItem.expiration_time"></p>
                        </div>

                        <div class="bg-[#F9FAF9] border border-gray-100 rounded-xl p-3">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-[#666666]">Pickup Time</span>
                            <p class="mt-0.5 font-semibold text-[#222222]"
                               x-text="$store.marketplace.foodDetailItem.pickup_window"></p>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>

    <!-- Shared Food Provider Profile Modal (Used by Map Marker Popup and Food Cards) -->
    <script>
        window.openProviderProfileModal = function (providerId, distanceKm) {
            window.dispatchEvent(new CustomEvent('open-provider-profile', {
                detail: { providerId: providerId, distanceKm: distanceKm }
            }));
        };

        function providerProfileModalComponent() {
            return {
                modalOpen: false,
                loading: false,
                error: '',
                provider: null,
                listings: [],
                markerDistanceKm: null,
                async openModal(detail) {
                    if (!detail || !detail.providerId) return;
                    this.modalOpen = true;
                    this.loading = true;
                    this.error = '';
                    this.provider = null;
                    this.listings = [];
                    this.markerDistanceKm = (detail.distanceKm !== null && detail.distanceKm !== undefined && Number.isFinite(Number(detail.distanceKm)))
                        ? Number(detail.distanceKm)
                        : null;

                    try {
                        const params = new URLSearchParams();
                        const store = window.Alpine ? Alpine.store('marketplace') : null;
                        const currentUser = window.marketplaceCurrentUser || (store && (store.userLocation || store.savedUserLocation)) || null;
                        if (currentUser && currentUser.latitude && currentUser.longitude) {
                            params.append('user_lat', currentUser.latitude);
                            params.append('user_lng', currentUser.longitude);
                        }
                        const query = params.toString();
                        const res = await fetch('/marketplace/api/providers/' + Number(detail.providerId) + (query ? '?' + query : ''), {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (!res.ok) {
                            throw new Error('Unable to load food provider profile.');
                        }
                        const data = await res.json();
                        this.provider = data.provider || null;
                        this.listings = data.listings || [];
                    } catch (e) {
                        this.error = e.message || 'Could not load food provider details.';
                    } finally {
                        this.loading = false;
                    }
                },
                closeModal() {
                    this.modalOpen = false;
                    this.loading = false;
                    this.error = '';
                },
                formattedDistance() {
                    if (this.markerDistanceKm !== null) {
                        return this.markerDistanceKm.toFixed(1) + ' km away';
                    }
                    if (this.provider && this.provider.distance_km !== null && this.provider.distance_km !== undefined) {
                        return Number(this.provider.distance_km).toFixed(1) + ' km away';
                    }
                    return 'Distance unavailable';
                }
            };
        }
    </script>

    <div x-data="providerProfileModalComponent()"
         @open-provider-profile.window="openModal($event.detail)"
         @keydown.escape.window="if (modalOpen) closeModal()">
        <template x-teleport="body">
            <div x-show="modalOpen"
                 x-cloak
                 @click.self="closeModal()"
                 class="fixed inset-0 z-[9999] bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
                <div @click.stop class="bg-white w-full max-w-2xl max-h-[85vh] rounded-2xl shadow-2xl border border-gray-100 flex flex-col overflow-hidden text-left">

                    <!-- Modal Header with Close Button -->
                    <div class="px-6 py-4 border-b border-gray-100 flex items-start justify-between gap-4 shrink-0 bg-white">
                        <div class="flex items-center gap-3.5 min-w-0">
                            <div class="w-12 h-12 rounded-full bg-[#2E7D32]/10 text-[#2E7D32] flex items-center justify-center font-bold text-lg overflow-hidden shrink-0">
                                <template x-if="provider && provider.profile_photo_url">
                                    <img :src="provider.profile_photo_url" :alt="provider.name" class="w-full h-full object-cover">
                                </template>
                                <template x-if="!provider || !provider.profile_photo_url">
                                    <span x-text="provider && provider.name ? provider.name.charAt(0).toUpperCase() : 'P'"></span>
                                </template>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-lg font-heading font-bold text-[#222222] truncate" x-text="provider ? provider.name : 'Food Provider Profile'"></h3>
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[#666666] mt-0.5">
                                    <template x-if="provider && provider.address">
                                        <span class="inline-flex items-center gap-1"><i class="fa-solid fa-location-dot text-[#2E7D32]"></i> <span x-text="provider.address"></span></span>
                                    </template>
                                    <span class="inline-flex items-center gap-1 text-[#2E7D32] font-medium">
                                        <i class="fa-solid fa-location-arrow"></i>
                                        <span x-text="formattedDistance()"></span>
                                    </span>
                                    <template x-if="provider && provider.reviews_count > 0">
                                        <span class="inline-flex items-center gap-1 text-amber-500 font-semibold">
                                            <i class="fa-solid fa-star"></i>
                                            <span x-text="Number(provider.average_rating).toFixed(1) + ' / 5.0'"></span>
                                            <span class="text-[#666666] font-normal" x-text="'(' + provider.reviews_count + (provider.reviews_count === 1 ? ' review)' : ' reviews)')"></span>
                                        </span>
                                    </template>
                                    <template x-if="provider && (!provider.reviews_count || provider.reviews_count === 0)">
                                        <span class="text-gray-400 italic">No reviews yet</span>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <button type="button"
                                @click="closeModal()"
                                aria-label="Close provider profile modal"
                                class="w-8 h-8 rounded-full bg-gray-100 hover:bg-gray-200 text-[#666666] hover:text-[#222222] flex items-center justify-center shrink-0 transition-colors">
                            <i class="fa-solid fa-xmark text-sm"></i>
                        </button>
                    </div>

                    <!-- Scrollable Modal Body -->
                    <div class="p-6 overflow-y-auto space-y-4 flex-1">
                        <template x-if="!loading && error">
                            <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs font-medium" x-text="error"></div>
                        </template>

                        <template x-if="!loading && !error && provider">
                            <div class="space-y-4">
                                <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                                    <h4 class="text-sm font-heading font-bold text-[#222222]">Available Food Listings</h4>
                                    <span class="text-xs text-[#666666]" x-text="listings.length + (listings.length === 1 ? ' item' : ' items')"></span>
                                </div>

                                <template x-if="listings.length === 0">
                                    <div class="p-8 rounded-xl bg-[#F5F5F5] text-center space-y-1">
                                        <p class="text-sm font-semibold text-[#222222]">No active food listings available</p>
                                        <p class="text-xs text-[#666666]">This provider currently has no active surplus items listed.</p>
                                    </div>
                                </template>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-show="listings.length > 0">
                                    <template x-for="listing in listings" :key="listing.id">
                                        <div class="bg-white rounded-xl border border-gray-200/80 overflow-hidden shadow-xs flex flex-col">
                                            <div class="relative h-32 bg-gray-100 shrink-0">
                                                <img :src="listing.image_url" :alt="listing.food_name" class="w-full h-full object-cover">
                                                <span x-show="listing.donation_status" class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-[#FACC15] text-[#422006]">Donation</span>
                                                <span x-show="!listing.donation_status" class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-[#2E7D32] text-white">Discounted</span>
                                            </div>
                                            <div class="p-3.5 space-y-2 flex-1 flex flex-col justify-between text-xs">
                                                <div>
                                                    <h5 class="font-bold text-[#222222] line-clamp-1" x-text="listing.food_name"></h5>
                                                    <p class="text-[11px] text-[#666666]" x-text="listing.category"></p>
                                                </div>
                                                <div class="space-y-1 pt-2 border-t border-gray-100 text-[11px] text-[#666666]">
                                                    <div class="flex items-center justify-between">
                                                        <span class="font-bold text-sm" :class="listing.donation_status ? 'text-[#CA8A04]' : 'text-[#2E7D32]'" x-text="listing.donation_status ? 'FREE' : ('৳' + listing.price)"></span>
                                                        <span class="px-2 py-0.5 rounded bg-[#F5F5F5] text-[#222222] font-medium" x-text="listing.quantity + ' left'"></span>
                                                    </div>
                                                    <div x-show="listing.expiration_time">Expires: <strong class="text-[#222222]" x-text="listing.expiration_time"></strong></div>
                                                    <div x-show="listing.pickup_window">Pickup: <strong class="text-[#222222]" x-text="listing.pickup_window"></strong></div>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </template>
    </div>

    @auth
        @if(\App\Services\FcmPushService::isWebConfigured())
            <script src="https://www.gstatic.com/firebasejs/10.14.1/firebase-app-compat.js"></script>
            <script src="https://www.gstatic.com/firebasejs/10.14.1/firebase-messaging-compat.js"></script>
        @endif
        <script>
            (function () {
                const AUTH_USER_ID = {{ (int) auth()->id() }};
                const STORAGE_KEY = `leftoverlink_fcm_token_user_${AUTH_USER_ID}`;
                const FG_DEDUP_KEY = 'leftoverlink_last_fg_push';
                const webConfig = {{ \Illuminate\Support\Js::from(\App\Services\FcmPushService::isWebConfigured() ? \App\Services\FcmPushService::publicWebConfig() : null) }};
                let registeredTokenHashes = {{ \Illuminate\Support\Js::from(\App\Services\FcmPushService::registeredTokenHashesForUser(auth()->user())) }};
                let messagingInstance = null;
                let syncInFlightPromise = null;
                let diagnosticsState = {
                    permission: ('Notification' in window) ? Notification.permission : 'unsupported',
                    webConfigured: Boolean(webConfig && webConfig.apiKey && webConfig.projectId && webConfig.messagingSenderId && webConfig.appId && webConfig.vapidKey),
                    serverConfigured: {{ (\App\Services\FcmPushService::serverCredentialDiagnostics()['valid'] && \App\Services\FcmPushService::serverCredentialDiagnostics()['project_id_matches_web']) ? 'true' : 'false' }},
                    serverStatusReason: '{{ !\App\Services\FcmPushService::serverCredentialDiagnostics()['valid'] ? \App\Services\FcmPushService::serverCredentialDiagnostics()['reason'] : (\App\Services\FcmPushService::serverCredentialDiagnostics()['project_id_matches_web'] ? 'ok' : 'project_mismatch') }}',
                    serviceWorkerSupported: ('serviceWorker' in navigator),
                    serviceWorkerRegistered: false,
                    serviceWorkerActive: false,
                    serviceWorkerState: 'not_registered',
                    serviceWorkerScope: null,
                    hasPushSubscription: false,
                    hasFcmToken: false,
                    backendRegistration: 'not_registered',
                    activeDevicesCount: registeredTokenHashes.length,
                    lastError: null,
                };

                async function refreshDiagnosticsSnapshot(overrides = {}, includeServerCheck = false) {
                    diagnosticsState.permission = ('Notification' in window) ? Notification.permission : 'unsupported';
                    diagnosticsState.webConfigured = Boolean(webConfig && webConfig.apiKey && webConfig.projectId && webConfig.messagingSenderId && webConfig.appId && webConfig.vapidKey);
                    diagnosticsState.serviceWorkerSupported = ('serviceWorker' in navigator);

                    if (includeServerCheck) {
                        try {
                            const cfgRes = await fetch(`{{ route('fcm.public-config') }}`, {
                                credentials: 'same-origin',
                                cache: 'no-store',
                                headers: { 'Accept': 'application/json' },
                            });
                            if (cfgRes.ok) {
                                const cfg = await cfgRes.json();
                                if (typeof cfg.server_configured === 'boolean') {
                                    diagnosticsState.serverConfigured = cfg.server_configured;
                                }
                                if (cfg.server_status_reason) {
                                    diagnosticsState.serverStatusReason = cfg.server_status_reason;
                                }
                            }
                        } catch (e) {
                            // Keep initial server diagnostic state on transient network errors
                        }
                    }

                    if ('serviceWorker' in navigator) {
                        try {
                            const reg = await navigator.serviceWorker.getRegistration('/');
                            diagnosticsState.serviceWorkerRegistered = Boolean(reg);
                            diagnosticsState.serviceWorkerScope = reg ? reg.scope : null;
                            if (reg && reg.active) {
                                diagnosticsState.serviceWorkerState = reg.active.state || 'activated';
                                diagnosticsState.serviceWorkerActive = reg.active.state === 'activated';
                            } else if (reg && reg.waiting) {
                                diagnosticsState.serviceWorkerState = 'waiting';
                                diagnosticsState.serviceWorkerActive = false;
                            } else if (reg && reg.installing) {
                                diagnosticsState.serviceWorkerState = 'installing';
                                diagnosticsState.serviceWorkerActive = false;
                            } else {
                                diagnosticsState.serviceWorkerState = 'not_registered';
                                diagnosticsState.serviceWorkerActive = false;
                            }

                            if (reg && reg.pushManager && typeof reg.pushManager.getSubscription === 'function') {
                                const sub = await reg.pushManager.getSubscription();
                                diagnosticsState.hasPushSubscription = Boolean(sub);
                            } else {
                                diagnosticsState.hasPushSubscription = false;
                            }
                        } catch (e) {
                            diagnosticsState.serviceWorkerRegistered = false;
                            diagnosticsState.serviceWorkerActive = false;
                            diagnosticsState.serviceWorkerState = 'error';
                            diagnosticsState.hasPushSubscription = false;
                        }
                    }

                    Object.assign(diagnosticsState, overrides);
                    return { ...diagnosticsState };
                }

                async function sha256Hex(value) {
                    if (!value || !window.crypto || !window.crypto.subtle || typeof TextEncoder === 'undefined') {
                        return null;
                    }
                    try {
                        const encoded = new TextEncoder().encode(String(value).trim());
                        const digest = await window.crypto.subtle.digest('SHA-256', encoded);
                        return Array.from(new Uint8Array(digest))
                            .map((b) => b.toString(16).padStart(2, '0'))
                            .join('');
                    } catch (e) {
                        return null;
                    }
                }

                async function isTokenOwnedByCurrentUser(token) {
                    if (!token || !Array.isArray(registeredTokenHashes) || registeredTokenHashes.length === 0) {
                        return false;
                    }
                    const hash = await sha256Hex(token);
                    if (hash) {
                        return registeredTokenHashes.includes(hash);
                    }
                    return localStorage.getItem(STORAGE_KEY) === token;
                }

                async function notifyFcmState(registered, devicesCount = null, overrides = {}) {
                    const count = typeof devicesCount === 'number' ? devicesCount : registeredTokenHashes.length;
                    const diag = await refreshDiagnosticsSnapshot({
                        activeDevicesCount: count,
                        ...overrides,
                    });
                    window.dispatchEvent(new CustomEvent('leftoverlink-fcm-state-changed', {
                        detail: {
                            registered: Boolean(registered),
                            devicesCount: count,
                            diagnostics: diag,
                        },
                    }));
                }

                function getMessaging() {
                    if (!webConfig || typeof firebase === 'undefined') {
                        diagnosticsState.lastError = !webConfig
                            ? 'Firebase Web SDK configuration is missing in environment.'
                            : 'Firebase Web SDK failed to load.';
                        return null;
                    }
                    if (!firebase.apps.length) {
                        firebase.initializeApp({
                            apiKey: webConfig.apiKey,
                            authDomain: webConfig.authDomain,
                            projectId: webConfig.projectId,
                            storageBucket: webConfig.storageBucket,
                            messagingSenderId: webConfig.messagingSenderId,
                            appId: webConfig.appId,
                        });
                    }
                    if (!messagingInstance && firebase.messaging.isSupported && firebase.messaging.isSupported()) {
                        messagingInstance = firebase.messaging();
                    } else if (!messagingInstance && typeof firebase.messaging === 'function') {
                        try {
                            messagingInstance = firebase.messaging();
                        } catch (e) {
                            diagnosticsState.lastError = (e && e.message) ? e.message : 'Firebase Messaging is unsupported in this browser.';
                            return null;
                        }
                    }
                    if (!messagingInstance) {
                        diagnosticsState.lastError = 'Firebase Messaging is not supported in this browser context.';
                    }
                    return messagingInstance;
                }

                async function registerServiceWorker() {
                    if (!webConfig || !('serviceWorker' in navigator)) return null;
                    const qs = new URLSearchParams({
                        apiKey: webConfig.apiKey,
                        authDomain: webConfig.authDomain,
                        projectId: webConfig.projectId,
                        storageBucket: webConfig.storageBucket,
                        messagingSenderId: webConfig.messagingSenderId,
                        appId: webConfig.appId,
                    });
                    const registration = await navigator.serviceWorker.register(`/firebase-messaging-sw.js?${qs.toString()}`, {
                        scope: '/',
                        updateViaCache: 'none',
                    });
                    const readyRegistration = await navigator.serviceWorker.ready;
                    return (readyRegistration && readyRegistration.active) ? readyRegistration : registration;
                }

                async function syncTokenToServer(token, previousToken = null) {
                    const payload = { token };
                    if (previousToken && previousToken !== token) {
                        payload.previous_token = previousToken;
                    }
                    const res = await fetch(`{{ route('fcm.tokens.store') }}`, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify(payload),
                    });
                    if (!res.ok) {
                        let errorMessage = `Failed to save browser notification token on the server (HTTP ${res.status}).`;
                        try {
                            const errBody = await res.json();
                            if (errBody && errBody.message) {
                                errorMessage = errBody.message;
                            }
                        } catch (e) {
                            // Keep status-based fallback message
                        }
                        return { __error: true, status: res.status, message: errorMessage };
                    }
                    const data = await res.json();
                    localStorage.setItem(STORAGE_KEY, token);
                    if (previousToken && previousToken !== token) {
                        const prevHash = await sha256Hex(previousToken);
                        if (prevHash) {
                            registeredTokenHashes = registeredTokenHashes.filter((h) => h !== prevHash);
                        }
                    }
                    if (data.registered_token_hash && !registeredTokenHashes.includes(data.registered_token_hash)) {
                        registeredTokenHashes.push(data.registered_token_hash);
                    }
                    return data;
                }

                function shouldDisplayForegroundDesktopNotification(dedupSignature) {
                    if (document.visibilityState !== 'visible') return false;
                    if (!('Notification' in window) || Notification.permission !== 'granted') return false;
                    try {
                        const raw = localStorage.getItem(FG_DEDUP_KEY);
                        const now = Date.now();
                        if (raw) {
                            const prev = JSON.parse(raw);
                            if (prev && prev.sig === dedupSignature && (now - Number(prev.ts || 0)) < 2500) {
                                return false;
                            }
                        }
                        localStorage.setItem(FG_DEDUP_KEY, JSON.stringify({ sig: dedupSignature, ts: now }));
                    } catch (e) {
                        // Continue gracefully if storage is restricted
                    }
                    return true;
                }

                function attachForegroundListener(messaging) {
                    if (!messaging || messaging._leftoverLinkBound) return;
                    messaging._leftoverLinkBound = true;
                    messaging.onMessage((payload) => {
                        const notif = (payload && payload.notification) ? payload.notification : {};
                        const data = (payload && payload.data) ? payload.data : {};
                        console.info('[LeftoverLink FCM] Foreground push payload received.', { type: data.type || 'general' });
                        window.dispatchEvent(new CustomEvent('leftoverlink-notification-received'));

                        const title = notif.title || data.title || 'LeftoverLink';
                        const body = notif.body || data.body || 'You have a new update.';
                        const actionUrl = data.action_url || '/';
                        const tag = `ll-${data.type || 'msg'}-${data.related_id || ''}`;
                        const dedupSignature = `${tag}|${title}|${body}`;

                        if (shouldDisplayForegroundDesktopNotification(dedupSignature)) {
                            (async () => {
                                try {
                                    if ('serviceWorker' in navigator) {
                                        const reg = await navigator.serviceWorker.ready;
                                        if (reg && typeof reg.showNotification === 'function') {
                                            await reg.showNotification(title, {
                                                body,
                                                tag,
                                                renotify: true,
                                                data: { action_url: actionUrl },
                                            });
                                            return;
                                        }
                                    }
                                } catch (swErr) {
                                    console.warn('ServiceWorker foreground notification fallback triggered:', swErr);
                                }

                                try {
                                    const desktopNotif = new Notification(title, {
                                        body,
                                        tag,
                                    });
                                    desktopNotif.onclick = () => {
                                        window.focus();
                                        if (actionUrl) {
                                            window.location.href = actionUrl;
                                        }
                                        desktopNotif.close();
                                    };
                                } catch (e) {
                                    console.warn('Foreground desktop notification skipped:', e);
                                }
                            })();
                        }
                    });
                }

                async function runSyncExistingRegistration() {
                    if (!webConfig || !('Notification' in window) || !('serviceWorker' in navigator)) {
                        await notifyFcmState(false, registeredTokenHashes.length, {
                            hasFcmToken: false,
                            backendRegistration: 'not_registered',
                        });
                        return { registered: false, devicesCount: registeredTokenHashes.length, diagnostics: { ...diagnosticsState } };
                    }

                    if (registeredTokenHashes.length === 0) {
                        localStorage.removeItem(STORAGE_KEY);
                        await notifyFcmState(false, 0, {
                            hasFcmToken: false,
                            backendRegistration: 'not_registered',
                            lastError: null,
                        });
                        return { registered: false, devicesCount: 0, diagnostics: { ...diagnosticsState } };
                    }

                    if (Notification.permission !== 'granted') {
                        await notifyFcmState(false, registeredTokenHashes.length, {
                            hasFcmToken: false,
                            backendRegistration: 'not_registered',
                        });
                        return { registered: false, devicesCount: registeredTokenHashes.length, diagnostics: { ...diagnosticsState } };
                    }

                    try {
                        const messaging = getMessaging();
                        const registration = await registerServiceWorker();
                        if (!messaging || !registration) {
                            await notifyFcmState(false, registeredTokenHashes.length, {
                                hasFcmToken: false,
                                backendRegistration: 'not_registered',
                            });
                            return { registered: false, devicesCount: registeredTokenHashes.length, diagnostics: { ...diagnosticsState } };
                        }

                        const tokenOptions = { serviceWorkerRegistration: registration };
                        if (webConfig.vapidKey) tokenOptions.vapidKey = webConfig.vapidKey;
                        const currentToken = await messaging.getToken(tokenOptions);

                        if (!currentToken) {
                            await notifyFcmState(false, registeredTokenHashes.length, {
                                hasFcmToken: false,
                                backendRegistration: 'not_registered',
                                lastError: 'Firebase did not return an FCM registration token.',
                            });
                            return { registered: false, devicesCount: registeredTokenHashes.length, diagnostics: { ...diagnosticsState } };
                        }

                        const owned = await isTokenOwnedByCurrentUser(currentToken);
                        if (owned) {
                            localStorage.setItem(STORAGE_KEY, currentToken);
                            attachForegroundListener(messaging);
                            await notifyFcmState(true, registeredTokenHashes.length, {
                                hasFcmToken: true,
                                backendRegistration: 'successful',
                                lastError: null,
                            });
                            return { registered: true, devicesCount: registeredTokenHashes.length, diagnostics: { ...diagnosticsState } };
                        }

                        // Only refresh if this SAME user previously registered this browser token and FCM rotated it
                        const previousStoredToken = localStorage.getItem(STORAGE_KEY);
                        if (previousStoredToken && previousStoredToken !== currentToken && await isTokenOwnedByCurrentUser(previousStoredToken)) {
                            const updated = await syncTokenToServer(currentToken, previousStoredToken);
                            if (updated && !updated.__error) {
                                attachForegroundListener(messaging);
                                const count = updated.active_devices_count ?? registeredTokenHashes.length;
                                await notifyFcmState(true, count, {
                                    hasFcmToken: true,
                                    backendRegistration: 'successful',
                                    lastError: null,
                                });
                                return { registered: true, devicesCount: count, diagnostics: { ...diagnosticsState } };
                            }
                            await notifyFcmState(false, registeredTokenHashes.length, {
                                hasFcmToken: true,
                                backendRegistration: 'failed',
                                lastError: (updated && updated.message) ? updated.message : 'Failed to refresh rotated FCM token on the server.',
                            });
                            return { registered: false, devicesCount: registeredTokenHashes.length, diagnostics: { ...diagnosticsState } };
                        }

                        // Browser token is not registered to this authenticated user; never reassign another user's token automatically
                        localStorage.removeItem(STORAGE_KEY);
                        await notifyFcmState(false, registeredTokenHashes.length, {
                            hasFcmToken: false,
                            backendRegistration: 'not_registered',
                            lastError: null,
                        });
                        return { registered: false, devicesCount: registeredTokenHashes.length, diagnostics: { ...diagnosticsState } };
                    } catch (e) {
                        console.warn('Silent FCM token sync skipped:', e);
                        const errMsg = (e && e.message) ? e.message : 'FCM token synchronization failed.';
                        const fallbackRegistered = Boolean(localStorage.getItem(STORAGE_KEY)) && registeredTokenHashes.length > 0 && Notification.permission === 'granted';
                        await notifyFcmState(fallbackRegistered, registeredTokenHashes.length, {
                            hasFcmToken: fallbackRegistered,
                            backendRegistration: fallbackRegistered ? 'successful' : 'failed',
                            lastError: errMsg,
                        });
                        return { registered: fallbackRegistered, devicesCount: registeredTokenHashes.length, diagnostics: { ...diagnosticsState } };
                    }
                }

                function syncExistingRegistration() {
                    if (!syncInFlightPromise) {
                        syncInFlightPromise = runSyncExistingRegistration().finally(() => {
                            syncInFlightPromise = null;
                        });
                    }
                    return syncInFlightPromise;
                }

                window.leftoverLinkFcm = {
                    hasSyncedDeviceToken() {
                        return ('Notification' in window)
                            && Notification.permission === 'granted'
                            && Boolean(localStorage.getItem(STORAGE_KEY))
                            && Array.isArray(registeredTokenHashes)
                            && registeredTokenHashes.length > 0;
                    },
                    async getDiagnostics() {
                        return refreshDiagnosticsSnapshot({}, true);
                    },
                    syncExistingRegistration,
                    async enable() {
                        if (!webConfig) {
                            const msg = 'Firebase web push configuration is not configured yet in the environment.';
                            await notifyFcmState(false, registeredTokenHashes.length, { hasFcmToken: false, backendRegistration: 'not_registered', lastError: msg });
                            return { ok: false, message: msg };
                        }
                        if (!webConfig.vapidKey) {
                            const msg = 'Firebase Web Push VAPID public key (FIREBASE_WEB_VAPID_KEY) is not configured in the environment.';
                            await notifyFcmState(false, registeredTokenHashes.length, { hasFcmToken: false, backendRegistration: 'not_registered', lastError: msg });
                            return { ok: false, message: msg };
                        }
                        if (!('Notification' in window) || !('serviceWorker' in navigator)) {
                            const msg = 'Browser push notifications are not supported.';
                            await notifyFcmState(false, registeredTokenHashes.length, { hasFcmToken: false, backendRegistration: 'not_registered', lastError: msg });
                            return { ok: false, message: msg };
                        }
                        const permission = (Notification.permission === 'granted')
                            ? 'granted'
                            : await Notification.requestPermission();
                        if (permission !== 'granted') {
                            const msg = 'Browser notification permission was not granted.';
                            await notifyFcmState(false, registeredTokenHashes.length, { hasFcmToken: false, backendRegistration: 'not_registered', lastError: msg });
                            return { ok: false, message: msg };
                        }
                        try {
                            const messaging = getMessaging();
                            const registration = await registerServiceWorker();
                            if (!messaging || !registration) {
                                const msg = diagnosticsState.lastError || 'Unable to initialize Firebase Messaging service worker.';
                                await notifyFcmState(false, registeredTokenHashes.length, { hasFcmToken: false, backendRegistration: 'not_registered', lastError: msg });
                                return { ok: false, message: msg };
                            }
                            attachForegroundListener(messaging);
                            const tokenOptions = {
                                serviceWorkerRegistration: registration,
                                vapidKey: webConfig.vapidKey,
                            };
                            const token = await messaging.getToken(tokenOptions);
                            if (!token) {
                                const msg = 'Failed to obtain FCM registration token.';
                                await notifyFcmState(false, registeredTokenHashes.length, { hasFcmToken: false, backendRegistration: 'not_registered', lastError: msg });
                                return { ok: false, message: msg };
                            }
                            const previousStoredToken = localStorage.getItem(STORAGE_KEY);
                            const previousToken = (previousStoredToken && previousStoredToken !== token && await isTokenOwnedByCurrentUser(previousStoredToken))
                                ? previousStoredToken
                                : null;
                            const saved = await syncTokenToServer(token, previousToken);
                            if (!saved || saved.__error) {
                                const msg = (saved && saved.message) ? saved.message : 'Failed to save browser notification token on the server.';
                                await notifyFcmState(false, registeredTokenHashes.length, {
                                    hasFcmToken: true,
                                    backendRegistration: 'failed',
                                    lastError: msg,
                                });
                                return {
                                    ok: false,
                                    message: msg,
                                };
                            }
                            const count = saved.active_devices_count ?? registeredTokenHashes.length;
                            await notifyFcmState(true, count, {
                                hasFcmToken: true,
                                backendRegistration: 'successful',
                                lastError: null,
                            });
                            return {
                                ok: true,
                                activeDevicesCount: count,
                            };
                        } catch (e) {
                            const msg = (e && e.message) ? e.message : 'Unable to register browser push notifications.';
                            await notifyFcmState(false, registeredTokenHashes.length, {
                                hasFcmToken: false,
                                backendRegistration: 'failed',
                                lastError: msg,
                            });
                            return {
                                ok: false,
                                message: msg,
                            };
                        }
                    },
                    async disable() {
                        let existingToken = localStorage.getItem(STORAGE_KEY);
                        if (!existingToken && webConfig && ('Notification' in window) && Notification.permission === 'granted') {
                            try {
                                const messaging = getMessaging();
                                const registration = await registerServiceWorker();
                                if (messaging && registration) {
                                    const tokenOptions = { serviceWorkerRegistration: registration };
                                    if (webConfig.vapidKey) tokenOptions.vapidKey = webConfig.vapidKey;
                                    const currentToken = await messaging.getToken(tokenOptions);
                                    if (currentToken && await isTokenOwnedByCurrentUser(currentToken)) {
                                        existingToken = currentToken;
                                    }
                                }
                            } catch (e) {
                                // Ignore lookup fallback error
                            }
                        }
                        if (!existingToken) {
                            localStorage.removeItem(STORAGE_KEY);
                            await notifyFcmState(false, registeredTokenHashes.length, {
                                hasFcmToken: false,
                                backendRegistration: 'not_registered',
                                lastError: null,
                            });
                            return { ok: true, active_devices_count: registeredTokenHashes.length };
                        }
                        const existingHash = await sha256Hex(existingToken);
                        const res = await fetch(`{{ route('fcm.tokens.destroy') }}`, {
                            method: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify({ token: existingToken }),
                        });
                        localStorage.removeItem(STORAGE_KEY);
                        if (existingHash) {
                            registeredTokenHashes = registeredTokenHashes.filter((h) => h !== existingHash);
                        }
                        const data = res.ok ? await res.json() : { ok: false };
                        const count = typeof data.active_devices_count === 'number' ? data.active_devices_count : registeredTokenHashes.length;
                        await notifyFcmState(false, count, {
                            hasFcmToken: false,
                            backendRegistration: 'not_registered',
                            lastError: null,
                        });
                        return data;
                    },
                };

                document.addEventListener('DOMContentLoaded', async () => {
                    await syncExistingRegistration();
                });
            })();

            (function () {
                const LIVE_DASHBOARD_PREFIXES = [
                    '/provider/reservations',
                    '/provider/dashboard',
                    '/reservations',
                    '/food-requests',
                ];
                let liveSyncInFlight = false;
                let liveSyncStopped = false;
                let liveSyncTimerId = null;
                let lastLiveSyncAt = Date.now();
                let lastMainSignature = null;

                function isLiveDashboardPath(pathname) {
                    return LIVE_DASHBOARD_PREFIXES.some((prefix) => pathname === prefix || pathname.startsWith(prefix + '/'));
                }

                function hasActiveModalOrFocusedInput(mainEl) {
                    const activeEl = document.activeElement;
                    if (activeEl && mainEl && mainEl.contains(activeEl) && ['INPUT', 'TEXTAREA', 'SELECT'].includes(activeEl.tagName)) {
                        return true;
                    }
                    if (window.Alpine && typeof window.Alpine.store === 'function') {
                        const mp = window.Alpine.store('marketplace');
                        if (mp && (mp.reserveModalOpen || mp.ngoModalOpen || mp.foodDetailModalOpen)) {
                            return true;
                        }
                    }
                    if (!mainEl) return false;
                    const fixedOverlays = mainEl.querySelectorAll('div.fixed.inset-0');
                    for (const overlay of fixedOverlays) {
                        const style = window.getComputedStyle(overlay);
                        if (style && style.display !== 'none' && style.visibility !== 'hidden') {
                            return true;
                        }
                    }
                    return false;
                }

                function normalizeMainHtml(html) {
                    return String(html || '')
                        .replace(/name="_token"\s+value="[^"]*"/g, 'name="_token" value=""')
                        .replace(/value="[^"]*"\s+name="_token"/g, 'value="" name="_token"');
                }

                function captureDashboardTabs(mainEl) {
                    const saved = [];
                    if (!mainEl || !window.Alpine || typeof window.Alpine.$data !== 'function') return saved;
                    mainEl.querySelectorAll('[x-data]').forEach((el, idx) => {
                        try {
                            const data = window.Alpine.$data(el);
                            if (data && (Object.prototype.hasOwnProperty.call(data, 'activeTab') || Object.prototype.hasOwnProperty.call(data, 'requestTab') || Object.prototype.hasOwnProperty.call(data, 'ngoTab'))) {
                                saved.push({
                                    idx,
                                    activeTab: data.activeTab,
                                    requestTab: data.requestTab,
                                    ngoTab: data.ngoTab,
                                });
                            }
                        } catch (e) {
                            // Ignore uninitialized x-data elements
                        }
                    });
                    return saved;
                }

                function restoreDashboardTabs(mainEl, saved) {
                    if (!mainEl || !saved.length || !window.Alpine || typeof window.Alpine.$data !== 'function') return;
                    const els = mainEl.querySelectorAll('[x-data]');
                    for (const entry of saved) {
                        const el = els[entry.idx];
                        if (!el) continue;
                        try {
                            const data = window.Alpine.$data(el);
                            if (!data) continue;
                            if (entry.requestTab !== undefined && Object.prototype.hasOwnProperty.call(data, 'requestTab')) {
                                data.requestTab = entry.requestTab;
                            }
                            if (entry.activeTab !== undefined && Object.prototype.hasOwnProperty.call(data, 'activeTab')) {
                                data.activeTab = entry.activeTab;
                            }
                            if (entry.ngoTab !== undefined && Object.prototype.hasOwnProperty.call(data, 'ngoTab')) {
                                data.ngoTab = entry.ngoTab;
                            }
                        } catch (e) {
                            // Ignore restore mismatch if DOM structure changed
                        }
                    }
                }

                async function syncLivePageData() {
                    if (liveSyncStopped || liveSyncInFlight) return;
                    if (document.visibilityState !== 'visible') return;

                    const path = window.location.pathname;
                    if (window.Alpine && typeof window.Alpine.store === 'function') {
                        const mp = window.Alpine.store('marketplace');
                        if (mp && mp.isMarketplaceRoute(path)) {
                            lastLiveSyncAt = Date.now();
                            await mp.silentRefreshFoods();
                            return;
                        }
                    }

                    if (!isLiveDashboardPath(path)) return;
                    const mainEl = document.getElementById('leftoverlink-main-content');
                    if (!mainEl || hasActiveModalOrFocusedInput(mainEl)) return;

                    if (lastMainSignature === null) {
                        lastMainSignature = normalizeMainHtml(mainEl.innerHTML);
                    }

                    liveSyncInFlight = true;
                    try {
                        const res = await fetch(window.location.href, {
                            credentials: 'same-origin',
                            cache: 'no-store',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'text/html',
                            },
                        });
                        if (res.status === 401 || res.status === 419 || res.redirected) {
                            liveSyncStopped = true;
                            if (liveSyncTimerId) {
                                window.clearInterval(liveSyncTimerId);
                                liveSyncTimerId = null;
                            }
                            return;
                        }
                        if (!res.ok) return;
                        lastLiveSyncAt = Date.now();

                        const html = await res.text();
                        const doc = new DOMParser().parseFromString(html, 'text/html');
                        const nextMain = doc.getElementById('leftoverlink-main-content');
                        if (!nextMain) return;

                        const nextSignature = normalizeMainHtml(nextMain.innerHTML);
                        if (nextSignature === lastMainSignature) return;
                        if (hasActiveModalOrFocusedInput(mainEl)) return;

                        const prevScrollY = window.scrollY;
                        const savedTabs = captureDashboardTabs(mainEl);

                        if (window.Alpine && typeof window.Alpine.destroyTree === 'function') {
                            window.Alpine.destroyTree(mainEl);
                        }
                        mainEl.innerHTML = nextMain.innerHTML;
                        lastMainSignature = nextSignature;
                        if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                            window.Alpine.initTree(mainEl);
                        }
                        if (window.Alpine && typeof window.Alpine.nextTick === 'function') {
                            window.Alpine.nextTick(() => {
                                restoreDashboardTabs(mainEl, savedTabs);
                                window.scrollTo(0, prevScrollY);
                            });
                        } else {
                            restoreDashboardTabs(mainEl, savedTabs);
                            window.scrollTo(0, prevScrollY);
                        }
                    } catch (e) {
                        // Keep page stable on transient background sync errors
                    } finally {
                        liveSyncInFlight = false;
                    }
                }

                document.addEventListener('DOMContentLoaded', () => {
                    liveSyncTimerId = window.setInterval(() => {
                        if (!liveSyncStopped && document.visibilityState === 'visible') {
                            syncLivePageData();
                        }
                    }, 8000);

                    window.addEventListener('leftoverlink-notifications-changed', () => {
                        syncLivePageData();
                    });
                    window.addEventListener('leftoverlink-notification-received', () => {
                        syncLivePageData();
                    });
                    document.addEventListener('visibilitychange', () => {
                        if (!liveSyncStopped && document.visibilityState === 'visible' && (Date.now() - lastLiveSyncAt) >= 2000) {
                            syncLivePageData();
                        }
                    });
                    window.addEventListener('pagehide', () => {
                        if (liveSyncTimerId) {
                            window.clearInterval(liveSyncTimerId);
                            liveSyncTimerId = null;
                        }
                    });
                });
            })();
        </script>
    @endauth

</body>
</html>
