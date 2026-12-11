<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\LightingEpisode;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeviceEventIngestionTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = 'test-device-token';
        Device::forceCreate([
            'device_name' => 'Test lighting device',
            'device_code' => 'TEST-DEVICE',
            'token_hash' => hash('sha256', $this->token),
            'is_online' => true,
            'bulb_wattage' => 3,
        ]);
    }

    public function test_settings_endpoint_returns_device_settings_and_creates_defaults_when_missing(): void
    {
        $this->withToken($this->token)
            ->getJson('/api/device/settings')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('settings.operating_mode', 'AUTO')
            ->assertJsonPath('settings.motion_timeout_seconds', 30);

        $this->assertDatabaseHas('device_settings', [
            'device_id' => Device::first()->id,
            'operating_mode' => 'AUTO',
            'motion_timeout_seconds' => 30,
        ]);
    }

    public function test_motion_event_retry_is_idempotent_and_preserves_receipt_and_episode_metadata(): void
    {
        $payload = [
            'event_uuid' => '11111111-1111-4111-8111-111111111111',
            'episode_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'motion_detected' => true,
            'operating_mode' => 'AUTO',
            'motion_timeout_seconds' => 30,
            'event_sequence' => 1,
            'device_session_id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        ];

        $this->postDeviceJson('/api/device/motion', $payload)
            ->assertCreated()
            ->assertJsonPath('duplicate', false);

        $this->postDeviceJson('/api/device/motion', $payload)
            ->assertOk()
            ->assertJsonPath('event_uuid', $payload['event_uuid'])
            ->assertJsonPath('duplicate', true);

        $this->assertDatabaseCount('motion_events', 1);
        $this->assertDatabaseHas('motion_events', [
            'event_uuid' => $payload['event_uuid'],
            'episode_id' => $payload['episode_id'],
            'device_session_id' => $payload['device_session_id'],
            'event_sequence' => 1,
            'operating_mode' => 'AUTO',
            'motion_timeout_seconds' => 30,
            'device_event_at' => null,
        ]);

        $this->assertNotNull(
            DB::table('motion_events')->value('received_at')
        );
    }

    public function test_reusing_an_event_identifier_with_a_different_payload_is_rejected(): void
    {
        $payload = [
            'event_uuid' => '22222222-2222-4222-8222-222222222222',
            'motion_detected' => true,
        ];

        $this->postDeviceJson('/api/device/motion', $payload)->assertCreated();
        $this->postDeviceJson('/api/device/motion', [
            ...$payload,
            'motion_detected' => false,
        ])->assertStatus(409);

        $this->assertDatabaseCount('motion_events', 1);
        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => $payload['event_uuid'],
            'is_on' => true,
        ])->assertStatus(409);
        $this->assertDatabaseCount('relay_events', 0);
    }

    public function test_multiple_motion_events_can_share_the_automatic_episode_identifier(): void
    {
        $episodeId = '12121212-1212-4212-8212-121212121212';
        $sessionId = '13131313-1313-4313-8313-131313131313';

        foreach ([
            ['uuid' => '14141414-1414-4414-8414-141414141414', 'sequence' => 1, 'state' => true],
            ['uuid' => '15151515-1515-4515-8515-151515151515', 'sequence' => 2, 'state' => false],
            ['uuid' => '16161616-1616-4616-8616-161616161616', 'sequence' => 3, 'state' => true],
        ] as $motion) {
            $this->postDeviceJson('/api/device/motion', [
                'event_uuid' => $motion['uuid'],
                'episode_id' => $episodeId,
                'device_session_id' => $sessionId,
                'event_sequence' => $motion['sequence'],
                'motion_detected' => $motion['state'],
                'operating_mode' => 'AUTO',
                'motion_timeout_seconds' => 30,
            ])->assertCreated();
        }

        $this->assertDatabaseCount('motion_events', 3);
        $this->assertSame(
            3,
            DB::table('motion_events')->where('episode_id', $episodeId)->count()
        );
    }

    public function test_relay_episode_uses_one_client_episode_id_and_records_closing_transition(): void
    {
        $episodeId = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        $sessionId = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';

        $onPayload = [
            'event_uuid' => '33333333-3333-4333-8333-333333333333',
            'episode_id' => $episodeId,
            'device_session_id' => $sessionId,
            'event_sequence' => 10,
            'device_event_at' => '2026-12-10T07:00:00Z',
            'timestamp_sync_status' => 'synchronized',
            'operating_mode' => 'AUTO',
            'motion_timeout_seconds' => 30,
            'is_on' => true,
            'source' => 'automatic',
        ];
        $offPayload = [
            ...$onPayload,
            'event_uuid' => '44444444-4444-4444-8444-444444444444',
            'event_sequence' => 11,
            'device_event_at' => '2026-12-10T07:02:00Z',
            'is_on' => false,
        ];

        $this->postDeviceJson('/api/device/relay', $onPayload)->assertOk();
        $duplicateResponse = $this->postDeviceJson('/api/device/relay', $onPayload);
        $this->assertSame(
            200,
            $duplicateResponse->getStatusCode(),
            json_encode($duplicateResponse->json())
        );
        $duplicateResponse
            ->assertJsonPath('event_uuid', $onPayload['event_uuid'])
            ->assertJsonPath('duplicate', true);
        $this->postDeviceJson('/api/device/relay', $offPayload)->assertOk();

        $this->assertDatabaseCount('relay_events', 2);
        $this->assertDatabaseHas('relay_events', [
            'event_uuid' => $onPayload['event_uuid'],
            'episode_id' => $episodeId,
            'is_on' => true,
            'source' => 'automatic',
            'operating_mode' => 'AUTO',
            'motion_timeout_seconds' => 30,
            'timestamp_sync_status' => 'synchronized',
        ]);
        $this->assertDatabaseHas('relay_events', [
            'event_uuid' => $offPayload['event_uuid'],
            'episode_id' => $episodeId,
            'is_on' => false,
            'source' => 'automatic',
        ]);

        $this->assertDatabaseHas('lighting_episodes', [
            'episode_id' => $episodeId,
            'device_id' => Device::first()->id,
            'status' => 'completed',
            'metadata_status' => 'consistent',
            'started_event_uuid' => $onPayload['event_uuid'],
            'completed_event_uuid' => $offPayload['event_uuid'],
        ]);
    }

    public function test_a_new_automatic_on_cycle_gets_a_distinct_lifecycle_record(): void
    {
        $sessionId = '25252525-2525-4525-8525-252525252525';
        $episodeIds = [
            '26262626-2626-4626-8626-262626262626',
            '27272727-2727-4727-8727-272727272727',
        ];

        foreach ($episodeIds as $index => $episodeId) {
            $sequence = $index * 2 + 1;
            $this->postDeviceJson('/api/device/relay', [
                'event_uuid' => sprintf('28282828-2828-4828-8828-%012d', $sequence),
                'episode_id' => $episodeId,
                'device_session_id' => $sessionId,
                'event_sequence' => $sequence,
                'is_on' => true,
                'source' => 'automatic',
                'operating_mode' => 'AUTO',
                'motion_timeout_seconds' => 30,
            ])->assertOk();
            $this->postDeviceJson('/api/device/relay', [
                'event_uuid' => sprintf('29292929-2929-4929-8929-%012d', $sequence + 1),
                'episode_id' => $episodeId,
                'device_session_id' => $sessionId,
                'event_sequence' => $sequence + 1,
                'is_on' => false,
                'source' => 'automatic',
                'operating_mode' => 'AUTO',
                'motion_timeout_seconds' => 30,
            ])->assertOk();
        }

        $this->assertSame(
            2,
            LightingEpisode::whereIn('episode_id', $episodeIds)
                ->where('status', 'completed')
                ->count()
        );
        $this->assertDatabaseCount('relay_events', 4);
    }

    public function test_episode_with_mode_or_timeout_change_is_marked_incomplete(): void
    {
        $episodeId = '30303030-3030-4030-8030-303030303030';
        $shared = [
            'episode_id' => $episodeId,
            'source' => 'automatic',
            'operating_mode' => 'AUTO',
            'motion_timeout_seconds' => 30,
        ];

        $this->postDeviceJson('/api/device/relay', [
            ...$shared,
            'event_uuid' => '31313131-3131-4131-8131-313131313131',
            'is_on' => true,
        ])->assertOk();
        $this->postDeviceJson('/api/device/relay', [
            ...$shared,
            'event_uuid' => '32323232-3232-4232-8232-323232323232',
            'operating_mode' => 'MANUAL',
            'motion_timeout_seconds' => 45,
            'is_on' => false,
        ])->assertOk();

        $this->assertDatabaseHas('lighting_episodes', [
            'episode_id' => $episodeId,
            'status' => 'incomplete',
            'metadata_status' => 'inconsistent',
        ]);
        $this->assertStringContainsString(
            'operating_mode_changed_during_episode',
            LightingEpisode::findOrFail($episodeId)->metadata_reason
        );
        $this->assertStringContainsString(
            'motion_timeout_seconds_changed_during_episode',
            LightingEpisode::findOrFail($episodeId)->metadata_reason
        );
    }

    public function test_off_without_a_matching_episode_start_is_recorded_as_incomplete(): void
    {
        $episodeId = '33333333-3333-4333-8333-333333333333';
        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '34343434-3434-4434-8434-343434343434',
            'episode_id' => $episodeId,
            'is_on' => false,
            'source' => 'automatic',
        ])->assertOk();

        $this->assertDatabaseHas('lighting_episodes', [
            'episode_id' => $episodeId,
            'status' => 'incomplete',
            'metadata_status' => 'unknown',
        ]);
        $this->assertStringContainsString(
            'relay_event_order_unavailable',
            LightingEpisode::findOrFail($episodeId)->metadata_reason
        );
    }

    public function test_manual_and_scheduled_lifecycle_records_remain_distinguishable(): void
    {
        $manualId = '35353535-3535-4535-8535-353535353535';
        $scheduleId = '36363636-3636-4636-8636-363636363636';
        $sessionId = '52525252-5252-4252-8252-525252525252';

        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '37373737-3737-4737-8737-373737373737',
            'episode_id' => $manualId,
            'device_session_id' => $sessionId,
            'event_sequence' => 1,
            'is_on' => true,
            'source' => 'manual',
            'operating_mode' => 'MANUAL',
            'motion_timeout_seconds' => 30,
        ])->assertOk();
        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '38383838-3838-4838-8838-383838383838',
            'episode_id' => $manualId,
            'device_session_id' => $sessionId,
            'event_sequence' => 2,
            'is_on' => false,
            'source' => 'manual',
            'operating_mode' => 'MANUAL',
            'motion_timeout_seconds' => 30,
        ])->assertOk();
        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '43434343-4343-4343-8343-434343434343',
            'episode_id' => $scheduleId,
            'device_session_id' => $sessionId,
            'event_sequence' => 3,
            'is_on' => true,
            'source' => 'schedule',
            'operating_mode' => 'SCHEDULE',
            'motion_timeout_seconds' => 30,
        ])->assertOk();
        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '44444444-4444-4444-8444-444444444444',
            'episode_id' => $scheduleId,
            'device_session_id' => $sessionId,
            'event_sequence' => 4,
            'is_on' => false,
            'source' => 'schedule',
            'operating_mode' => 'SCHEDULE',
            'motion_timeout_seconds' => 30,
        ])->assertOk();

        $this->assertDatabaseHas('lighting_episodes', [
            'episode_id' => $manualId,
            'source' => 'manual',
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('lighting_episodes', [
            'episode_id' => $scheduleId,
            'source' => 'schedule',
            'status' => 'completed',
        ]);
    }

    public function test_episode_mismatch_checks_only_compare_ordered_relay_events(): void
    {
        $sessionId = '54545454-5454-4454-8454-545454545454';
        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '55555555-5555-4555-8555-555555555551',
            'episode_id' => '56565656-5656-4656-8656-565656565656',
            'device_session_id' => $sessionId,
            'event_sequence' => 3,
            'is_on' => true,
        ])->assertOk();
        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '55555555-5555-4555-8555-555555555552',
            'episode_id' => '57575757-5757-4757-8757-575757575757',
            'device_session_id' => $sessionId,
            'event_sequence' => 4,
            'is_on' => false,
        ])->assertOk();

        $this->assertDatabaseHas('lighting_episodes', [
            'episode_id' => '56565656-5656-4656-8656-565656565656',
            'status' => 'incomplete',
            'metadata_status' => 'inconsistent',
        ]);
        $this->assertStringContainsString(
            'relay_off_used_a_different_episode_id',
            LightingEpisode::findOrFail('56565656-5656-4656-8656-565656565656')->metadata_reason
        );

        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '55555555-5555-4555-8555-555555555553',
            'episode_id' => '58585858-5858-4858-8858-585858585858',
            'device_session_id' => $sessionId,
            'event_sequence' => 6,
            'is_on' => true,
        ])->assertOk();
        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '55555555-5555-4555-8555-555555555554',
            'episode_id' => '59595959-5959-4959-8959-595959595959',
            'device_session_id' => $sessionId,
            'event_sequence' => 5,
            'is_on' => false,
        ])->assertOk();

        $this->assertDatabaseHas('lighting_episodes', [
            'episode_id' => '58585858-5858-4858-8858-585858585858',
            'status' => 'active',
        ]);
    }

    public function test_closed_episode_accepts_late_motion_and_duplicate_retry_is_idempotent(): void
    {
        $episodeId = '39393939-3939-4939-8939-393939393939';
        $onPayload = [
            'event_uuid' => '40404040-4040-4040-8040-404040404040',
            'episode_id' => $episodeId,
            'device_session_id' => '53535353-5353-4353-8353-535353535353',
            'event_sequence' => 1,
            'is_on' => true,
            'source' => 'automatic',
            'operating_mode' => 'AUTO',
            'motion_timeout_seconds' => 30,
        ];
        $this->postDeviceJson('/api/device/relay', $onPayload)->assertOk();
        $offPayload = [
            ...$onPayload,
            'event_uuid' => '41414141-4141-4141-8141-414141414141',
            'event_sequence' => 2,
            'is_on' => false,
        ];
        $this->postDeviceJson('/api/device/relay', $offPayload)->assertOk();

        $this->postDeviceJson('/api/device/relay', $onPayload)
            ->assertOk()
            ->assertJsonPath('duplicate', true);
        $this->postDeviceJson('/api/device/motion', [
            'event_uuid' => '42424242-4242-4242-8242-424242424242',
            'episode_id' => $episodeId,
            'motion_detected' => true,
        ])->assertCreated();

        $this->assertDatabaseCount('relay_events', 2);
        $this->assertDatabaseCount('motion_events', 1);
    }

    public function test_manual_and_scheduled_transitions_keep_their_distinct_sources(): void
    {
        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '55555555-5555-4555-8555-555555555555',
            'episode_id' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee',
            'is_on' => true,
            'source' => 'manual',
            'operating_mode' => 'MANUAL',
            'motion_timeout_seconds' => 30,
        ])->assertOk();

        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '66666666-6666-4666-8666-666666666666',
            'episode_id' => 'ffffffff-ffff-4fff-8fff-ffffffffffff',
            'is_on' => false,
            'source' => 'schedule',
            'operating_mode' => 'SCHEDULE',
            'motion_timeout_seconds' => 30,
        ])->assertOk();

        $this->assertDatabaseHas('relay_events', [
            'source' => 'manual',
            'operating_mode' => 'MANUAL',
        ]);
        $this->assertDatabaseHas('relay_events', [
            'source' => 'schedule',
            'operating_mode' => 'SCHEDULE',
        ]);
        $this->assertDatabaseCount('relay_events', 2);
    }

    public function test_delayed_lower_sequence_relay_event_is_saved_without_replacing_episode_boundaries(): void
    {
        $shared = [
            'episode_id' => '17171717-1717-4717-8717-171717171717',
            'device_session_id' => '18181818-1818-4818-8818-181818181818',
            'source' => 'automatic',
            'operating_mode' => 'AUTO',
            'motion_timeout_seconds' => 30,
        ];

        $this->postDeviceJson('/api/device/relay', [
            ...$shared,
            'event_uuid' => '19191919-1919-4919-8919-191919191919',
            'event_sequence' => 20,
            'is_on' => true,
        ])->assertOk();
        $this->postDeviceJson('/api/device/relay', [
            ...$shared,
            'event_uuid' => '20202020-2020-4020-8020-202020202020',
            'event_sequence' => 22,
            'is_on' => false,
        ])->assertOk();

        $this->postDeviceJson('/api/device/relay', [
            ...$shared,
            'event_uuid' => '21212121-2121-4121-8121-212121212121',
            'event_sequence' => 21,
            'is_on' => true,
        ])->assertOk()
            ->assertJsonPath('duplicate', false);

        $this->assertDatabaseCount('relay_events', 3);
        $this->assertDatabaseHas('relay_events', [
            'event_uuid' => '20202020-2020-4020-8020-202020202020',
            'is_on' => false,
        ]);
        $this->assertDatabaseHas('lighting_episodes', [
            'episode_id' => $shared['episode_id'],
            'status' => 'completed',
            'started_event_uuid' => '19191919-1919-4919-8919-191919191919',
            'completed_event_uuid' => '20202020-2020-4020-8020-202020202020',
        ]);
    }

    public function test_relay_events_with_the_same_state_are_each_persisted(): void
    {
        $shared = [
            'episode_id' => '45454545-4545-4545-8545-454545454545',
            'device_session_id' => '46464646-4646-4646-8646-464646464646',
            'source' => 'automatic',
            'is_on' => true,
        ];

        foreach ([1, 2] as $sequence) {
            $this->postDeviceJson('/api/device/relay', [
                ...$shared,
                'event_uuid' => sprintf('47474747-4747-4747-8747-%012d', $sequence),
                'event_sequence' => $sequence,
            ])->assertOk()
                ->assertJsonPath('event_recorded', true);
        }

        $this->assertDatabaseCount('relay_events', 2);
        $this->assertDatabaseHas('relay_events', [
            'event_sequence' => 1,
            'is_on' => true,
        ]);
        $this->assertDatabaseHas('relay_events', [
            'event_sequence' => 2,
            'is_on' => true,
        ]);
    }

    public function test_late_synchronized_relay_event_uses_device_time_for_episode_ordering(): void
    {
        $episodeId = '48484848-4848-4848-8848-484848484848';
        $shared = [
            'episode_id' => $episodeId,
            'timestamp_sync_status' => 'synchronized',
            'operating_mode' => 'AUTO',
            'motion_timeout_seconds' => 30,
            'source' => 'automatic',
        ];

        $this->postDeviceJson('/api/device/relay', [
            ...$shared,
            'event_uuid' => '49494949-4949-4949-8949-494949494949',
            'is_on' => false,
            'device_event_at' => '2026-12-10T07:02:00Z',
        ])->assertOk();
        $this->postDeviceJson('/api/device/relay', [
            ...$shared,
            'event_uuid' => '50505050-5050-4050-8050-505050505050',
            'is_on' => true,
            'device_event_at' => '2026-12-10T07:00:00Z',
        ])->assertOk();

        $localStart = Carbon::parse('2026-12-10T07:00:00Z')
            ->setTimezone(config('app.timezone'))
            ->format('Y-m-d H:i:s');
        $localEnd = Carbon::parse('2026-12-10T07:02:00Z')
            ->setTimezone(config('app.timezone'))
            ->format('Y-m-d H:i:s');

        $this->assertDatabaseHas('relay_events', [
            'event_uuid' => '50505050-5050-4050-8050-505050505050',
            'changed_at' => $localStart,
        ]);
        $this->assertDatabaseHas('lighting_episodes', [
            'episode_id' => $episodeId,
            'status' => 'completed',
            'started_event_uuid' => '50505050-5050-4050-8050-505050505050',
            'completed_event_uuid' => '49494949-4949-4949-8949-494949494949',
            'started_at' => $localStart,
            'completed_at' => $localEnd,
        ]);
    }

    public function test_sequence_number_cannot_be_reused_across_motion_and_relay_events(): void
    {
        $sessionId = '22222222-2222-4222-8222-222222222222';
        $this->postDeviceJson('/api/device/motion', [
            'event_uuid' => '23232323-2323-4323-8323-232323232323',
            'device_session_id' => $sessionId,
            'event_sequence' => 5,
            'motion_detected' => true,
        ])->assertCreated();

        $this->postDeviceJson('/api/device/motion', [
            'event_uuid' => '25252525-2525-4525-8525-252525252525',
            'device_session_id' => $sessionId,
            'event_sequence' => 5,
            'motion_detected' => false,
        ])->assertStatus(409);

        $this->postDeviceJson('/api/device/relay', [
            'event_uuid' => '24242424-2424-4424-8424-242424242424',
            'device_session_id' => $sessionId,
            'event_sequence' => 5,
            'is_on' => true,
            'source' => 'automatic',
        ])->assertStatus(409)
            ->assertJsonPath('message', 'Event sequence was already used in this device session.');

        $this->assertDatabaseCount('motion_events', 1);
        $this->assertDatabaseCount('relay_events', 0);
    }

    public function test_missing_device_timestamp_is_stored_as_unknown_not_fabricated_device_time(): void
    {
        $this->postDeviceJson('/api/device/motion', [
            'event_uuid' => '77777777-7777-4777-8777-777777777777',
            'motion_detected' => false,
        ])->assertCreated();

        $event = DB::table('motion_events')->first();

        $this->assertNull($event->device_event_at);
        $this->assertNull($event->timestamp_sync_status);
        $this->assertNotNull($event->detected_at);
        $this->assertNotNull($event->received_at);
    }

    public function test_synchronized_timestamp_requires_a_device_event_timestamp(): void
    {
        $this->postDeviceJson('/api/device/motion', [
            'event_uuid' => '88888888-8888-4888-8888-888888888888',
            'motion_detected' => true,
            'timestamp_sync_status' => 'synchronized',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('device_event_at');

        $this->assertDatabaseCount('motion_events', 0);
    }

    private function postDeviceJson(string $uri, array $payload)
    {
        return $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson($uri, $payload);
    }
}
