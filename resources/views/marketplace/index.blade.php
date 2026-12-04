@extends('layouts.app')

@section('content')
<div x-init="$store.marketplace.fetchFilteredFoods(false)" class="-mt-3 sm:-mt-7 space-y-3 pb-12">

    <!-- Unified Compact Top Bar: Showing Count (Left) + Radius Dropdown & Food Provider Map Button (Right) -->
    <div id="map" x-data="marketplaceMapComponent()" x-init="if(window.location.hash === '#map') { mapOpen = true; initMap(); }" @marketplace-foods-updated.window="renderMapData($event.detail)" class="space-y-2.5">
        <div class="w-full bg-white rounded-xl shadow-xs border border-gray-100 px-5 py-4 flex flex-wrap md:flex-nowrap items-center justify-between gap-x-4 gap-y-2.5">
            <!-- Left: Dynamic Item Count -->
            <div class="shrink-0">
                <span class="text-xs sm:text-sm text-[#666666] whitespace-nowrap">
                    Showing <strong class="text-[#222222]" x-text="$store.marketplace.initialized ? $store.marketplace.itemsCount : {{ count($foods) }}">{{ count($foods) }}</strong> items
                </span>
            </div>

            <!-- Right Group: Radius Dropdown Immediately Left of Food Provider Map Button -->
            <div class="flex flex-wrap items-center gap-3 sm:gap-4 shrink-0">
                <div class="flex items-center gap-2 shrink-0">
                    <label for="map-radius-select" class="text-xs font-medium text-[#666666] whitespace-nowrap">Radius:</label>
                    <select id="map-radius-select"
                            x-model.number="radiusKm"
                            @change="setRadius($event.target.value)"
                            class="h-9 px-3 bg-[#F5F5F5] border border-gray-200 rounded-full text-xs font-semibold text-[#222222] focus:outline-none focus:border-[#2E7D32] cursor-pointer">
                        <option value="10" selected>10 km</option>
                        <option value="20">20 km</option>
                        <option value="30">30 km</option>
                    </select>
                </div>

                <button type="button" @click="mapOpen = !mapOpen; if(mapOpen) initMap();" class="h-9 px-4 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-semibold rounded-full shadow-xs transition-all flex items-center justify-center gap-1.5 shrink-0 whitespace-nowrap">
                    <i class="fa-solid" :class="mapOpen ? 'fa-eye-slash' : 'fa-map'"></i>
                    <span x-text="mapOpen ? 'Hide Pickup Map' : 'Food Provider Map'">Food Provider Map</span>
                </button>
            </div>
        </div>

        <div x-show="mapOpen" x-cloak class="bg-white p-3 rounded-2xl shadow-xs border border-gray-100">
            <div id="leaflet-marketplace-map" class="w-full h-80 rounded-xl overflow-hidden z-0" style="min-height: 320px;"></div>
        </div>
    </div>

    <!-- Leaflet Data & Component Script -->
    <script>
        window.marketplaceCurrentUser = @json($currentUser ?? null);
        window.marketplaceProviders = @json($providerLocations ?? []);

        function haversineDistance(lat1, lon1, lat2, lon2) {
            const R = 6371; // Earth's radius in kilometers
            const dLat = (lat2 - lat1) * Math.PI / 180;
            const dLon = (lon2 - lon1) * Math.PI / 180;
            const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                      Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                      Math.sin(dLon / 2) * Math.sin(dLon / 2);
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
            return R * c;
        }

        function marketplaceMapComponent() {
            return {
                mapOpen: false,
                map: null,
                markers: [],
                radiusKm: 10,
                lastPayload: null,
                setRadius(km) {
                    const parsed = parseInt(km, 10);
                    if (![10, 20, 30].includes(parsed)) return;
                    this.radiusKm = parsed;
                    if (this.map) {
                        this.renderMapData(null);
                    }
                },
                initMap() {
                    if (this.map) {
                        this.renderMapData(null);
                        setTimeout(() => this.map.invalidateSize(), 200);
                        return;
                    }
                    this.$nextTick(() => {
                        const container = document.getElementById('leaflet-marketplace-map');
                        if (!container) return;

                        this.map = L.map('leaflet-marketplace-map').setView([23.8103, 90.4125], 12);
                        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                            maxZoom: 19,
                            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                        }).addTo(this.map);

                        this.renderMapData(null);
                        setTimeout(() => { if(this.map) this.map.invalidateSize(); }, 250);
                    });
                },
                renderMapData(payload) {
                    if (payload !== null && payload !== undefined) {
                        this.lastPayload = payload;
                    }
                    const activePayload = payload || this.lastPayload;

                    if (!this.map) return;
                    this.markers.forEach(m => this.map.removeLayer(m));
                    this.markers = [];

                    const bounds = [];

                    const redIcon = L.divIcon({
                        className: 'leaflet-red-user-icon',
                        html: '<div style="background-color:#EF4444;width:26px;height:26px;border-radius:50%;border:3px solid white;box-shadow:0 2px 6px rgba(0,0,0,0.3);display:flex;align-items:center;justify-content:center;color:white;font-size:12px;" title="Your Location"><i class="fa-solid fa-user"></i></div>',
                        iconSize: [26, 26],
                        iconAnchor: [13, 13]
                    });

                    const blueIcon = L.divIcon({
                        className: 'leaflet-blue-provider-icon',
                        html: '<div style="background-color:#2563EB;width:26px;height:26px;border-radius:50%;border:3px solid white;box-shadow:0 2px 6px rgba(0,0,0,0.3);display:flex;align-items:center;justify-content:center;color:white;font-size:12px;" title="Food Provider"><i class="fa-solid fa-store"></i></div>',
                        iconSize: [26, 26],
                        iconAnchor: [13, 13]
                    });

                    // 1. Current Authenticated User (Red Marker)
                    const currentUser = (activePayload && activePayload.current_user) ? activePayload.current_user : window.marketplaceCurrentUser;

                    let userLat = null, userLng = null;
                    if (currentUser && currentUser.latitude && currentUser.longitude) {
                        userLat = parseFloat(currentUser.latitude);
                        userLng = parseFloat(currentUser.longitude);

                        const userMarker = L.marker([userLat, userLng], { icon: redIcon }).addTo(this.map);
                        const nameEscaped = (currentUser.name || 'Current User').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                        userMarker.bindPopup('<div style="font-family:Poppins,sans-serif;padding:2px;text-align:left;"><div style="font-weight:700;font-size:12px;color:#EF4444;"><i class="fa-solid fa-user-pin mr-1"></i> Your Location</div><div style="font-size:11px;color:#222222;margin-top:2px;">' + nameEscaped + '</div></div>');
                        this.markers.push(userMarker);
                        bounds.push([userLat, userLng]);
                    }

                    // 2. Filtered Food Providers within Selected Radius (Blue Markers)
                    const providers = (activePayload && activePayload.providers && activePayload.providers.length) ? activePayload.providers : (window.marketplaceProviders || []);

                    providers.forEach((provider) => {
                        const pLat = parseFloat(provider.latitude);
                        const pLng = parseFloat(provider.longitude);

                        if (userLat && userLng && Math.abs(pLat - userLat) < 0.00001 && Math.abs(pLng - userLng) < 0.00001) {
                            return;
                        }

                        let distanceKm = null;
                        if (userLat !== null && userLng !== null) {
                            distanceKm = haversineDistance(userLat, userLng, pLat, pLng);

                            // Apply selected distance radius limit
                            if (distanceKm > this.radiusKm) {
                                return;
                            }
                        }

                        const providerMarker = L.marker([pLat, pLng], { icon: blueIcon }).addTo(this.map);
                        const pNameEscaped = (provider.name || 'Food Provider').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                        const distanceStr = distanceKm !== null ? '<div style="font-size:10px;color:#666666;margin-top:2px;"><i class="fa-solid fa-location-arrow mr-1 text-[#2E7D32]"></i>' + distanceKm.toFixed(1) + ' km away</div>' : '';
                        const distArg = distanceKm !== null ? distanceKm.toFixed(6) : 'null';
                        const popupHtml = '<div style="font-family:Poppins,sans-serif;padding:2px;text-align:left;">'
                            + '<div style="font-weight:700;font-size:12px;color:#2563EB;">Food Provider: '
                            + '<button type="button" onclick="window.openProviderProfileModal(' + Number(provider.id) + ', ' + distArg + ')" '
                            + 'style="background:none;border:none;padding:0;margin:0;color:#2563EB;font-weight:700;font-size:12px;text-decoration:underline;cursor:pointer;font-family:inherit;">'
                            + pNameEscaped + '</button></div>'
                            + distanceStr + '</div>';
                        providerMarker.bindPopup(popupHtml);
                        this.markers.push(providerMarker);
                        bounds.push([pLat, pLng]);
                    });

                    if (bounds.length > 0) {
                        this.map.fitBounds(bounds, { padding: [40, 40] });
                    }
                }
            };
        }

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
                        const currentUser = window.marketplaceCurrentUser;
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

    <!-- Food Provider Profile Modal (Triggered from Map Marker Popup) -->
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
                        <template x-if="loading">
                            <div class="py-10 text-center space-y-2 text-xs text-[#666666]">
                                <i class="fa-solid fa-circle-notch fa-spin text-2xl text-[#2E7D32]"></i>
                                <p>Loading provider profile and food listings...</p>
                            </div>
                        </template>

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
                                                <span x-show="listing.donation_status" class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-[#F59E0B] text-white">Donation</span>
                                                <span x-show="!listing.donation_status" class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-[#2E7D32] text-white">Discounted</span>
                                            </div>
                                            <div class="p-3.5 space-y-2 flex-1 flex flex-col justify-between text-xs">
                                                <div>
                                                    <h5 class="font-bold text-[#222222] line-clamp-1" x-text="listing.food_name"></h5>
                                                    <p class="text-[11px] text-[#666666]" x-text="listing.category"></p>
                                                </div>
                                                <div class="space-y-1 pt-2 border-t border-gray-100 text-[11px] text-[#666666]">
                                                    <div class="flex items-center justify-between">
                                                        <span class="font-bold text-sm" :class="listing.donation_status ? 'text-[#F59E0B]' : 'text-[#2E7D32]'" x-text="listing.donation_status ? 'FREE' : ('৳' + listing.price)"></span>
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

    <!-- Filter Drawer Panel (Toggled via Topbar Filter Button) -->
    <div x-show="$store.marketplace.showFilterDrawer" x-cloak class="bg-white rounded-xl shadow-xs border border-gray-100 p-4 sm:p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
        <!-- Category Filter -->
        <div>
            <label class="block font-semibold text-[#222222] mb-1">Category</label>
            <select x-model="$store.marketplace.filters.category" @change="$store.marketplace.fetchFilteredFoods()" class="w-full px-3 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
                <option value="all">All Categories</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat }}">{{ $cat }}</option>
                @endforeach
            </select>
        </div>

        <!-- Listing Type Filter -->
        <div>
            <label class="block font-semibold text-[#222222] mb-1">Listing Type</label>
            @if(isset($isDonationPage) && $isDonationPage)
                <select disabled class="w-full px-3 py-2.5 bg-gray-100 border border-gray-200 rounded-xl text-gray-500 font-semibold cursor-not-allowed">
                    <option value="donated" selected>Free Community Donations Only</option>
                </select>
            @else
                <select x-model="$store.marketplace.filters.type" @change="$store.marketplace.fetchFilteredFoods()" class="w-full px-3 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
                    <option value="all">All Types</option>
                    <option value="discounted">Discounted Sale</option>
                    <option value="donated">Free Donation</option>
                </select>
            @endif
        </div>

        <!-- Provider Filter -->
        <div>
            <label class="block font-semibold text-[#222222] mb-1">Food Provider</label>
            <select x-model="$store.marketplace.filters.provider_id" @change="$store.marketplace.fetchFilteredFoods()" class="w-full px-3 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
                <option value="all">All Food Providers</option>
                @foreach($providers as $p)
                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                @endforeach
            </select>
        </div>

        <!-- Price Range -->
        <div>
            <label class="block font-semibold text-[#222222] mb-1">Price Range (৳)</label>
            <div class="grid grid-cols-2 gap-2">
                <input type="number" x-model="$store.marketplace.filters.min_price" @input.debounce.400ms="$store.marketplace.fetchFilteredFoods()" placeholder="Min ৳" class="px-3 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
                <input type="number" x-model="$store.marketplace.filters.max_price" @input.debounce.400ms="$store.marketplace.fetchFilteredFoods()" placeholder="Max ৳" class="px-3 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
            </div>
        </div>

        <!-- Reset Button -->
        <div class="sm:col-span-2 lg:col-span-4 flex items-center justify-end gap-3 pt-1">
            <button @click="$store.marketplace.resetFilters()" class="px-5 py-2 bg-[#F5F5F5] hover:bg-gray-200 text-[#222222] font-medium rounded-full text-xs transition-colors">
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
        <p class="text-xs text-[#666666]">Fetching available food listings...</p>
    </div>

    <!-- Client-Side Reactive Food Cards Grid (When Alpine initialized) -->
    <template x-if="$store.marketplace.initialized">
        <div x-show="!$store.marketplace.loading" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
            <template x-for="item in $store.marketplace.foods" :key="item.id">
                <div class="bg-white rounded-xl shadow-xs border border-gray-100 overflow-hidden flex flex-col hover:-translate-y-1 hover:shadow-md transition-all duration-300 group">
                    
                    <!-- Food Image Banner -->
                    <div class="relative h-48 bg-gray-100 overflow-hidden shrink-0">
                        <img :src="item.image_url" :alt="item.food_name" class="w-full h-full object-cover rounded-t-xl group-hover:scale-105 transition-transform duration-500">

                        <!-- Badges -->
                        <div class="absolute top-3 left-3 flex flex-wrap gap-1.5">
                            <span x-show="item.donation_status" class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#F59E0B] text-white shadow-xs">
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
                            <!-- Food Title -->
                            <h3 class="font-heading font-bold text-base text-[#222222] line-clamp-1 group-hover:text-[#2E7D32] transition-colors" x-text="item.food_name"></h3>

                            <!-- Provider Name & Rating -->
                            <div class="flex items-center justify-between text-xs text-[#666666]">
                                <span class="flex items-center gap-1.5 truncate max-w-[170px]">
                                    <i class="fa-solid fa-store text-[#2E7D32]"></i>
                                    <span class="truncate font-medium text-[#222222]" x-text="item.provider_name"></span>
                                </span>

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
                                    <span x-show="item.donation_status" class="text-[#F59E0B]">FREE</span>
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
    </template>

    <!-- Server-Side Fallback Render (Before Alpine JS initializes) -->
    <template x-if="!$store.marketplace.initialized">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
            @forelse($foods as $food)
                <x-food-card :item="[
                    'id' => $food->id,
                    'user_id' => $food->user_id,
                    'food_name' => $food->food_name,
                    'category' => $food->category,
                    'quantity' => $food->quantity,
                    'price' => $food->price,
                    'expiration_time' => $food->expiration_time ? $food->expiration_time->format('M d, Y h:i A') : 'N/A',
                    'expiration_time_raw' => $food->expiration_time,
                    'pickup_window' => $food->pickup_window,
                    'pickup_start_time' => $food->pickup_start_time ? \Carbon\Carbon::parse($food->pickup_start_time)->format('H:i') : null,
                    'pickup_end_time' => $food->pickup_end_time ? \Carbon\Carbon::parse($food->pickup_end_time)->format('H:i') : null,
                    'donation_status' => $food->donation_status,
                    'image_url' => $food->image_url,
                    'provider_name' => $food->user ? $food->user->name : 'Food Provider',
                    'average_rating' => $food->average_rating,
                    'reviews_count' => $food->reviews_count,
                ]" />
            @empty
                <div class="col-span-3 bg-white rounded-xl border border-gray-100 p-12 text-center space-y-4">
                    <div class="w-16 h-16 rounded-full bg-[#FFF9E8] text-[#2E7D32] flex items-center justify-center mx-auto text-2xl">
                        <i class="fa-solid fa-utensils"></i>
                    </div>
                    <h3 class="text-lg font-bold text-[#222222]">No Food Listings Available</h3>
                </div>
            @endforelse
        </div>
    </template>

    <!-- Empty State -->
    <div x-show="$store.marketplace.initialized && !$store.marketplace.loading && $store.marketplace.foods.length === 0" x-cloak class="bg-white rounded-xl border border-gray-100 p-12 text-center space-y-4">
        <div class="w-16 h-16 rounded-full bg-[#FFF9E8] text-[#2E7D32] flex items-center justify-center mx-auto text-2xl">
            <i class="fa-solid fa-utensils"></i>
        </div>
        <div class="space-y-1">
            <h3 class="text-lg font-bold text-[#222222]">No Food Listings Match Your Search</h3>
            <p class="text-xs text-[#666666] max-w-sm mx-auto">Try resetting your active filters or searching for another keyword.</p>
        </div>
        <button @click="$store.marketplace.resetFilters()" class="px-5 py-2 bg-[#2E7D32] text-white text-xs font-medium rounded-full shadow-md">
            Reset Filters
        </button>
    </div>

</div>
@endsection
