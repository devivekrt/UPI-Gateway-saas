@extends('layouts.app')
@section('title', 'Merchants')
@section('subtitle', 'Everyone using the platform, with their collections.')
@section('actions')
    <a href="{{ route('admin.merchants.create') }}" class="btn btn-primary">Add merchant</a>
@endsection

@section('content')
<div class="card overflow-hidden">
    @if ($merchants->isEmpty())
        <x-empty icon="users" title="No merchants yet" text="Create the first merchant account to get started." />
    @else
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-100">
            <thead class="bg-slate-50/70">
                <tr>
                    <th class="th">Merchant</th>
                    <th class="th text-right">Orders</th>
                    <th class="th text-right">Paid</th>
                    <th class="th text-right">Collected</th>
                    <th class="th">Status</th>
                    <th class="th">Joined</th>
                    <th class="th">Access until</th>
                    <th class="th">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($merchants as $merchant)
                    @php
                        $status = ! $merchant->is_active ? 'Disabled'
                            : ($merchant->approval_status === 'pending' ? 'Pending approval'
                            : ($merchant->approval_status === 'rejected' ? 'Rejected'
                            : ($merchant->subscription_ends_at?->isPast() ? 'Expired' : 'Active')));
                        $tone = $status === 'Pending approval' ? 'bg-amber-50 text-amber-700 ring-amber-600/20'
                            : ($status === 'Active' ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-red-50 text-red-700 ring-red-600/20');
                        $dot = $status === 'Pending approval' ? 'bg-amber-500' : ($status === 'Active' ? 'bg-emerald-500' : 'bg-red-500');
                    @endphp
                    <tr class="hover:bg-slate-50/80">
                        <td class="td">
                            <div class="flex items-center gap-3">
                                <x-avatar :name="$merchant->displayName()" />
                                <div class="min-w-0">
                                    <div class="font-semibold text-slate-900">{{ $merchant->displayName() }}</div>
                                    <div class="text-xs text-slate-500 truncate">{{ $merchant->email }}{{ $merchant->phone ? ' · '.$merchant->phone : '' }}</div>
                                    <a href="{{ route('admin.merchants.dashboard', $merchant) }}" class="inline-flex items-center gap-1 text-sm font-medium text-brand-600 hover:text-brand-700" aria-label="View dashboard for {{ $merchant->displayName() }}">View dashboard <x-icon name="arrow-right" class="w-4 h-4" /></a>
                                </div>
                            </div>
                        </td>
                        <td class="td text-right tabular-nums">{{ number_format($merchant->orders_count) }}</td>
                        <td class="td text-right tabular-nums">{{ number_format($merchant->paid_orders_count) }}</td>
                        <td class="td text-right font-semibold text-slate-900 tabular-nums">₹{{ number_format($merchant->paid_amount ?? 0, 2) }}</td>
                        <td class="td">
                            <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $tone }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $dot }}"></span>{{ $status }}
                            </span>
                        </td>
                        <td class="td text-slate-500 whitespace-nowrap">{{ $merchant->created_at->format('d M Y') }}</td>
                        <td class="td">
                            <details class="merchant-access"><summary>{{ $merchant->subscription_ends_at?->format('d M Y') ?? 'No expiry' }}</summary>
                            <form method="POST" action="{{ route('admin.merchants.access', $merchant) }}" class="flex flex-col gap-1 min-w-40">@csrf
                                <input type="date" name="subscription_ends_at" class="input text-xs" value="{{ $merchant->subscription_ends_at?->format('Y-m-d') }}" aria-label="Subscription end date for {{ $merchant->displayName() }}">
                                <input name="reason" class="input text-xs" aria-label="Reason for access change" placeholder="Reason for change" minlength="10" required>
                                <button class="btn btn-sm btn-secondary" type="submit">Save access</button>
                            </form></details>
                        </td>
                        <td class="td"><div class="merchant-actions">
                            <a href="{{ route('admin.saas.subscription',$merchant) }}" class="btn btn-sm btn-secondary">Subscription</a>
                            @if ($merchant->approval_status === 'pending' || $merchant->approval_status === 'rejected')
                                <form method="POST" action="{{ route('admin.merchants.approve', $merchant) }}" class="inline">@csrf
                                    <button class="btn btn-sm btn-primary" type="submit">Approve</button>
                                </form>
                            @endif
                            @if ($merchant->approval_status === 'pending')
                                <form method="POST" action="{{ route('admin.merchants.reject', $merchant) }}" class="inline">@csrf
                                    <button class="btn btn-sm btn-danger" type="submit" data-confirm="Reject signup for {{ $merchant->displayName() }}?">Reject</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('admin.merchants.toggle', $merchant) }}">@csrf
                                <button data-confirm="{{ $merchant->is_active ? 'Disable' : 'Enable' }} {{ $merchant->displayName() }}?" class="btn btn-sm {{ $merchant->is_active ? 'btn-danger' : 'btn-secondary' }}">
                                    {{ $merchant->is_active ? 'Disable' : 'Enable' }}
                                </button>
                            </form>
                        </div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
    @if ($merchants->hasPages())<div class="px-5 py-3 border-t border-slate-100">{{ $merchants->links() }}</div>@endif
</div>
@endsection
