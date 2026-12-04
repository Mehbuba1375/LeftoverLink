@extends('layouts.app')

@section('content')
<div class="space-y-6 pb-12">

    {{-- Quick Stats (Moved upward after removing introductory box) --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
        <div class="bg-white p-4 rounded-xl shadow-xs border border-[#2E7D32]/20">
            <div class="flex items-center gap-1.5">
                <i class="fa-solid fa-leaf text-xs text-[#2E7D32]"></i>
                <p class="text-xs text-[#2E7D32] font-semibold">Items Rescued</p>
            </div>
            <p class="text-2xl font-bold text-[#2E7D32] mt-1">{{ $stats['items_rescued'] ?? 0 }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
            <p class="text-xs text-[#666666] font-medium">Total Requests</p>
            <p class="text-2xl font-bold text-[#222222] mt-1">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
            <div class="flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                <p class="text-xs text-amber-600 font-medium">Pending</p>
            </div>
            <p class="text-2xl font-bold text-amber-600 mt-1">{{ $stats['pending'] }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
            <div class="flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-sky-500 animate-pulse"></span>
                <p class="text-xs text-sky-700 font-medium">Awaiting Confirmation</p>
            </div>
            <p class="text-2xl font-bold text-sky-700 mt-1">{{ $stats['awaiting_schedule'] ?? 0 }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
            <div class="flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-[#2E7D32]"></span>
                <p class="text-xs text-[#2E7D32] font-medium">Approved</p>
            </div>
            <p class="text-2xl font-bold text-[#2E7D32] mt-1">{{ $stats['approved'] }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
            <div class="flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-red-500"></span>
                <p class="text-xs text-red-600 font-medium">Rejected / Cancelled</p>
            </div>
            <p class="text-2xl font-bold text-red-600 mt-1">{{ $stats['rejected'] }}</p>
        </div>
    </div>

    {{-- Status Filter Tabs --}}
    <div x-data="{ activeTab: 'all' }" class="space-y-6">
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" @click="activeTab = 'all'" :class="activeTab === 'all' ? 'bg-[#2E7D32] text-white shadow-md shadow-[#2E7D32]/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-[#F5EED8]'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                All <span class="ml-1 opacity-70">({{ $stats['total'] }})</span>
            </button>
            <button type="button" @click="activeTab = 'pending'" :class="activeTab === 'pending' ? 'bg-amber-500 text-white shadow-md shadow-amber-500/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-amber-50'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                <i class="fa-solid fa-clock mr-1"></i> Pending <span class="ml-1 opacity-70">({{ $stats['pending'] }})</span>
            </button>
            <button type="button" @click="activeTab = 'awaiting_ngo_schedule_approval'" :class="activeTab === 'awaiting_ngo_schedule_approval' ? 'bg-sky-600 text-white shadow-md shadow-sky-600/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-sky-50'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                <i class="fa-solid fa-calendar-check mr-1"></i> Awaiting Schedule Confirmation <span class="ml-1 opacity-70">({{ $stats['awaiting_schedule'] ?? 0 }})</span>
            </button>
            <button type="button" @click="activeTab = 'approved'" :class="activeTab === 'approved' ? 'bg-[#2E7D32] text-white shadow-md shadow-[#2E7D32]/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-green-50'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                <i class="fa-solid fa-circle-check mr-1"></i> Approved <span class="ml-1 opacity-70">({{ $stats['approved'] }})</span>
            </button>
            <button type="button" @click="activeTab = 'completed'" :class="activeTab === 'completed' ? 'bg-emerald-700 text-white shadow-md shadow-emerald-700/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-emerald-50'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                <i class="fa-solid fa-box-check mr-1"></i> Completed <span class="ml-1 opacity-70">({{ $stats['completed'] ?? 0 }})</span>
            </button>
            <button type="button" @click="activeTab = 'rejected'" :class="activeTab === 'rejected' ? 'bg-red-500 text-white shadow-md shadow-red-500/20' : 'bg-white text-[#222222] border border-gray-200 hover:bg-red-50'" class="px-4 py-2 rounded-full text-xs font-medium transition-all">
                <i class="fa-solid fa-circle-xmark mr-1"></i> Rejected / Cancelled <span class="ml-1 opacity-70">({{ $stats['rejected'] }})</span>
            </button>
        </div>

        {{-- Request Cards --}}
        @if($requests->isEmpty())
            <div class="bg-white rounded-xl border border-gray-100 p-12 text-center space-y-4">
                <div class="w-16 h-16 rounded-full bg-[#FFF9E8] text-[#2E7D32] flex items-center justify-center mx-auto text-2xl">
                    <i class="fa-solid fa-hand-holding-heart"></i>
                </div>
                <div class="space-y-1">
                    <h3 class="text-lg font-bold text-[#222222]">No Food Collection Requests Yet</h3>
                    <p class="text-xs text-[#666666] max-w-sm mx-auto">Community food donation requests submitted by your organization will appear here.</p>
                </div>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                @foreach($requests as $req)
                    @php
                        $tabBucket = match (true) {
                            $req->isApproved() || $req->isReadyForPickup() => 'approved',
                            $req->isRejected() || $req->isCancelled() => 'rejected',
                            default => $req->status,
                        };
                    @endphp
                    <div x-show="activeTab === 'all' || activeTab === '{{ $tabBucket }}' || activeTab === '{{ $req->status }}'"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         class="bg-white rounded-xl shadow-xs border border-gray-100 overflow-hidden flex flex-col hover:-translate-y-1 hover:shadow-md transition-all duration-300">

                        {{-- Food Image Banner --}}
                        <div class="relative h-40 bg-gray-100 shrink-0 overflow-hidden">
                            @if($req->food && $req->food->image)
                                <img src="{{ asset('storage/' . $req->food->image) }}" alt="{{ $req->food->food_name }}" class="w-full h-full object-cover">
                            @else
                                <div class="w-full h-full flex items-center justify-center text-gray-400 bg-[#F5F5F5]">
                                    <i class="fa-solid fa-image text-3xl"></i>
                                </div>
                            @endif

                            {{-- Status Badge --}}
                            <div class="absolute top-3 left-3">
                                @if($req->isPending())
                                    <span class="px-3 py-1.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-500 text-white shadow-sm flex items-center gap-1">
                                        <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span> Pending Review
                                    </span>
                                @elseif($req->isAwaitingNgoScheduleApproval())
                                    <span class="px-3 py-1.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-sky-600 text-white shadow-sm flex items-center gap-1">
                                        <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span> Awaiting Your Time Approval
                                    </span>
                                @elseif($req->isApproved())
                                    <span class="px-3 py-1.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#2E7D32] text-white shadow-sm">
                                        <i class="fa-solid fa-circle-check mr-1"></i> Approved
                                    </span>
                                @elseif($req->isReadyForPickup())
                                    <span class="px-3 py-1.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-indigo-600 text-white shadow-sm">
                                        <i class="fa-solid fa-box-open mr-1"></i> Ready for Pickup
                                    </span>
                                @elseif($req->isCompleted())
                                    <span class="px-3 py-1.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-700 text-white shadow-sm">
                                        <i class="fa-solid fa-check-double mr-1"></i> Completed
                                    </span>
                                @elseif($req->isRejected())
                                    <span class="px-3 py-1.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-red-500 text-white shadow-sm">
                                        <i class="fa-solid fa-circle-xmark mr-1"></i> Rejected
                                    </span>
                                @elseif($req->isCancelled())
                                    <span class="px-3 py-1.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-gray-600 text-white shadow-sm">
                                        <i class="fa-solid fa-ban mr-1"></i> Cancelled
                                    </span>
                                @endif
                            </div>

                            {{-- Quantity Badge --}}
                            <div class="absolute top-3 right-3">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-white/90 backdrop-blur-sm text-[#222222] shadow-sm">
                                    {{ $req->quantity }} {{ $req->quantity > 1 ? 'items' : 'item' }}
                                </span>
                            </div>
                        </div>

                        {{-- Card Body --}}
                        <div class="p-5 flex-1 flex flex-col justify-between space-y-4">
                            <div class="space-y-1.5">
                                <h3 class="font-heading font-bold text-base text-[#222222] line-clamp-1">
                                    {{ $req->food ? $req->food->food_name : 'Food item unavailable' }}
                                </h3>
                                <div class="flex items-center gap-1.5 text-xs text-[#666666]">
                                    <i class="fa-solid fa-store text-[#2E7D32]"></i>
                                    <span class="font-medium text-[#222222]">
                                        {{ $req->food && $req->food->user ? $req->food->user->name : 'Donor Provider' }}
                                    </span>
                                </div>
                            </div>

                            {{-- Details --}}
                            <div class="space-y-2 text-xs text-[#666666] border-t border-gray-100 pt-3">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-[#F59E0B] uppercase tracking-wider">
                                        <i class="fa-solid fa-heart mr-1"></i> Free Donation
                                    </span>
                                    @if($req->food)
                                        <span class="text-[11px] font-medium px-2 py-0.5 rounded-md bg-[#F5F5F5] text-[#222222]">
                                            {{ $req->food->category }}
                                        </span>
                                    @endif
                                </div>

                                <div class="flex items-center gap-1.5 text-[11px]">
                                    <i class="fa-solid fa-calendar-plus text-amber-500"></i>
                                    <span>Submitted: <strong class="text-[#222222] font-medium">{{ $req->created_at->format('M d, Y h:i A') }}</strong></span>
                                </div>

                                @if($req->food)
                                    <div class="flex items-center gap-1.5 text-[11px]">
                                        <i class="fa-solid fa-clock text-[#666666]"></i>
                                        <span>Window: <strong class="text-[#222222] font-medium">{{ $req->food->pickup_window }}</strong></span>
                                    </div>
                                @endif

                                @if($req->formatted_preferred_schedule)
                                    <div class="flex items-center gap-1.5 text-[11px]">
                                        <i class="fa-solid fa-calendar-day text-amber-600"></i>
                                        <span>Preferred Pickup: <strong class="text-[#222222] font-semibold">{{ $req->formatted_preferred_schedule }}</strong></span>
                                    </div>
                                @endif

                                @if($req->formatted_approved_schedule)
                                    <div class="flex items-center gap-1.5 text-[11px]">
                                        <i class="fa-solid fa-calendar-check text-[#2E7D32]"></i>
                                        <span>Confirmed Pickup: <strong class="text-[#2E7D32] font-bold">{{ $req->formatted_approved_schedule }}</strong></span>
                                    </div>
                                @endif

                                @if($req->approved_at)
                                    <div class="flex items-center gap-1.5 text-[11px]">
                                        <i class="fa-solid fa-circle-check text-[#2E7D32]"></i>
                                        <span>Approved: <strong class="text-[#222222] font-medium">{{ $req->approved_at->format('M d, Y h:i A') }}</strong></span>
                                    </div>
                                @endif

                                @if($req->completed_at)
                                    <div class="flex items-center gap-1.5 text-[11px]">
                                        <i class="fa-solid fa-check-double text-emerald-700"></i>
                                        <span>Collected: <strong class="text-[#222222] font-medium">{{ $req->completed_at->format('M d, Y h:i A') }}</strong></span>
                                    </div>
                                @endif

                                @if($req->rejected_at)
                                    <div class="flex items-center gap-1.5 text-[11px]">
                                        <i class="fa-solid fa-circle-xmark text-red-500"></i>
                                        <span>Rejected: <strong class="text-[#222222] font-medium">{{ $req->rejected_at->format('M d, Y h:i A') }}</strong></span>
                                    </div>
                                @endif

                                @if($req->cancelled_at)
                                    <div class="flex items-center gap-1.5 text-[11px]">
                                        <i class="fa-solid fa-ban text-gray-500"></i>
                                        <span>Cancelled: <strong class="text-[#222222] font-medium">{{ $req->cancelled_at->format('M d, Y h:i A') }}</strong></span>
                                    </div>
                                @endif

                                @if($req->notes)
                                    <div class="flex items-start gap-1.5 text-[11px]">
                                        <i class="fa-solid fa-sticky-note text-amber-500 mt-0.5"></i>
                                        <span class="line-clamp-2">{{ $req->notes }}</span>
                                    </div>
                                @endif
                            </div>

                            {{-- Two-Party Schedule Proposal & Status Actions --}}
                            <div class="pt-1 space-y-2.5">
                                @if($req->isAwaitingNgoScheduleApproval())
                                    <div class="p-3 rounded-xl bg-sky-50 border border-sky-200 space-y-2 text-[11px]">
                                        <p class="font-bold text-sky-900">Provider Suggested a Different Pickup Schedule</p>
                                        @if($req->formatted_preferred_schedule)
                                            <p class="text-sky-800">Original Preferred: <strong>{{ $req->formatted_preferred_schedule }}</strong></p>
                                        @endif
                                        @if($req->formatted_proposed_schedule)
                                            <p class="text-sky-900">Proposed Schedule: <strong class="text-[#2E7D32]">{{ $req->formatted_proposed_schedule }}</strong></p>
                                        @endif
                                        <div class="flex flex-col sm:flex-row gap-2 pt-1">
                                            <form action="{{ route('food-requests.accept-schedule', $req->id) }}" method="POST" class="flex-1">
                                                @csrf
                                                @if($req->schedule_proposal_token)
                                                    <input type="hidden" name="schedule_proposed_at" value="{{ $req->schedule_proposal_token }}">
                                                @endif
                                                <button type="submit" class="w-full py-2 px-3 bg-[#2E7D32] hover:bg-[#256928] text-white text-xs font-semibold rounded-lg shadow-xs transition-all">
                                                    <i class="fa-solid fa-check mr-1"></i> Approve Changed Pickup Time
                                                </button>
                                            </form>
                                            <form action="{{ route('food-requests.cancel', $req->id) }}" method="POST" onsubmit="return confirm('Decline proposed schedule and cancel this collection request?')">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="w-full py-2 px-3 bg-red-50 hover:bg-red-600 text-red-600 hover:text-white text-xs font-semibold rounded-full transition-all">
                                                    Cancel Request
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                @elseif($req->isPending())
                                    <div class="w-full py-2 bg-amber-50 text-amber-700 text-xs font-medium rounded-full text-center border border-amber-200">
                                        <i class="fa-solid fa-clock mr-1"></i> Awaiting Provider Approval
                                    </div>
                                    <form action="{{ route('food-requests.cancel', $req->id) }}" method="POST" onsubmit="return confirm('Cancel this NGO collection request?')">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="w-full py-1.5 bg-red-50 hover:bg-red-600 text-red-600 hover:text-white text-[11px] font-semibold rounded-full transition-all">
                                            Cancel Request
                                        </button>
                                    </form>
                                @elseif($req->isReadyForPickup())
                                    <div class="w-full py-2 bg-indigo-50 text-indigo-700 text-xs font-medium rounded-full text-center border border-indigo-200">
                                        <i class="fa-solid fa-box-open mr-1"></i> Ready for Pickup
                                    </div>
                                @elseif($req->isApproved())
                                    <div class="w-full py-2 bg-[#2E7D32]/10 text-[#2E7D32] text-xs font-medium rounded-full text-center">
                                        <i class="fa-solid fa-circle-check mr-1"></i> Request Approved for Pickup
                                    </div>
                                @elseif($req->isCompleted())
                                    <div class="w-full py-2 bg-emerald-100 text-emerald-800 text-xs font-semibold rounded-full text-center">
                                        <i class="fa-solid fa-check-double mr-1"></i> Collection Completed ({{ $req->quantity }} items rescued)
                                    </div>
                                @elseif($req->isRejected())
                                    <div class="w-full py-2 bg-red-50 text-red-500 text-xs font-medium rounded-full text-center">
                                        <i class="fa-solid fa-ban mr-1"></i> Request Declined
                                    </div>
                                @elseif($req->isCancelled())
                                    <div class="w-full py-2 bg-gray-100 text-gray-600 text-xs font-medium rounded-full text-center">
                                        <i class="fa-solid fa-circle-xmark mr-1"></i> Request Cancelled
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

    </div>

</div>
@endsection
