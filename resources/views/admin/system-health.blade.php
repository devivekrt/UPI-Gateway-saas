@extends('layouts.app')
@section('title', 'System health')
@section('subtitle', 'Configuration checks only. Queue execution, cron delivery, mail delivery and external providers require separate operational verification.')
@section('content')
<section class="card table-panel editor">
    <div class="card-header"><h2 class="card-title">Configuration checks</h2></div>
    <div class="overflow-x-auto"><table>
        <thead><tr><th class="th">Check</th><th class="th text-right">Result</th></tr></thead>
        <tbody>@foreach ($checks as $name => $status)
            <tr><td class="td">{{ $name }}</td><td class="td text-right"><x-admin-state :value="$status" /></td></tr>
        @endforeach</tbody>
    </table></div>
</section>
@endsection
