
@extends('layouts.app')

@section('title', 'Device Management')
@section('heading', 'Device Management')

@section('content')

<div class="bg-white rounded-xl shadow-sm p-6">
    <h3 class="text-lg font-bold mb-5">Registered Device</h3>

    @if($device)
        <div class="space-y-4">
            <div>
                <p class="text-sm text-slate-500">Device Name</p>
                <p class="font-semibold">{{ $device->device_name }}</p>
            </div>

            <div>
                <p class="text-sm text-slate-500">Device Code</p>
                <p class="font-semibold">{{ $device->device_code }}</p>
            </div>

            <div>
                <p class="text-sm text-slate-500">Firmware Version</p>
                <p class="font-semibold">{{ $device->firmware_version ?? 'Not available' }}</p>
            </div>

            <div>
                <p class="text-sm text-slate-500">Bulb Wattage</p>
                <p class="font-semibold">{{ $device->bulb_wattage }} W</p>
            </div>

            <div>
                <p class="text-sm text-slate-500">Last Seen</p>
                <p class="font-semibold">
                    {{ $device->last_seen_at?->format('M d, Y h:i A') ?? 'Never connected' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-slate-500">Connection</p>
                @php
                    $online = $device->last_seen_at &&
                        $device->last_seen_at->gt(now()->subMinutes(2));
                @endphp

                <span class="{{ $online ? 'text-green-600' : 'text-amber-600' }} font-bold">
                    {{ $online ? 'Online' : 'Offline' }}
                </span>
            </div>
        </div>
    @else
        <p class="text-slate-500">No registered device found.</p>
    @endif
</div>

@endsection
