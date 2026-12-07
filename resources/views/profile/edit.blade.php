@extends('layouts.app')

@section('content')
<div class="max-w-3xl mx-auto pb-6 space-y-6">

    <div class="flex items-center justify-between border-b border-gray-200/60 pb-4">
        <div>
            <h1 class="text-2xl font-heading font-bold text-[#222222]">Profile Settings</h1>
        </div>
        <span class="px-3 py-1 rounded-full text-xs font-bold bg-[#2E7D32]/10 text-[#2E7D32] uppercase">
            {{ ucfirst(str_replace('_', ' ', $user->role)) }}
        </span>
    </div>

    <!-- Info Form -->
    <div class="bg-white rounded-xl shadow-xs border border-gray-100 p-6 sm:p-8 space-y-6">
        <h2 class="text-base font-bold text-[#222222] flex items-center gap-2">
            <i class="fa-solid fa-id-card text-[#2E7D32]"></i> Personal Information
        </h2>

        <form action="{{ route('profile.updateInfo') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
            @csrf

            <!-- Avatar -->
            <div class="flex items-center gap-5 p-4 rounded-xl bg-[#F5F5F5]">
                <div class="w-16 h-16 rounded-full bg-[#2E7D32] text-white flex items-center justify-center font-bold text-xl overflow-hidden shrink-0">
                    @if($user->profile_photo_url)
                        <img src="{{ $user->profile_photo_url }}" alt="Avatar" class="w-full h-full object-cover">
                    @else
                        {{ strtoupper(substr($user->name, 0, 1)) }}
                    @endif
                </div>

                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-[#222222]">Upload Profile Picture</label>
                    <input type="file" name="profile_photo" accept="image/*" class="block w-full text-xs text-[#666666] file:mr-4 file:py-1.5 file:px-3 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-[#2E7D32]/10 file:text-[#2E7D32]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-[#222222] mb-1">Full Name</label>
                    <input type="text" name="name" value="{{ old('name', $user->name) }}" required class="w-full px-4 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-sm text-[#222222]">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#222222] mb-1">Email Address</label>
                    <input type="email" name="email" value="{{ old('email', $user->email) }}" required class="w-full px-4 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-sm text-[#222222]">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#222222] mb-1">Phone Number</label>
                    <input type="tel" name="phone" value="{{ old('phone', $user->phone) }}" required class="w-full px-4 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-sm text-[#222222]">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#222222] mb-1">Address / Location</label>
                    <input type="text" name="address" value="{{ old('address', $user->address) }}" class="w-full px-4 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-sm text-[#222222]">
                </div>

                <!-- Leaflet Location Picker -->
                <div x-data="{
                    lat: '{{ old("latitude", $user->latitude) }}',
                    lng: '{{ old("longitude", $user->longitude) }}',
                    map: null,
                    marker: null,
                    geoError: '',
                    initMap() {
                        this.$nextTick(() => {
                            const initialLat = this.lat ? parseFloat(this.lat) : 23.8103;
                            const initialLng = this.lng ? parseFloat(this.lng) : 90.4125;
                            
                            this.map = L.map('profile-leaflet-map').setView([initialLat, initialLng], this.lat && this.lng ? 14 : 12);
                            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                maxZoom: 19,
                                attribution: '&copy; OpenStreetMap'
                            }).addTo(this.map);

                            if (this.lat && this.lng) {
                                this.marker = L.marker([initialLat, initialLng]).addTo(this.map);
                            }

                            this.map.on('click', (e) => {
                                this.updateLocation(e.latlng.lat, e.latlng.lng);
                            });
                        });
                    },
                    updateLocation(latitude, longitude) {
                        this.lat = latitude.toFixed(6);
                        this.lng = longitude.toFixed(6);
                        if (this.marker) {
                            this.marker.setLatLng([latitude, longitude]);
                        } else {
                            this.marker = L.marker([latitude, longitude]).addTo(this.map);
                        }
                        this.map.setView([latitude, longitude], 14);
                    },
                    useCurrentLocation() {
                        this.geoError = '';
                        if ('geolocation' in navigator) {
                            navigator.geolocation.getCurrentPosition(
                                (pos) => {
                                    this.updateLocation(pos.coords.latitude, pos.coords.longitude);
                                },
                                (err) => {
                                    this.geoError = 'Geolocation permission denied or unavailable. Click on map to set location.';
                                }
                            );
                        } else {
                            this.geoError = 'Geolocation is not supported by your browser.';
                        }
                    }
                }" x-init="initMap()" class="sm:col-span-2 space-y-2 border-t border-gray-100 pt-4">
                    <div class="flex items-center justify-between">
                        <label class="block text-xs font-semibold text-[#222222]">
                            <i class="fa-solid fa-location-dot text-[#2E7D32] mr-1"></i> Update Location on Map
                        </label>
                        <button type="button" @click="useCurrentLocation()" class="px-3 py-1 bg-[#2E7D32]/10 hover:bg-[#2E7D32]/20 text-[#2E7D32] text-xs font-medium rounded-full transition-colors flex items-center gap-1">
                            <i class="fa-solid fa-location-arrow text-[10px]"></i> Use My Current Location
                        </button>
                    </div>
                    
                    <div id="profile-leaflet-map" class="w-full h-52 rounded-xl border border-gray-200 z-0"></div>

                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <label class="text-[10px] text-[#666666] font-semibold">Latitude</label>
                            <input type="text" name="latitude" x-model="lat" readonly placeholder="Click map to set" class="w-full px-3 py-1.5 bg-[#F5F5F5] border border-gray-200 rounded-lg text-xs text-[#222222]">
                        </div>
                        <div>
                            <label class="text-[10px] text-[#666666] font-semibold">Longitude</label>
                            <input type="text" name="longitude" x-model="lng" readonly placeholder="Click map to set" class="w-full px-3 py-1.5 bg-[#F5F5F5] border border-gray-200 rounded-lg text-xs text-[#222222]">
                        </div>
                    </div>
                    <template x-if="geoError">
                        <p class="text-[10px] text-amber-600 font-medium" x-text="geoError"></p>
                    </template>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-6 py-2.5 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-medium rounded-full shadow-md">
                    Save Profile Changes
                </button>
            </div>
        </form>
    </div>

    <!-- Password Form -->
    <div class="bg-white rounded-xl shadow-xs border border-gray-100 p-6 sm:p-8 space-y-6">
        <h2 class="text-base font-bold text-[#222222] flex items-center gap-2">
            <i class="fa-solid fa-lock text-[#2E7D32]"></i> Change Password
        </h2>

        <form action="{{ route('profile.updatePassword') }}" method="POST" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-[#222222] mb-1">Current Password</label>
                    <input type="password" name="current_password" required placeholder="••••••••" class="w-full px-4 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-sm text-[#222222]">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#222222] mb-1">New Password</label>
                    <input type="password" name="password" required placeholder="••••••••" class="w-full px-4 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-sm text-[#222222]">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#222222] mb-1">Confirm Password</label>
                    <input type="password" name="password_confirmation" required placeholder="••••••••" class="w-full px-4 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-sm text-[#222222]">
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-6 py-2.5 bg-[#F5F5F5] hover:bg-gray-200 text-[#222222] text-xs font-medium rounded-full">
                    Update Password
                </button>
            </div>
        </form>
    </div>

    <!-- Browser Push Notifications Card -->
    <div x-data="{
        isWebConfigured: {{ \App\Services\FcmPushService::isWebConfigured() ? 'true' : 'false' }},
        supported: typeof window !== 'undefined' && ('Notification' in window) && ('serviceWorker' in navigator),
        permission: (typeof window !== 'undefined' && 'Notification' in window) ? Notification.permission : 'default',
        hasLocalToken: (typeof window !== 'undefined' && window.leftoverLinkFcm) ? window.leftoverLinkFcm.hasSyncedDeviceToken() : false,
        devicesCount: {{ (int) $user->fcmTokens()->count() }},
        busy: false,
        statusMessage: '',
        statusError: '',
        diagnostics: {
            permission: (typeof window !== 'undefined' && 'Notification' in window) ? Notification.permission : 'unsupported',
            webConfigured: {{ \App\Services\FcmPushService::isWebConfigured() ? 'true' : 'false' }},
            serverConfigured: {{ (\App\Services\FcmPushService::serverCredentialDiagnostics()['valid'] && \App\Services\FcmPushService::serverCredentialDiagnostics()['project_id_matches_web']) ? 'true' : 'false' }},
            serverStatusReason: '{{ !\App\Services\FcmPushService::serverCredentialDiagnostics()['valid'] ? \App\Services\FcmPushService::serverCredentialDiagnostics()['reason'] : (\App\Services\FcmPushService::serverCredentialDiagnostics()['project_id_matches_web'] ? 'ok' : 'project_mismatch') }}',
            serviceWorkerActive: false,
            serviceWorkerState: 'checking',
            hasFcmToken: false,
            backendRegistration: 'not_registered',
            lastError: null,
        },
        applyDiagnostics(diag) {
            if (!diag) return;
            this.diagnostics = { ...this.diagnostics, ...diag };
            if (diag.permission) {
                this.permission = diag.permission;
            }
        },
        async refreshDiagnostics() {
            if (window.leftoverLinkFcm && typeof window.leftoverLinkFcm.getDiagnostics === 'function') {
                const diag = await window.leftoverLinkFcm.getDiagnostics();
                this.applyDiagnostics(diag);
            }
        },
        async init() {
            window.addEventListener('leftoverlink-fcm-state-changed', (e) => {
                if (e && e.detail) {
                    this.hasLocalToken = Boolean(e.detail.registered);
                    if (typeof e.detail.devicesCount === 'number') {
                        this.devicesCount = e.detail.devicesCount;
                    }
                    if (e.detail.diagnostics) {
                        this.applyDiagnostics(e.detail.diagnostics);
                    }
                }
            });
            if (this.supported && this.isWebConfigured && window.leftoverLinkFcm) {
                const state = await window.leftoverLinkFcm.syncExistingRegistration();
                this.permission = ('Notification' in window) ? Notification.permission : this.permission;
                if (state) {
                    this.hasLocalToken = Boolean(state.registered);
                    if (typeof state.devicesCount === 'number') {
                        this.devicesCount = state.devicesCount;
                    }
                    if (state.diagnostics) {
                        this.applyDiagnostics(state.diagnostics);
                    }
                }
            }
            await this.refreshDiagnostics();
        },
        async enableNotifications() {
            this.statusMessage = '';
            this.statusError = '';
            if (!this.supported) {
                this.statusError = 'Push notifications are not supported by this browser.';
                return;
            }
            if (!this.isWebConfigured || !window.leftoverLinkFcm) {
                this.statusError = 'Firebase web push configuration is not configured yet in the environment.';
                return;
            }
            this.busy = true;
            try {
                const res = await window.leftoverLinkFcm.enable();
                this.permission = Notification.permission;
                if (res && res.ok) {
                    this.hasLocalToken = true;
                    this.devicesCount = res.activeDevicesCount ?? Math.max(1, this.devicesCount);
                } else {
                    this.statusError = (res && res.message) ? res.message : 'Unable to enable browser push notifications.';
                }
            } catch (e) {
                this.statusError = (e && e.message) ? e.message : 'Permission request failed or was dismissed.';
            } finally {
                this.busy = false;
            }
        },
        async disableNotifications() {
            this.statusMessage = '';
            this.statusError = '';
            this.busy = true;
            try {
                if (window.leftoverLinkFcm) {
                    const res = await window.leftoverLinkFcm.disable();
                    this.hasLocalToken = false;
                    if (res && typeof res.active_devices_count === 'number') {
                        this.devicesCount = res.active_devices_count;
                    }
                    this.statusMessage = 'Browser push notifications disabled on this browser.';
                }
            } catch (e) {
                this.statusError = 'Could not remove browser device token.';
            } finally {
                this.busy = false;
            }
        }
    }" class="bg-white rounded-xl shadow-xs border border-gray-100 p-6 sm:p-8 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-[#222222] flex items-center gap-2">
                    <i class="fa-solid fa-bell text-[#2E7D32]"></i> Browser Push Notifications
                </h2>
                <p x-show="supported && !hasLocalToken && devicesCount > 0 && permission !== 'denied'" x-cloak class="text-xs text-amber-700 font-medium mt-1">
                    Saved on your account (<span x-text="devicesCount"></span> <span x-text="devicesCount === 1 ? 'device' : 'devices'"></span>), but not yet activated on this browser.
                </p>
            </div>
            <span class="px-3 py-1 rounded-full text-[11px] font-semibold bg-[#F5F5F5] text-[#222222] shrink-0">
                Registered devices: <strong x-text="devicesCount"></strong>
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-3 pt-1">
            <template x-if="!supported">
                <p class="text-xs text-amber-700 font-medium">Push notifications are not supported in this browser.</p>
            </template>

            <template x-if="supported && permission === 'denied'">
                <p class="text-xs text-red-600 font-medium"
                   x-text="devicesCount > 0
                       ? 'Browser notifications are enabled on your account, but notification permission is blocked in Chrome. Click the site settings icon next to the URL bar -> Site settings -> Notifications -> Allow, then reload this page.'
                       : 'Browser notification permission is blocked in Chrome. Click the site settings icon next to the URL bar -> Site settings -> Notifications -> Allow, then reload this page.'"></p>
            </template>

            <template x-if="supported && permission !== 'denied'">
                <div class="w-full space-y-2">
                    <p x-show="permission === 'default'" x-cloak class="text-xs text-[#666666]">
                        Chrome notification permission is currently not enabled. Click <strong>Enable Browser Notifications</strong> and choose <strong>Allow</strong> when Chrome asks.
                    </p>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button"
                                @click="enableNotifications()"
                                :disabled="busy"
                                class="px-5 py-2.5 bg-[#2E7D32] hover:bg-[#256928] disabled:opacity-60 text-white text-xs font-medium rounded-full shadow-xs transition-colors">
                            <i class="fa-solid fa-bell mr-1.5"></i>
                            <span x-text="hasLocalToken ? 'Refresh Push Notifications' : 'Enable Browser Notifications'"></span>
                        </button>

                        <button type="button"
                                x-show="hasLocalToken"
                                x-cloak
                                @click="disableNotifications()"
                                :disabled="busy"
                                class="px-5 py-2.5 bg-[#F5F5F5] hover:bg-gray-200 disabled:opacity-60 text-[#222222] text-xs font-medium rounded-full transition-colors">
                            Disable on This Browser
                        </button>
                    </div>
                </div>
            </template>
        </div>

        <div class="pt-3 border-t border-gray-100 space-y-2">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold uppercase tracking-wide text-[#666666]">Notification Diagnostics</span>
                <button type="button" @click="refreshDiagnostics()" class="text-[11px] font-semibold text-[#2E7D32] hover:underline focus:outline-none">
                    Check Status
                </button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 text-xs">
                <div class="px-3 py-2 rounded-lg bg-[#F9FAFB] border border-gray-100 flex items-center justify-between gap-2">
                    <span class="text-[#666666]">Browser notification permission</span>
                    <span class="font-semibold"
                          :class="permission === 'granted' ? 'text-[#2E7D32]' : (permission === 'denied' ? 'text-red-600' : 'text-amber-700')"
                          x-text="permission === 'granted' ? 'Granted' : (permission === 'denied' ? 'Denied' : 'Not enabled')"></span>
                </div>
                <div class="px-3 py-2 rounded-lg bg-[#F9FAFB] border border-gray-100 flex items-center justify-between gap-2">
                    <span class="text-[#666666]">Firebase configuration</span>
                    <span class="font-semibold"
                          :class="diagnostics.webConfigured ? 'text-[#2E7D32]' : 'text-red-600'"
                          x-text="diagnostics.webConfigured ? 'Available' : 'Missing'"></span>
                </div>
                <div class="px-3 py-2 rounded-lg bg-[#F9FAFB] border border-gray-100 flex items-center justify-between gap-2">
                    <span class="text-[#666666]">Service worker</span>
                    <span class="font-semibold"
                          :class="diagnostics.serviceWorkerActive ? 'text-[#2E7D32]' : 'text-amber-700'"
                          x-text="diagnostics.serviceWorkerActive ? 'Active' : 'Not active'"></span>
                </div>
                <div class="px-3 py-2 rounded-lg bg-[#F9FAFB] border border-gray-100 flex items-center justify-between gap-2">
                    <span class="text-[#666666]">FCM token</span>
                    <span class="font-semibold"
                          :class="diagnostics.hasFcmToken ? 'text-[#2E7D32]' : 'text-amber-700'"
                          x-text="diagnostics.hasFcmToken ? 'Registered' : 'Not registered'"></span>
                </div>
                <div class="px-3 py-2 rounded-lg bg-[#F9FAFB] border border-gray-100 flex items-center justify-between gap-2">
                    <span class="text-[#666666]">Backend registration</span>
                    <span class="font-semibold"
                          :class="diagnostics.backendRegistration === 'successful' ? 'text-[#2E7D32]' : (diagnostics.backendRegistration === 'failed' ? 'text-red-600' : 'text-amber-700')"
                          x-text="diagnostics.backendRegistration === 'successful' ? 'Successful' : (diagnostics.backendRegistration === 'failed' ? 'Failed' : 'Not registered')"></span>
                </div>
                <div class="px-3 py-2 rounded-lg bg-[#F9FAFB] border border-gray-100 flex items-center justify-between gap-2">
                    <span class="text-[#666666]">Server Firebase Admin</span>
                    <span class="font-semibold"
                          :class="diagnostics.serverConfigured ? 'text-[#2E7D32]' : 'text-red-600'"
                          x-text="diagnostics.serverConfigured ? 'Ready' : ('Not ready (' + (diagnostics.serverStatusReason || 'unavailable') + ')')"></span>
                </div>
            </div>
            <p x-show="diagnostics.lastError" x-cloak class="text-[11px] text-red-600 font-medium" x-text="'Diagnostic note: ' + diagnostics.lastError"></p>
        </div>

        <p x-show="statusMessage" x-cloak class="text-xs text-[#2E7D32] font-medium" x-text="statusMessage"></p>
        <p x-show="statusError" x-cloak class="text-xs text-red-600 font-medium" x-text="statusError"></p>
    </div>

</div>
@endsection
