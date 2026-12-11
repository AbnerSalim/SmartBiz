
@extends('layouts.app')

@section('title', 'Energy Analytics')
@section('heading', 'Energy Analytics')

@section('content')

<div class="dashboard-section">
    <div class="mb-5"><h3 class="section-heading">Energy consumption history</h3><p class="mt-1 text-sm text-slate-500">Explore recorded usage and estimated cost by period.</p></div>

    <!-- Period Selector -->
    <div class="mb-5 grid grid-cols-1 gap-4 rounded-lg bg-slate-50 p-4 sm:grid-cols-3">
        <label class="text-sm font-medium text-slate-600">Period<select id="periodFilter" class="field-control mt-1">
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
            <label class="text-sm font-medium text-slate-600 sm:col-span-2">Month<input type="month" id="periodValuePicker" class="field-control mt-1" value="{{ $monthPickerValue }}"></label>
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

    @if($device && $device->energyRecords->isNotEmpty())
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="border-b text-slate-500">
                    <tr>
                        <th class="py-3">Date</th>
                        <th class="py-3">ON Duration</th>
                        <th class="py-3">Energy (kWh)</th>
                        <th class="py-3">Estimated Cost</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach($device->energyRecords as $record)
                        <tr class="border-b">
                            <td class="py-3">
                                {{ $record->record_date->format('M d, Y') }}
                            </td>
                            <td class="py-3">
                                {{ gmdate('H:i:s', $record->relay_on_seconds) }}
                            </td>
                            <td class="py-3">
                                {{ number_format($record->energy_kwh, 6) }}
                            </td>
                            <td class="py-3">
                                &#8369;{{ number_format($record->estimated_cost, 4) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-5">
            <div class="dashboard-card">
                <p class="text-slate-500 text-sm">Estimated Energy Usage</p>
                <h3 class="text-2xl font-bold mt-2">
                    {{ number_format($estimatedEnergyUsage, 6) }} kWh
                </h3>
                <p class="text-sm text-slate-400">
                    {{ $period === 'day' ? 'Selected date: ' . $periodValue : ($period === 'month' ? 'This Month' : 'This Year') }}
                </p>
            </div>

            <div class="dashboard-card">
                <p class="text-slate-500 text-sm">Estimated Electricity Cost</p>
                <h3 class="text-2xl font-bold mt-2">
                    &#8369;{{ number_format($estimatedCost, 4) }}
                </h3>
                <p class="text-sm text-slate-400">
                    Based on rate: &#8369;{{ number_format($electricityRate, 4) }} / kWh
                </p>
            </div>
        </div>
    @endif

    @php
        $chartRecords = ($device?->energyRecords ?? collect())->sortBy('record_date')->values();
        $chartLabels = $chartRecords->map(fn ($record) => $record->record_date->format('M d'))->values();
        $chartValues = $chartRecords->map(fn ($record) => (float) $record->energy_kwh)->values();
    @endphp

    <section class="mt-7 border-t border-slate-200 pt-6">
        <h3 class="section-heading mb-4">Energy Consumption</h3>
        @if($chartRecords->isNotEmpty())
            @if($period === 'day')
                <p class="mb-4 text-sm text-slate-600">Daily total for {{ $periodValue }}: <strong class="text-slate-900">{{ number_format($estimatedEnergyUsage, 6) }} kWh</strong></p>
            @endif
            <canvas
                id="energyChart"
                data-period="{{ $period }}"
                data-labels='@json($chartLabels)'
                data-values='@json($chartValues)'
            ></canvas>
        @else
            <div class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-8 text-center text-sm text-slate-600">
                No energy record is available for {{ $period === 'day' ? $periodValue : 'the selected period' }}.
            </div>
        @endif
    </section>
</div>

<script>
    function navigateToPeriod(period, periodValue = '') {
        const query = new URLSearchParams({ period });
        if (periodValue) query.set('period_value', periodValue);
        window.location.href = '/energy-analytics?' + query.toString();
    }

    const periodFilter = document.getElementById('periodFilter');
    periodFilter.addEventListener('change', () => navigateToPeriod(periodFilter.value));

    const periodValuePicker = document.getElementById('periodValuePicker');
    periodValuePicker?.addEventListener('change', () => navigateToPeriod(periodFilter.value, periodValuePicker.value));
</script>

@endsection
