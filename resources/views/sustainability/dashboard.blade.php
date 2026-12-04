@extends('layouts.app')

@section('content')
<div class="space-y-5 pb-12">

    {{-- Page Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-gray-200/60 pb-3">
        <div>
            <h1 class="text-2xl font-heading font-extrabold text-[#222222]">Sustainability Dashboard</h1>
        </div>
        <div class="flex items-center gap-2">
            <span class="px-3.5 py-1.5 rounded-full text-xs font-bold bg-[#2E7D32]/10 text-[#2E7D32] flex items-center gap-1.5">
                <i class="fa-solid fa-leaf"></i> Green Platform
            </span>
        </div>
    </div>

    {{-- Core Sustainability Impact Metrics --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        
        <!-- Meals Rescued -->
        <div class="bg-white p-6 rounded-2xl shadow-xs border border-[#EFE5CD] flex flex-col justify-between hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#666666] uppercase tracking-wider">Meals Rescued</span>
                <div class="w-10 h-10 rounded-xl bg-[#2E7D32]/10 flex items-center justify-center text-[#2E7D32]">
                    <i class="fa-solid fa-bowl-food text-lg"></i>
                </div>
            </div>
            <div class="mt-4">
                <h3 class="text-3xl font-heading font-extrabold text-[#222222]">{{ number_format($stats['total_meals_rescued']) }}</h3>
                <p class="text-xs text-[#2E7D32] font-medium mt-1">
                    <i class="fa-solid fa-circle-check mr-1"></i> Completed pickups & donations
                </p>
            </div>
        </div>

        <!-- Food Waste Saved -->
        <div class="bg-white p-6 rounded-2xl shadow-xs border border-[#EFE5CD] flex flex-col justify-between hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#666666] uppercase tracking-wider">Waste Reduced</span>
                <div class="w-10 h-10 rounded-xl bg-amber-500/10 flex items-center justify-center overflow-hidden">
                    <img src="{{ asset('images/waste-reduced.svg') }}" alt="Food waste reduced" class="w-7 h-7 object-contain">
                </div>
            </div>
            @php
                $formattedWasteKg = rtrim(rtrim(number_format((float) $stats['food_waste_reduced_kg'], 2), '0'), '.') ?: '0';
            @endphp
            <div class="mt-4">
                <h3 class="text-3xl font-heading font-extrabold text-[#222222]">{{ $formattedWasteKg }} <span class="text-lg font-medium text-[#666666]">kg</span></h3>
                <p class="text-xs text-amber-600 font-medium mt-1">
                    <i class="fa-solid fa-scale-balanced mr-1"></i> Recorded food weight diverted
                </p>
                @if(($stats['missing_weight_excluded_count'] ?? 0) > 0)
                    <p class="text-[10px] text-[#666666] mt-0.5">
                        Excludes {{ $stats['missing_weight_excluded_count'] }} completed {{ \Illuminate\Support\Str::plural('transaction', $stats['missing_weight_excluded_count']) }} without recorded weight
                    </p>
                @endif
            </div>
        </div>

        <!-- CO2 Prevented -->
        <div class="bg-white p-6 rounded-2xl shadow-xs border border-[#EFE5CD] flex flex-col justify-between hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#666666] uppercase tracking-wider">Estimated CO₂ Prevented</span>
                <div class="w-10 h-10 rounded-xl bg-blue-500/10 flex items-center justify-center text-blue-600">
                    <i class="fa-solid fa-cloud-arrow-down text-lg"></i>
                </div>
            </div>
            @php
                $formattedCo2 = null;
                if ($stats['co2_prevented'] !== null) {
                    $roundedCo2 = round((float) $stats['co2_prevented'], 2);
                    $decimals = abs($roundedCo2 - round($roundedCo2, 1)) < 0.001 ? 1 : 2;
                    $formattedCo2 = number_format($roundedCo2, $decimals);
                }
            @endphp
            <div class="mt-4">
                @if($stats['co2_prevented'] !== null)
                    <h3 class="text-3xl font-heading font-extrabold text-[#222222]">{{ $formattedCo2 }} <span class="text-lg font-medium text-[#666666]">kg CO₂e</span></h3>
                    @if(!empty($stats['co2_is_partial']))
                        <p class="text-xs text-amber-700 font-medium mt-1">
                            <i class="fa-solid fa-circle-info mr-1"></i> Partial estimate &bull; excludes {{ rtrim(rtrim(number_format((float) $stats['co2_uncovered_weight_kg'], 2), '0'), '.') }} kg ({{ implode(', ', $stats['co2_excluded_categories'] ?? []) }})
                        </p>
                    @else
                        <p class="text-xs text-blue-600 font-medium mt-1">
                            <i class="fa-solid fa-wind mr-1"></i> Estimated greenhouse gas reduction
                        </p>
                    @endif
                @else
                    <h3 class="text-2xl font-heading font-extrabold text-[#666666]">Unavailable</h3>
                    <p class="text-xs text-[#666666] font-medium mt-1">
                        <i class="fa-solid fa-circle-info mr-1 text-blue-500"></i>
                        @if(!empty($stats['co2_excluded_categories']))
                            Factors unavailable for: {{ implode(', ', $stats['co2_excluded_categories']) }}
                        @else
                            Category conversion factors not configured
                        @endif
                    </p>
                @endif
            </div>
        </div>

        <!-- Water Saved -->
        <div class="bg-white p-6 rounded-2xl shadow-xs border border-[#EFE5CD] flex flex-col justify-between hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#666666] uppercase tracking-wider">Estimated Water Saved</span>
                <div class="w-10 h-10 rounded-xl bg-cyan-500/10 flex items-center justify-center text-cyan-600">
                    <i class="fa-solid fa-droplet text-lg"></i>
                </div>
            </div>
            <div class="mt-4">
                @if($stats['water_saved'] !== null)
                    <h3 class="text-3xl font-heading font-extrabold text-[#222222]">{{ number_format($stats['water_saved']) }} <span class="text-lg font-medium text-[#666666]">litres</span></h3>
                    @if(!empty($stats['water_is_partial']))
                        <p class="text-xs text-amber-700 font-medium mt-1">
                            <i class="fa-solid fa-circle-info mr-1"></i> Partial estimate &bull; excludes {{ rtrim(rtrim(number_format((float) $stats['water_uncovered_weight_kg'], 2), '0'), '.') }} kg ({{ implode(', ', $stats['water_excluded_categories'] ?? []) }})
                        </p>
                    @else
                        <p class="text-xs text-cyan-600 font-medium mt-1">
                            <i class="fa-solid fa-water mr-1"></i> Estimated freshwater footprint saved
                        </p>
                    @endif
                @else
                    <h3 class="text-2xl font-heading font-extrabold text-[#666666]">Unavailable</h3>
                    <p class="text-xs text-[#666666] font-medium mt-1">
                        <i class="fa-solid fa-circle-info mr-1 text-cyan-500"></i>
                        @if(!empty($stats['water_excluded_categories']))
                            Factors unavailable for: {{ implode(', ', $stats['water_excluded_categories']) }}
                        @else
                            Category conversion factors not configured
                        @endif
                    </p>
                @endif
            </div>
        </div>
    </div>

    {{-- Detailed Info Section --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        <!-- Left: Transaction Split and Info -->
        @php
            $pickupPercentage = $stats['total_transactions'] > 0 ? ($stats['completed_pickups'] / $stats['total_transactions']) * 100 : 0;
            $ngoPercentage = $stats['total_transactions'] > 0 ? ($stats['ngo_donations'] / $stats['total_transactions']) * 100 : 0;
        @endphp
        <div class="bg-gradient-to-br from-white via-white to-[#FFF9E8]/55 p-6 rounded-2xl shadow-xs border border-[#EFE5CD] flex flex-col justify-between space-y-5 lg:col-span-1 hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between border-b border-[#EFE5CD]/70 pb-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-[#2E7D32]/10 text-[#2E7D32] flex items-center justify-center">
                        <i class="fa-solid fa-chart-pie text-sm"></i>
                    </div>
                    <h3 class="font-heading font-bold text-base text-[#222222]">Rescued Share Breakdown</h3>
                </div>
                <span class="text-[10px] font-semibold uppercase tracking-wider text-[#666666]">Share Split</span>
            </div>

            <!-- Highlighted Total Transactions Metric -->
            <div class="bg-[#FFF9E8]/80 border border-[#EFE5CD] rounded-xl px-4 py-3.5 flex items-center justify-between shadow-2xs">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-[#2E7D32] text-white flex items-center justify-center shadow-xs shrink-0">
                        <i class="fa-solid fa-receipt text-sm"></i>
                    </div>
                    <div>
                        <span class="block text-xs font-bold text-[#666666] uppercase tracking-wider">Total Transactions</span>
                        <span class="text-[11px] text-[#666666]">Completed pickups &amp; collections</span>
                    </div>
                </div>
                <span class="text-2xl sm:text-3xl font-heading font-extrabold text-[#222222] tabular-nums tracking-tight">
                    {{ number_format($stats['total_transactions']) }}
                </span>
            </div>

            <!-- Split Channels -->
            <div class="space-y-3.5">
                <div class="bg-[#F9FAF9] rounded-xl p-3.5 border border-gray-100 space-y-2">
                    <div class="flex justify-between items-center text-xs font-medium gap-2">
                        <span class="flex items-center gap-2 font-semibold text-[#2E7D32]">
                            <span class="w-2 h-2 rounded-full bg-[#2E7D32] shrink-0"></span>
                            Completed Consumer Pickups
                        </span>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="font-bold text-[#222222] tabular-nums">{{ number_format($stats['completed_pickups']) }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#2E7D32]/10 text-[#2E7D32] tabular-nums">{{ round($pickupPercentage, 1) }}%</span>
                        </div>
                    </div>
                    <div class="w-full bg-gray-200/70 rounded-full h-2.5 overflow-hidden">
                        <div class="bg-gradient-to-r from-[#2E7D32] to-[#66BB6A] h-2.5 rounded-full transition-all duration-500" style="width: {{ $pickupPercentage }}%"></div>
                    </div>
                </div>

                <div class="bg-[#F9FAF9] rounded-xl p-3.5 border border-gray-100 space-y-2">
                    <div class="flex justify-between items-center text-xs font-medium gap-2">
                        <span class="flex items-center gap-2 font-semibold text-amber-700">
                            <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span>
                            NGO Charity Donations
                        </span>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="font-bold text-[#222222] tabular-nums">{{ number_format($stats['ngo_donations']) }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-700 tabular-nums">{{ round($ngoPercentage, 1) }}%</span>
                        </div>
                    </div>
                    <div class="w-full bg-gray-200/70 rounded-full h-2.5 overflow-hidden">
                        <div class="bg-gradient-to-r from-amber-500 to-amber-400 h-2.5 rounded-full transition-all duration-500" style="width: {{ $ngoPercentage }}%"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Monthly Rescue Trend Chart -->
        @php
            $monthlyCollection = collect($monthlyData ?? []);
            $totalMonthlyMeals = $monthlyCollection->sum('meals');
            $yAxisMax = $totalMonthlyMeals > 0 ? max(1, (int) ($maxMonthlyMeals ?? 1)) : 0;
            $yAxisMid = $yAxisMax > 0 ? (int) ceil($yAxisMax / 2) : 0;
        @endphp
        <div class="bg-white p-6 rounded-2xl shadow-xs border border-[#EFE5CD] space-y-5 lg:col-span-2 flex flex-col justify-between">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-[#2E7D32]/10 text-[#2E7D32] flex items-center justify-center">
                        <i class="fa-solid fa-chart-column text-sm"></i>
                    </div>
                    <h3 class="font-heading font-bold text-base text-[#222222]">Monthly Food Rescue Activity</h3>
                </div>
                <span class="text-[10px] font-semibold text-[#666666] uppercase tracking-wider">Rescued Meals Quantity</span>
            </div>

            @if($monthlyCollection->isEmpty())
                <div class="h-56 flex flex-col items-center justify-center text-center bg-[#F9FAF9] rounded-xl border border-dashed border-gray-200 p-6">
                    <i class="fa-solid fa-chart-simple text-2xl text-gray-300 mb-2"></i>
                    <p class="text-xs font-semibold text-[#222222]">No monthly activity data available yet</p>
                    <p class="text-[11px] text-[#666666] mt-0.5">Completed pickups and NGO collections will appear here month by month.</p>
                </div>
            @else
                <div class="space-y-2">
                    <div class="flex gap-3 items-stretch">
                        <!-- Y-Axis Scale Labels -->
                        <div class="h-52 flex flex-col justify-between items-end pr-2 text-[10px] font-semibold text-[#666666] tabular-nums shrink-0 pt-6 pb-0.5 select-none">
                            <span>{{ number_format($yAxisMax) }}</span>
                            <span>{{ number_format($yAxisMid) }}</span>
                            <span>0</span>
                        </div>

                        <!-- Plot Area (Explicit height ensures percentage bar heights compute reliably) -->
                        <div class="flex-1 h-52 relative border-l border-b border-gray-200 pt-6 px-2 sm:px-4">
                            <!-- Subtle horizontal reference lines -->
                            <div class="pointer-events-none absolute inset-x-0 top-6 border-t border-dashed border-gray-100"></div>
                            <div class="pointer-events-none absolute inset-x-0 top-1/2 border-t border-dashed border-gray-100"></div>

                            <div class="relative h-full w-full flex items-end justify-between gap-2 sm:gap-5">
                                @foreach($monthlyCollection as $data)
                                    @php
                                        $meals = (int) ($data['meals'] ?? 0);
                                        $heightPercent = ($yAxisMax > 0 && $meals > 0) ? max(6, round(($meals / $yAxisMax) * 100, 1)) : 0;
                                    @endphp
                                    <div class="flex-1 h-full flex flex-col items-center justify-end group relative min-w-0 focus:outline-none" tabindex="0">
                                        <!-- Hover / Focus Tooltip -->
                                        <div class="pointer-events-none absolute -top-1 opacity-0 group-hover:opacity-100 group-focus:opacity-100 transition-opacity duration-150 bg-[#222222] text-white text-[10px] px-2.5 py-1 rounded-lg shadow-md font-medium whitespace-nowrap z-20">
                                            {{ $data['label'] ?? '' }}: {{ number_format($meals) }} meals
                                        </div>

                                        @if($meals > 0)
                                            <span class="text-[10px] font-bold text-[#2E7D32] mb-1 tabular-nums leading-none">{{ number_format($meals) }}</span>
                                            <div class="w-full max-w-[44px] bg-gradient-to-t from-[#2E7D32] to-[#66BB6A] rounded-t-lg group-hover:brightness-95 transition-all duration-300 shadow-xs"
                                                 style="height: {{ $heightPercent }}%"
                                                 aria-label="{{ $data['label'] ?? '' }}: {{ number_format($meals) }} meals rescued">
                                            </div>
                                        @else
                                            <span class="text-[10px] font-medium text-gray-400 mb-1 tabular-nums leading-none">0</span>
                                            <div class="w-full max-w-[44px] h-[3px] bg-gray-200 rounded-full"
                                                 aria-label="{{ $data['label'] ?? '' }}: 0 meals rescued">
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <!-- X-Axis Month Labels (Chronological Order) -->
                    <div class="flex gap-3">
                        <div class="w-8 pr-2 shrink-0"></div>
                        <div class="flex-1 flex justify-between px-2 sm:px-4 gap-2 sm:gap-5">
                            @foreach($monthlyCollection as $data)
                                <div class="flex-1 text-center min-w-0">
                                    <span class="hidden sm:inline text-[11px] font-bold text-[#666666] whitespace-nowrap">{{ $data['label'] ?? '' }}</span>
                                    <span class="sm:hidden text-[10px] font-bold text-[#666666]">{{ $data['short_label'] ?? '' }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    @if($totalMonthlyMeals === 0)
                        <p class="text-[11px] text-[#666666] text-center pt-1">
                            No completed food rescue activity recorded during this period yet.
                        </p>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- Platform Community Statistics --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        
        <!-- Served Members -->
        <div class="bg-white p-6 rounded-2xl shadow-xs border border-[#EFE5CD] flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-12 h-12 rounded-2xl bg-[#2E7D32]/10 flex items-center justify-center text-[#2E7D32]">
                <i class="fa-solid fa-users text-xl"></i>
            </div>
            <div>
                <span class="text-xs font-semibold text-[#666666] uppercase tracking-wider">Community Members Served</span>
                <h3 class="text-2xl font-heading font-extrabold text-[#222222] mt-0.5">{{ number_format($stats['community_members']) }}</h3>
                <p class="text-[10px] text-[#666666] mt-0.5">Consumers and NGOs actively saving surplus food</p>
            </div>
        </div>

        <!-- Active Food Providers -->
        <div class="bg-white p-6 rounded-2xl shadow-xs border border-[#EFE5CD] flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-12 h-12 rounded-2xl bg-amber-500/10 flex items-center justify-center text-amber-600">
                <i class="fa-solid fa-store text-xl"></i>
            </div>
            <div>
                <span class="text-xs font-semibold text-[#666666] uppercase tracking-wider">Active Food Providers</span>
                <h3 class="text-2xl font-heading font-extrabold text-[#222222] mt-0.5">{{ number_format($stats['active_providers']) }}</h3>
                <p class="text-[10px] text-[#666666] mt-0.5">Restaurants and bakeries providing surplus items</p>
            </div>
        </div>

        <!-- Total Participating NGOs -->
        <div class="bg-white p-6 rounded-2xl shadow-xs border border-[#EFE5CD] flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-12 h-12 rounded-2xl bg-emerald-500/10 flex items-center justify-center text-[#2E7D32]">
                <i class="fa-solid fa-hand-holding-heart text-xl"></i>
            </div>
            <div>
                <span class="text-xs font-semibold text-[#666666] uppercase tracking-wider">Total Participating NGOs</span>
                <h3 class="text-2xl font-heading font-extrabold text-[#222222] mt-0.5">{{ number_format($stats['participating_ngos']) }}</h3>
                <p class="text-[10px] text-[#666666] mt-0.5">Registered NGO partners rescuing surplus donations</p>
            </div>
        </div>
    </div>

</div>
@endsection
