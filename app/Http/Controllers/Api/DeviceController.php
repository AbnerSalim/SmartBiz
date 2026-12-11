<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceCommand;
use App\Models\DeviceSetting;
use App\Models\LightingEpisode;
use App\Models\MotionEvent;
use App\Models\RelayEvent;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeviceController extends Controller
{
    private const EVENT_METADATA_RULES = [
        'event_uuid' => 'sometimes|required_with:episode_id,device_session_id,event_sequence|uuid',
        'episode_id' => 'sometimes|nullable|uuid',
        'device_session_id' => 'sometimes|required_with:event_sequence|uuid',
        'event_sequence' => 'sometimes|required_with:device_session_id|integer|min:0',
        'device_event_at' => 'sometimes|nullable|date',
        'operating_mode' => 'sometimes|nullable|in:AUTO,MANUAL,SCHEDULE',
        'motion_timeout_seconds' => 'sometimes|nullable|integer|min:1|max:86400',
        'timestamp_sync_status' => 'sometimes|nullable|in:synchronized,unsynchronized,unknown',
    ];

    public function heartbeat(Request $request)
    {
        $data = $request->validate([
            'firmware_version' => 'sometimes|nullable|string|max:50',
        ]);

        $device = $request->attributes->get('device');

        $device->is_online = true;
        $device->last_seen_at = now();

        if (array_key_exists('firmware_version', $data)) {
            $device->firmware_version = $data['firmware_version'];
        }

        $device->save();

        return response()->json([
            'success' => true,
            'message' => 'Heartbeat received.',
            'is_online' => true,
            'last_seen_at' => $device->last_seen_at,
        ]);
    }

    public function motion(Request $request)
    {
        $data = $request->validate(array_merge([
            'motion_detected' => 'required|boolean',
            'detected_at' => 'sometimes|date',
        ], self::EVENT_METADATA_RULES));
        $this->validateTimestampSynchronization($data);

        $device = $request->attributes->get('device');
        $receivedAt = now();

        try {
            $result = DB::transaction(function () use ($data, $device, $receivedAt) {
                DB::table('devices')
                    ->where('id', $device->id)
                    ->lockForUpdate()
                    ->first();

                if (isset($data['event_uuid'])) {
                    $existing = MotionEvent::where('device_id', $device->id)
                        ->where('event_uuid', $data['event_uuid'])
                        ->first();

                    if ($existing) {
                        $conflictingFields = $this->eventPayloadConflicts(
                            $existing,
                            $data,
                            ['motion_detected']
                        );
                        if ($conflictingFields !== []) {
                            return [
                                'conflict' => true,
                                'conflicting_fields' => $conflictingFields,
                            ];
                        }

                        return [
                            'duplicate' => true,
                            'event' => $existing,
                        ];
                    }

                    if ($this->sequenceAlreadyUsed(MotionEvent::class, $device->id, $data)) {
                        return ['sequence_conflict' => true];
                    }

                    if (RelayEvent::where('device_id', $device->id)
                        ->where('event_uuid', $data['event_uuid'])
                        ->exists()) {
                        return ['event_id_conflict' => true];
                    }
                }

                if ($this->episodeCannotAccept($device->id, $data)) {
                    return ['episode_conflict' => true];
                }

                $event = MotionEvent::create(array_merge([
                    'device_id' => $device->id,
                    'motion_detected' => $data['motion_detected'],
                    'detected_at' => $this->eventTimestamp($data, 'detected_at', $receivedAt),
                    'data_origin' => 'esp32',
                    'received_at' => $receivedAt,
                ], $this->eventMetadata($data)));

                $this->recordMotionInEpisode($device->id, $event, $data);

                return [
                    'duplicate' => false,
                    'event' => $event,
                ];
            }, attempts: 3);
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            $result = $this->resolveUniqueEventConflict(
                $exception,
                MotionEvent::class,
                RelayEvent::class,
                $device->id,
                $data,
                ['motion_detected']
            );
        }

        if ($result['conflict'] ?? false) {
            return response()->json([
                'success' => false,
                'message' => 'Event identifier was already used with a different payload.',
                'conflicting_fields' => $result['conflicting_fields'],
            ], 409);
        }

        if ($result['sequence_conflict'] ?? false) {
            return response()->json([
                'success' => false,
                'message' => 'Event sequence was already used in this device session.',
            ], 409);
        }
        if ($result['event_id_conflict'] ?? false) {
            return response()->json([
                'success' => false,
                'message' => 'Event identifier was already used for a relay event.',
            ], 409);
        }
        if ($result['episode_conflict'] ?? false) {
            return response()->json([
                'success' => false,
                'message' => 'Episode identifier belongs to another device.',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => $result['duplicate'] ? 'Motion event was already recorded.' : 'Motion event saved.',
            'event_id' => $result['event']->id,
            'event_uuid' => $result['event']->event_uuid,
            'duplicate' => $result['duplicate'],
        ], $result['duplicate'] ? 200 : 201);
    }

    public function relay(Request $request)
    {
        $data = $request->validate(array_merge([
            'is_on' => 'required|boolean',
            'source' => 'sometimes|in:automatic,manual,schedule',
        ], self::EVENT_METADATA_RULES));
        $this->validateTimestampSynchronization($data);

        $device = $request->attributes->get('device');
        $isOn = (bool) $data['is_on'];
        $receivedAt = now();

        try {
            $result = DB::transaction(function () use ($data, $device, $isOn, $receivedAt) {
                DB::table('devices')
                    ->where('id', $device->id)
                    ->lockForUpdate()
                    ->first();

                if (isset($data['event_uuid'])) {
                    $existing = RelayEvent::where('device_id', $device->id)
                        ->where('event_uuid', $data['event_uuid'])
                        ->first();

                    if ($existing) {
                        $conflictingFields = $this->eventPayloadConflicts(
                            $existing,
                            $data,
                            ['is_on', 'source']
                        );
                        if ($conflictingFields !== []) {
                            return [
                                'conflict' => true,
                                'conflicting_fields' => $conflictingFields,
                            ];
                        }

                        return [
                            'duplicate' => true,
                            'event' => $existing,
                        ];
                    }

                    if ($this->sequenceAlreadyUsed(RelayEvent::class, $device->id, $data)) {
                        return ['sequence_conflict' => true];
                    }

                    if (MotionEvent::where('device_id', $device->id)
                        ->where('event_uuid', $data['event_uuid'])
                        ->exists()) {
                        return ['event_id_conflict' => true];
                    }

                }

                if ($this->episodeCannotAccept($device->id, $data)) {
                    return ['episode_conflict' => true];
                }

                $event = RelayEvent::create(array_merge([
                    'device_id' => $device->id,
                    'is_on' => $isOn,
                    'source' => $data['source'] ?? 'automatic',
                    'changed_at' => $this->eventTimestamp($data, 'device_event_at', $receivedAt),
                    'data_origin' => 'esp32',
                    'received_at' => $receivedAt,
                ], $this->eventMetadata($data)));

                $this->recordRelayInEpisode($device->id, $event, $data);

                return [
                    'duplicate' => false,
                    'event' => $event,
                ];
            }, attempts: 3);
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            $result = $this->resolveUniqueEventConflict(
                $exception,
                RelayEvent::class,
                MotionEvent::class,
                $device->id,
                $data,
                ['is_on', 'source']
            );
        }

        if ($result['conflict'] ?? false) {
            return response()->json([
                'success' => false,
                'message' => 'Event identifier was already used with a different payload.',
                'conflicting_fields' => $result['conflicting_fields'],
            ], 409);
        }

        if ($result['sequence_conflict'] ?? false) {
            return response()->json([
                'success' => false,
                'message' => 'Event sequence was already used in this device session.',
            ], 409);
        }
        if ($result['event_id_conflict'] ?? false) {
            return response()->json([
                'success' => false,
                'message' => 'Event identifier was already used for a motion event.',
            ], 409);
        }
        if ($result['episode_conflict'] ?? false) {
            return response()->json([
                'success' => false,
                'message' => 'Episode identifier belongs to another device.',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => $result['duplicate']
                ? 'Relay event was already recorded.'
                : 'Relay event saved.',
            'is_on' => $isOn,
            'event_recorded' => true,
            'event_id' => $result['event']->id,
            'event_uuid' => $result['event']->event_uuid,
            'duplicate' => $result['duplicate'],
        ]);
    }

    private function eventPayloadConflicts(
        MotionEvent|RelayEvent $event,
        array $data,
        array $coreFields
    ): array {
        $conflicts = [];
        foreach (array_merge($coreFields, [
            'episode_id',
            'device_session_id',
            'event_sequence',
            'device_event_at',
            'operating_mode',
            'motion_timeout_seconds',
            'timestamp_sync_status',
        ]) as $field) {
            $storedValue = $event->getAttribute($field);
            $incomingValue = $field === 'source'
                ? ($data['source'] ?? 'automatic')
                : ($data[$field] ?? null);

            if (in_array($field, ['motion_detected', 'is_on'], true)) {
                if ((bool) $storedValue !== (bool) $incomingValue) {
                    $conflicts[] = $field;
                }

                continue;
            }

            if ($field === 'device_event_at' && $incomingValue !== null) {
                $normalizedIncoming = Carbon::parse($incomingValue)
                    ->setTimezone(config('app.timezone'));

                if ($storedValue === null || ! $event->device_event_at->equalTo($normalizedIncoming)) {
                    $conflicts[] = $field;
                }

                continue;
            }

            if ((string) $storedValue !== (string) $incomingValue) {
                $conflicts[] = $field;
            }
        }

        if (array_key_exists('detected_at', $data) && $event instanceof MotionEvent) {
            $detectedAt = ($data['timestamp_sync_status'] ?? null) === 'synchronized'
                ? $data['device_event_at']
                : $data['detected_at'];
            $normalizedDetectedAt = Carbon::parse($detectedAt)
                ->setTimezone(config('app.timezone'));

            if (! $event->detected_at->equalTo($normalizedDetectedAt)) {
                $conflicts[] = 'detected_at';
            }
        }

        return $conflicts;
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'unique constraint')
            || str_contains($message, 'duplicate entry')
            || str_contains($message, 'duplicate key');
    }

    private function resolveUniqueEventConflict(
        QueryException $exception,
        string $model,
        string $otherModel,
        int $deviceId,
        array $data,
        array $coreFields
    ): array {
        if (isset($data['event_uuid'])) {
            $existing = $model::where('device_id', $deviceId)
                ->where('event_uuid', $data['event_uuid'])
                ->first();

            if ($existing) {
                $conflictingFields = $this->eventPayloadConflicts($existing, $data, $coreFields);

                return $conflictingFields === []
                    ? ['duplicate' => true, 'event' => $existing]
                    : ['conflict' => true, 'conflicting_fields' => $conflictingFields];
            }

            if ($otherModel::where('device_id', $deviceId)
                ->where('event_uuid', $data['event_uuid'])
                ->exists()) {
                return ['event_id_conflict' => true];
            }

            if ($this->sequenceAlreadyUsed($model, $deviceId, $data)) {
                return ['sequence_conflict' => true];
            }
        }

        if (isset($data['episode_id'])) {
            $episode = LightingEpisode::find($data['episode_id']);
            if ($episode !== null && (int) $episode->device_id !== $deviceId) {
                return ['episode_conflict' => true];
            }
        }

        throw $exception;
    }

    private function eventTimestamp(array $data, string $field, Carbon $receivedAt): Carbon
    {
        if (($data['timestamp_sync_status'] ?? null) === 'synchronized'
            && isset($data['device_event_at'])) {
            return Carbon::parse($data['device_event_at'])
                ->setTimezone(config('app.timezone'));
        }

        if ($field === 'detected_at' && isset($data['detected_at'])) {
            return Carbon::parse($data['detected_at'])
                ->setTimezone(config('app.timezone'));
        }

        return $receivedAt;
    }

    private function sequenceAlreadyUsed(string $model, int $deviceId, array $data): bool
    {
        if (! isset($data['device_session_id'], $data['event_sequence'])) {
            return false;
        }

        $otherModel = $model === MotionEvent::class ? RelayEvent::class : MotionEvent::class;

        return $model::where('device_id', $deviceId)
            ->where('device_session_id', $data['device_session_id'])
            ->where('event_sequence', $data['event_sequence'])
            ->exists()
            || $otherModel::where('device_id', $deviceId)
                ->where('device_session_id', $data['device_session_id'])
                ->where('event_sequence', $data['event_sequence'])
                ->exists();
    }

    private function eventMetadata(array $data): array
    {
        $metadata = array_intersect_key($data, array_flip([
            'event_uuid',
            'episode_id',
            'device_session_id',
            'event_sequence',
            'device_event_at',
            'operating_mode',
            'motion_timeout_seconds',
            'timestamp_sync_status',
        ]));

        if (isset($metadata['device_event_at'])) {
            $metadata['device_event_at'] = Carbon::parse($metadata['device_event_at'])
                ->setTimezone(config('app.timezone'));
        }

        return $metadata;
    }

    private function validateTimestampSynchronization(array $data): void
    {
        if (($data['timestamp_sync_status'] ?? null) === 'synchronized'
            && empty($data['device_event_at'])) {
            throw ValidationException::withMessages([
                'device_event_at' => 'A synchronized timestamp requires device_event_at.',
            ]);
        }
    }

    private function episodeCannotAccept(int $deviceId, array $data): bool
    {
        if (! isset($data['episode_id'])) {
            return false;
        }

        $episode = LightingEpisode::find($data['episode_id']);

        return $episode !== null && (int) $episode->device_id !== $deviceId;
    }

    private function recordMotionInEpisode(int $deviceId, MotionEvent $event, array $data): void
    {
        if (! isset($data['episode_id'])) {
            return;
        }

        $episode = LightingEpisode::firstOrCreate(
            ['episode_id' => $data['episode_id']],
            [
                'device_id' => $deviceId,
                'status' => 'pending',
                'metadata_status' => 'unknown',
                'operating_mode' => $data['operating_mode'] ?? null,
                'motion_timeout_seconds' => $data['motion_timeout_seconds'] ?? null,
            ]
        );

        $this->updateEpisodeMetadataStatus($episode, $data);
    }

    private function recordRelayInEpisode(
        int $deviceId,
        RelayEvent $event,
        array $data
    ): void {
        if (! isset($data['episode_id'])) {
            return;
        }

        $source = $data['source'] ?? 'automatic';
        $episode = LightingEpisode::firstOrNew(['episode_id' => $data['episode_id']]);
        if (! $episode->exists) {
            $episode->device_id = $deviceId;
            $episode->metadata_status = 'unknown';
            $episode->source = $source;
            $episode->operating_mode = $data['operating_mode'] ?? null;
            $episode->motion_timeout_seconds = $data['motion_timeout_seconds'] ?? null;
        }

        $this->updateEpisodeMetadataStatus($episode, array_merge($data, ['source' => $source]));

        $events = RelayEvent::where('device_id', $deviceId)
            ->where('episode_id', $data['episode_id'])
            ->get();

        $sameSessionSequence = $events->every(
            fn (RelayEvent $candidate) => $candidate->device_session_id !== null
                && $candidate->event_sequence !== null
        ) && $events->pluck('device_session_id')->unique()->count() === 1;
        $synchronizedTimes = $events->every(
            fn (RelayEvent $candidate) => $candidate->timestamp_sync_status === 'synchronized'
                && $candidate->device_event_at !== null
        );

        if ($sameSessionSequence) {
            $events = $events->sortBy('event_sequence')->values();
        } elseif ($synchronizedTimes) {
            $events = $events->sortBy(
                fn (RelayEvent $candidate) => $candidate->device_event_at->getTimestamp()
            )->values();

            $hasAmbiguousTimestamp = $events->pluck('device_event_at')
                ->map(fn (Carbon $timestamp) => $timestamp->getTimestamp())
                ->countBy()
                ->contains(fn (int $count) => $count > 1);
            if ($hasAmbiguousTimestamp) {
                $synchronizedTimes = false;
            }
        }

        if (! $sameSessionSequence && ! $synchronizedTimes) {
            $episode->status = 'incomplete';
            if ($episode->metadata_status !== 'inconsistent') {
                $episode->metadata_status = 'unknown';
            }
            $this->appendEpisodeMetadataReason($episode, 'relay_event_order_unavailable');
            $episode->save();

            return;
        }

        $this->removeEpisodeMetadataReason($episode, 'relay_event_order_unavailable');
        if ($episode->metadata_status === 'unknown'
            && $episode->operating_mode !== null
            && $episode->motion_timeout_seconds !== null) {
            $episode->metadata_status = 'consistent';
        }

        $firstEvent = $events->first();
        $firstOn = $events->first(fn (RelayEvent $candidate) => $candidate->is_on);
        $firstOffAfterOn = null;
        if ($sameSessionSequence) {
            $firstOffAfterOn = $firstOn
                ? $events->first(fn (RelayEvent $candidate) => ! $candidate->is_on
                    && $candidate->event_sequence > $firstOn->event_sequence)
                : null;
        } elseif ($firstOn) {
            $firstOnIndex = $events->search(fn (RelayEvent $candidate) => $candidate->is_on);
            $firstOffAfterOn = $events->slice($firstOnIndex + 1)
                ->first(fn (RelayEvent $candidate) => ! $candidate->is_on);
        }

        if ($firstOn) {
            $episode->started_event_uuid = $firstOn->event_uuid;
            $episode->device_started_at = $firstOn->device_event_at;
            $episode->started_at = $firstOn->changed_at;
        }

        $hasUnexpectedTransition = $firstEvent && ! $firstEvent->is_on;
        $hasLaterOn = $firstOn && $firstOffAfterOn
            && $events->slice($events->search(fn (RelayEvent $candidate) => $candidate === $firstOffAfterOn) + 1)
                ->contains(fn (RelayEvent $candidate) => $candidate->is_on);

        if ($firstOffAfterOn) {
            $episode->completed_event_uuid = $firstOffAfterOn->event_uuid;
            $episode->device_completed_at = $firstOffAfterOn->device_event_at;
            $episode->completed_at = $firstOffAfterOn->changed_at;
        } elseif (! $firstOn && $firstEvent) {
            $episode->completed_event_uuid = $firstEvent->event_uuid;
            $episode->device_completed_at = $firstEvent->device_event_at;
            $episode->completed_at = $firstEvent->changed_at;
        }

        if ($hasUnexpectedTransition || ! $firstOn || $hasLaterOn) {
            $episode->status = 'incomplete';
            $this->appendEpisodeMetadataReason(
                $episode,
                $hasUnexpectedTransition ? 'off_without_matching_episode_start' : 'invalid_relay_lifecycle'
            );
        } elseif ($firstOffAfterOn) {
            $episode->status = $episode->metadata_status === 'inconsistent'
                ? 'incomplete'
                : 'completed';
        } else {
            $episode->status = 'active';
        }

        $episode->save();

        if (! $event->is_on) {
            $this->markMismatchedActiveEpisodes($deviceId, $episode->episode_id, $event);
        }
    }

    private function markMismatchedActiveEpisodes(
        int $deviceId,
        string $closingEpisodeId,
        RelayEvent $offEvent
    ): void {
        $activeEpisodes = LightingEpisode::where('device_id', $deviceId)
            ->where('status', 'active')
            ->where('episode_id', '!=', $closingEpisodeId)
            ->get();

        foreach ($activeEpisodes as $episode) {
            $startEvent = $episode->started_event_uuid
                ? RelayEvent::where('device_id', $deviceId)
                    ->where('event_uuid', $episode->started_event_uuid)
                    ->first()
                : null;
            if (! $startEvent || $this->compareRelayEventOrder($startEvent, $offEvent) !== -1) {
                continue;
            }

            $episode->status = 'incomplete';
            $episode->metadata_status = 'inconsistent';
            $this->appendEpisodeMetadataReason($episode, 'relay_off_used_a_different_episode_id');
            $episode->save();
        }
    }

    private function compareRelayEventOrder(RelayEvent $left, RelayEvent $right): ?int
    {
        if ($left->device_session_id !== null
            && $left->device_session_id === $right->device_session_id
            && $left->event_sequence !== null
            && $right->event_sequence !== null) {
            return $left->event_sequence <=> $right->event_sequence;
        }

        if ($left->timestamp_sync_status === 'synchronized'
            && $right->timestamp_sync_status === 'synchronized'
            && $left->device_event_at !== null
            && $right->device_event_at !== null) {
            return $left->device_event_at->getTimestamp()
                <=> $right->device_event_at->getTimestamp();
        }

        return null;
    }

    private function updateEpisodeMetadataStatus(LightingEpisode $episode, array $data): void
    {
        $mismatches = [];

        foreach ([
            'operating_mode' => $episode->operating_mode,
            'motion_timeout_seconds' => $episode->motion_timeout_seconds,
            'source' => $episode->source,
        ] as $field => $storedValue) {
            if (isset($data[$field], $storedValue)
                && (string) $data[$field] !== (string) $storedValue) {
                $mismatches[] = "{$field}_changed_during_episode";
            }
        }

        if ($mismatches !== []) {
            $episode->metadata_status = 'inconsistent';
            foreach ($mismatches as $mismatch) {
                $this->appendEpisodeMetadataReason($episode, $mismatch);
            }
        } elseif ($episode->metadata_status === 'unknown'
            && ! str_contains((string) $episode->metadata_reason, 'relay_event_order_unavailable')
            && isset($data['operating_mode'], $data['motion_timeout_seconds'])) {
            $episode->metadata_status = 'consistent';
        }

        $episode->operating_mode ??= $data['operating_mode'] ?? null;
        $episode->motion_timeout_seconds ??= $data['motion_timeout_seconds'] ?? null;
        $episode->source ??= $data['source'] ?? null;
        $episode->save();
    }

    private function appendEpisodeMetadataReason(LightingEpisode $episode, string $reason): void
    {
        $reasons = array_filter(explode(';', (string) $episode->metadata_reason));
        $reasons[] = $reason;
        $episode->metadata_reason = implode(';', array_values(array_unique($reasons)));
    }

    private function removeEpisodeMetadataReason(LightingEpisode $episode, string $reason): void
    {
        $reasons = array_filter(
            explode(';', (string) $episode->metadata_reason),
            fn (string $existingReason) => $existingReason !== $reason
        );
        $episode->metadata_reason = $reasons === [] ? null : implode(';', $reasons);
    }

    public function commands(Request $request)
    {
        $device = $request->attributes->get('device');

        $commands = DeviceCommand::where('device_id', $device->id)
            ->where('status', 'pending')
            ->orderBy('id')
            ->limit(20)
            ->get(['id', 'command', 'created_at']);

        return response()->json([
            'success' => true,
            'commands' => $commands,
        ]);
    }

    public function settings(Request $request)
    {
        $device = $request->attributes->get('device');

        $settings = DeviceSetting::firstOrCreate(
            ['device_id' => $device->id],
            [
                'operating_mode' => 'AUTO',
                'motion_timeout_seconds' => 30,
                'electricity_rate' => 12.94,
            ]
        );

        return response()->json([
            'success' => true,
            'settings' => [
                'operating_mode' => $settings->operating_mode,
                'motion_timeout_seconds' => $settings->motion_timeout_seconds,
                'electricity_rate' => $settings->electricity_rate,
                'schedule_on' => $settings->schedule_on,
                'schedule_off' => $settings->schedule_off,
            ],
        ]);
    }

    public function acknowledgeCommand(Request $request, int $commandId)
    {
        $data = $request->validate([
            'status' => 'required|in:executed,failed',
        ]);

        $device = $request->attributes->get('device');

        $command = DeviceCommand::where('device_id', $device->id)
            ->where('id', $commandId)
            ->where('status', 'pending')
            ->first();

        if (! $command) {
            return response()->json([
                'success' => false,
                'message' => 'Pending command not found.',
            ], 404);
        }

        $command->status = $data['status'];
        $command->executed_at = now();
        $command->save();

        return response()->json([
            'success' => true,
            'message' => 'Command acknowledgment received.',
        ]);
    }
}
