<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\DeviceSetting;
use App\Models\EnergyRecord;
use App\Models\RelayEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class EnergyRecordGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_generation_is_idempotent(): void
    {
        $device = $this->createDevice(3000);

        $this->createRelayPair($device->id, '2026-12-10 10:00:00', '2026-12-10 11:00:00');

        Artisan::call('app:generate-energy-records');
        Artisan::call('app:generate-energy-records');

        $this->assertDatabaseCount('energy_records', 1);
        $this->assertDatabaseHas('energy_records', [
            'device_id' => $device->id,
            'record_date' => '2026-12-10',
            'relay_on_seconds' => 3600,
            'energy_kwh' => 3,
            'estimated_cost' => 37.5,
        ]);
    }

    public function test_missing_dates_do_not_create_zero_consumption_records(): void
    {
        $device = $this->createDevice(3000);

        $this->createRelayPair($device->id, '2026-12-10 10:00:00', '2026-12-10 11:00:00');

        Artisan::call('app:generate-energy-records');

        $this->assertDatabaseMissing('energy_records', [
            'device_id' => $device->id,
            'record_date' => '2026-12-11',
        ]);
        $this->assertDatabaseMissing('energy_records', [
            'device_id' => $device->id,
            'record_date' => '2026-12-09',
        ]);
    }

    public function test_incomplete_open_interval_is_not_assumed_to_have_energy(): void
    {
        $device = $this->createDevice(3000);

        RelayEvent::create([
            'device_id' => $device->id,
            'is_on' => false,
            'source' => 'automatic',
            'changed_at' => '2026-12-10 10:00:00',
            'data_origin' => 'esp32',
        ]);
        RelayEvent::create([
            'device_id' => $device->id,
            'is_on' => true,
            'source' => 'automatic',
            'changed_at' => '2026-12-10 11:00:00',
            'data_origin' => 'esp32',
        ]);

        Artisan::call('app:generate-energy-records');

        $this->assertDatabaseCount('energy_records', 0);
    }

    public function test_daily_scheduler_registers_energy_generation(): void
    {
        $schedule = $this->app->make(Schedule::class);

        $matchingEvents = collect($schedule->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'app:generate-energy-records'))
            ->values();

        $this->assertCount(1, $matchingEvents);
        $this->assertSame('5 0 * * *', $matchingEvents->first()->expression);
        $this->assertTrue($matchingEvents->first()->withoutOverlapping);
    }

    public function test_cross_midnight_interval_is_split_by_date(): void
    {
        $device = $this->createDevice(3000);

        RelayEvent::create([
            'device_id' => $device->id,
            'is_on' => false,
            'source' => 'automatic',
            'changed_at' => '2026-12-10 23:30:00',
            'data_origin' => 'esp32',
        ]);
        RelayEvent::create([
            'device_id' => $device->id,
            'is_on' => true,
            'source' => 'automatic',
            'changed_at' => '2026-12-10 23:45:00',
            'data_origin' => 'esp32',
        ]);
        RelayEvent::create([
            'device_id' => $device->id,
            'is_on' => false,
            'source' => 'automatic',
            'changed_at' => '2026-12-11 00:15:00',
            'data_origin' => 'esp32',
        ]);

        Artisan::call('app:generate-energy-records');

        $this->assertDatabaseHas('energy_records', [
            'device_id' => $device->id,
            'record_date' => '2026-12-10',
            'relay_on_seconds' => 900,
        ]);
        $this->assertDatabaseHas('energy_records', [
            'device_id' => $device->id,
            'record_date' => '2026-12-11',
            'relay_on_seconds' => 900,
        ]);
    }

    public function test_saved_electricity_rate_is_used_in_estimated_cost(): void
    {
        $device = $this->createDevice(3000, 20.00);

        $this->createRelayPair($device->id, '2026-12-10 10:00:00', '2026-12-10 11:00:00');

        Artisan::call('app:generate-energy-records');

        $this->assertDatabaseHas('energy_records', [
            'device_id' => $device->id,
            'record_date' => '2026-12-10',
            'relay_on_seconds' => 3600,
            'energy_kwh' => 3,
            'estimated_cost' => 60,
        ]);
    }

    private function createDevice(float $wattage, float $electricityRate = 12.50): Device
    {
        $device = Device::forceCreate([
            'device_name' => 'Energy Test Device',
            'device_code' => 'ENERGY-TEST',
            'token_hash' => hash('sha256', 'energy-test-token'),
            'is_online' => true,
            'bulb_wattage' => $wattage,
        ]);

        DeviceSetting::create([
            'device_id' => $device->id,
            'operating_mode' => 'AUTO',
            'motion_timeout_seconds' => 30,
            'electricity_rate' => $electricityRate,
        ]);

        return $device;
    }

    private function createRelayPair(int $deviceId, string $onAt, string $offAt): void
    {
        $onTime = $this->parseTime($onAt);

        RelayEvent::create([
            'device_id' => $deviceId,
            'is_on' => false,
            'source' => 'automatic',
            'changed_at' => $onTime->copy()->subHour(),
            'data_origin' => 'esp32',
        ]);
        RelayEvent::create([
            'device_id' => $deviceId,
            'is_on' => true,
            'source' => 'automatic',
            'changed_at' => $onAt,
            'data_origin' => 'esp32',
        ]);
        RelayEvent::create([
            'device_id' => $deviceId,
            'is_on' => false,
            'source' => 'automatic',
            'changed_at' => $offAt,
            'data_origin' => 'esp32',
        ]);
    }

    private function parseTime(string $value): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse($value);
    }
}
