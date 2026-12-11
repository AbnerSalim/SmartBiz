<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Device;
use App\Models\RelayEvent;
use App\Models\EnergyRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GenerateEnergyRecords extends Command
{
    protected $signature = 'app:generate-energy-records';

    protected $description = 'Generate daily estimated energy records from relay events';

    public function handle()
    {
        $devices = Device::with('deviceSetting')->get();

        foreach ($devices as $device) {

            $wattage = (float) $device->bulb_wattage;
            $savedRate = (float) ($device->deviceSetting?->electricity_rate ?? 0);
            $rate = $savedRate > 0 ? $savedRate : 12.94;

            $events = RelayEvent::where('device_id', $device->id)
                ->orderBy('changed_at')
                ->orderBy('id')
                ->get();

            $onStartedAt = null;
            $hasObservedOff = false;
            $dailySeconds = [];

            foreach ($events as $event) {

                $eventTime = Carbon::parse($event->changed_at);

                if ($event->is_on) {

                    // Only count ON events after a known OFF state.
                    if ($hasObservedOff && $onStartedAt === null) {
                        $onStartedAt = $eventTime;
                    }

                } else {

                    // An OFF event establishes a known OFF state.
                    $hasObservedOff = true;

                    if ($onStartedAt !== null) {

                        $cursor = $onStartedAt->copy();
                        $end = $eventTime->copy();

                        while ($cursor->lt($end)) {

                            $midnight = $cursor->copy()
                                ->startOfDay()
                                ->addDay();

                            $segmentEnd = $end->lt($midnight)
                                ? $end->copy()
                                : $midnight;

                            $seconds = $cursor->diffInSeconds($segmentEnd);

                            $date = $cursor->toDateString();

                            $dailySeconds[$date] =
                                ($dailySeconds[$date] ?? 0) + $seconds;

                            $cursor = $segmentEnd;
                        }

                        $onStartedAt = null;
                    }
                }
            }

            DB::transaction(function () use ($device, $wattage, $rate, $dailySeconds) {
                foreach ($dailySeconds as $date => $seconds) {
                    $energyKwh = ($wattage * $seconds) / 3600000;
                    $estimatedCost = $energyKwh * $rate;

                    $existing = DB::table('energy_records')
                        ->where('device_id', $device->id)
                        ->where('record_date', $date)
                        ->first();

                    $values = [
                        'relay_on_seconds' => $seconds,
                        'energy_kwh' => round($energyKwh, 6),
                        'estimated_cost' => round($estimatedCost, 4),
                        'updated_at' => now(),
                    ];

                    if ($existing) {
                        DB::table('energy_records')
                            ->where('id', $existing->id)
                            ->update($values);
                    } else {
                        DB::table('energy_records')->insert([
                            'device_id' => $device->id,
                            'record_date' => $date,
                            ...$values,
                            'created_at' => now(),
                        ]);
                    }
                }
            });

            $this->info("Processed device: {$device->device_name}");
            $this->info("Updated evidence-backed daily records: " . count($dailySeconds));
        }

        $this->info('Energy record generation completed.');

        return self::SUCCESS;
    }
}
