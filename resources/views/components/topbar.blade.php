@php
    $hideGlobalControls = request()->routeIs(
        'provider.dashboard',
        'provider.listings.create',
        'provider.reservations',
        'provider.reviews',
        'reservations.history_dashboard',
        'sustainability.index',
        'food-requests.index',
        'profile.edit',
        'admin.activity-logs.index',
        'login',
        'register'
    );

    $initialUnreadCount = 0;
    $initialNotifications = [];
    $initialHasMore = false;

    if (auth()->check()) {
        $initialUnreadCount = auth()->user()->unreadNotifications()->count();
        $firstPageNotifications = auth()->user()->notifications()->latest('created_at')->paginate(10);
        $initialHasMore = $firstPageNotifications->hasMorePages();
        $initialNotifications = $firstPageNotifications->getCollection()->map(function ($notification) {
            $data = is_array($notification->data) ? $notification->data : [];

            return [
                'id' => $notification->id,
                'title' => $data['title'] ?? 'Notification',
                'message' => $data['message'] ?? '',
                'type' => $data['type'] ?? 'general',
                'action_url' => $data['action_url'] ?? null,
                'is_unread' => $notification->read_at === null,
                'time_ago' => $notification->created_at?->diffForHumans() ?? '',
            ];
        })->values()->all();
    }
@endphp

