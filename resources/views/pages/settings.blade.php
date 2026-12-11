@extends('layouts.app')

@section('title', 'Settings')
@section('heading', 'System Settings')

@section('content')

<div class="dashboard-section">
    @if(session('success'))
        <div class="mb-5 rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            <ul class="space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mb-5"><h3 class="section-heading">System preferences</h3><p class="mt-1 text-sm text-slate-500">Configure the energy rate and automatic lighting response.</p></div>

    @if($device)
        @php
            $savedRate = (float) ($device->deviceSetting?->electricity_rate ?? 0);
            $electricityRate = $savedRate > 0 ? $savedRate : 12.94;
            $motionTimeout = (int) ($device->deviceSetting?->motion_timeout_seconds ?? 30);
            $operatingMode = $device->deviceSetting?->operating_mode ?? 'AUTO';
            $scheduleOn = $device->deviceSetting?->schedule_on;
            $scheduleOff = $device->deviceSetting?->schedule_off;
        @endphp

        <form method="POST" action="{{ route('settings.update') }}" class="grid grid-cols-1 gap-5 rounded-lg bg-slate-50 p-4 md:grid-cols-2 md:p-5 mb-6">
            @csrf

            <div>
                <label for="electricity_rate" class="block text-sm font-medium text-slate-700 mb-2">
                    Electricity Rate
                </label>
                <div class="flex items-center">
                    <span class="rounded-l-lg border border-r-0 border-slate-300 bg-slate-50 px-3 py-3 text-sm text-slate-600">PHP</span>
                    <input
                        id="electricity_rate"
                        name="electricity_rate"
                        type="number"
                        min="0.0001"
                        max="999999"
                        step="0.0001"
                        value="{{ old('electricity_rate', number_format($electricityRate, 4, '.', '')) }}"
                        required
                        class="field-control settings-input-group-middle"
                    >
                    <span class="inline-flex min-h-11 items-center rounded-r-lg border border-l-0 border-slate-300 bg-slate-50 px-3 py-2.5 text-sm text-slate-600">/kWh</span>
                </div>
                <p class="mt-2 text-xs text-slate-500">Currently saved: &#8369;{{ number_format($electricityRate, 4) }} / kWh</p>
            </div>

            <div>
                <label for="motion_timeout_seconds" class="block text-sm font-medium text-slate-700 mb-2">
                    Motion Timeout
                </label>
                <div class="flex items-center">
                    <input
                        id="motion_timeout_seconds"
                        name="motion_timeout_seconds"
                        type="number"
                        min="1"
                        max="86400"
                        step="1"
                        value="{{ old('motion_timeout_seconds', $motionTimeout) }}"
                        required
                        class="field-control settings-input-group-start"
                    >
                    <span class="rounded-r-lg border border-l-0 border-slate-300 bg-slate-50 px-3 py-3 text-sm text-slate-600">seconds</span>
                </div>
                <p class="mt-2 text-xs text-slate-500">Currently saved: {{ $motionTimeout }} seconds</p>
            </div>

            <div class="lg:col-span-2">
                <button type="submit" class="app-button app-button-primary">
                    Save Settings
                </button>
            </div>
        </form>

        <div class="border-t border-slate-200 pt-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <p class="text-sm text-slate-500">Operating Mode</p>
                <p class="font-semibold">{{ $operatingMode }}</p>
            </div>
            <div>
                <p class="text-sm text-slate-500">Schedule ON</p>
                <p class="font-semibold">{{ $scheduleOn ? substr((string) $scheduleOn, 0, 5) : 'Not configured' }}</p>
            </div>
            <div>
                <p class="text-sm text-slate-500">Schedule OFF</p>
                <p class="font-semibold">{{ $scheduleOff ? substr((string) $scheduleOff, 0, 5) : 'Not configured' }}</p>
            </div>
        </div>
    @else
        <p class="text-slate-500">No registered device is available.</p>
    @endif
</div>

@endsection
