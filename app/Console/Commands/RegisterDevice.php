<?php
namespace App\Console\Commands;

use App\Models\Device;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RegisterDevice extends Command
{
    protected $signature = 'device:register';

    protected $description = 'Register a new ESP32 device';

    public function handle(): int
    {
        $deviceName = 'Smart Lighting Prototype';
        $deviceCode = 'ESP32-LIGHT-001';

        if (Device::where('device_code', $deviceCode)->exists()) {
            $this->error('Device code already exists.');
            return self::FAILURE;
        }

        $plainToken = Str::random(64);

        $device = new Device();

        $device->device_name = $deviceName;
        $device->device_code = $deviceCode;
        $device->token_hash = hash('sha256', $plainToken);
        $device->is_online = false;
        $device->bulb_wattage = 5.00;

        $device->save();

        $this->info('Device registered successfully!');
        $this->line('Device ID: ' . $device->id);
        $this->line('Device Code: ' . $device->device_code);

        $this->newLine();
        $this->warn('SAVE THIS TOKEN. It will not be displayed again.');
        $this->line($plainToken);

        return self::SUCCESS;
    }
}
