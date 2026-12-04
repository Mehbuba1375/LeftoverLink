@extends('layouts.app')

@section('content')
<div class="space-y-5 pb-16" x-data="{ 
    activeTab: 'overview',
    selectedReceipt: null,
    showReceiptModal: false
}">

    {{-- Key Performance Indicators (KPI Analytics Cards) --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
        {{-- Total Reservations --}}
        <div class="bg-white rounded-2xl p-4 shadow-sm border border-emerald-900/5 flex flex-col justify-between hover:shadow-md transition-all">
            <div class="flex items-center justify-between text-gray-500 mb-2">
                <span class="text-xs font-semibold uppercase tracking-wider">Total Orders</span>
                <span class="p-2 rounded-xl bg-emerald-50 text-[#2E7D32]"><i class="fa-solid fa-receipt"></i></span>
            </div>
            <div>
                <p class="text-2xl font-bold text-gray-900">{{ $stats['total'] }}</p>
                <p class="text-[11px] text-gray-500 mt-0.5">Lifetime reservations</p>
            </div>
        </div>

        {{-- Completed Pickups --}}
        <div class="bg-white rounded-2xl p-4 shadow-sm border border-emerald-900/5 flex flex-col justify-between hover:shadow-md transition-all">
            <div class="flex items-center justify-between text-emerald-600 mb-2">
                <span class="text-xs font-semibold uppercase tracking-wider">Completed</span>
                <span class="p-2 rounded-xl bg-emerald-100/60 text-emerald-700"><i class="fa-solid fa-circle-check"></i></span>
            </div>
            <div>
                <p class="text-2xl font-bold text-emerald-700">{{ $stats['completed'] }}</p>
                <p class="text-[11px] text-emerald-600/80 mt-0.5">Successful pickups</p>
            </div>
        </div>

        {{-- Cancelled --}}
        <div class="bg-white rounded-2xl p-4 shadow-sm border border-emerald-900/5 flex flex-col justify-between hover:shadow-md transition-all">
            <div class="flex items-center justify-between text-rose-500 mb-2">
                <span class="text-xs font-semibold uppercase tracking-wider">Cancelled</span>
                <span class="p-2 rounded-xl bg-rose-50 text-rose-600"><i class="fa-solid fa-circle-xmark"></i></span>
            </div>
            <div>
                <p class="text-2xl font-bold text-rose-600">{{ $stats['cancelled'] }}</p>
                <p class="text-[11px] text-rose-500/80 mt-0.5">Voided reservations</p>
            </div>
        </div>

        {{-- Active --}}
        <div class="bg-white rounded-2xl p-4 shadow-sm border border-emerald-900/5 flex flex-col justify-between hover:shadow-md transition-all">
            <div class="flex items-center justify-between text-sky-600 mb-2">
                <span class="text-xs font-semibold uppercase tracking-wider">Active</span>
                <span class="p-2 rounded-xl bg-sky-50 text-sky-600"><i class="fa-solid fa-clock animate-pulse"></i></span>
            </div>
            <div>
                <p class="text-2xl font-bold text-sky-600">{{ $stats['active'] }}</p>
                <p class="text-[11px] text-sky-600/80 mt-0.5">Pending pickup</p>
            </div>
        </div>

        {{-- Total Spend --}}
        <div class="bg-white rounded-2xl p-4 shadow-sm border border-emerald-900/5 flex flex-col justify-between hover:shadow-md transition-all col-span-2 sm:col-span-1 lg:col-span-1">
            <div class="flex items-center justify-between text-amber-600 mb-2">
                <span class="text-xs font-semibold uppercase tracking-wider">Total Spent</span>
                <span class="p-2 rounded-xl bg-amber-50 text-amber-600"><i class="fa-solid fa-wallet"></i></span>
            </div>
            <div>
                <p class="text-2xl font-bold text-amber-700">৳{{ number_format($stats['total_spent'], 2) }}</p>
                <p class="text-[11px] text-amber-600 mt-0.5">Paid surplus food</p>
            </div>
        </div>

        {{-- Food Rescued --}}
        <div class="bg-white rounded-2xl p-4 shadow-sm border border-emerald-900/5 flex flex-col justify-between hover:shadow-md transition-all col-span-2 sm:col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between text-teal-600 mb-2">
                <span class="text-xs font-semibold uppercase tracking-wider">Items Rescued</span>
                <span class="p-2 rounded-xl bg-teal-50 text-teal-600"><i class="fa-solid fa-leaf"></i></span>
            </div>
            <div>
                <p class="text-2xl font-bold text-teal-700">{{ $stats['total_rescued_items'] }} <span class="text-xs font-normal">items</span></p>
                <p class="text-[11px] text-teal-600 mt-0.5">{{ $stats['free_pickups'] }} free donations</p>
            </div>
        </div>
    </div>

    {{-- Main Navigation Tabs --}}
    <div class="bg-white rounded-2xl p-4 shadow-sm border border-emerald-900/5 space-y-4">
        <div class="border-b border-gray-100 pb-4">
            {{-- Navigation Tabs (evenly distributed across full width) --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 p-1.5 bg-gray-100/80 rounded-xl w-full">
                <button type="button" @click="activeTab = 'overview'" :class="activeTab === 'overview' ? 'bg-white text-[#2E7D32] shadow-xs font-bold' : 'text-gray-600 hover:text-gray-900 font-medium'" class="w-full px-4 py-2.5 rounded-lg text-xs transition-all whitespace-nowrap flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-border-all"></i> Overview History
                </button>
                <button type="button" @click="activeTab = 'completed'" :class="activeTab === 'completed' ? 'bg-white text-[#2E7D32] shadow-xs font-bold' : 'text-gray-600 hover:text-gray-900 font-medium'" class="w-full px-4 py-2.5 rounded-lg text-xs transition-all whitespace-nowrap flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-box-check text-emerald-600"></i> Completed Pickups
                </button>
                <button type="button" @click="activeTab = 'cancelled'" :class="activeTab === 'cancelled' ? 'bg-white text-rose-600 shadow-xs font-bold' : 'text-gray-600 hover:text-gray-900 font-medium'" class="w-full px-4 py-2.5 rounded-lg text-xs transition-all whitespace-nowrap flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-ban text-rose-500"></i> Cancelled Pickups
                </button>
                <button type="button" @click="activeTab = 'payments'" :class="activeTab === 'payments' ? 'bg-white text-amber-700 shadow-xs font-bold' : 'text-gray-600 hover:text-gray-900 font-medium'" class="w-full px-4 py-2.5 rounded-lg text-xs transition-all whitespace-nowrap flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-file-invoice-dollar text-amber-600"></i> Payment Records
                </button>
            </div>
        </div>

        {{-- TAB 1: OVERVIEW & CARDS VIEW --}}
        <div x-show="activeTab === 'overview'" x-transition:enter="transition ease-out duration-200" class="space-y-6">
            @if($allReservations->isEmpty())
                <div class="bg-gray-50 rounded-2xl p-12 text-center space-y-4 border border-dashed border-gray-200">
                    <div class="w-16 h-16 rounded-2xl bg-emerald-100/60 text-[#2E7D32] flex items-center justify-center mx-auto text-2xl shadow-inner">
                        <i class="fa-solid fa-calendar-xmark"></i>
                    </div>
                    <div class="space-y-1">
                        <h3 class="text-lg font-bold text-gray-900">No Reservations Found</h3>
                        <p class="text-xs text-gray-500 max-w-sm mx-auto">You haven't made any food reservations yet. Explore local surplus food offerings on the marketplace!</p>
                    </div>
                    <a href="{{ route('marketplace.index') }}" class="inline-flex items-center gap-2 px-6 py-2.5 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-bold rounded-xl shadow-md transition-all">
                        <i class="fa-solid fa-utensils"></i> Browse Food Marketplace
                    </a>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    @foreach($allReservations as $res)
                        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden flex flex-col hover:-translate-y-1 hover:shadow-lg transition-all duration-300 group">
                            
                            {{-- Food Image Banner --}}
                            <div class="relative h-44 bg-gray-100 shrink-0 overflow-hidden">
                                @if($res->food && $res->food->image)
                                    <img src="{{ asset('storage/' . $res->food->image) }}" alt="{{ $res->food->food_name }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                                @else
                                    <div class="w-full h-full flex items-center justify-center text-gray-400 bg-gray-50">
                                        <i class="fa-solid fa-utensils text-4xl"></i>
                                    </div>
                                @endif
                                <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-black/20"></div>

                                {{-- Status Badge --}}
                                <div class="absolute top-3 left-3">
                                    @if($res->isPendingApproval())
                                        <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-500 text-white shadow-sm flex items-center gap-1.5 backdrop-blur-md">
                                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span> Pending Provider Approval
                                        </span>
                                    @elseif($res->isAwaitingCustomerScheduleApproval())
                                        <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-sky-600 text-white shadow-sm flex items-center gap-1.5 backdrop-blur-md">
                                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span> Awaiting Your Meetup Time Approval
                                        </span>
                                    @elseif($res->isApproved())
                                        <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-600 text-white shadow-sm flex items-center gap-1 backdrop-blur-md">
                                            <i class="fa-solid fa-thumbs-up text-xs"></i>
                                            @if($res->food && !$res->food->donation_status && $res->food->price > 0)
                                                @if($res->payment_status === 'paid')
                                                    Approved — Payment Successful
                                                @elseif($res->isCashOnDelivery())
                                                    Approved — Payment Pending on Pickup
                                                @elseif($res->payment_status === 'failed')
                                                    Approved — Payment Failed
                                                @else
                                                    Approved — Payment Required
                                                @endif
                                            @else
                                                Approved
                                            @endif
                                        </span>
                                    @elseif($res->isReadyForPickup())
                                        <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-indigo-600 text-white shadow-sm flex items-center gap-1.5 backdrop-blur-md">
                                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span> Ready for Pickup
                                        </span>
                                    @elseif($res->isReserved())
                                        <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-sky-500 text-white shadow-sm flex items-center gap-1.5 backdrop-blur-md">
                                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span> Reserved
                                        </span>
                                    @elseif($res->isCompleted())
                                        <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-600 text-white shadow-sm flex items-center gap-1 backdrop-blur-md">
                                            <i class="fa-solid fa-circle-check text-xs"></i> Completed
                                        </span>
                                    @elseif($res->isRejected())
                                        <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-700 text-white shadow-sm flex items-center gap-1 backdrop-blur-md">
                                            <i class="fa-solid fa-ban text-xs"></i> Rejected
                                        </span>
                                    @elseif($res->isCancelled())
                                        <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-gray-600 text-white shadow-sm flex items-center gap-1 backdrop-blur-md">
                                            <i class="fa-solid fa-circle-xmark text-xs"></i> Cancelled
                                        </span>
                                    @endif
                                </div>

                                {{-- Price / Donation Tag --}}
                                <div class="absolute top-3 right-3">
                                    @if($res->food && $res->food->donation_status)
                                        <span class="px-3 py-1 rounded-full text-[11px] font-extrabold bg-amber-500 text-white shadow-sm uppercase">
                                            FREE
                                        </span>
                                    @else
                                        <span class="px-3 py-1 rounded-full text-[11px] font-extrabold bg-white/90 text-gray-900 shadow-sm backdrop-blur-md">
                                            ৳{{ $res->food ? number_format($res->food->price, 2) : '0.00' }}
                                        </span>
                                    @endif
                                </div>

                                {{-- Title over overlay --}}
                                <div class="absolute bottom-3 left-3 right-3 text-white">
                                    <h3 class="font-heading font-bold text-base line-clamp-1 drop-shadow-md">
                                        {{ $res->food ? $res->food->food_name : 'Reserved Item' }}
                                    </h3>
                                    <p class="text-xs text-white/80 flex items-center gap-1.5">
                                        <i class="fa-solid fa-store text-emerald-400"></i>
                                        <span>{{ $res->food && $res->food->user ? $res->food->user->name : 'Food Provider' }}</span>
                                    </p>
                                </div>
                            </div>

                            {{-- Details Body --}}
                            <div class="p-5 flex-1 flex flex-col justify-between space-y-4">
                                <div class="space-y-2 text-xs text-gray-600">
                                    <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                                        <span class="text-gray-500 font-medium">Quantity Reserved:</span>
                                        <span class="font-bold text-gray-900 bg-emerald-50 px-2.5 py-0.5 rounded-lg text-emerald-800">
                                            {{ $res->quantity }} {{ $res->quantity > 1 ? 'items' : 'item' }}
                                        </span>
                                    </div>

                                    <div class="flex items-center justify-between text-gray-500">
                                        <span>Reserved Date:</span>
                                        <span class="font-semibold text-gray-800">{{ $res->reserved_at->format('M d, Y • h:i A') }}</span>
                                    </div>

                                    <div class="flex items-center justify-between text-gray-500">
                                        <span>Pickup Window:</span>
                                        <span class="font-semibold text-gray-800">{{ $res->food->pickup_window ?? 'Flexible' }}</span>
                                    </div>

                                    <div class="flex items-center justify-between text-gray-500">
                                        <span>Payment Method & Status:</span>
                                        @if($res->food && $res->food->donation_status)
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">Free Donation</span>
                                        @elseif($res->payment_status === 'paid')
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">SSLCommerz — Payment Successful</span>
                                        @elseif($res->isCashOnDelivery())
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">{{ $res->isCompleted() ? 'Cash on Delivery (Collected)' : 'Cash on Delivery — Due on Pickup' }}</span>
                                        @elseif($res->payment_status === 'failed')
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800">Payment Failed</span>
                                        @elseif($res->payment_status === 'cancelled')
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-700">Payment Cancelled</span>
                                        @elseif($res->isPendingApproval() || $res->isAwaitingCustomerScheduleApproval())
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-700">Selected After Approval</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-sky-100 text-sky-800">Payment Required</span>
                                        @endif
                                    </div>

                                    @if($res->isCompleted() && $res->completed_at)
                                        <div class="flex items-center justify-between text-emerald-700 bg-emerald-50/70 p-2 rounded-xl border border-emerald-100">
                                            <span class="flex items-center gap-1.5"><i class="fa-solid fa-circle-check text-emerald-600"></i> Picked Up & Completed:</span>
                                            <span class="font-bold">{{ $res->completed_at->format('M d, Y h:i A') }}</span>
                                        </div>
                                    @endif

                                    @if($res->isRejected() && $res->rejected_at)
                                        <div class="flex items-center justify-between text-rose-700 bg-rose-50/70 p-2 rounded-xl border border-rose-100">
                                            <span class="flex items-center gap-1.5"><i class="fa-solid fa-ban text-rose-600"></i> Rejected:</span>
                                            <span class="font-bold">{{ $res->rejected_at->format('M d, Y h:i A') }}</span>
                                        </div>
                                    @endif

                                    @if($res->isCancelled() && $res->cancelled_at)
                                        <div class="flex items-center justify-between text-rose-700 bg-rose-50/70 p-2 rounded-xl border border-rose-100">
                                            <span class="flex items-center gap-1.5"><i class="fa-solid fa-ban text-rose-600"></i> Cancelled:</span>
                                            <span class="font-bold">{{ $res->cancelled_at->format('M d, Y h:i A') }}</span>
                                        </div>
                                    @endif

                                    @if($res->preferred_pickup_date || $res->proposed_pickup_date || $res->approved_pickup_date)
                                        <div class="p-2.5 bg-gray-50 rounded-xl space-y-1 text-[11px]">
                                            <div class="flex items-center justify-between font-semibold text-gray-800">
                                                <span>Meetup Schedule:</span>
                                                @if($res->isScheduleApproved() && ($res->isApproved() || $res->isReadyForPickup() || $res->isCompleted()))
                                                    <span class="px-2 py-0.5 rounded text-[10px] bg-emerald-100 text-emerald-800 font-bold">Agreed</span>
                                                @elseif($res->isAwaitingCustomerScheduleApproval())
                                                    <span class="px-2 py-0.5 rounded text-[10px] bg-sky-100 text-sky-800 font-bold">Schedule Change Requested</span>
                                                @else
                                                    <span class="px-2 py-0.5 rounded text-[10px] bg-amber-100 text-amber-800 font-bold">Pending Provider Approval</span>
                                                @endif
                                            </div>
                                            @if($res->preferred_pickup_date)
                                                <p class="text-gray-600">Original Requested: <strong class="text-gray-800">{{ $res->formatted_preferred_schedule }}</strong></p>
                                            @endif
                                            @if($res->formatted_proposed_schedule)
                                                <p class="text-gray-600">Provider Proposed: <strong class="text-sky-700">{{ $res->formatted_proposed_schedule }}</strong></p>
                                            @endif
                                            @if($res->approved_pickup_date && ($res->isApproved() || $res->isReadyForPickup() || $res->isCompleted()))
                                                <p class="text-gray-600">Final Agreed Meetup: <strong class="text-emerald-700">{{ $res->formatted_approved_schedule }}</strong></p>
                                            @endif
                                            @if($res->isAwaitingCustomerScheduleApproval())
                                                <p class="text-[10px] text-sky-700 font-medium pt-0.5">Provider requested a schedule change. Please approve this proposed meetup time or cancel.</p>
                                                <form action="{{ route('reservations.accept-schedule', $res->id) }}" method="POST" class="pt-1">
                                                    @csrf
                                                    @if($res->schedule_proposal_token)
                                                        <input type="hidden" name="schedule_proposed_at" value="{{ $res->schedule_proposal_token }}">
                                                    @endif
                                                    <button type="submit" class="w-full py-1.5 px-2.5 bg-blue-600 hover:bg-blue-700 text-white text-[10px] font-bold rounded-lg transition-all">
                                                        <i class="fa-solid fa-check mr-1"></i> Approve Meetup Time
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                </div>

                                {{-- Card Footer & Actions --}}
                                <div class="pt-2 border-t border-gray-100 space-y-2">
                                    @if($res->canCustomerChoosePayment($res->food))
                                        <div class="grid grid-cols-2 gap-2">
                                            <form action="{{ route('payment.pay_reservation', $res->id) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="w-full py-2 px-2 bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold rounded-xl shadow-xs transition-all text-center flex items-center justify-center gap-1">
                                                    <i class="fa-solid fa-credit-card text-[10px]"></i> {{ $res->payment_status === 'failed' ? 'Retry Pay Now' : 'Pay Now' }}
                                                </button>
                                            </form>
                                            @if(!$res->isCashOnDelivery())
                                                <form action="{{ route('reservations.select-cod', $res->id) }}" method="POST">
                                                    @csrf
                                                    <button type="submit" class="w-full py-2 px-2 bg-amber-50 hover:bg-amber-500 text-amber-800 hover:text-white border border-amber-200 text-[11px] font-bold rounded-xl transition-all text-center">
                                                        Cash on Delivery
                                                    </button>
                                                </form>
                                            @else
                                                <div class="py-2 px-2 bg-amber-100 text-amber-800 text-[10px] font-bold rounded-xl text-center flex items-center justify-center">
                                                    Cash on Delivery
                                                </div>
                                            @endif
                                        </div>
                                    @endif

                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <button type="button" @click="selectedReceipt = {{ json_encode($paymentRecords->firstWhere('id', $res->id)) }}; showReceiptModal = true" class="flex-1 py-2 px-3 bg-gray-100 hover:bg-gray-200 text-gray-800 text-xs font-semibold rounded-xl transition-all text-center">
                                            <i class="fa-solid fa-file-invoice mr-1"></i> Receipt
                                        </button>

                                        @if($res->canBeCancelled())
                                            <form action="{{ route('reservations.cancel', $res->id) }}" method="POST" onsubmit="return confirm('Are you sure you want to cancel this reservation?')" class="flex-1">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="w-full py-2 px-3 bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white text-xs font-semibold rounded-xl transition-all text-center">
                                                    <i class="fa-solid fa-xmark mr-1"></i> {{ $res->isAwaitingCustomerScheduleApproval() ? 'Decline & Cancel' : 'Cancel' }}
                                                </button>
                                            </form>
                                        @endif

                                    @if($res->isCompleted() && auth()->user()->isConsumer())
                                        @if($res->review)
                                            <span class="px-3 py-2 bg-amber-50 text-amber-700 text-[11px] font-semibold rounded-xl flex items-center gap-1 border border-amber-200/60">
                                                <i class="fa-solid fa-star text-amber-500"></i> {{ $res->review->rating }}/5
                                            </span>
                                        @else
                                            <div x-data="{ reviewModal: false, rating: 5 }" class="flex-1">
                                                <button type="button" @click="reviewModal = true" class="w-full py-2 px-3 bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold rounded-xl transition-all text-center">
                                                    <i class="fa-solid fa-star mr-1"></i> Review
                                                </button>
                                                <template x-teleport="body">
                                                    <div x-show="reviewModal" x-cloak @click.self="reviewModal = false" class="fixed inset-0 z-50 overflow-y-auto bg-black/40 backdrop-blur-xs flex items-center justify-center p-4">
                                                        <div @click.stop class="bg-white max-w-sm w-full p-6 rounded-2xl shadow-2xl space-y-4 text-left">
                                                            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                                                                <h3 class="text-base font-heading font-bold text-[#222222]">Rate & Review <span class="text-[#2E7D32]">{{ $res->food->food_name ?? 'Provider' }}</span></h3>
                                                                <button type="button" @click="reviewModal = false" class="text-[#666666] hover:text-[#222222]"><i class="fa-solid fa-xmark"></i></button>
                                                            </div>
                                                            <form action="{{ route('reviews.store', $res->food_id) }}" method="POST" class="space-y-4">
                                                                @csrf
                                                                <input type="hidden" name="reservation_id" value="{{ $res->id }}">
                                                                <div>
                                                                    <label class="block text-xs font-semibold text-[#222222] mb-2">Select Rating (1 to 5 Stars)</label>
                                                                    <div class="flex items-center gap-2">
                                                                        <template x-for="star in [1, 2, 3, 4, 5]" :key="star">
                                                                            <button type="button" @click="rating = star" class="text-2xl transition-transform hover:scale-125 focus:outline-none" :class="star <= rating ? 'text-amber-500' : 'text-gray-300'">★</button>
                                                                        </template>
                                                                        <input type="hidden" name="rating" :value="rating">
                                                                        <span class="text-xs font-bold text-[#222222] ml-2" x-text="rating + ' / 5 Stars'"></span>
                                                                    </div>
                                                                </div>
                                                                <div>
                                                                    <label class="block text-xs font-semibold text-[#222222] mb-1">Written Review / Feedback (Optional)</label>
                                                                    <textarea name="comment" rows="3" placeholder="Share your feedback about the food quality and provider pickup experience..." class="w-full px-3 py-2 bg-[#F5F5F5] border border-gray-200 rounded-xl text-xs text-[#222222]"></textarea>
                                                                </div>
                                                                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                                                                    <button type="button" @click="reviewModal = false" class="px-4 py-2 bg-[#F5F5F5] text-[#222222] text-xs font-medium rounded-full">Cancel</button>
                                                                    <button type="submit" class="px-5 py-2 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-medium rounded-full shadow-md">Submit Review</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </template>
                                            </div>
                                        @endif
                                    @endif
                                    </div>
                                </div>
                            </div>

                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- TAB 2: COMPLETED PICKUPS TAB --}}
        <div x-show="activeTab === 'completed'" x-transition:enter="transition ease-out duration-200" class="space-y-4">
            <div class="bg-emerald-50/60 border border-emerald-200/60 rounded-2xl p-4 flex items-center justify-between text-xs text-emerald-900">
                <div class="flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center text-lg shadow-sm"><i class="fa-solid fa-box-check"></i></span>
                    <div>
                        <h4 class="font-bold text-sm">Completed Pickup History</h4>
                        <p class="text-emerald-700">All surplus food items successfully claimed and verified by providers.</p>
                    </div>
                </div>
                <span class="px-3 py-1 bg-emerald-600 text-white font-bold rounded-full text-xs">{{ $stats['completed'] }} Total</span>
            </div>

            @php
                $completedList = $allReservations->where('status', \App\Models\Reservation::STATUS_COMPLETED);
            @endphp

            @if($completedList->isEmpty())
                <div class="bg-gray-50 rounded-2xl p-8 text-center text-xs text-gray-500 space-y-2">
                    <i class="fa-solid fa-box-open text-3xl text-gray-300"></i>
                    <p class="font-semibold text-gray-700">No completed pickups recorded yet.</p>
                </div>
            @else
                <div class="space-y-3">
                    @foreach($completedList as $res)
                        <div class="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:border-emerald-200 transition-all">
                            <div class="flex items-center gap-4">
                                <div class="w-12 h-12 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-lg shrink-0">
                                    <i class="fa-solid fa-circle-check"></i>
                                </div>
                                <div class="space-y-1">
                                    <h4 class="font-bold text-gray-900 text-sm">{{ $res->food->food_name ?? 'Surplus Food' }}</h4>
                                    <p class="text-xs text-gray-500 flex items-center gap-3">
                                        <span><i class="fa-solid fa-store text-emerald-600 mr-1"></i>{{ $res->food->user->name ?? 'Provider' }}</span>
                                        <span>•</span>
                                        <span>Qty: <strong>{{ $res->quantity }}</strong></span>
                                        <span>•</span>
                                        <span class="text-emerald-700 font-medium">Picked up {{ $res->completed_at ? $res->completed_at->format('M d, Y h:i A') : 'Completed' }}</span>
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-3 self-end sm:self-center">
                                <span class="font-bold text-sm text-gray-900">
                                    @if($res->food && $res->food->donation_status)
                                        <span class="text-amber-600 font-extrabold">FREE DONATION</span>
                                    @else
                                        ৳{{ number_format(($res->food->price ?? 0) * $res->quantity, 2) }}
                                    @endif
                                </span>
                                <button type="button" @click="selectedReceipt = {{ json_encode($paymentRecords->firstWhere('id', $res->id)) }}; showReceiptModal = true" class="px-4 py-2 bg-emerald-50 hover:bg-emerald-100 text-[#2E7D32] text-xs font-bold rounded-xl transition-all">
                                    View Receipt
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- TAB 3: CANCELLED PICKUPS TAB --}}
        <div x-show="activeTab === 'cancelled'" x-transition:enter="transition ease-out duration-200" class="space-y-4">
            <div class="bg-rose-50/60 border border-rose-200/60 rounded-2xl p-4 flex items-center justify-between text-xs text-rose-900">
                <div class="flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl bg-rose-600 text-white flex items-center justify-center text-lg shadow-sm"><i class="fa-solid fa-ban"></i></span>
                    <div>
                        <h4 class="font-bold text-sm">Cancelled Reservation History</h4>
                        <p class="text-rose-700">Reservations that were cancelled prior to pickup confirmation.</p>
                    </div>
                </div>
                <span class="px-3 py-1 bg-rose-600 text-white font-bold rounded-full text-xs">{{ $stats['cancelled'] }} Total</span>
            </div>

            @php
                $cancelledList = $allReservations->whereIn('status', [\App\Models\Reservation::STATUS_CANCELLED, \App\Models\Reservation::STATUS_REJECTED]);
            @endphp

            @if($cancelledList->isEmpty())
                <div class="bg-gray-50 rounded-2xl p-8 text-center text-xs text-gray-500 space-y-2">
                    <i class="fa-solid fa-smile text-3xl text-gray-300"></i>
                    <p class="font-semibold text-gray-700">No cancelled or rejected reservations found. Clean track record!</p>
                </div>
            @else
                <div class="space-y-3">
                    @foreach($cancelledList as $res)
                        <div class="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:border-rose-200 transition-all">
                            <div class="flex items-center gap-4">
                                <div class="w-12 h-12 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center font-bold text-lg shrink-0">
                                    <i class="fa-solid {{ $res->isRejected() ? 'fa-ban' : 'fa-circle-xmark' }}"></i>
                                </div>
                                <div class="space-y-1">
                                    <h4 class="font-bold text-gray-900 text-sm">{{ $res->food->food_name ?? 'Surplus Food' }}</h4>
                                    <p class="text-xs text-gray-500 flex flex-wrap items-center gap-2">
                                        <span>Provider: {{ $res->food->user->name ?? 'Provider' }}</span>
                                        <span>•</span>
                                        <span class="font-semibold text-gray-700">Qty: {{ $res->quantity }} {{ $res->quantity > 1 ? 'items' : 'item' }}</span>
                                        <span>•</span>
                                        @if($res->isRejected())
                                            <span class="text-rose-700 font-medium">Rejected on {{ $res->rejected_at ? $res->rejected_at->format('M d, Y h:i A') : 'Rejected' }}</span>
                                        @else
                                            <span class="text-rose-600 font-medium">Cancelled on {{ $res->cancelled_at ? $res->cancelled_at->format('M d, Y h:i A') : 'Cancelled' }}</span>
                                        @endif
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-3 self-end sm:self-center">
                                <span class="px-3 py-1 bg-rose-50 text-rose-600 font-bold rounded-lg text-xs">
                                    {{ $res->isRejected() ? 'Rejected / Stock Released' : 'No Charge / Stock Released' }}
                                </span>
                                <button type="button" @click="selectedReceipt = {{ json_encode($paymentRecords->firstWhere('id', $res->id)) }}; showReceiptModal = true" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-800 text-xs font-bold rounded-xl transition-all">
                                    View Audit Record
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- TAB 4: PAYMENT RECORDS LEDGER TAB --}}
        <div x-show="activeTab === 'payments'" x-transition:enter="transition ease-out duration-200" class="space-y-4">
            <div class="bg-amber-50/60 border border-amber-200/60 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 text-xs text-amber-900">
                <div class="flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl bg-amber-600 text-white flex items-center justify-center text-lg shadow-sm"><i class="fa-solid fa-file-invoice-dollar"></i></span>
                    <div>
                        <h4 class="font-bold text-sm">Financial & Payment Statement Ledger</h4>
                        <p class="text-amber-800">Complete itemized financial transaction history for all food reservations.</p>
                    </div>
                </div>
                <div class="flex items-center gap-3 bg-white px-4 py-2 rounded-xl shadow-xs border border-amber-200/60">
                    <span class="text-gray-500 font-medium">Total Paid Spend:</span>
                    <span class="text-base font-extrabold text-amber-700">৳{{ number_format($stats['total_spent'], 2) }}</span>
                </div>
            </div>

            {{-- Payment Statement Table --}}
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-gray-50/80 text-gray-600 uppercase font-bold tracking-wider text-[11px] border-b border-gray-100">
                                <th class="p-4">Transaction Ref</th>
                                <th class="p-4">Food Item</th>
                                <th class="p-4">Provider</th>
                                <th class="p-4 text-center">Qty</th>
                                <th class="p-4 text-right">Unit Price</th>
                                <th class="p-4 text-right">Total Amount</th>
                                <th class="p-4">Method</th>
                                <th class="p-4">Payment Date</th>
                                <th class="p-4 text-center">Payment Status</th>
                                <th class="p-4 text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-gray-700">
                            @foreach($paymentRecords as $rec)
                                <tr class="hover:bg-emerald-50/30 transition-colors">
                                    <td class="p-4 font-mono font-bold text-[#2E7D32]">
                                        {{ $rec['transaction_ref'] }}
                                        <div class="text-[10px] font-normal text-gray-400">{{ $rec['reservation_code'] }}</div>
                                    </td>
                                    <td class="p-4 font-semibold text-gray-900">
                                        {{ $rec['food_title'] }}
                                        <div class="text-[10px] font-normal text-gray-500">{{ $rec['category'] }}</div>
                                    </td>
                                    <td class="p-4 text-gray-600">{{ $rec['provider_name'] }}</td>
                                    <td class="p-4 text-center font-bold text-gray-900">{{ $rec['quantity'] }}</td>
                                    <td class="p-4 text-right font-medium">
                                        @if($rec['is_free'])
                                            <span class="text-amber-600 font-bold">FREE</span>
                                        @else
                                            ৳{{ number_format($rec['unit_price'], 2) }}
                                        @endif
                                    </td>
                                    <td class="p-4 text-right font-extrabold text-gray-900">
                                        @if($rec['is_free'])
                                            <span class="text-amber-600">৳0.00</span>
                                        @else
                                            ৳{{ number_format($rec['total_amount'], 2) }}
                                        @endif
                                    </td>
                                    <td class="p-4 text-xs font-medium text-gray-700">
                                        {{ $rec['gateway_card_type'] ?? 'N/A' }}
                                    </td>
                                    <td class="p-4 text-xs text-gray-500">
                                        {{ $rec['payment_date'] ?? '—' }}
                                    </td>
                                    <td class="p-4 text-center">
                                        @if($rec['payment_status'] === 'Paid via SSLCommerz')
                                            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 inline-flex items-center justify-center gap-1">
                                                <i class="fa-solid fa-shield-halved"></i> Paid (SSLCommerz)
                                            </span>
                                        @elseif($rec['payment_status'] === 'Paid (Mock Gateway)')
                                            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                                Paid (Test Mock)
                                            </span>
                                        @elseif($rec['payment_status'] === 'Payment Failed')
                                            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">
                                                Payment Failed
                                            </span>
                                        @elseif($rec['payment_status'] === 'Free Donation')
                                            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                                Free Donation
                                            </span>
                                        @elseif($rec['payment_status'] === 'Cancelled / No Charge')
                                            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-gray-100 text-gray-700">
                                                No Charge
                                            </span>
                                        @else
                                            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">
                                                {{ $rec['payment_status'] }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="p-4 text-center space-y-1">
                                        <button type="button" @click="selectedReceipt = {{ json_encode($rec) }}; showReceiptModal = true" class="px-3 py-1.5 bg-gray-100 hover:bg-[#2E7D32] hover:text-white text-gray-700 text-[11px] font-bold rounded-lg transition-all">
                                            Receipt
                                        </button>
                                        @if(!$rec['is_online_paid'] && !$rec['is_free'] && in_array($rec['reservation_status'], [\App\Models\Reservation::STATUS_APPROVED, \App\Models\Reservation::STATUS_READY_FOR_PICKUP]))
                                            <form action="{{ route('payment.pay_reservation', $rec['id']) }}" method="POST" class="inline-block">
                                                @csrf
                                                <button type="submit" class="px-2 py-1 bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-bold rounded-md transition-all">
                                                    {{ $rec['payment_status'] === 'Payment Failed' ? 'Retry Pay Now' : 'Pay Now' }}
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Official Printable Payment Receipt Modal --}}
    <div x-show="showReceiptModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.outside="showReceiptModal = false" class="bg-white max-w-lg w-full p-6 sm:p-8 rounded-3xl shadow-2xl space-y-6 text-left relative overflow-hidden border border-gray-100">
            
            {{-- Top Modal Header --}}
            <div class="flex items-start justify-between border-b border-gray-100 pb-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="w-8 h-8 rounded-xl bg-[#2E7D32] text-white flex items-center justify-center font-bold text-xs"><i class="fa-solid fa-receipt"></i></span>
                        <h3 class="text-lg font-heading font-extrabold text-gray-900">Payment & Pickup Receipt</h3>
                    </div>
                    <p class="text-xs text-gray-500">Official LeftoverLink Surplus Food Transaction Record</p>
                </div>
                <button type="button" @click="showReceiptModal = false" class="text-gray-400 hover:text-gray-700 p-2 rounded-xl transition-colors">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            {{-- Receipt Content --}}
            <template x-if="selectedReceipt">
                <div class="space-y-5 text-xs text-gray-700">
                    <div class="bg-gray-50 p-4 rounded-2xl border border-gray-100 space-y-2 font-mono">
                        <div class="flex justify-between">
                            <span class="text-gray-500">Transaction Ref:</span>
                            <span class="font-bold text-[#2E7D32]" x-text="selectedReceipt.transaction_ref"></span>
                        </div>
                        <template x-if="selectedReceipt.val_id">
                            <div class="flex justify-between">
                                <span class="text-gray-500">SSL Validation ID:</span>
                                <span class="font-bold text-sky-700" x-text="selectedReceipt.val_id"></span>
                            </div>
                        </template>
                        <div class="flex justify-between">
                            <span class="text-gray-500">Reservation ID:</span>
                            <span class="font-bold text-gray-900" x-text="selectedReceipt.reservation_code"></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500">Payment Status:</span>
                            <span class="font-bold uppercase text-emerald-700" x-text="selectedReceipt.payment_status"></span>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div class="flex justify-between border-b border-gray-100 pb-2">
                            <span class="text-gray-500">Surplus Food Listing:</span>
                            <span class="font-bold text-gray-900" x-text="selectedReceipt.food_title"></span>
                        </div>
                        <div class="flex justify-between border-b border-gray-100 pb-2">
                            <span class="text-gray-500">Food Provider:</span>
                            <span class="font-semibold text-gray-800" x-text="selectedReceipt.provider_name"></span>
                        </div>
                        <div class="flex justify-between border-b border-gray-100 pb-2">
                            <span class="text-gray-500">Payment Gateway:</span>
                            <span class="font-bold text-emerald-800" x-text="selectedReceipt.gateway_card_type"></span>
                        </div>
                        <div class="flex justify-between border-b border-gray-100 pb-2">
                            <span class="text-gray-500">Payment Date:</span>
                            <span class="font-semibold text-gray-800" x-text="selectedReceipt.payment_date || 'N/A'"></span>
                        </div>
                        <div class="flex justify-between border-b border-gray-100 pb-2">
                            <span class="text-gray-500">Quantity Claimed:</span>
                            <span class="font-bold text-gray-900" x-text="selectedReceipt.quantity + ' item(s)'"></span>
                        </div>
                        <div class="flex justify-between border-b border-gray-100 pb-2">
                            <span class="text-gray-500">Unit Price:</span>
                            <span class="font-semibold text-gray-800" x-text="selectedReceipt.is_free ? 'FREE DONATION' : '৳' + Number(selectedReceipt.unit_price).toFixed(2)"></span>
                        </div>
                    </div>

                    {{-- Total Summary Banner --}}
                    <div class="p-4 rounded-2xl bg-[#2E7D32]/10 border border-[#2E7D32]/20 flex items-center justify-between">
                        <span class="text-sm font-bold text-[#2E7D32]">Total Amount Paid</span>
                        <span class="text-xl font-extrabold text-[#2E7D32]" x-text="selectedReceipt.is_free ? '৳0.00 (FREE)' : '৳' + Number(selectedReceipt.total_amount).toFixed(2)"></span>
                    </div>
                </div>
            </template>

            {{-- Footer Buttons --}}
            <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                <button type="button" @click="showReceiptModal = false" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold rounded-xl transition-all">
                    Close
                </button>
                <button type="button" @click="window.print()" class="px-5 py-2.5 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-bold rounded-xl shadow-md transition-all flex items-center gap-2">
                    <i class="fa-solid fa-print"></i> Print Receipt
                </button>
            </div>

        </div>
    </div>

</div>
@endsection
