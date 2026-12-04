@extends('layouts.app')

@section('content')
@php
    $ngoRequests = $ngoRequests ?? collect();
    $ngoStats = $ngoStats ?? [
        'total' => $ngoRequests->count(),
        'active' => $ngoRequests->filter(fn($r) => $r->isActive())->count(),
        'pending' => $ngoRequests->where('status', \App\Models\FoodRequest::STATUS_PENDING)->count(),
        'awaiting_schedule' => $ngoRequests->where('status', \App\Models\FoodRequest::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL)->count(),
        'approved' => $ngoRequests->where('status', \App\Models\FoodRequest::STATUS_APPROVED)->count(),
        'ready_for_pickup' => $ngoRequests->where('status', \App\Models\FoodRequest::STATUS_READY_FOR_PICKUP)->count(),
        'completed' => $ngoRequests->where('status', \App\Models\FoodRequest::STATUS_COMPLETED)->count(),
        'cancelled' => $ngoRequests->whereIn('status', [\App\Models\FoodRequest::STATUS_REJECTED, \App\Models\FoodRequest::STATUS_CANCELLED])->count(),
    ];
    $initialRequestTab = request('tab', session('provider_reservations_tab', 'reservations'));
    if (!in_array($initialRequestTab, ['reservations', 'ngo'], true)) {
        $initialRequestTab = 'reservations';
    }
@endphp