<header class="sticky top-0 z-30 bg-[#FFF9E8]/90 backdrop-blur-md border-b border-[#EFE5CD] px-4 sm:px-8 py-3.5 flex flex-wrap items-center justify-between gap-3">
    
    <!-- Left/Center: Search Bar + Filter + Sort (Reserved space preserved when hidden) -->
    <div class="flex-1 flex items-center gap-2 sm:gap-3 min-w-[280px] min-h-[42px]" @if($hideGlobalControls) aria-hidden="true" @endif>
        @unless($hideGlobalControls)
            <!-- Search Food Input -->
            <div class="relative flex-1">
                <span class="absolute left-4 top-3 text-[#666666]"><i class="fa-solid fa-magnifying-glass text-sm"></i></span>
                <input type="text" 
                       x-model="$store.marketplace.filters.search" 
                       @input.debounce.300ms="$store.marketplace.fetchFilteredFoods()"
                       @keydown.enter.prevent="$store.marketplace.fetchFilteredFoods()"
                       placeholder="Search food by name or provider..." 
                       class="w-full pl-11 pr-10 py-2.5 bg-white border border-[#EFE5CD] rounded-full text-sm text-[#222222] placeholder-[#666666] focus:outline-none focus:border-[#2E7D32] focus:ring-1 focus:ring-[#2E7D32] transition-colors shadow-xs">
                <button type="button" x-show="$store.marketplace.filters.search" x-cloak @click="$store.marketplace.filters.search = ''; $store.marketplace.fetchFilteredFoods()" aria-label="Clear search" class="absolute right-3.5 top-2.5 text-[#666666] hover:text-[#222222]">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <!-- Filter Button -->
            <button type="button"
                    @click="$store.marketplace.showFilterDrawer = !$store.marketplace.showFilterDrawer" 
                    :class="$store.marketplace.showFilterDrawer ? '!bg-[#2E7D32] !text-white !border-[#2E7D32]' : ''"
                    class="px-4 py-2.5 bg-white text-[#222222] border border-[#EFE5CD] hover:bg-[#F5EED8] rounded-full text-xs font-medium flex items-center gap-1.5 transition-colors shadow-xs shrink-0">
                <i class="fa-solid fa-sliders"></i>
                <span class="hidden sm:inline">Filter</span>
            </button>

            <!-- Sort Dropdown -->
            <select x-model="$store.marketplace.filters.sort" @change="$store.marketplace.onSortChange()" aria-label="Sort food listings" class="px-3.5 py-2.5 bg-white border border-[#EFE5CD] rounded-full text-xs font-medium text-[#222222] focus:outline-none focus:border-[#2E7D32] shadow-xs shrink-0">
                <option value="latest">Sort: Newest First</option>
                <option value="oldest">Sort: Oldest First</option>
                <option value="price_low">Sort: Lowest Price</option>
                <option value="price_high">Sort: Highest Price</option>
                <option value="expiring_soon">Sort: Expiring Soon</option>
                <option value="nearest">Sort: Nearest Listings</option>
            </select>
        @endunless
    </div>

    <!-- Right: Notification Icon + User Profile Dropdown -->
    <div class="flex items-center gap-3 shrink-0">
        
        <!-- Existing Notification Bell with Database-Backed Dropdown -->
        <div class="relative"
             x-data="{
                open: false,
                loading: false,
                pollingInFlight: false,
                pollStopped: false,
                pollTimerId: null,
                lastPolledAt: Date.now(),
                isAuthenticated: {{ auth()->check() ? 'true' : 'false' }},
                unreadCount: {{ (int) $initialUnreadCount }},
                notifications: {{ \Illuminate\Support\Js::from($initialNotifications) }},
                currentPage: 1,
                hasMore: {{ $initialHasMore ? 'true' : 'false' }},
                lastNotifSignature: '{{ (int) $initialUnreadCount }}|{{ $initialNotifications[0]['id'] ?? '' }}',
                stopPolling() {
                    this.pollStopped = true;
                    if (this.pollTimerId) {
                        window.clearInterval(this.pollTimerId);
                        this.pollTimerId = null;
                    }
                },
                initNotifications() {
                    window.addEventListener('leftoverlink-notification-received', () => {
                        if (this.isAuthenticated && !this.pollStopped) {
                            this.fetchNotifications(1, false, true);
                        }
                    });

                    if (!this.isAuthenticated) {
                        return;
                    }

                    this.pollTimerId = window.setInterval(() => {
                        if (!this.pollStopped && document.visibilityState === 'visible') {
                            this.fetchNotifications(1, false, true);
                        }
                    }, 5000);

                    document.addEventListener('visibilitychange', () => {
                        if (!this.pollStopped && document.visibilityState === 'visible' && (Date.now() - this.lastPolledAt) >= 2000) {
                            this.fetchNotifications(1, false, true);
                        }
                    });

                    window.addEventListener('pagehide', () => {
                        if (this.pollTimerId) {
                            window.clearInterval(this.pollTimerId);
                            this.pollTimerId = null;
                        }
                    });
                },
                async toggle() {
                    this.open = !this.open;
                    if (this.open && this.isAuthenticated && !this.pollStopped) {
                        await this.fetchNotifications(1, false, false);
                    }
                },
                async fetchNotifications(page = 1, append = false, silent = false) {
                    if (!this.isAuthenticated || this.pollStopped) return;
                    if (silent && this.pollingInFlight) return;
                    if (silent) {
                        this.pollingInFlight = true;
                    } else {
                        this.loading = true;
                    }
                    try {
                        const res = await fetch(`{{ route('notifications.index') }}?page=${page}`, {
                            credentials: 'same-origin',
                            cache: 'no-store',
                            headers: { 'Accept': 'application/json' }
                        });
                        if (res.status === 401 || res.status === 419) {
                            this.stopPolling();
                            return;
                        }
                        if (!res.ok) return;
                        const payload = await res.json();
                        this.lastPolledAt = Date.now();
                        this.unreadCount = payload.unread_count ?? 0;
                        const incoming = Array.isArray(payload.notifications) ? payload.notifications : [];
                        const nextSig = `${this.unreadCount}|${incoming[0]?.id ?? ''}|${incoming.filter(n => n.is_unread).length}`;
                        const changed = page === 1 && nextSig !== this.lastNotifSignature;
                        if (page === 1) {
                            this.lastNotifSignature = nextSig;
                        }

                        if (append) {
                            this.currentPage = payload.current_page ?? page;
                            this.hasMore = Boolean(payload.has_more);
                            const existingIds = new Set(this.notifications.map((n) => n.id));
                            const uniqueIncoming = incoming.filter((n) => !existingIds.has(n.id));
                            this.notifications = [...this.notifications, ...uniqueIncoming];
                        } else if (this.open && this.currentPage > 1 && page === 1) {
                            const incomingById = new Map(incoming.map((n) => [n.id, n]));
                            const existingIds = new Set(this.notifications.map((n) => n.id));
                            const brandNew = incoming.filter((n) => !existingIds.has(n.id));
                            const updatedExisting = this.notifications.map((n) => incomingById.get(n.id) ?? n);
                            this.notifications = [...brandNew, ...updatedExisting];
                        } else {
                            this.currentPage = payload.current_page ?? page;
                            this.hasMore = Boolean(payload.has_more);
                            this.notifications = incoming;
                        }
                        if (changed) {
                            window.dispatchEvent(new CustomEvent('leftoverlink-notifications-changed', {
                                detail: {
                                    unreadCount: this.unreadCount,
                                    latestId: incoming[0]?.id ?? null,
                                },
                            }));
                        }
                    } catch (e) {
                        console.error('Failed to fetch notifications:', e);
                    } finally {
                        if (silent) {
                            this.pollingInFlight = false;
                        } else {
                            this.loading = false;
                        }
                    }
                },
                async openNotification(item) {
                    if (!item) return;
                    if (item.is_unread) {
                        try {
                            const res = await fetch(`/notifications/${item.id}/read`, {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: {
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                    'Accept': 'application/json',
                                    'Content-Type': 'application/json'
                                }
                            });
                            if (res.status === 401 || res.status === 419) {
                                this.stopPolling();
                                return;
                            }
                            if (res.ok) {
                                const payload = await res.json();
                                item.is_unread = false;
                                this.unreadCount = payload.unread_count ?? Math.max(0, this.unreadCount - 1);
                            }
                        } catch (e) {
                            console.error('Failed to mark notification read:', e);
                        }
                    }
                    if (item.action_url) {
                        window.location.href = item.action_url;
                    }
                },
                async markAllAsRead() {
                    if (this.unreadCount <= 0) return;
                    try {
                        const res = await fetch(`{{ route('notifications.read-all') }}`, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json',
                                'Content-Type': 'application/json'
                            }
                        });
                        if (res.status === 401 || res.status === 419) {
                            this.stopPolling();
                            return;
                        }
                        if (res.ok) {
                            this.unreadCount = 0;
                            this.notifications = this.notifications.map(n => ({ ...n, is_unread: false }));
                        }
                    } catch (e) {
                        console.error('Failed to mark all read:', e);
                    }
                }
             }"
             x-init="initNotifications()"
             @click.outside="open = false"
             @keydown.escape.window="open = false">

            <button type="button"
                    @click="toggle()"
                    aria-label="Notifications"
                    :aria-expanded="open ? 'true' : 'false'"
                    class="relative p-2.5 rounded-full bg-white border border-[#EFE5CD] text-[#222222] hover:text-[#2E7D32] hover:bg-[#F5EED8] transition-colors shadow-xs focus:outline-none">
                <i class="fa-solid fa-bell text-base"></i>
                @auth
                    <span x-show="unreadCount > 0"
                          x-cloak
                          x-text="unreadCount > 99 ? '99+' : unreadCount"
                          class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-[#EF4444] text-white text-[10px] font-bold flex items-center justify-center border-2 border-white leading-none">
                    </span>
                @endauth
            </button>

            <!-- Dropdown Panel Directly Underneath Existing Bell -->
            <div x-show="open"
                 x-cloak
                 class="absolute right-0 mt-2 w-80 sm:w-96 max-w-[calc(100vw-1.5rem)] bg-white rounded-2xl shadow-xl border border-gray-100 z-50 overflow-hidden">
                @auth
                    <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between gap-2 bg-[#FFF9E8]/60">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold text-[#222222]">Notifications</span>
                            <span x-show="unreadCount > 0"
                                  x-text="unreadCount + ' unread'"
                                  class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#EF4444]/10 text-[#EF4444]"></span>
                        </div>
                        <button type="button"
                                x-show="unreadCount > 0"
                                @click="markAllAsRead()"
                                class="text-[11px] font-semibold text-[#2E7D32] hover:underline focus:outline-none">
                            Mark all as read
                        </button>
                    </div>

                    <div class="max-h-80 overflow-y-auto divide-y divide-gray-100">
                        <template x-if="notifications.length === 0">
                            <div class="p-6 text-center space-y-1.5">
                                <div class="w-10 h-10 rounded-full bg-[#FFF9E8] text-[#2E7D32] flex items-center justify-center mx-auto">
                                    <i class="fa-regular fa-bell text-sm"></i>
                                </div>
                                <p class="text-xs font-semibold text-[#222222]">No notifications yet</p>
                                <p class="text-[11px] text-[#666666]">Updates on your reservations, requests, and pickups will appear here.</p>
                            </div>
                        </template>

                        <template x-for="item in notifications" :key="item.id">
                            <button type="button"
                                    @click="openNotification(item)"
                                    :class="item.is_unread ? 'bg-[#FFF9E8]/70 hover:bg-[#FFF9E8]' : 'bg-white hover:bg-gray-50'"
                                    class="w-full text-left px-4 py-3 flex items-start gap-3 transition-colors focus:outline-none">
                                <span class="mt-1.5 w-2 h-2 rounded-full shrink-0"
                                      :class="item.is_unread ? 'bg-[#2E7D32]' : 'bg-gray-300'"></span>
                                <div class="min-w-0 flex-1 space-y-0.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="text-xs font-bold text-[#222222] truncate" x-text="item.title"></p>
                                        <span class="text-[10px] text-[#666666] shrink-0" x-text="item.time_ago"></span>
                                    </div>
                                    <p class="text-[11px] text-[#666666] leading-snug break-words" x-text="item.message"></p>
                                </div>
                            </button>
                        </template>
                    </div>

                    <div x-show="hasMore && !loading" class="px-4 py-2.5 border-t border-gray-100 bg-gray-50/70 text-center">
                        <button type="button"
                                @click="fetchNotifications(currentPage + 1, true)"
                                class="text-xs font-semibold text-[#2E7D32] hover:underline focus:outline-none">
                            Load older notifications
                        </button>
                    </div>
                @else
                    <div class="p-5 text-center space-y-2">
                        <p class="text-xs font-semibold text-[#222222]">Log in to view your notifications</p>
                        <a href="{{ route('login') }}" class="inline-block px-4 py-1.5 bg-[#2E7D32] text-white text-xs font-medium rounded-full">
                            Log In
                        </a>
                    </div>
                @endauth
            </div>
        </div>

        <!-- User Dropdown -->
        @auth
            <div x-data="{ open: false }" class="relative">
                <button @click="open = !open" class="flex items-center gap-2 p-1 pr-3 bg-white border border-[#EFE5CD] rounded-full hover:border-[#2E7D32] transition-colors focus:outline-none shadow-xs">
                    <div class="w-9 h-9 rounded-full bg-[#2E7D32] text-white flex items-center justify-center font-bold text-sm overflow-hidden shrink-0">
                        @if(auth()->user()->profile_photo_url)
                            <img src="{{ auth()->user()->profile_photo_url }}" alt="Avatar" class="w-full h-full object-cover">
                        @else
                            {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                        @endif
                    </div>
                    <span class="hidden sm:block text-xs font-semibold text-[#222222] max-w-[120px] truncate">{{ auth()->user()->name }}</span>
                    <i class="fa-solid fa-chevron-down text-xs text-[#666666] shrink-0"></i>
                </button>

                <!-- Dropdown Card -->
                <div x-show="open" 
                     @click.outside="open = false"
                     x-cloak
                     class="absolute right-0 mt-2 w-56 bg-white rounded-2xl shadow-xl border border-gray-100 py-2 z-50">
                    <div class="px-4 py-2.5 border-b border-gray-100">
                        <p class="text-xs font-bold text-[#222222] truncate">{{ auth()->user()->name }}</p>
                        <p class="text-[10px] text-[#666666] truncate">{{ auth()->user()->email }}</p>
                    </div>

                    <a href="{{ route('profile.edit') }}" class="flex items-center gap-3 px-4 py-2 text-xs font-medium text-[#222222] hover:bg-[#FFF9E8] hover:text-[#2E7D32]">
                        <i class="fa-solid fa-user-gear w-4 text-center"></i> Profile Settings
                    </a>

                    @if(auth()->user()->isProvider())
                        <a href="{{ route('provider.dashboard') }}" class="flex items-center gap-3 px-4 py-2 text-xs font-medium text-[#222222] hover:bg-[#FFF9E8] hover:text-[#2E7D32]">
                            <i class="fa-solid fa-circle-plus w-4 text-center"></i> Add Food
                        </a>
                    @endif

                    <div class="border-t border-gray-100 my-1"></div>

                    <!-- Single Logout Option -->
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="w-full flex items-center gap-3 px-4 py-2 text-xs font-medium text-red-600 hover:bg-red-50 text-left">
                            <i class="fa-solid fa-right-from-bracket w-4 text-center"></i> Sign Out
                        </button>
                    </form>
                </div>
            </div>
        @else
            <a href="{{ route('login') }}" class="px-4 py-2 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-medium rounded-full shadow-md shadow-[#2E7D32]/20 hover:scale-105 transition-all">
                Log In
            </a>
        @endauth

    </div>
</header>
