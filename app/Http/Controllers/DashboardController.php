<?php

namespace App\Http\Controllers;

use App\Models\AiPrediction;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\EnergyRecord;
use App\Models\DeviceSetting;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $device = Device::with([
            'deviceSetting',
            'motionEvents' => function ($query) {
                $query->where('data_origin', 'esp32')
                    ->latest('detected_at')
                    ->limit(10);
            },
            'relayEvents' => function ($query) {
                $query->where('data_origin', 'esp32')
                ->latest('changed_at')
                ->limit(10);
            },
            'energyRecords' => function ($query) {
                $query->orderBy('record_date')
                    ->limit(30);
            },
        ])->first();

        $latestMotion = $device?->motionEvents->first();
        $latestRelay = $device?->relayEvents->first();

        $isOnline = $device
            && $device->last_seen_at
            && $device->last_seen_at->gt(now()->subMinutes(2));

        $motionTimeout = $device?->deviceSetting?->motion_timeout_seconds ?? 30;

        $motionActive = $latestMotion
            && $latestMotion->motion_detected
            && $latestMotion->detected_at->gt(
                now()->subSeconds($motionTimeout)
            );

        $today = now()->toDateString();

        $todayEnergy = $device?->energyRecords
            ->first(function ($record) use ($today) {
                return $record->record_date->toDateString() === $today;
            });

        $savedElectricityRate = (float) ($device?->deviceSetting?->electricity_rate ?? 0);
        $electricityRate = $savedElectricityRate > 0
            ? $savedElectricityRate
            : 12.94;

        $period = $request->string('period')->toString();
        if (! in_array($period, ['day', 'month', 'year'], true)) {
            $period = 'day';
        }

        $periodValue = match ($period) {
            'month' => $request->input('period_value', now()->format('Y-m')),
            'year' => $request->input('period_value', now()->format('Y')),
            default => $request->input('period_value', now()->format('Y-m-d')),
        };

        $periodRecords = collect();

        if ($device) {
            $periodQuery = EnergyRecord::where('device_id', $device->id)
                ->orderBy('record_date');

            $periodRecords = match ($period) {
                'month' => (function () use ($periodQuery, $periodValue) {
                    $parts = explode('-', (string) $periodValue);
                    if (count($parts) !== 2) {
                        return collect();
                    }

                    return $periodQuery
                        ->whereYear('record_date', (int) $parts[0])
                        ->whereMonth('record_date', (int) $parts[1])
                        ->get();
                })(),
                'year' => $periodQuery
                    ->whereYear('record_date', (int) $periodValue)
                    ->get(),
                default => $periodQuery
                    ->whereDate('record_date', (string) $periodValue)
                    ->get(),
            };
        }

        $periodRecords = $periodRecords->sortBy(fn ($record) => $record->record_date)->values();
        $estimatedEnergyUsage = (float) $periodRecords->sum('energy_kwh');
        $estimatedCost = $estimatedEnergyUsage * $electricityRate;

        $latestAiPrediction = AiPrediction::query()
            ->latest('requested_at')
            ->latest('id')
            ->first();

        $recentAiPredictions = AiPrediction::query()
            ->latest('requested_at')
            ->latest('id')
            ->limit(10)
            ->get();

        return view('dashboard.index', [
            'device' => $device,
            'isOnline' => $isOnline,
            'isLightOn' => (bool) ($latestRelay?->is_on ?? false),
            'motionActive' => (bool) $motionActive,
            'latestMotion' => $latestMotion,
            'latestRelay' => $latestRelay,
            'recentMotions' => $device?->motionEvents ?? collect(),
            'recentRelays' => $device?->relayEvents ?? collect(),
            'operatingMode' => $device?->deviceSetting?->operating_mode ?? 'AUTO',
            'todayEnergy' => (float) ($todayEnergy?->energy_kwh ?? 0),
            'todayCost' => (float) ($todayEnergy?->estimated_cost ?? 0),
            'electricityRate' => $electricityRate,
            'period' => $period,
            'periodValue' => $periodValue,
            'estimatedEnergyUsage' => $estimatedEnergyUsage,
            'estimatedCost' => $estimatedCost,
            'energyLabels' => $periodRecords
                ->map(fn ($record) => $record->record_date->format('M d'))
                ->values(),
            'energyValues' => $periodRecords
                ->map(fn ($record) => (float) $record->energy_kwh)
                ->values(),
            'latestAiPrediction' => $latestAiPrediction,
            'recentAiPredictions' => $recentAiPredictions,
        ]);
    }

    // Create a lighting command for the ESP32.
    public function controlLight(Request $request)
    {
        $validated = $request->validate([
            'state' => ['required', 'in:ON,OFF'],
        ]);

        $device = Device::firstOrFail();

        DeviceCommand::create([
            'device_id' => $device->id,
            'requested_by' => auth()->id(),
            'command' => $validated['state'] === 'ON'
                ? 'LIGHT_ON'
                : 'LIGHT_OFF',
            'status' => 'pending',
            'issued_at' => now(),
        ]);

        return redirect()
            ->route('dashboard')
            ->with('success', 'Lighting command successfully queued.');
    }

    // Update the operating mode.
    public function updateMode(Request $request)
    {
        $validated = $request->validate([
            'operating_mode' => [
                'required',
                'in:AUTO,MANUAL,SCHEDULE',
            ],
        ]);

        $device = Device::firstOrFail();

        DeviceSetting::updateOrCreate(
            ['device_id' => $device->id],
            ['operating_mode' => $validated['operating_mode']]
        );

        return redirect()
            ->route('dashboard')
            ->with('success', 'Operating mode successfully updated.');
    }


    // Save the daily lighting schedule.
    public function saveSchedule(Request $request)
    {
        $validated = $request->validate([
            'schedule_on' => ['required', 'date_format:H:i'],
            'schedule_off' => ['required', 'date_format:H:i'],
        ]);

        if ($validated['schedule_on'] === $validated['schedule_off']) {
            return redirect()
                ->route('dashboard')
                ->withErrors([
                    'schedule_on' => 'ON and OFF times cannot be the same.',
                ]);
        }

        $device = Device::firstOrFail();

        DeviceSetting::updateOrCreate(
            ['device_id' => $device->id],
            [
                'schedule_on' => $validated['schedule_on'],
                'schedule_off' => $validated['schedule_off'],
            ]
        );

        return redirect()
            ->route('dashboard')
            ->with('success', 'Daily lighting schedule saved successfully.');
    }

        public function status()
    {
        $device = Device::with('deviceSetting')->first();

        if (!$device) {
            return response()->json([
                'device_status' => 'Offline',
                'light_status' => 'OFF',
                'motion_status' => 'No Motion',
                'operating_mode' => 'AUTO',
                'activity' => [],
            ]);
        }

        // Fetch the recent activity window in the same two event queries used for
        // current status, so polling does not add extra database round trips.
        $recentMotions = $device->motionEvents()
            ->where('data_origin', 'esp32')
            ->orderByDesc('detected_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $recentRelays = $device->relayEvents()
            ->where('data_origin', 'esp32')
            ->orderByDesc('changed_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $latestMotion = $recentMotions->first();
        $latestRelay = $recentRelays->first();

        $motionTimeout = $device->deviceSetting?->motion_timeout_seconds ?? 30;

        $isOnline = $device->last_seen_at
            && $device->last_seen_at->gt(now()->subMinutes(2));

        $motionActive = $latestMotion
            && $latestMotion->motion_detected
            && $latestMotion->detected_at->gt(
                now()->subSeconds($motionTimeout)
            );

        $activity = $recentRelays
            ->map(fn ($event) => [
                'id' => 'relay:' . $event->id,
                'sort_time' => $event->changed_at?->timestamp ?? 0,
                'time' => $event->changed_at?->format('M d, Y h:i A') ?? 'Unavailable',
                'event' => 'Relay state',
                'status' => $event->is_on ? 'ON' : 'OFF',
                'active' => (bool) $event->is_on,
            ])
            ->concat($recentMotions->map(fn ($event) => [
                'id' => 'motion:' . $event->id,
                'sort_time' => $event->detected_at?->timestamp ?? 0,
                'time' => $event->detected_at?->format('M d, Y h:i A') ?? 'Unavailable',
                'event' => 'Motion sensor',
                'status' => $event->motion_detected ? 'Motion detected' : 'No motion',
                'active' => (bool) $event->motion_detected,
            ]))
            ->sortByDesc('sort_time')
            ->take(10)
            ->map(fn ($event) => collect($event)->except('sort_time')->all())
            ->values();

        return response()->json([
            'device_status' => $isOnline ? 'Online' : 'Offline',
            'light_status' => ($latestRelay?->is_on ?? false) ? 'ON' : 'OFF',
            'motion_status' => $motionActive ? 'Motion Detected' : 'No Motion',
            'operating_mode' => $device->deviceSetting?->operating_mode ?? 'AUTO',
            'activity' => $activity,
        ]);
    }


    public function saveSystemSettings(Request $request)
    {
        $validated = $request->validate([
            'electricity_rate' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'motion_timeout_seconds' => ['required', 'integer', 'min:1', 'max:86400'],
        ]);

        $device = Device::firstOrFail();

        DeviceSetting::updateOrCreate(
            ['device_id' => $device->id],
            [
                'electricity_rate' => (float) $validated['electricity_rate'],
                'motion_timeout_seconds' => (int) $validated['motion_timeout_seconds'],
            ]
        );

        return redirect()
            ->route('settings')
            ->with('success', 'System settings saved successfully.');
    }

    public function deviceManagement()
    {
        $device = Device::with('deviceSetting')->first();

        return view('pages.device-management', compact('device'));
    }

    public function energyAnalytics(Request $request)
    {
        $period = $request->string('period')->toString();
        if (! in_array($period, ['day', 'month', 'year'], true)) {
            $period = 'day';
        }

        $periodValue = match ($period) {
            'month' => $request->input('period_value', now()->format('Y-m')),
            'year' => $request->input('period_value', now()->format('Y')),
            default => $request->input('period_value', now()->format('Y-m-d')),
        };

        $device = Device::with('deviceSetting')->first();

        $query = $device
            ? EnergyRecord::where('device_id', $device->id)->orderByDesc('record_date')
            : EnergyRecord::whereRaw('1 = 0');

        $records = match ($period) {
            'month' => (function () use ($query, $periodValue) {
                $parts = explode('-', (string) $periodValue);

                return count($parts) === 2
                    ? $query->whereYear('record_date', (int) $parts[0])
                        ->whereMonth('record_date', (int) $parts[1])
                        ->get()
                    : collect();
            })(),
            'year' => $query
                ->whereYear('record_date', (int) $periodValue)
                ->get(),
            default => $query
                ->whereDate('record_date', (string) $periodValue)
                ->get(),
        };

        $savedElectricityRate = (float) ($device?->deviceSetting?->electricity_rate ?? 0);
        $electricityRate = $savedElectricityRate > 0
            ? $savedElectricityRate
            : 12.94;

        $estimatedEnergyUsage = (float) $records->sum('energy_kwh');
        $estimatedCost = $estimatedEnergyUsage * $electricityRate;

        if ($device) {
            $device->setRelation('energyRecords', $records);
        }

        return view('pages.energy-analytics', [
            'device' => $device,
            'estimatedEnergyUsage' => $estimatedEnergyUsage,
            'estimatedCost' => $estimatedCost,
            'electricityRate' => $electricityRate,
            'period' => $period,
            'periodValue' => $periodValue,
        ]);
    }

    public function motionHistory()
    {
        $device = Device::with([
            'motionEvents' => function ($query) {
            $query->where('data_origin', 'esp32')
                ->latest('detected_at')
                ->limit(100);
            },
        ])->first();

        return view('pages.motion-history', compact('device'));
    }

    public function settings()
    {
        $device = Device::with('deviceSetting')->first();

        return view('pages.settings', compact('device'));
    }


}