<div x-data="{
    requestTab: '{{ $initialRequestTab }}',
    activeTab: 'all',
    ngoTab: 'all',
    switchRequestTab(tab) {
        this.requestTab = tab;
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tab);
        window.history.replaceState({}, '', url);
    }
}" class="space-y-6 pb-12">

    {{-- Request-Type Navigation Buttons --}}
    <div class="flex flex-wrap items-center gap-3">
        <button
            type="button"
            @click="switchRequestTab('reservations')"
            :class="requestTab === 'reservations'
                ? 'bg-[#2E7D32] text-white shadow-md shadow-[#2E7D32]/20 border-[#2E7D32]'
                : 'bg-white text-[#222222] border-gray-200 hover:bg-[#F5EED8] hover:text-[#2E7D32]'"
            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl border text-xs font-semibold transition-all"
        >
            <i class="fa-solid fa-utensils text-xs"></i>
            <span>Incoming Food Reservations</span>
            <span :class="requestTab === 'reservations' ? 'bg-white/20 text-white' : 'bg-gray-100 text-[#666666]'" class="px-2 py-0.5 rounded-full text-[10px] font-bold">
                {{ $stats['active'] }}
            </span>
        </button>

        <button
            type="button"
            @click="switchRequestTab('ngo')"
            :class="requestTab === 'ngo'
                ? 'bg-[#2E7D32] text-white shadow-md shadow-[#2E7D32]/20 border-[#2E7D32]'
                : 'bg-white text-[#222222] border-gray-200 hover:bg-[#F5EED8] hover:text-[#2E7D32]'"
            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl border text-xs font-semibold transition-all"
        >
            <i class="fa-solid fa-hand-holding-heart text-xs"></i>
            <span>Incoming NGO Collection Requests</span>
            <span :class="requestTab === 'ngo' ? 'bg-white/20 text-white' : 'bg-gray-100 text-[#666666]'" class="px-2 py-0.5 rounded-full text-[10px] font-bold">
                {{ $ngoStats['active'] ?? ($ngoStats['pending'] ?? 0) }}
            </span>
        </button>
    </div>

    {{-- 3A. Incoming Food Reservations Panel (Default) --}}
    <div x-show="requestTab === 'reservations'" class="space-y-6">
        {{-- Quick Stats --}}
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
                <p class="text-xs text-[#666666] font-medium">Total Reservations</p>
                <p class="text-2xl font-bold text-[#222222] mt-1">{{ $stats['total'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
                <div class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-blue-500 animate-pulse"></span>
                    <p class="text-xs text-blue-600 font-medium">Pending Pickup</p>
                </div>
                <p class="text-2xl font-bold text-blue-600 mt-1">{{ $stats['active'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
                <div class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-[#2E7D32]"></span>
                    <p class="text-xs text-[#2E7D32] font-medium">Picked Up</p>
                </div>
                <p class="text-2xl font-bold text-[#2E7D32] mt-1">{{ $stats['completed'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
                <div class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-red-500"></span>
                    <p class="text-xs text-red-600 font-medium">Cancelled</p>
                </div>
                <p class="text-2xl font-bold text-red-600 mt-1">{{ $stats['cancelled'] }}</p>
            </div>
        </div>

        {{-- Status Filter Tabs --}}
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" @click="activeTab = 'all'" :class="activeTab === 'all' ? 'bg-[#2E7D32] text-white shadow-md shadow-[#2E7D32]/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-[#F5EED8]'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                All <span class="ml-1 opacity-70">({{ $stats['total'] }})</span>
            </button>
            <button type="button" @click="activeTab = 'reserved'" :class="activeTab === 'reserved' ? 'bg-blue-600 text-white shadow-md shadow-blue-600/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-blue-50'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                <i class="fa-solid fa-clock mr-1"></i> Active / Pending <span class="ml-1 opacity-70">({{ $stats['active'] }})</span>
            </button>
            <button type="button" @click="activeTab = 'completed'" :class="activeTab === 'completed' ? 'bg-[#2E7D32] text-white shadow-md shadow-[#2E7D32]/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-green-50'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                <i class="fa-solid fa-circle-check mr-1"></i> Picked Up <span class="ml-1 opacity-70">({{ $stats['completed'] }})</span>
            </button>
            <button type="button" @click="activeTab = 'cancelled'" :class="activeTab === 'cancelled' ? 'bg-red-500 text-white shadow-md shadow-red-500/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-red-50'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                <i class="fa-solid fa-circle-xmark mr-1"></i> Cancelled / Rejected <span class="ml-1 opacity-70">({{ $stats['cancelled'] + ($stats['rejected'] ?? 0) }})</span>
            </button>
        </div>

        {{-- Empty State --}}
        @if($reservations->isEmpty())
            <div class="bg-white rounded-xl border border-gray-100 p-12 text-center space-y-4">
                <div class="w-16 h-16 rounded-full bg-[#FFF9E8] text-[#2E7D32] flex items-center justify-center mx-auto text-2xl">
                    <i class="fa-solid fa-inbox"></i>
                </div>
                <div class="space-y-1">
                    <h3 class="text-lg font-bold text-[#222222]">No Reservations Yet</h3>
                    <p class="text-xs text-[#666666] max-w-sm mx-auto">When consumers reserve your food listings, they will appear here for you to manage.</p>
                </div>
            </div>
        @else
            {{-- Reservation Cards Table --}}
            <div class="bg-white rounded-xl shadow-xs border border-gray-100 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="bg-[#F5F5F5] text-left text-[#666666] font-semibold uppercase tracking-wider">
                                <th class="px-5 py-3">Food Item</th>
                                <th class="px-5 py-3">Consumer</th>
                                <th class="px-5 py-3">Qty</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3">Reserved At</th>
                                <th class="px-5 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($reservations as $reservation)
                                @php
                                    $tabBucket = $reservation->isActive()
                                        ? 'reserved'
                                        : (($reservation->isCancelled() || $reservation->isRejected()) ? 'cancelled' : $reservation->status);
                                @endphp
                                <tr x-show="activeTab === 'all' || activeTab === '{{ $tabBucket }}' || activeTab === '{{ $reservation->status }}'"
                                    x-transition:enter="transition ease-out duration-200"
                                    x-transition:enter-start="opacity-0"
                                    x-transition:enter-end="opacity-100"
                                    class="hover:bg-[#FFF9E8]/50 transition-colors">

                                    {{-- Food Item --}}
                                    <td class="px-5 py-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-10 h-10 rounded-lg bg-gray-100 overflow-hidden shrink-0">
                                                @if($reservation->food && $reservation->food->image)
                                                    <img src="{{ asset('storage/' . $reservation->food->image) }}" alt="{{ $reservation->food->food_name }}" class="w-full h-full object-cover">
                                                @else
                                                    <div class="w-full h-full flex items-center justify-center text-gray-400">
                                                        <i class="fa-solid fa-image text-xs"></i>
                                                    </div>
                                                @endif
                                            </div>
                                            <div>
                                                <p class="font-semibold text-[#222222] line-clamp-1">{{ $reservation->food ? $reservation->food->food_name : 'Unavailable' }}</p>
                                                <p class="text-[10px] text-[#666666]">
                                                    @if($reservation->food && $reservation->food->donation_status)
                                                        <span class="text-[#F59E0B] font-bold">FREE</span>
                                                    @else
                                                        ৳{{ $reservation->food ? number_format($reservation->food->price, 2) : '0.00' }}
                                                    @endif
                                                </p>
                                            </div>
                                        </div>
                                    </td>

                                    {{-- Consumer --}}
                                    <td class="px-5 py-4">
                                        <div>
                                            <p class="font-semibold text-[#222222]">{{ $reservation->user ? $reservation->user->name : 'Unknown' }}</p>
                                            <p class="text-[10px] text-[#666666]">{{ $reservation->user ? $reservation->user->phone : '' }}</p>
                                            @if($reservation->preferred_pickup_date || $reservation->proposed_pickup_date || $reservation->approved_pickup_date)
                                                <div class="mt-1 text-[10px] space-y-0.5">
                                                    @if($reservation->preferred_pickup_date)
                                                        <div><span class="text-[#666666]">Requested: <strong class="text-[#222222]">{{ $reservation->formatted_preferred_schedule }}</strong></span></div>
                                                    @endif
                                                    @if($reservation->isAwaitingCustomerScheduleApproval() && $reservation->formatted_proposed_schedule)
                                                        <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-bold bg-sky-100 text-sky-700">Proposed: {{ $reservation->formatted_proposed_schedule }}</span>
                                                    @elseif($reservation->formatted_approved_schedule)
                                                        <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-bold bg-green-100 text-green-700">Agreed: {{ $reservation->formatted_approved_schedule }}</span>
                                                    @endif
                                                </div>
                                            @endif
                                            @if($reservation->food && !$reservation->food->donation_status && $reservation->food->price > 0)
                                                <div class="mt-1">
                                                    @if($reservation->payment_status === 'paid')
                                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-100 text-emerald-700">Paid Online</span>
                                                    @elseif($reservation->isCashOnDelivery())
                                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-700">Cash on Delivery</span>
                                                    @elseif($reservation->payment_status === 'failed')
                                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-red-100 text-red-700">Payment Failed</span>
                                                    @elseif($reservation->isApproved() || $reservation->isReadyForPickup())
                                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-gray-100 text-gray-600">Payment Required</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </td>

                                    {{-- Quantity --}}
                                    <td class="px-5 py-4">
                                        <span class="font-bold text-[#222222] text-sm">{{ $reservation->quantity }}</span>
                                    </td>

                                    {{-- Status --}}
                                    <td class="px-5 py-4">
                                        @if($reservation->isPendingApproval())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span> Pending Approval
                                            </span>
                                        @elseif($reservation->isAwaitingCustomerScheduleApproval())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">
                                                <span class="w-1.5 h-1.5 rounded-full bg-sky-500 animate-pulse"></span> Awaiting Customer Schedule Approval
                                            </span>
                                        @elseif($reservation->isApproved())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-blue-100 text-blue-700">
                                                <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span> Approved
                                            </span>
                                        @elseif($reservation->isReadyForPickup())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-700">
                                                <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 animate-pulse"></span> Ready for Pickup
                                            </span>
                                        @elseif($reservation->isReserved())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-blue-100 text-blue-700">
                                                <span class="w-1.5 h-1.5 rounded-full bg-blue-500 animate-pulse"></span> Reserved
                                            </span>
                                        @elseif($reservation->isCompleted())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-green-100 text-[#2E7D32]">
                                                <i class="fa-solid fa-circle-check"></i> Completed
                                            </span>
                                        @elseif($reservation->isRejected())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-red-100 text-red-700">
                                                <i class="fa-solid fa-ban"></i> Rejected
                                            </span>
                                        @elseif($reservation->isCancelled())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-gray-100 text-gray-700">
                                                <i class="fa-solid fa-circle-xmark"></i> Cancelled
                                            </span>
                                        @endif
                                    </td>

                                    {{-- Reserved At --}}
                                    <td class="px-5 py-4 text-[#666666]">
                                        <p>{{ $reservation->reserved_at->format('M d, Y') }}</p>
                                        <p class="text-[10px]">{{ $reservation->reserved_at->format('h:i A') }}</p>
                                    </td>

                                    {{-- Action --}}
                                    <td class="px-5 py-4 text-right">
                                        @if($reservation->isActive())
                                            <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                                @if($reservation->canBeApproved())
                                                    <form action="{{ route('reservations.approve', $reservation->id) }}" method="POST" class="inline">
                                                        @csrf
                                                        <button type="submit" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-[10px] font-semibold rounded-full transition-all">
                                                            <i class="fa-solid fa-thumbs-up mr-1"></i> Approve Reservation
                                                        </button>
                                                    </form>
                                                @endif

                                                @if($reservation->canProposeScheduleChange())
                                                    <div x-data="{ adjustModal: false }" class="inline text-left">
                                                        <button type="button" @click="adjustModal = true" class="px-2.5 py-1.5 bg-blue-50 hover:bg-blue-600 text-blue-700 hover:text-white text-[10px] font-semibold rounded-full transition-all" title="Propose Different Meetup Time">
                                                            <i class="fa-solid fa-calendar-pen mr-1"></i> Change Meetup Time
                                                        </button>

                                                        <template x-teleport="body">
                                                            <div x-show="adjustModal" x-cloak @click.self="adjustModal = false" class="fixed inset-0 z-50 overflow-y-auto bg-black/40 backdrop-blur-xs flex items-center justify-center p-4">
                                                                <div @click.stop class="bg-white max-w-sm w-full p-6 rounded-2xl shadow-2xl space-y-4">
                                                                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                                                                        <h3 class="text-base font-heading font-bold text-[#222222]">Propose New Meetup Time</h3>
                                                                        <button type="button" @click="adjustModal = false" class="text-[#666666] hover:text-[#222222]"><i class="fa-solid fa-xmark"></i></button>
                                                                    </div>
                                                                    <form action="{{ route('reservations.adjust-schedule', $reservation->id) }}" method="POST" class="space-y-4">
                                                                        @csrf
                                                                        <p class="text-[11px] text-[#666666]">Customer confirmation is required before the reservation becomes approved.</p>
                                                                        <div>
                                                                            <label class="block text-xs font-semibold text-[#222222] mb-1">Proposed Meetup Date</label>
                                                                            <input type="date" name="adjusted_pickup_date" min="{{ date('Y-m-d') }}" value="{{ $reservation->proposed_pickup_date ? $reservation->proposed_pickup_date->format('Y-m-d') : ($reservation->preferred_pickup_date ? $reservation->preferred_pickup_date->format('Y-m-d') : date('Y-m-d')) }}" required class="w-full px-3 py-2 bg-[#F5F5F5] border border-gray-200 rounded-xl text-xs text-[#222222]">
                                                                        </div>
                                                                        <div>
                                                                            <div class="flex justify-between items-center mb-1">
                                                                                <label class="block text-xs font-semibold text-[#222222]">Proposed Meetup Time</label>
                                                                                <span class="text-[10px] text-[#2E7D32] font-medium">Window: {{ $reservation->food->pickup_window ?? 'Flexible' }}</span>
                                                                            </div>
                                                                            <input type="time" name="adjusted_pickup_time" min="{{ $reservation->food && $reservation->food->pickup_start_time ? \Carbon\Carbon::parse($reservation->food->pickup_start_time)->format('H:i') : '00:00' }}" max="{{ $reservation->food && $reservation->food->pickup_end_time ? \Carbon\Carbon::parse($reservation->food->pickup_end_time)->format('H:i') : '23:59' }}" value="{{ $reservation->proposed_pickup_time ? \Carbon\Carbon::parse($reservation->proposed_pickup_time)->format('H:i') : ($reservation->preferred_pickup_time ? \Carbon\Carbon::parse($reservation->preferred_pickup_time)->format('H:i') : '') }}" required class="w-full px-3 py-2 bg-[#F5F5F5] border border-gray-200 rounded-xl text-xs text-[#222222]">
                                                                        </div>
                                                                        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                                                                            <button type="button" @click="adjustModal = false" class="px-4 py-2 bg-[#F5F5F5] text-[#222222] text-xs font-medium rounded-full">Cancel</button>
                                                                            <button type="submit" class="px-5 py-2 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-medium rounded-full shadow-md">Send Proposal</button>
                                                                        </div>
                                                                    </form>
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                @endif

                                                @if($reservation->canBeCompleted() && $reservation->hasSatisfiedPaymentCondition($reservation->food))
                                                    <form action="{{ route('reservations.complete', $reservation->id) }}" method="POST" class="inline" onsubmit="return confirm('Confirm that this consumer has picked up the food?')">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="px-4 py-2 bg-[#2E7D32] hover:bg-[#256928] text-white text-[11px] font-medium rounded-full shadow-xs hover:shadow-md hover:scale-105 transition-all">
                                                            <i class="fa-solid fa-check mr-1"></i> Mark as Completed
                                                        </button>
                                                    </form>
                                                @elseif($reservation->canBeCompleted() && !$reservation->hasSatisfiedPaymentCondition($reservation->food))
                                                    <span class="px-2.5 py-1 bg-amber-50 text-amber-700 text-[10px] font-semibold rounded-full">Awaiting Customer Payment</span>
                                                @endif

                                                @if($reservation->canBeRejected())
                                                    <form action="{{ route('reservations.reject', $reservation->id) }}" method="POST" class="inline" onsubmit="return confirm('Reject this reservation and restore stock?')">
                                                        @csrf
                                                        <button type="submit" class="px-3 py-1.5 bg-red-50 hover:bg-red-600 text-red-600 hover:text-white text-[10px] font-semibold rounded-full transition-all">
                                                            Reject
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        @elseif($reservation->isCompleted())
                                            <span class="text-[11px] text-[#2E7D32] font-medium">
                                                <i class="fa-solid fa-check-double mr-1"></i>
                                                {{ $reservation->completed_at ? $reservation->completed_at->format('M d, h:i A') : 'Done' }}
                                            </span>
                                        @elseif($reservation->isRejected())
                                            <span class="text-[11px] text-red-500 font-medium">
                                                {{ $reservation->rejected_at ? $reservation->rejected_at->format('M d, h:i A') : 'Rejected' }}
                                            </span>
                                        @elseif($reservation->isCancelled())
                                            <span class="text-[11px] text-red-400 font-medium">
                                                {{ $reservation->cancelled_at ? $reservation->cancelled_at->format('M d, h:i A') : 'Cancelled' }}
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- Empty State for Filtered Tabs --}}
        @if($reservations->isNotEmpty())
            <div x-show="activeTab === 'reserved' && {{ $stats['active'] }} === 0" x-cloak class="bg-white rounded-xl border border-gray-100 p-8 text-center space-y-2">
                <i class="fa-solid fa-clock text-2xl text-blue-300"></i>
                <p class="text-sm font-medium text-[#222222]">No pending pickup reservations</p>
            </div>
            <div x-show="activeTab === 'completed' && {{ $stats['completed'] }} === 0" x-cloak class="bg-white rounded-xl border border-gray-100 p-8 text-center space-y-2">
                <i class="fa-solid fa-circle-check text-2xl text-green-300"></i>
                <p class="text-sm font-medium text-[#222222]">No completed pickups yet</p>
            </div>
            <div x-show="activeTab === 'cancelled' && {{ $stats['cancelled'] }} === 0" x-cloak class="bg-white rounded-xl border border-gray-100 p-8 text-center space-y-2">
                <i class="fa-solid fa-circle-xmark text-2xl text-red-300"></i>
                <p class="text-sm font-medium text-[#222222]">No cancelled reservations</p>
            </div>
        @endif
    </div>

    {{-- 3B. Incoming NGO Collection Requests Panel (No introductory box; matches Consumer Reservations UI) --}}
    <div x-show="requestTab === 'ngo'" x-cloak class="space-y-6">
        {{-- Quick Stats --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
            <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
                <p class="text-xs text-[#666666] font-medium">Total NGO Requests</p>
                <p class="text-2xl font-bold text-[#222222] mt-1">{{ $ngoStats['total'] ?? 0 }}</p>
            </div>
            <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
                <div class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                    <p class="text-xs text-amber-600 font-medium">Pending Review</p>
                </div>
                <p class="text-2xl font-bold text-amber-600 mt-1">{{ $ngoStats['pending'] ?? 0 }}</p>
            </div>
            <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
                <div class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-sky-500 animate-pulse"></span>
                    <p class="text-xs text-sky-700 font-medium">Awaiting NGO Time</p>
                </div>
                <p class="text-2xl font-bold text-sky-700 mt-1">{{ $ngoStats['awaiting_schedule'] ?? 0 }}</p>
            </div>
            <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
                <div class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                    <p class="text-xs text-blue-600 font-medium">Approved / Ready</p>
                </div>
                <p class="text-2xl font-bold text-blue-600 mt-1">{{ ($ngoStats['approved'] ?? 0) + ($ngoStats['ready_for_pickup'] ?? 0) }}</p>
            </div>
            <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
                <div class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-[#2E7D32]"></span>
                    <p class="text-xs text-[#2E7D32] font-medium">Completed</p>
                </div>
                <p class="text-2xl font-bold text-[#2E7D32] mt-1">{{ $ngoStats['completed'] ?? 0 }}</p>
            </div>
            <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
                <div class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-red-500"></span>
                    <p class="text-xs text-red-600 font-medium">Rejected / Cancelled</p>
                </div>
                <p class="text-2xl font-bold text-red-600 mt-1">{{ $ngoStats['cancelled'] ?? 0 }}</p>
            </div>
        </div>

        {{-- Status Filter Tabs --}}
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" @click="ngoTab = 'all'" :class="ngoTab === 'all' ? 'bg-[#2E7D32] text-white shadow-md shadow-[#2E7D32]/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-[#F5EED8]'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                All <span class="ml-1 opacity-70">({{ $ngoStats['total'] ?? 0 }})</span>
            </button>
            <button type="button" @click="ngoTab = 'active'" :class="ngoTab === 'active' ? 'bg-blue-600 text-white shadow-md shadow-blue-600/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-blue-50'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                <i class="fa-solid fa-clock mr-1"></i> Active / Pending <span class="ml-1 opacity-70">({{ $ngoStats['active'] ?? 0 }})</span>
            </button>
            <button type="button" @click="ngoTab = 'completed'" :class="ngoTab === 'completed' ? 'bg-[#2E7D32] text-white shadow-md shadow-[#2E7D32]/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-green-50'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                <i class="fa-solid fa-circle-check mr-1"></i> Completed <span class="ml-1 opacity-70">({{ $ngoStats['completed'] ?? 0 }})</span>
            </button>
            <button type="button" @click="ngoTab = 'cancelled'" :class="ngoTab === 'cancelled' ? 'bg-red-500 text-white shadow-md shadow-red-500/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-red-50'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                <i class="fa-solid fa-circle-xmark mr-1"></i> Cancelled / Rejected <span class="ml-1 opacity-70">({{ $ngoStats['cancelled'] ?? 0 }})</span>
            </button>
        </div>

        @if($ngoRequests->count() > 0)
            <div class="bg-white rounded-xl shadow-xs border border-gray-100 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="bg-[#F5F5F5] text-left text-[#666666] font-semibold uppercase tracking-wider">
                                <th class="px-5 py-3">Food Item</th>
                                <th class="px-5 py-3">Partner NGO</th>
                                <th class="px-5 py-3">Qty</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3">Submitted At</th>
                                <th class="px-5 py-3">Notes</th>
                                <th class="px-5 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($ngoRequests as $req)
                                @php
                                    $ngoBucket = $req->isActive()
                                        ? 'active'
                                        : (($req->isCancelled() || $req->isRejected()) ? 'cancelled' : $req->status);
                                @endphp
                                <tr x-show="ngoTab === 'all' || ngoTab === '{{ $ngoBucket }}' || ngoTab === '{{ $req->status }}'"
                                    x-transition:enter="transition ease-out duration-200"
                                    x-transition:enter-start="opacity-0"
                                    x-transition:enter-end="opacity-100"
                                    class="hover:bg-[#FFF9E8]/50 transition-colors">

                                    {{-- Food Item --}}
                                    <td class="px-5 py-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-10 h-10 rounded-lg bg-gray-100 overflow-hidden shrink-0">
                                                @if($req->food && $req->food->image)
                                                    <img src="{{ asset('storage/' . $req->food->image) }}" alt="{{ $req->food->food_name }}" class="w-full h-full object-cover">
                                                @else
                                                    <div class="w-full h-full flex items-center justify-center text-gray-400">
                                                        <i class="fa-solid fa-image text-xs"></i>
                                                    </div>
                                                @endif
                                            </div>
                                            <div>
                                                <p class="font-semibold text-[#222222] line-clamp-1">{{ $req->food ? $req->food->food_name : 'Unavailable' }}</p>
                                                <p class="text-[10px] text-[#F59E0B] font-bold">FREE DONATION</p>
                                            </div>
                                        </div>
                                    </td>

                                    {{-- Partner NGO & Schedule --}}
                                    <td class="px-5 py-4">
                                        <div>
                                            <p class="font-semibold text-[#222222]">{{ $req->user ? $req->user->name : 'NGO Organization' }}</p>
                                            <p class="text-[10px] text-[#666666]">{{ $req->user ? ($req->user->phone ?? $req->user->email) : '' }}</p>
                                            @if($req->preferred_pickup_date || $req->proposed_pickup_date || $req->approved_pickup_date)
                                                <div class="mt-1 text-[10px] space-y-0.5">
                                                    @if($req->formatted_preferred_schedule)
                                                        <div><span class="text-[#666666]">Requested: <strong class="text-[#222222]">{{ $req->formatted_preferred_schedule }}</strong></span></div>
                                                    @endif
                                                    @if($req->isAwaitingNgoScheduleApproval() && $req->formatted_proposed_schedule)
                                                        <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-bold bg-sky-100 text-sky-700">Proposed: {{ $req->formatted_proposed_schedule }}</span>
                                                    @elseif($req->formatted_approved_schedule)
                                                        <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-bold bg-green-100 text-green-700">Agreed: {{ $req->formatted_approved_schedule }}</span>
                                                    @endif
                                                </div>
                                            @elseif($req->food && $req->food->pickup_window)
                                                <div class="mt-1 text-[10px] text-[#666666]">Window: {{ $req->food->pickup_window }}</div>
                                            @endif
                                        </div>
                                    </td>

                                    {{-- Quantity --}}
                                    <td class="px-5 py-4">
                                        <span class="font-bold text-[#222222] text-sm">{{ $req->quantity }}</span>
                                    </td>

                                    {{-- Status --}}
                                    <td class="px-5 py-4">
                                        @if($req->isPending())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span> Pending Review
                                            </span>
                                        @elseif($req->isAwaitingNgoScheduleApproval())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">
                                                <span class="w-1.5 h-1.5 rounded-full bg-sky-500 animate-pulse"></span> Awaiting NGO Schedule Approval
                                            </span>
                                        @elseif($req->isApproved())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-blue-100 text-blue-700">
                                                <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span> Approved
                                            </span>
                                        @elseif($req->isReadyForPickup())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-700">
                                                <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 animate-pulse"></span> Ready for Pickup
                                            </span>
                                        @elseif($req->isCompleted())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-green-100 text-[#2E7D32]">
                                                <i class="fa-solid fa-circle-check"></i> Completed
                                            </span>
                                        @elseif($req->isRejected())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-red-100 text-red-700">
                                                <i class="fa-solid fa-ban"></i> Rejected
                                            </span>
                                        @elseif($req->isCancelled())
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-gray-100 text-gray-700">
                                                <i class="fa-solid fa-circle-xmark"></i> Cancelled
                                            </span>
                                        @endif
                                    </td>

                                    {{-- Submitted At --}}
                                    <td class="px-5 py-4 text-[#666666]">
                                        <p>{{ $req->created_at->format('M d, Y') }}</p>
                                        <p class="text-[10px]">{{ $req->created_at->format('h:i A') }}</p>
                                    </td>

                                    {{-- Notes --}}
                                    <td class="px-5 py-4 text-[#666666] min-w-[220px] max-w-[340px] align-top">
                                        <p class="text-xs text-[#222222]/85 whitespace-normal break-words leading-relaxed">{{ $req->notes ?: '—' }}</p>
                                    </td>

                                    {{-- Action --}}
                                    <td class="px-5 py-4 text-right">
                                        @if($req->isActive())
                                            <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                                @if($req->canBeApproved())
                                                    <form action="{{ route('food-requests.approve', $req->id) }}" method="POST" class="inline">
                                                        @csrf
                                                        <input type="hidden" name="redirect_tab" value="ngo">
                                                        <button type="submit" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-[10px] font-semibold rounded-full transition-all">
                                                            <i class="fa-solid fa-thumbs-up mr-1"></i> Approve Request
                                                        </button>
                                                    </form>
                                                @endif

                                                @if($req->canProposeScheduleChange())
                                                    <div x-data="{ ngoAdjustModal: false }" class="inline text-left">
                                                        <button type="button" @click="ngoAdjustModal = true" class="px-2.5 py-1.5 bg-blue-50 hover:bg-blue-600 text-blue-700 hover:text-white text-[10px] font-semibold rounded-full transition-all" title="Propose Different Pickup Time">
                                                            <i class="fa-solid fa-calendar-pen mr-1"></i> Change Pickup Time
                                                        </button>

                                                        <template x-teleport="body">
                                                            <div x-show="ngoAdjustModal" x-cloak @click.self="ngoAdjustModal = false" class="fixed inset-0 z-50 overflow-y-auto bg-black/40 backdrop-blur-xs flex items-center justify-center p-4">
                                                                <div @click.stop class="bg-white max-w-sm w-full p-6 rounded-2xl shadow-2xl space-y-4">
                                                                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                                                                        <h3 class="text-base font-heading font-bold text-[#222222]">Propose New Pickup Time</h3>
                                                                        <button type="button" @click="ngoAdjustModal = false" class="text-[#666666] hover:text-[#222222]"><i class="fa-solid fa-xmark"></i></button>
                                                                    </div>
                                                                    <form action="{{ route('food-requests.adjust-schedule', $req->id) }}" method="POST" class="space-y-4">
                                                                        @csrf
                                                                        <input type="hidden" name="redirect_tab" value="ngo">
                                                                        <p class="text-[11px] text-[#666666]">Partner NGO confirmation is required before this collection request becomes approved.</p>
                                                                        <div>
                                                                            <label class="block text-xs font-semibold text-[#222222] mb-1">Proposed Pickup Date</label>
                                                                            <input type="date" name="adjusted_pickup_date" min="{{ date('Y-m-d') }}" value="{{ $req->proposed_pickup_date ? $req->proposed_pickup_date->format('Y-m-d') : ($req->preferred_pickup_date ? $req->preferred_pickup_date->format('Y-m-d') : date('Y-m-d')) }}" required class="w-full px-3 py-2 bg-[#F5F5F5] border border-gray-200 rounded-xl text-xs text-[#222222]">
                                                                        </div>
                                                                        <div>
                                                                            <div class="flex justify-between items-center mb-1">
                                                                                <label class="block text-xs font-semibold text-[#222222]">Proposed Pickup Time</label>
                                                                                <span class="text-[10px] text-[#2E7D32] font-medium">Window: {{ $req->food->pickup_window ?? 'Flexible' }}</span>
                                                                            </div>
                                                                            <input type="time" name="adjusted_pickup_time" min="{{ $req->food && $req->food->pickup_start_time ? \Carbon\Carbon::parse($req->food->pickup_start_time)->format('H:i') : '00:00' }}" max="{{ $req->food && $req->food->pickup_end_time ? \Carbon\Carbon::parse($req->food->pickup_end_time)->format('H:i') : '23:59' }}" value="{{ $req->proposed_pickup_time ? \Carbon\Carbon::parse($req->proposed_pickup_time)->format('H:i') : ($req->preferred_pickup_time ? \Carbon\Carbon::parse($req->preferred_pickup_time)->format('H:i') : '') }}" required class="w-full px-3 py-2 bg-[#F5F5F5] border border-gray-200 rounded-xl text-xs text-[#222222]">
                                                                        </div>
                                                                        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                                                                            <button type="button" @click="ngoAdjustModal = false" class="px-4 py-2 bg-[#F5F5F5] text-[#222222] text-xs font-medium rounded-full">Cancel</button>
                                                                            <button type="submit" class="px-5 py-2 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-medium rounded-full shadow-md">Send Proposal</button>
                                                                        </div>
                                                                    </form>
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                @endif

                                                @if($req->canBeCompleted())
                                                    <form action="{{ route('food-requests.complete', $req->id) }}" method="POST" class="inline" onsubmit="return confirm('Confirm that the partner NGO has picked up this food collection?')">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="redirect_tab" value="ngo">
                                                        <button type="submit" class="px-4 py-2 bg-[#2E7D32] hover:bg-[#256928] text-white text-[11px] font-medium rounded-full shadow-xs hover:shadow-md hover:scale-105 transition-all">
                                                            <i class="fa-solid fa-check mr-1"></i> Mark as Completed
                                                        </button>
                                                    </form>
                                                @endif

                                                @if($req->canBeRejected())
                                                    <form action="{{ route('food-requests.reject', $req->id) }}" method="POST" class="inline" onsubmit="return confirm('Reject this NGO collection request?')">
                                                        @csrf
                                                        <input type="hidden" name="redirect_tab" value="ngo">
                                                        <button type="submit" class="px-3 py-1.5 bg-red-50 hover:bg-red-600 text-red-600 hover:text-white text-[10px] font-semibold rounded-full transition-all">
                                                            Reject
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        @elseif($req->isCompleted())
                                            <span class="text-[11px] text-[#2E7D32] font-medium">
                                                <i class="fa-solid fa-check-double mr-1"></i>
                                                {{ $req->completed_at ? $req->completed_at->format('M d, h:i A') : 'Done' }}
                                            </span>
                                        @elseif($req->isRejected())
                                            <span class="text-[11px] text-red-500 font-medium">
                                                {{ $req->rejected_at ? $req->rejected_at->format('M d, h:i A') : 'Rejected' }}
                                            </span>
                                        @elseif($req->isCancelled())
                                            <span class="text-[11px] text-red-400 font-medium">
                                                {{ $req->cancelled_at ? $req->cancelled_at->format('M d, h:i A') : 'Cancelled' }}
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <div class="bg-white rounded-xl border border-gray-100 p-8 text-center space-y-2 shadow-xs">
                <div class="w-12 h-12 rounded-full bg-[#FFF9E8] text-[#2E7D32] flex items-center justify-center mx-auto text-xl">
                    <i class="fa-solid fa-hand-holding-heart"></i>
                </div>
                <h4 class="font-bold text-sm text-[#222222]">No NGO Collection Requests Yet</h4>
                <p class="text-xs text-[#666666]">Requests submitted by NGOs for your community donations will appear here.</p>
            </div>
        @endif

        @if($ngoRequests->isNotEmpty())
            <div x-show="ngoTab === 'active' && {{ $ngoStats['active'] ?? 0 }} === 0" x-cloak class="bg-white rounded-xl border border-gray-100 p-8 text-center space-y-2">
                <i class="fa-solid fa-clock text-2xl text-blue-300"></i>
                <p class="text-sm font-medium text-[#222222]">No active NGO collection requests</p>
            </div>
            <div x-show="ngoTab === 'completed' && {{ $ngoStats['completed'] ?? 0 }} === 0" x-cloak class="bg-white rounded-xl border border-gray-100 p-8 text-center space-y-2">
                <i class="fa-solid fa-circle-check text-2xl text-green-300"></i>
                <p class="text-sm font-medium text-[#222222]">No completed NGO collections yet</p>
            </div>
            <div x-show="ngoTab === 'cancelled' && {{ $ngoStats['cancelled'] ?? 0 }} === 0" x-cloak class="bg-white rounded-xl border border-gray-100 p-8 text-center space-y-2">
                <i class="fa-solid fa-circle-xmark text-2xl text-red-300"></i>
                <p class="text-sm font-medium text-[#222222]">No cancelled or rejected NGO requests</p>
            </div>
        @endif
    </div>

</div>
@endsection
