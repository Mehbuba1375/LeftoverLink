@extends('layouts.app')

@section('content')
<div class="space-y-6 pb-12">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-gray-200/60 pb-4">
        <div>
            <h1 class="text-3xl font-heading font-extrabold text-[#222222]">Platform Activity Logs</h1>
            <p class="text-xs text-[#666666]">Audit trail of consumer, food provider, and NGO actions across LeftoverLink</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('admin.dashboard') }}" class="px-4 py-2 bg-white border border-gray-200 hover:bg-[#F5EED8] text-[#222222] text-xs font-semibold rounded-full transition-colors">
                <i class="fa-solid fa-arrow-left mr-1.5"></i> Back to Admin Portal
            </a>
            <span class="px-3.5 py-1.5 rounded-full text-xs font-bold bg-[#2E7D32]/10 text-[#2E7D32] uppercase">
                Admin Only
            </span>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-xl shadow-xs border border-gray-100 p-5">
        <form method="GET" action="{{ route('admin.activity-logs.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4 text-xs items-end">
            <div>
                <label class="block font-semibold text-[#222222] mb-1">User</label>
                <select name="user_id" class="w-full px-3 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
                    <option value="">All Users</option>
                    @foreach($users as $u)
                        <option value="{{ $u->id }}" {{ (string) request('user_id') === (string) $u->id ? 'selected' : '' }}>
                            {{ $u->name }} ({{ ucfirst(str_replace('_', ' ', $u->role)) }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block font-semibold text-[#222222] mb-1">User Role</label>
                <select name="role" class="w-full px-3 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
                    <option value="">All Roles</option>
                    @foreach($roles as $roleKey => $roleLabel)
                        <option value="{{ $roleKey }}" {{ request('role') === $roleKey ? 'selected' : '' }}>
                            {{ $roleLabel }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block font-semibold text-[#222222] mb-1">Activity Type</label>
                <select name="event" class="w-full px-3 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
                    <option value="">All Activities</option>
                    @foreach($availableEvents as $eventName)
                        <option value="{{ $eventName }}" {{ request('event') === $eventName ? 'selected' : '' }}>
                            {{ $eventName }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block font-semibold text-[#222222] mb-1">From Date</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="w-full px-3 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
            </div>

            <div>
                <label class="block font-semibold text-[#222222] mb-1">To Date</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}" class="w-full px-3 py-2.5 bg-[#F5F5F5] border border-gray-200 rounded-xl text-[#222222]">
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 py-2.5 px-4 bg-[#2E7D32] hover:bg-[#256928] text-white font-semibold rounded-xl transition-colors">
                    Apply
                </button>
                <a href="{{ route('admin.activity-logs.index') }}" class="py-2.5 px-3 bg-[#F5F5F5] hover:bg-gray-200 text-[#222222] font-semibold rounded-xl transition-colors">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Activity Log Table -->
    <div class="bg-white rounded-xl shadow-xs border border-gray-100 overflow-hidden">
        @if($activities->isEmpty())
            <div class="p-12 text-center space-y-2">
                <div class="w-12 h-12 rounded-full bg-[#FFF9E8] text-[#2E7D32] flex items-center justify-center mx-auto text-lg">
                    <i class="fa-solid fa-clipboard-list"></i>
                </div>
                <p class="text-sm font-bold text-[#222222]">No Activity Records Found</p>
                <p class="text-xs text-[#666666]">Platform activity matching your current filters will appear here.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F5F5F5] text-[#666666] uppercase font-semibold">
                        <tr>
                            <th class="p-3.5">ID</th>
                            <th class="p-3.5">Date & Time</th>
                            <th class="p-3.5">Performed By</th>
                            <th class="p-3.5">Event</th>
                            <th class="p-3.5">Description</th>
                            <th class="p-3.5">Related Record</th>
                            <th class="p-3.5">Changes / Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($activities as $activity)
                            @php
                                $props = $activity->properties ? $activity->properties->toArray() : [];
                                $actorName = $activity->causer?->name ?? ($props['causer_name'] ?? 'System');
                                $actorRole = $activity->causer?->role ?? ($props['causer_role'] ?? null);
                                $subjectLabel = $props['subject_type_label'] ?? ($activity->subject_type ? class_basename($activity->subject_type) : null);
                                $subjectId = $activity->subject_id ?? ($props['subject_id'] ?? null);
                                $subjectTitle = $props['subject_title'] ?? null;
                                $oldVals = is_array($props['old'] ?? null) ? $props['old'] : [];
                                $newVals = is_array($props['attributes'] ?? null) ? $props['attributes'] : [];
                            @endphp
                            <tr class="hover:bg-[#FFF9E8]/40 transition-colors align-top">
                                <td class="p-3.5 font-mono text-[11px] text-[#666666]">#{{ $activity->id }}</td>
                                <td class="p-3.5 text-[#666666] whitespace-nowrap">
                                    <div class="font-medium text-[#222222]">{{ $activity->created_at?->format('M d, Y') }}</div>
                                    <div class="text-[10px]">{{ $activity->created_at?->format('h:i A') }}</div>
                                </td>
                                <td class="p-3.5">
                                    <div class="font-semibold text-[#222222]">{{ $actorName }}</div>
                                    @if($actorRole)
                                        <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-[#2E7D32]/10 text-[#2E7D32]">
                                            {{ ucfirst(str_replace('_', ' ', $actorRole)) }}
                                        </span>
                                    @endif
                                </td>
                                <td class="p-3.5 whitespace-nowrap">
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-gray-100 text-[#222222]">
                                        {{ $activity->event ?? $activity->log_name }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-[#222222] max-w-xs">{{ $activity->description }}</td>
                                <td class="p-3.5 text-[#666666]">
                                    @if($subjectLabel || $subjectId)
                                        <div class="font-semibold text-[#222222]">{{ $subjectLabel ?? 'Record' }} @if($subjectId)#{{ $subjectId }}@endif</div>
                                    @endif
                                    @if($subjectTitle)
                                        <div class="text-[11px] truncate max-w-[180px]">{{ $subjectTitle }}</div>
                                    @endif
                                </td>
                                <td class="p-3.5 text-[11px] text-[#666666] max-w-xs">
                                    @if(!empty($oldVals) || !empty($newVals))
                                        <div class="space-y-0.5">
                                            @foreach($newVals as $field => $val)
                                                @php
                                                    $oldVal = $oldVals[$field] ?? null;
                                                    $displayNew = is_bool($val) ? ($val ? 'Yes' : 'No') : (is_array($val) ? json_encode($val) : (string) $val);
                                                    $displayOld = is_bool($oldVal) ? ($oldVal ? 'Yes' : 'No') : (is_array($oldVal) ? json_encode($oldVal) : (string) $oldVal);
                                                @endphp
                                                <div>
                                                    <span class="font-semibold text-[#222222]">{{ str_replace('_', ' ', $field) }}:</span>
                                                    @if(array_key_exists($field, $oldVals))
                                                        <span class="line-through text-red-500">{{ $displayOld }}</span> &rarr;
                                                    @endif
                                                    <span class="text-[#2E7D32] font-medium">{{ $displayNew }}</span>
                                                </div>
                                            @endforeach
                                            @foreach($oldVals as $field => $val)
                                                @if(!array_key_exists($field, $newVals))
                                                    <div>
                                                        <span class="font-semibold text-[#222222]">{{ str_replace('_', ' ', $field) }}:</span>
                                                        <span>{{ is_bool($val) ? ($val ? 'Yes' : 'No') : (is_array($val) ? json_encode($val) : (string) $val) }}</span>
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-gray-100">
                {{ $activities->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
