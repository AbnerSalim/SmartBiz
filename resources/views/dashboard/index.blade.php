
@extends('layouts.app')

@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@section('content')

<div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
    <div><p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Connected device</p><p class="mt-1 font-semibold text-slate-900">{{ $device?->device_name ?? 'No registered device' }} <span class="font-normal text-slate-500">· {{ $device?->device_code ?? '—' }}</span></p></div>
    <span id="deviceConnectionIndicator" class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-sm font-semibold {{ $isOnline ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}"><span id="deviceConnectionDot" class="h-2 w-2 rounded-full {{ $isOnline ? 'bg-emerald-500' : 'bg-amber-500' }}"></span><span id="deviceConnectionText">{{ $isOnline ? 'Online' : 'Offline' }}</span></span>
</div>

<div class="dashboard-flow">

<!-- Device Status -->
<section class="dashboard-status grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">

    <!-- Device Connection -->
    <div class="dashboard-card">
        <p class="text-slate-500">Device Status</p>

        <h3 id="deviceStatus"
            class="text-2xl font-bold mt-2 {{ $isOnline ? 'text-green-600' : 'text-amber-600' }}">
            {{ $isOnline ? 'Online' : 'Offline' }}
        </h3>

        <p class="text-sm text-slate-400 mt-2">
            {{ $device?->device_code ?? 'No registered device' }}
        </p>
    </div>

    <!-- Light Status -->
    <div class="dashboard-card">
        <p class="text-slate-500">Light Status</p>

        <h3 id="lightStatus"
            class="text-2xl font-bold mt-2 {{ $isLightOn ? 'text-green-600' : 'text-slate-800' }}">
            {{ $isLightOn ? 'ON' : 'OFF' }}
        </h3>

        <p class="text-sm text-slate-400 mt-2">
            Last reported LED state from ESP32
        </p>
    </div>

    <!-- Motion Detection -->
    <div class="dashboard-card">
        <p class="text-slate-500">Motion Detection</p>

        <h3 id="motionStatus"
            class="text-2xl font-bold mt-2 {{ $motionActive ? 'text-green-600' : 'text-slate-800' }}">
            {{ $motionActive ? 'Motion Detected' : 'No Motion' }}
        </h3>

        <p class="text-sm text-slate-400 mt-2">
            PIR sensor status
        </p>
    </div>

</section>

<section class="dashboard-analytics-summary mb-6">
    <h3 class="section-heading mb-4">Analytics Summary</h3>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div class="dashboard-card"><p class="text-sm font-medium text-slate-500">Energy usage · {{ ucfirst($period) }}</p><h3 class="mt-2 text-2xl font-bold text-slate-900">{{ number_format($estimatedEnergyUsage, 6) }} <span class="text-base font-medium text-slate-500">kWh</span></h3><p class="mt-2 text-sm text-slate-500">Estimated consumption for the selected period</p></div>
    <div class="dashboard-card"><p class="text-sm font-medium text-slate-500">Estimated electricity cost</p><h3 class="mt-2 text-2xl font-bold text-slate-900">&#8369;{{ number_format($estimatedCost, 4) }}</h3><p class="mt-2 text-sm text-slate-500">Calculated using the saved electricity rate</p></div>
    </div>
</section>


<!-- AI Prediction -->
<section class="dashboard-ai dashboard-section">
    <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4 mb-5">
        <div>
            <h3 class="text-xl font-bold">AI Prediction</h3>
            <p class="text-sm text-slate-500 mt-1">Latest synthetic demo model result</p>
        </div>

        @if($latestAiPrediction)
            <span class="inline-flex self-start items-center px-3 py-1 rounded-full text-xs font-semibold
                {{ $latestAiPrediction->status === 'completed'
                    ? 'bg-green-100 text-green-700'
                    : ($latestAiPrediction->status === 'failed'
                        ? 'bg-red-100 text-red-700'
                        : 'bg-amber-100 text-amber-700') }}">
                {{ ucfirst($latestAiPrediction->status) }}
            </span>
        @endif
    </div>

    <div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-lg p-4 mb-6">
        <p class="text-sm font-semibold">Synthetic Demo Data</p>
        <p class="text-sm mt-1">
            This model was trained on synthetic records. Predictions are for demonstration and pipeline testing only,
            not validated real-world ESP32 results or actual electricity savings.
        </p>
    </div>

    @if($latestAiPrediction)
        @php
            $probabilityLabels = [
                'Efficient' => ['bg-green-500', 'text-green-700'],
                'Moderate' => ['bg-amber-500', 'text-amber-700'],
                'Potentially Wasteful' => ['bg-red-500', 'text-red-700'],
            ];
            $probabilities = is_array($latestAiPrediction->probabilities)
                ? $latestAiPrediction->probabilities
                : [];
        @endphp

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-6">
            <div class="border border-slate-200 rounded-lg p-4">
                <p class="text-sm text-slate-500">Latest Category</p>
                <h4 class="text-2xl font-bold mt-2">
                    {{ $latestAiPrediction->predicted_label ?? 'Awaiting result' }}
                </h4>
            </div>

            <div class="border border-slate-200 rounded-lg p-4">
                <p class="text-sm text-slate-500">Model Version</p>
                <h4 class="text-lg font-bold mt-2 break-all">
                    {{ $latestAiPrediction->model_version ?? 'Unknown' }}
                </h4>
            </div>

            <div class="border border-slate-200 rounded-lg p-4">
                <p class="text-sm text-slate-500">Prediction Timestamp</p>
                <h4 class="text-lg font-bold mt-2">
                    {{ $latestAiPrediction->completed_at?->timezone(config('app.timezone'))->format('M d, Y h:i A')
                        ?? $latestAiPrediction->requested_at?->timezone(config('app.timezone'))->format('M d, Y h:i A')
                        ?? 'Unavailable' }}
                </h4>
            </div>
        </div>

        <div class="space-y-4 mb-2">
            @foreach($probabilityLabels as $label => $colors)
                @php
                    $probability = (float) ($probabilities[$label] ?? 0);
                    $percentage = max(0, min(100, $probability * 100));
                @endphp

                <div>
                    <div class="flex items-center justify-between gap-4 mb-2">
                        <span class="text-sm font-medium {{ $colors[1] }}">{{ $label }}</span>
                        <span class="text-sm font-semibold text-slate-700">{{ number_format($percentage, 1) }}%</span>
                    </div>
                    <div class="h-3 w-full bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full {{ $colors[0] }} rounded-full" style="width: {{ $percentage }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="border border-dashed border-slate-300 rounded-lg p-6 text-center text-slate-500">
            No AI predictions have been recorded yet.
        </div>
    @endif

    <div class="border-t border-slate-200 mt-6 pt-6">
        <h4 class="text-lg font-bold mb-4">Prediction History</h4>

        @if($recentAiPredictions->isEmpty())
            <p class="text-sm text-slate-500">No prediction history is available.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-left text-slate-500">
                            <th class="py-3 pr-4 font-medium">Category</th>
                            <th class="py-3 px-4 font-medium">Status</th>
                            <th class="py-3 px-4 font-medium">Date</th>
                            <th class="py-3 pl-4 font-medium">Model</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentAiPredictions as $prediction)
                            <tr class="border-b border-slate-100 last:border-0">
                                <td class="py-3 pr-4 font-semibold text-slate-700">
                                    {{ $prediction->predicted_label ?? 'Unavailable' }}
                                </td>
                                <td class="py-3 px-4">
                                    <span class="inline-flex px-2 py-1 rounded-full text-xs font-semibold
                                        {{ $prediction->status === 'completed'
                                            ? 'bg-green-100 text-green-700'
                                            : ($prediction->status === 'failed'
                                                ? 'bg-red-100 text-red-700'
                                                : 'bg-amber-100 text-amber-700') }}">
                                        {{ ucfirst($prediction->status) }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-slate-600">
                                    {{ $prediction->completed_at?->timezone(config('app.timezone'))->format('M d, Y h:i A')
                                        ?? $prediction->requested_at?->timezone(config('app.timezone'))->format('M d, Y h:i A')
                                        ?? 'Unavailable' }}
                                </td>
                                <td class="py-3 pl-4 text-slate-600 break-all">
                                    {{ $prediction->model_version ?? 'Unknown' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>


<!-- Energy Analytics Period Selector -->
<div class="dashboard-period-filter mb-4 grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:grid-cols-3 sm:items-end">
    <div><h3 class="section-heading">Energy consumption</h3><p class="mt-1 text-sm text-slate-500">Review usage by day, month, or year</p></div>
    <label class="w-full text-sm font-medium text-slate-600">Period
    <select id="periodSelector" class="field-control mt-1">
        <option value="day" @selected($period === 'day')>Day</option>
        <option value="month" @selected($period === 'month')>Month</option>
        <option value="year" @selected($period === 'year')>Year</option>
    </select></label>
    @if($period === 'day')
        <label class="text-sm font-medium text-slate-600">Date<input type="date" id="periodValuePicker" class="field-control mt-1" value="{{ $periodValue }}"></label>
    @elseif($period === 'month')
        @php
            $monthParts = explode('-', (string) $periodValue);
            $monthPickerValue = count($monthParts) === 2
                ? sprintf('%04d-%02d', (int) $monthParts[0], (int) $monthParts[1])
                : now()->format('Y-m');
        @endphp
        <label class="text-sm font-medium text-slate-600">Month<input type="month" id="periodValuePicker" class="field-control mt-1" value="{{ $monthPickerValue }}"></label>
    @elseif($period === 'year')
        @php
            $selectedYear = filled($periodValue ?? null) ? (int) $periodValue : (int) now()->format('Y');
            $minimumYear = 1900;
            $maximumYear = (int) now()->format('Y') + 10;
        @endphp
        <label class="text-sm font-medium text-slate-600">Year<select id="periodValuePicker" class="field-control mt-1">
            @if($selectedYear < $minimumYear || $selectedYear > $maximumYear)
                <option value="{{ $selectedYear }}" selected>{{ $selectedYear }}</option>
            @endif
            @for($year = $maximumYear; $year >= $minimumYear; $year--)
                <option value="{{ $year }}" @selected($year === $selectedYear)>{{ $year }}</option>
            @endfor
        </select></label>
    @endif
</div>

<!-- Lighting Controls -->
<section class="dashboard-controls dashboard-section">

    <h3 class="text-xl font-bold mb-5">
        Lighting Controls
    </h3>

    <!-- Success Message -->
    @if(session('success'))
        <div class="bg-green-100 text-green-700 p-3 rounded-lg mb-4">
            {{ session('success') }}
        </div>
    @endif

    <!-- Validation Errors -->
    @if($errors->any())
        <div class="bg-red-100 text-red-700 p-3 rounded-lg mb-4">
            {{ $errors->first() }}
        </div>
    @endif

    @php
        $manualControlEnabled = $operatingMode === 'MANUAL';
    @endphp

    <div class="lighting-control-grid">
      <div>
        <h4 class="mb-3 text-sm font-semibold text-slate-700">Manual ON/OFF controls</h4>
        <!-- Manual Light Controls -->
        <div class="flex flex-wrap gap-3 mb-3">

        <form action="{{ route('controls.light') }}" method="POST">
            @csrf

            <input type="hidden" name="state" value="ON">

            <button type="submit"
                {{ !$manualControlEnabled ? 'disabled' : '' }}
                class="app-button app-button-primary">

                Turn ON
            </button>
        </form>

        <form action="{{ route('controls.light') }}" method="POST">
            @csrf

            <input type="hidden" name="state" value="OFF">

            <button type="submit"
                {{ !$manualControlEnabled ? 'disabled' : '' }}
                class="app-button app-button-neutral">

                Turn OFF
            </button>
        </form>

        </div>

    <!-- Operating Mode Information -->
    @if($operatingMode === 'AUTO')

        <p class="text-sm text-blue-600 mb-5">
            Automatic Mode: PIR sensor controls the LED.
            Manual buttons are disabled.
        </p>

    @elseif($operatingMode === 'MANUAL')

        <p class="text-sm text-green-600 mb-5">
            Manual Mode: You can control the LED using the buttons.
        </p>

    @else

        <p class="text-sm text-orange-600 mb-5">
            Scheduled Mode: LED follows the configured schedule.
            Manual buttons are disabled.
        </p>

    @endif

    <!-- Operating Mode Selection -->
    <p class="text-sm text-slate-500 mb-3">
        Operating Mode
    </p>

    <form action="{{ route('controls.mode') }}"
        method="POST"
        class="flex flex-wrap gap-3">

        @csrf

        <select name="operating_mode"
            class="field-control w-full md:w-64">

            <option value="AUTO"
                {{ $operatingMode === 'AUTO' ? 'selected' : '' }}>
                Automatic
            </option>

            <option value="MANUAL"
                {{ $operatingMode === 'MANUAL' ? 'selected' : '' }}>
                Manual
            </option>

            <option value="SCHEDULE"
                {{ $operatingMode === 'SCHEDULE' ? 'selected' : '' }}>
                Scheduled
            </option>

        </select>

        <button type="submit" class="app-button app-button-primary">

            Save Mode
        </button>

    </form>

    <p class="text-xs text-slate-500 mt-3">
        Commands are queued for ESP32 execution.
    </p>

      </div>

      <!-- Daily Lighting Schedule -->
      <div class="lighting-schedule">

        <h3 class="text-xl font-bold mb-2">
            Daily Lighting Schedule
        </h3>

        <p class="text-sm text-slate-500 mb-5">
            Configure the time when the LED automatically turns ON and OFF.
            This schedule repeats every day.
        </p>

        <form action="{{ route('controls.schedule') }}"
            method="POST"
            class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-end">

            @csrf

            <!-- Light ON Time -->
            <div>
                <label class="block text-sm font-medium mb-2">
                    Light ON Time
                </label>

                <input
                    type="time"
                    name="schedule_on"
                    value="{{ old('schedule_on', $device?->deviceSetting?->schedule_on ? substr((string) $device->deviceSetting->schedule_on, 0, 5) : '18:00') }}"
                    required
                    class="field-control schedule-time-input">
            </div>

            <!-- Light OFF Time -->
            <div>
                <label class="block text-sm font-medium mb-2">
                    Light OFF Time
                </label>

                <input
                    type="time"
                    name="schedule_off"
                    value="{{ old('schedule_off', $device?->deviceSetting?->schedule_off ? substr((string) $device->deviceSetting->schedule_off, 0, 5) : '06:00') }}"
                    required
                    class="field-control schedule-time-input">
            </div>

            <!-- Save Schedule -->
            <button type="submit" class="app-button app-button-primary">

                Save Schedule
            </button>

        </form>

        @if($operatingMode === 'SCHEDULE')

            <p class="text-sm text-green-600 mt-4">
                Schedule Mode is selected. ESP32 schedule execution
                will be enabled after firmware integration.
            </p>

        @else

            <p class="text-sm text-slate-500 mt-4">
                Save your schedule here. Select Scheduled mode above
                to activate it.
            </p>

        @endif

      </div>
    </div>

</section>


<!-- Energy Chart -->
<section class="dashboard-chart dashboard-section">

    <h3 class="text-xl font-bold mb-5">
        Energy Consumption
    </h3>

    @if($energyLabels->isNotEmpty())
    @if($period === 'day')
        <p class="mb-4 text-sm text-slate-600">Daily total for {{ $periodValue }}: <strong class="text-slate-900">{{ number_format($estimatedEnergyUsage, 6) }} kWh</strong></p>
    @endif
    <canvas
        id="energyChart"
        data-period="{{ $period }}"
        data-labels='@json($energyLabels)'
        data-values='@json($energyValues)'
    ></canvas>
    @else
        <div class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-8 text-center text-sm text-slate-600">
            No energy record is available for {{ $period === 'day' ? $periodValue : 'the selected period' }}.
        </div>
    @endif

</section>

<section class="dashboard-activity dashboard-section">
    <div class="mb-4"><h3 class="section-heading">Recent activity</h3><p class="mt-1 text-sm text-slate-500">Latest motion and relay events reported by the device</p></div>
    @php
        $activity = $recentRelays->map(fn ($event) => ['id' => 'relay:' . $event->id, 'time' => $event->changed_at, 'event' => 'Relay state', 'status' => $event->is_on ? 'ON' : 'OFF', 'active' => $event->is_on])
            ->concat($recentMotions->map(fn ($event) => ['id' => 'motion:' . $event->id, 'time' => $event->detected_at, 'event' => 'Motion sensor', 'status' => $event->motion_detected ? 'Motion detected' : 'No motion', 'active' => $event->motion_detected]))
            ->sortByDesc('time')->take(10);
    @endphp
    <p id="recentActivityEmpty" class="rounded-lg border border-dashed border-slate-300 px-4 py-8 text-center text-sm text-slate-500 {{ $activity->isEmpty() ? '' : 'hidden' }}">No device activity has been recorded yet.</p>
    <div id="recentActivityTable" class="overflow-x-auto {{ $activity->isEmpty() ? 'hidden' : '' }}">
            <table class="w-full text-left text-sm">
                <thead><tr class="border-b border-slate-200 text-slate-500"><th class="py-3 pr-4 font-medium">Time</th><th class="py-3 px-4 font-medium">Event</th><th class="py-3 pl-4 font-medium">Status</th></tr></thead>
                <tbody id="recentActivityRows">
                    @foreach($activity as $event)
                        <tr data-activity-id="{{ $event['id'] }}" class="border-b border-slate-100"><td class="py-3 pr-4 whitespace-nowrap">{{ $event['time']?->format('M d, Y h:i A') ?? 'Unavailable' }}</td><td class="py-3 px-4">{{ $event['event'] }}</td><td class="py-3 pl-4 font-semibold {{ $event['active'] ? 'text-emerald-700' : 'text-slate-600' }}">{{ $event['status'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
    </div>
</section>

</div>
@endsection


<!-- Dashboard Auto Refresh -->
@push('scripts')
<script>
    async function updateDashboardStatus() {
        if (window.dashboardStatusRequestPending) return;
        window.dashboardStatusRequestPending = true;

        try {
            const response = await fetch('/dashboard/status', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json'
                },
                cache: 'no-store'
            });

            if (!response.ok) {
                console.error('Status request failed:', response.status);
                return;
            }

            const data = await response.json();

            // Device Status
            const device = document.getElementById('deviceStatus');

            if (device) {
                device.textContent = data.device_status;

                device.classList.remove('text-green-600', 'text-amber-600');

                device.classList.add(
                    data.device_status === 'Online'
                        ? 'text-green-600'
                        : 'text-amber-600'
                );
            }

            const isOnline = data.device_status === 'Online';
            const connectionIndicator = document.getElementById('deviceConnectionIndicator');
            const connectionDot = document.getElementById('deviceConnectionDot');
            const connectionText = document.getElementById('deviceConnectionText');

            if (connectionIndicator && connectionDot && connectionText) {
                connectionText.textContent = data.device_status;
                connectionIndicator.classList.remove('bg-emerald-50', 'text-emerald-700', 'bg-amber-50', 'text-amber-700');
                connectionDot.classList.remove('bg-emerald-500', 'bg-amber-500');
                connectionIndicator.classList.add(isOnline ? 'bg-emerald-50' : 'bg-amber-50', isOnline ? 'text-emerald-700' : 'text-amber-700');
                connectionDot.classList.add(isOnline ? 'bg-emerald-500' : 'bg-amber-500');
            }

            // Light Status
            const light = document.getElementById('lightStatus');

            if (light) {
                light.textContent = data.light_status;

                light.classList.remove('text-green-600', 'text-slate-800');

                light.classList.add(
                    data.light_status === 'ON'
                        ? 'text-green-600'
                        : 'text-slate-800'
                );
            }

            // Motion Status
            const motion = document.getElementById('motionStatus');

            if (motion) {
                motion.textContent = data.motion_status;

                motion.classList.remove('text-green-600', 'text-slate-800');

                motion.classList.add(
                    data.motion_status === 'Motion Detected'
                        ? 'text-green-600'
                        : 'text-slate-800'
                );
            }

            const activityBody = document.getElementById('recentActivityRows');
            const activityTable = document.getElementById('recentActivityTable');
            const activityEmpty = document.getElementById('recentActivityEmpty');

            if (activityBody && activityTable && activityEmpty && Array.isArray(data.activity)) {
                const uniqueActivity = new Map();
                data.activity.forEach((entry) => {
                    if (entry && entry.id && !uniqueActivity.has(entry.id)) {
                        uniqueActivity.set(entry.id, entry);
                    }
                });

                const activity = [...uniqueActivity.values()];
                activityBody.replaceChildren(...activity.map((entry) => {
                    const row = document.createElement('tr');
                    row.dataset.activityId = entry.id;
                    row.className = 'border-b border-slate-100';

                    const time = document.createElement('td');
                    time.className = 'py-3 pr-4 whitespace-nowrap';
                    time.textContent = entry.time || 'Unavailable';

                    const event = document.createElement('td');
                    event.className = 'py-3 px-4';
                    event.textContent = entry.event || '';

                    const status = document.createElement('td');
                    status.className = `py-3 pl-4 font-semibold ${entry.active ? 'text-emerald-700' : 'text-slate-600'}`;
                    status.textContent = entry.status || '';

                    row.append(time, event, status);
                    return row;
                }));

                activityTable.classList.toggle('hidden', activity.length === 0);
                activityEmpty.classList.toggle('hidden', activity.length !== 0);
            }

        } catch (error) {
            console.error('Dashboard refresh error:', error);
        } finally {
            window.dashboardStatusRequestPending = false;
        }
    }

    updateDashboardStatus();

    setInterval(updateDashboardStatus, 2000);

    function navigateToDashboardPeriod(period, periodValue = '') {
        const query = new URLSearchParams({ period });
        if (periodValue) query.set('period_value', periodValue);
        window.location.href = '/dashboard?' + query.toString();
    }

    const periodSelector = document.getElementById('periodSelector');
    periodSelector.addEventListener('change', () => navigateToDashboardPeriod(periodSelector.value));

    const periodValuePicker = document.getElementById('periodValuePicker');
    periodValuePicker?.addEventListener('change', () => navigateToDashboardPeriod(periodSelector.value, periodValuePicker.value));

</script>
@endpush
