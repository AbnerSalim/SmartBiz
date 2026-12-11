<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\Device;
use App\Models\EnergyRecord;
use App\Models\DeviceSetting;
use App\Models\MotionEvent;
use App\Models\RelayEvent;
use App\Models\User;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->device = Device::forceCreate([
            'device_name' => 'Dashboard Test Device',
            'device_code' => 'DASHBOARD-TEST',
            'token_hash' => hash('sha256', 'dashboard-test-token'),
            'is_online' => true,
            'bulb_wattage' => 10,
        ]);

        $this->deviceSetting = DeviceSetting::create([
            'device_id' => $this->device->id,
            'operating_mode' => 'AUTO',
            'motion_timeout_seconds' => 30,
            'electricity_rate' => 12.94,
        ]);

        $this->energyRecords = collect();

        for ($i = 0; $i < 10; $i++) {
            $this->energyRecords->push(EnergyRecord::create([
                'device_id' => $this->device->id,
                'record_date' => \Carbon\Carbon::parse('2026-12-01')->addDays($i)->format('Y-m-d'),
                'relay_on_seconds' => 3600,
                'energy_kwh' => 0.5,
                'estimated_cost' => 0.5 * 12.94,
            ]));
        }
    }

    public function test_energy_analytics_day_filter()
    {
        $response = $this->get('/energy-analytics?period=day&period_value=' . now()->format('Y-m-d'));

        $response->assertStatus(200);
        // Should show records for the selected day
        $response->assertSee('Energy Consumption History');
    }

    public function test_energy_analytics_month_filter()
    {
        $response = $this->get('/energy-analytics?period=month&period_value=2026-12');

        $response->assertStatus(200);
        // Should show records for December 2026
        $response->assertSee('Energy Consumption History');
    }

    public function test_energy_analytics_year_filter()
    {
        $response = $this->get('/energy-analytics?period=year&period_value=2026');

        $response->assertStatus(200);
        // Should show records for 2026
        $response->assertSee('Energy Consumption History');
    }

    public function test_energy_analytics_day_with_records()
    {
        $response = $this->get('/energy-analytics?period=day&period_value=2026-12-01');

        $response->assertStatus(200);
        // Should show energy usage for the selected day
        $response->assertSee('Estimated Energy Usage');
        $response->assertSee('Estimated Electricity Cost');
        $response->assertSee('data-period="day"', false)
            ->assertSee('Daily total for 2026-12-01', false)
            ->assertSee('0.500000 kWh', false)
            ->assertSee("data-values='[0.5]'", false);
    }

    public function test_energy_analytics_month_summary()
    {
        $response = $this->get('/energy-analytics?period=month&period_value=2026-12');

        $response->assertStatus(200);
        // Should show aggregated monthly summary
        $response->assertSee('Estimated Energy Usage');
        $response->assertSee('Estimated Electricity Cost');
        $response->assertSee('data-period="month"', false)
            ->assertSee('data-values=', false);
    }

    public function test_energy_analytics_year_summary()
    {
        $response = $this->get('/energy-analytics?period=year&period_value=2026');

        $response->assertStatus(200);
        // Should show aggregated yearly summary
        $response->assertSee('Estimated Energy Usage');
        $response->assertSee('Estimated Electricity Cost');
        $response->assertSee('data-period="year"', false)
            ->assertSee('data-values=', false);
    }

    public function test_dashboard_energy_today()
    {
        $response = $this->get('/dashboard');

        $response->assertStatus(200);
        // Dashboard should show today's energy usage
        $response->assertSee('Estimated Energy Usage');
    }

    public function test_dashboard_energy_summary_has_rate()
    {
        $response = $this->get('/dashboard');

        $response->assertStatus(200);
        // Should show the electricity rate from device settings
        $response->assertSee('12.94');
    }

    public function test_dashboard_defaults_to_day_period()
    {
        $response = $this->get('/dashboard');

        $response->assertStatus(200)
            ->assertSee('value="day" selected', false)
            ->assertSee('Today', false);
    }

    public function test_dashboard_accepts_month_period()
    {
        $response = $this->get('/dashboard?period=month&period_value=2026-12');

        $response->assertStatus(200)
            ->assertSee('value="month" selected', false)
            ->assertSee('This Month', false);
    }

    public function test_dashboard_day_chart_shows_daily_total_from_selected_record(): void
    {
        $response = $this->get('/dashboard?period=day&period_value=2026-12-01');

        $response->assertOk()
            ->assertSee('data-period="day"', false)
            ->assertSee('Daily total for 2026-12-01', false)
            ->assertSee('0.500000 kWh', false)
            ->assertSee("data-values='[0.5]'", false);
    }

    public function test_day_chart_shows_empty_state_when_selected_date_has_no_record(): void
    {
        $dashboard = $this->get('/dashboard?period=day&period_value=2026-12-20');
        $dashboard->assertOk()
            ->assertSee('No energy record is available for 2026-12-20.', false)
            ->assertDontSee('id="energyChart"', false);

        $analytics = $this->get('/energy-analytics?period=day&period_value=2026-12-20');
        $analytics->assertOk()
            ->assertSee('No energy record is available for 2026-12-20.', false)
            ->assertDontSee('id="energyChart"', false);
    }

    public function test_dashboard_status_returns_recent_esp32_activity_newest_first(): void
    {
        $this->device->update(['last_seen_at' => now()]);

        $motion = MotionEvent::create([
            'device_id' => $this->device->id,
            'motion_detected' => true,
            'detected_at' => now()->subSeconds(20),
            'data_origin' => 'esp32',
        ]);
        $relay = RelayEvent::create([
            'device_id' => $this->device->id,
            'is_on' => true,
            'changed_at' => now()->subSeconds(10),
            'data_origin' => 'esp32',
        ]);

        $response = $this->getJson('/dashboard/status')
            ->assertOk()
            ->assertJsonPath('device_status', 'Online')
            ->assertJsonPath('light_status', 'ON')
            ->assertJsonPath('motion_status', 'Motion Detected')
            ->assertJsonPath('activity.0.id', 'relay:' . $relay->id)
            ->assertJsonPath('activity.0.event', 'Relay state')
            ->assertJsonPath('activity.0.status', 'ON')
            ->assertJsonPath('activity.1.id', 'motion:' . $motion->id)
            ->assertJsonPath('activity.1.event', 'Motion sensor')
            ->assertJsonPath('activity.1.status', 'Motion detected');

        $activity = $response->json('activity');

        $this->assertCount(2, $activity);
        $this->assertSame(
            $activity,
            $this->getJson('/dashboard/status')->json('activity'),
            'Repeated status polling should return the same event identifiers without duplicating them.'
        );
    }
}
