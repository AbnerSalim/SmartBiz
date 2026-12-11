<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    private string $deviceToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deviceToken = 'settings-test-device-token';
        Device::forceCreate([
            'device_name' => 'Settings Test Device',
            'device_code' => 'SETTINGS-DEVICE',
            'token_hash' => hash('sha256', $this->deviceToken),
            'is_online' => true,
            'bulb_wattage' => 10,
        ]);
    }

    public function test_settings_page_shows_defaults_when_no_settings_exist(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/settings')
            ->assertOk()
            ->assertSee('12.9400')
            ->assertSee('30');
    }

    public function test_authenticated_user_can_update_and_retrieve_both_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/settings', [
                'electricity_rate' => '15.75',
                'motion_timeout_seconds' => 45,
            ])
            ->assertRedirect('/settings')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('device_settings', [
            'device_id' => Device::first()->id,
            'electricity_rate' => '15.7500',
            'motion_timeout_seconds' => 45,
        ]);

        $this->actingAs($user)
            ->get('/settings')
            ->assertOk()
            ->assertSee('15.7500')
            ->assertSee('45');

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('15.7500');
    }

    public function test_invalid_settings_values_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/settings', [
                'electricity_rate' => '0',
                'motion_timeout_seconds' => 0,
            ])
            ->assertSessionHasErrors([
                'electricity_rate',
                'motion_timeout_seconds',
            ]);

        $this->assertDatabaseCount('device_settings', 0);

        $this->actingAs(User::factory()->create())
            ->post('/settings', [
                'electricity_rate' => 'text',
                'motion_timeout_seconds' => 86401,
            ])
            ->assertSessionHasErrors([
                'electricity_rate',
                'motion_timeout_seconds',
            ]);
    }

    public function test_esp32_settings_endpoint_delivers_updated_timeout_and_rate(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/settings', [
                'electricity_rate' => '18.25',
                'motion_timeout_seconds' => 60,
            ])
            ->assertRedirect('/settings');

        $this->getJson('/api/device/settings', [
            'Authorization' => 'Bearer '.$this->deviceToken,
            'Accept' => 'application/json',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('settings.motion_timeout_seconds', 60)
            ->assertJsonPath('settings.electricity_rate', '18.2500');
    }

    public function test_guest_cannot_update_system_settings(): void
    {
        $this->post('/settings', [
            'electricity_rate' => '15.75',
            'motion_timeout_seconds' => 45,
        ])
            ->assertRedirect('/login');

        $this->assertDatabaseCount('device_settings', 0);
    }
}
