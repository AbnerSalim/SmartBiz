<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PrepareLightingDataset extends Command
{
    protected $signature = 'ai:prepare-lighting-dataset';

    protected $description = 'Export auditable lighting episodes without manufacturing labels';

    private const COLUMNS = [
        'record_type',
        'episode_record_key',
        'device_episode_id',
        'device_id',
        'on_event_id',
        'off_event_id',
        'relay_event_uuids',
        'relay_event_sequences',
        'device_session_ids',
        'device_event_timestamps',
        'server_received_timestamps',
        'operating_modes_observed',
        'motion_timeouts_observed_seconds',
        'timestamp_sync_statuses',
        'conflict_timestamp',
        'conflicting_relay_event_ids',
        'conflicting_relay_event_trace_json',
        'unpaired_relay_event_ids',
        'unpaired_relay_event_trace_json',
        'started_at',
        'ended_at',
        'duration_seconds',
        'reported_transition_elapsed_seconds',
        'relay_source',
        'lifecycle_status',
        'episode_metadata_status',
        'episode_metadata_reason',
        'opening_data_origin',
        'closing_data_origin',
        'motion_report_count_observed',
        'motion_true_event_count_observed',
        'motion_false_event_count_observed',
        'motion_event_trace_json',
        'first_true_motion_received_at',
        'seconds_to_first_true_motion',
        'last_true_motion_received_at',
        'seconds_since_last_true_motion_at_end',
        'motion_telemetry_completeness',
        'relay_transition_completeness',
        'duration_basis',
        'energy_record_date_context',
        'energy_record_id_context',
        'energy_record_relay_on_seconds_daily_estimate',
        'energy_record_kwh_daily_estimate',
        'energy_record_cost_daily_estimate',
        'current_timeout_context_seconds',
        'current_schedule_on_context',
        'current_schedule_off_context',
        'settings_last_updated_at',
        'unused_motion_seconds',
        'activity_label',
        'eligibility_status',
        'unknown_reason',
    ];

    public function handle(): int
    {
        $relayEvents = DB::table('relay_events')
            ->orderBy('device_id')
            ->orderBy('changed_at')
            ->orderBy('id')
            ->get()
            ->groupBy('device_id');

        $motionEvents = DB::table('motion_events')
            ->orderBy('device_id')
            ->orderBy('detected_at')
            ->orderBy('id')
            ->get()
            ->groupBy('device_id');

        $settings = DB::table('device_settings')
            ->get()
            ->keyBy('device_id');
        $energyRecords = DB::table('energy_records')
            ->get()
            ->keyBy(fn ($record) => "{$record->device_id}|{$record->record_date}");

        $episodes = collect();

        foreach ($relayEvents as $deviceId => $events) {
            $episodes = $episodes->concat(
                $this->extractEpisodes(
                    (int) $deviceId,
                    $events,
                    $motionEvents->get($deviceId, collect()),
                    $settings->get($deviceId),
                    $energyRecords
                )
            );
        }

        $episodeRows = $episodes
            ->whereNotNull('on_event_id')
            ->values();
        $eligible = $episodeRows
            ->where('eligibility_status', 'eligible')
            ->values();
        $unknownEpisodes = $episodeRows
            ->where('eligibility_status', 'unknown')
            ->values();
        $unknown = $episodes
            ->where('eligibility_status', 'unknown')
            ->values();
        $conflictGroups = $unknown
            ->where('record_type', 'relay_conflict_group')
            ->count();
        $unpairedRelayRecords = $unknown
            ->where('record_type', 'relay_boundary_event')
            ->count();

        $outputDirectory = storage_path('app/lighting-ai');
        if (! is_dir($outputDirectory) && ! mkdir($outputDirectory, 0775, true) && ! is_dir($outputDirectory)) {
            throw new RuntimeException("Unable to create dataset directory: {$outputDirectory}");
        }

        $this->writeCsv("{$outputDirectory}/episodes.csv", $eligible);
        $this->writeCsv("{$outputDirectory}/unknown_episodes.csv", $unknown);

        $reasonCounts = [];
        foreach ($unknown as $episode) {
            foreach (explode(';', $episode['unknown_reason']) as $reason) {
                $reasonCounts[$reason] = ($reasonCounts[$reason] ?? 0) + 1;
            }
        }
        ksort($reasonCounts);

        $summary = [
            'dataset_version' => config('lighting_ai.label_rule_version'),
            'generated_at' => now()->toIso8601String(),
            'raw_record_counts' => [
                'motion_events' => DB::table('motion_events')->count(),
                'relay_events' => DB::table('relay_events')->count(),
                'device_settings' => DB::table('device_settings')->count(),
                'energy_records' => DB::table('energy_records')->count(),
            ],
            'episode_candidate_count' => $episodeRows->count(),
            'eligible_episode_count' => $eligible->count(),
            'unknown_episode_count' => $unknownEpisodes->count(),
            'ambiguous_relay_conflict_group_count' => $conflictGroups,
            'unpaired_relay_record_count' => $unpairedRelayRecords,
            'unknown_export_row_count' => $unknown->count(),
            'unknown_reason_counts' => $reasonCounts,
            'class_distribution' => [
                'Efficient' => $eligible->where('activity_label', 'Efficient')->count(),
                'Moderate' => $eligible->where('activity_label', 'Moderate')->count(),
                'Potentially Wasteful' => $eligible
                    ->where('activity_label', 'Potentially Wasteful')
                    ->count(),
            ],
            'label_thresholds_seconds' => config('lighting_ai.label_thresholds'),
            'limitations' => [
                'No historical device-settings snapshots exist, so the current timeout and schedule were not applied to past episodes.',
                'The Laravel project does not include ESP32 firmware source or motion-delivery audit records.',
                'Failed motion HTTP requests can be lost; recorded motion events cannot establish complete telemetry coverage.',
                'Failed relay HTTP requests can also leave unrecorded state changes; elapsed time between stored transitions is not verified physical ON time.',
                'Motion timestamps are treated as server receipt times, not exact physical event times.',
                'No unused-motion duration or activity label was generated without reliable telemetry and historical settings.',
                'Energy records are daily estimates, not measured electrical consumption.',
            ],
        ];

        file_put_contents(
            "{$outputDirectory}/dataset_summary.json",
            json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL
        );

        $this->info("Motion records: {$summary['raw_record_counts']['motion_events']}");
        $this->info("Relay records: {$summary['raw_record_counts']['relay_events']}");
        $this->info("Episode candidates: {$summary['episode_candidate_count']}");
        $this->info("Eligible episodes: {$summary['eligible_episode_count']}");
        $this->info("Unknown/excluded episodes: {$summary['unknown_episode_count']}");
        $this->line("Dataset files: {$outputDirectory}");

        foreach ($reasonCounts as $reason => $count) {
            $this->line("  {$reason}: {$count}");
        }

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function extractEpisodes(
        int $deviceId,
        Collection $relayEvents,
        Collection $motionEvents,
        ?object $settings,
        Collection $energyRecords
    ): Collection {
        $groups = collect();

        foreach ($relayEvents->groupBy('changed_at') as $timestamp => $eventsAtTime) {
            $states = $eventsAtTime
                ->pluck('is_on')
                ->map(fn ($state) => (int) $state)
                ->unique()
                ->values();

            $ordered = $eventsAtTime->sortBy('event_sequence')->values();

            $sequences = $ordered->pluck('event_sequence')->map(
                fn ($sequence) => is_numeric($sequence) ? (int) $sequence : null
            )->values();

            $sessionIds = $ordered->pluck('device_session_id')->unique();

            $allSynchronized = $ordered->every(
                fn ($event) => $event->timestamp_sync_status === 'synchronized'
                    && $event->device_event_at !== null
            );

            $sequenceIsValid = $sequences->every(
                fn ($sequence) => $sequence !== null
            )
                && $sequences->unique()->count() === $sequences->count()
                && $sequences->count() === 2
                && $sequences[1] === $sequences[0] + 1;

            $canOrderBySequence = $states->count() > 1
                && $sessionIds->count() === 1
                && filled($sessionIds->first())
                && $allSynchronized
                && $sequenceIsValid;

            if ($canOrderBySequence) {
                foreach ($ordered as $event) {
                    $groups->put(
                        $timestamp . '|event|' . str_pad(
                            (string) $event->event_sequence,
                            12,
                            '0',
                            STR_PAD_LEFT
                        ),
                        collect([$event])
                    );
                }
            } else {
                $groups->put(
                    $timestamp . '|group',
                    $eventsAtTime
                );
            }
        }

        $groups = $groups->sortKeys();

        $openEpisode = null;
        $knownState = null;
        $episodes = collect();

        foreach ($groups as $changedAt => $eventsAtTime) {
            // Always use the real database timestamp, never the synthetic group key.
            $eventTimestamp = $eventsAtTime->first()->changed_at;

            $states = $eventsAtTime
                ->pluck('is_on')
                ->map(fn ($state) => (int) $state)
                ->unique()
                ->values();

            if ($states->count() > 1) {
                $conflictingIds = $eventsAtTime
                    ->pluck('id')
                    ->implode('|');

                if ($openEpisode !== null) {
                    $openEpisode['ended_at'] = $eventTimestamp;
                    $openEpisode['conflicting_relay_event_ids'] = $conflictingIds;
                    $openEpisode['conflicting_relay_event_trace_json'] =
                        $this->relayTraceJson($eventsAtTime);
                    $openEpisode['boundary_conflict'] = true;

                    $episodes->push($this->makeEpisodeRow(
                        $deviceId,
                        $openEpisode,
                        $motionEvents,
                        $settings,
                        $energyRecords
                    ));

                    $openEpisode = null;
                } else {
                    $episodes->push($this->makeEpisodeRow(
                        $deviceId,
                        [
                            'on_event' => null,
                            'off_event' => null,
                            'started_at' => null,
                            'ended_at' => null,
                            'source' => null,
                            'opening_data_origin' => null,
                            'closing_data_origin' => null,
                            'conflict_timestamp' => $eventTimestamp,
                            'conflicting_relay_event_ids' => $conflictingIds,
                            'conflicting_relay_event_trace_json' =>
                                $this->relayTraceJson($eventsAtTime),
                            'unknown_start_boundary' => false,
                            'open_at_export' => false,
                            'boundary_conflict' => true,
                        ],
                        $motionEvents,
                        $settings,
                        $energyRecords
                    ));
                }

                $knownState = null;

                continue;
            }

            $event = $eventsAtTime->last();
            $state = (int) $event->is_on;

            foreach ($eventsAtTime->slice(0, -1) as $duplicateEvent) {
                $episodes->push($this->makeUnpairedRelayRow(
                    $deviceId,
                    $duplicateEvent,
                    $motionEvents,
                    $settings,
                    $energyRecords,
                    'same_state_duplicate_timestamp'
                ));
            }

            if ($state === 0) {
                if ($openEpisode !== null) {
                    $openEpisode['off_event'] = $event;
                    $openEpisode['ended_at'] = $eventTimestamp;
                    $openEpisode['closing_data_origin'] = $event->data_origin;
                    $openEpisode['open_at_export'] = false;
                    $openEpisode['episode_id_mismatch'] =
                        $openEpisode['on_event']->episode_id !== $event->episode_id;

                    $episodes->push($this->makeEpisodeRow(
                        $deviceId,
                        $openEpisode,
                        $motionEvents,
                        $settings,
                        $energyRecords
                    ));

                    $openEpisode = null;
                } else {
                    $episodes->push($this->makeUnpairedRelayRow(
                        $deviceId,
                        $event,
                        $motionEvents,
                        $settings,
                        $energyRecords,
                        'off_state_without_open_episode'
                    ));
                }

                $knownState = 0;

                continue;
            }

            if ($knownState === 0) {
                $openEpisode = [
                    'on_event' => $event,
                    'off_event' => null,
                    'started_at' => $eventTimestamp,
                    'ended_at' => null,
                    'source' => $event->source,
                    'opening_data_origin' => $event->data_origin,
                    'closing_data_origin' => null,
                    'conflicting_relay_event_ids' => null,
                    'unknown_start_boundary' => false,
                    'open_at_export' => false,
                    'boundary_conflict' => false,
                ];
            } elseif ($knownState === null && $openEpisode === null) {
                $openEpisode = [
                    'on_event' => $event,
                    'off_event' => null,
                    'started_at' => $eventTimestamp,
                    'ended_at' => null,
                    'source' => $event->source,
                    'opening_data_origin' => $event->data_origin,
                    'closing_data_origin' => null,
                    'conflicting_relay_event_ids' => null,
                    'unknown_start_boundary' => true,
                    'open_at_export' => false,
                    'boundary_conflict' => false,
                ];
            } else {
                $episodes->push($this->makeUnpairedRelayRow(
                    $deviceId,
                    $event,
                    $motionEvents,
                    $settings,
                    $energyRecords,
                    'on_state_without_new_off_transition'
                ));
            }

            $knownState = 1;
        }

        if ($openEpisode !== null) {
            $openEpisode['open_at_export'] = true;

            $episodes->push($this->makeEpisodeRow(
                $deviceId,
                $openEpisode,
                $motionEvents,
                $settings,
                $energyRecords
            ));
        }

        return $episodes;
    }


    /**
     * @return array<string, mixed>
     */
    private function makeUnpairedRelayRow(
        int $deviceId,
        object $event,
        Collection $motionEvents,
        ?object $settings,
        Collection $energyRecords,
        string $reason
    ): array {
        return $this->makeEpisodeRow(
            $deviceId,
            [
                'on_event' => null,
                'off_event' => null,
                'started_at' => null,
                'ended_at' => null,
                'source' => null,
                'opening_data_origin' => null,
                'closing_data_origin' => null,
                'conflict_timestamp' => null,
                'conflicting_relay_event_ids' => null,
                'unpaired_relay_event_ids' => (string) $event->id,
                'unpaired_relay_event_trace_json' => $this->relayTraceJson(collect([$event])),
                'unknown_start_boundary' => false,
                'open_at_export' => false,
                'boundary_conflict' => false,
                'additional_unknown_reasons' => [$reason],
            ],
            $motionEvents,
            $settings,
            $energyRecords
        );
    }

    private function relayTraceJson(Collection $events): string
    {
        return json_encode(
            $events->map(fn ($event) => [
                'id' => $event->id,
                'is_on' => (bool) $event->is_on,
                'source' => $event->source,
                'changed_at' => $event->changed_at,
                'data_origin' => $event->data_origin,
                'event_uuid' => $event->event_uuid,
                'episode_id' => $event->episode_id,
                'device_session_id' => $event->device_session_id,
                'event_sequence' => $event->event_sequence,
                'device_event_at' => $event->device_event_at,
                'received_at' => $event->received_at,
                'operating_mode' => $event->operating_mode,
                'motion_timeout_seconds' => $event->motion_timeout_seconds,
                'timestamp_sync_status' => $event->timestamp_sync_status,
            ])->values()->all(),
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    /**
     * @param  array<string, mixed>  $episode
     * @return array<string, mixed>
     */
    private function makeEpisodeRow(
        int $deviceId,
        array $episode,
        Collection $motionEvents,
        ?object $settings,
        Collection $energyRecords
    ): array {
        $startedAt = $episode['started_at'];
        $endedAt = $episode['ended_at'];
        $onEvent = $episode['on_event'];
        $offEvent = $episode['off_event'];
        $deviceEpisodeId = $onEvent?->episode_id;
        if ($deviceEpisodeId !== null) {
            $intervalMotions = $motionEvents
                ->where('episode_id', $deviceEpisodeId);

            if ($intervalMotions->every(fn ($motion) => $motion->event_sequence !== null)) {
                $intervalMotions = $intervalMotions->sortBy('event_sequence');
            }

            $intervalMotions = $intervalMotions
                ->values();
        } else {
            $intervalMotions = $startedAt === null
                ? collect()
                : $motionEvents->filter(function ($motion) use ($startedAt, $endedAt) {
                    return $motion->detected_at >= $startedAt
                        && ($endedAt === null || $motion->detected_at <= $endedAt);
                })->values();
        }
        $trueMotions = $intervalMotions
            ->filter(fn ($motion) => (bool) $motion->motion_detected)
            ->values();
        $firstTrue = $trueMotions->first();
        $lastTrue = $trueMotions->last();
        $lifecycle = $deviceEpisodeId === null
            ? null
            : DB::table('lighting_episodes')
                ->where('device_id', $deviceId)
                ->where('episode_id', $deviceEpisodeId)
                ->first();
        $reportedElapsed = $startedAt !== null && $endedAt !== null
            ? Carbon::parse($endedAt)->getTimestamp() - Carbon::parse($startedAt)->getTimestamp()
            : null;
        $verifiedDuration = $onEvent !== null
            && $offEvent !== null
            && ! $episode['unknown_start_boundary']
            && ! $episode['boundary_conflict']
            ? $reportedElapsed
            : null;

        $reasons = [];
        if ($episode['boundary_conflict']) {
            $reasons[] = 'ambiguous_relay_timestamp';
        }
        if ($episode['episode_id_mismatch'] ?? false) {
            $reasons[] = 'episode_id_mismatch';
        }
        if ($episode['unknown_start_boundary']) {
            $reasons[] = 'unknown_start_boundary';
        }
        if ($episode['open_at_export']) {
            $reasons[] = 'open_episode';
        }
        array_push($reasons, ...($episode['additional_unknown_reasons'] ?? []));
        if ($onEvent !== null && $onEvent->source === 'manual') {
            $reasons[] = 'manual_intent_unverified';
        }
        if ($onEvent !== null && $onEvent->source === 'schedule') {
            $reasons[] = 'historical_schedule_unavailable';
        }
        if ($onEvent !== null && $onEvent->source !== 'automatic') {
            $reasons[] = 'non_automatic_episode';
        }
        if ($onEvent !== null && $deviceEpisodeId === null) {
            $reasons[] = 'device_episode_id_missing';
        }
        if ($deviceEpisodeId !== null && $lifecycle === null) {
            $reasons[] = 'episode_lifecycle_record_missing';
        } elseif ($lifecycle !== null) {
            if ($lifecycle->status !== 'completed') {
                $reasons[] = 'episode_lifecycle_'.$lifecycle->status;
            }
            if ($lifecycle->metadata_status !== 'consistent') {
                $reasons[] = 'episode_metadata_'.$lifecycle->metadata_status;
            }
            if ($lifecycle->metadata_reason !== null) {
                array_push($reasons, ...explode(';', $lifecycle->metadata_reason));
            }
        }
        if ($deviceEpisodeId !== null && $intervalMotions->isEmpty()) {
            $reasons[] = 'no_motion_events_linked_to_episode';
        }
        if ($deviceEpisodeId !== null && $intervalMotions->contains(
            fn ($motion) => $motion->operating_mode !== null && $motion->operating_mode !== 'AUTO'
        )) {
            $reasons[] = 'non_automatic_motion_event_in_episode';
        }
        if ($deviceEpisodeId !== null && $intervalMotions->contains(
            fn ($motion) => $motion->motion_timeout_seconds !== null
                && $onEvent !== null
                && (int) $motion->motion_timeout_seconds !== (int) $onEvent->motion_timeout_seconds
        )) {
            $reasons[] = 'motion_timeout_changed_during_episode';
        }
        if ($onEvent !== null && $offEvent !== null
            && ($onEvent->operating_mode !== 'AUTO' || $offEvent->operating_mode !== 'AUTO')) {
            $reasons[] = 'automatic_mode_not_verified_at_both_boundaries';
        }
        if ($onEvent !== null && $offEvent !== null
            && ($onEvent->motion_timeout_seconds === null
                || $offEvent->motion_timeout_seconds === null
                || (int) $onEvent->motion_timeout_seconds !== (int) $offEvent->motion_timeout_seconds)) {
            $reasons[] = 'episode_timeout_snapshot_missing_or_inconsistent';
        }
        if ($onEvent !== null && $startedAt !== null) {
            $reasons[] = 'historical_timeout_unavailable';
            $reasons[] = 'motion_delivery_integrity_unverifiable';
            $reasons[] = 'relay_transition_delivery_integrity_unverifiable';
        }

        $energyDate = $startedAt === null
            ? null
            : Carbon::parse($startedAt)->toDateString();
        $energyRecord = $energyDate === null
            ? null
            : $energyRecords->get("{$deviceId}|{$energyDate}");
        if ($onEvent !== null) {
            $episodeId = "device-{$deviceId}-relay-on-{$onEvent->id}";
        } elseif (($episode['unpaired_relay_event_ids'] ?? null) !== null) {
            $episodeId = "device-{$deviceId}-relay-unpaired-{$episode['unpaired_relay_event_ids']}";
        } else {
            $episodeId = 'device-'.$deviceId.'-conflict-'.str_replace(
                [' ', ':'],
                '-',
                (string) ($episode['conflict_timestamp'] ?? $startedAt)
            );
        }

        return [
            'record_type' => $onEvent !== null
                ? 'episode'
                : ((($episode['conflict_timestamp'] ?? null) !== null)
                    ? 'relay_conflict_group'
                    : 'relay_boundary_event'),
            'episode_record_key' => $episodeId,
            'device_episode_id' => $deviceEpisodeId,
            'device_id' => $deviceId,
            'on_event_id' => $onEvent?->id,
            'off_event_id' => $offEvent?->id,
            'relay_event_uuids' => implode('|', array_filter([
                $onEvent?->event_uuid,
                $offEvent?->event_uuid,
            ])),
            'relay_event_sequences' => implode('|', array_filter([
                $onEvent?->event_sequence,
                $offEvent?->event_sequence,
            ], fn ($value) => $value !== null)),
            'device_session_ids' => implode('|', array_filter([
                $onEvent?->device_session_id,
                $offEvent?->device_session_id,
            ])),
            'device_event_timestamps' => implode('|', array_filter([
                $onEvent?->device_event_at,
                $offEvent?->device_event_at,
            ])),
            'server_received_timestamps' => implode('|', array_filter([
                $onEvent?->received_at,
                $offEvent?->received_at,
            ])),
            'operating_modes_observed' => implode('|', array_filter([
                $onEvent?->operating_mode,
                $offEvent?->operating_mode,
            ])),
            'motion_timeouts_observed_seconds' => implode('|', array_filter([
                $onEvent?->motion_timeout_seconds,
                $offEvent?->motion_timeout_seconds,
            ], fn ($value) => $value !== null)),
            'timestamp_sync_statuses' => implode('|', array_filter([
                $onEvent?->timestamp_sync_status,
                $offEvent?->timestamp_sync_status,
            ])),
            'conflict_timestamp' => $episode['conflict_timestamp'] ?? null,
            'conflicting_relay_event_ids' => $episode['conflicting_relay_event_ids'],
            'conflicting_relay_event_trace_json' => $episode['conflicting_relay_event_trace_json'] ?? null,
            'unpaired_relay_event_ids' => $episode['unpaired_relay_event_ids'] ?? null,
            'unpaired_relay_event_trace_json' => $episode['unpaired_relay_event_trace_json'] ?? null,
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'duration_seconds' => $verifiedDuration,
            'reported_transition_elapsed_seconds' => $reportedElapsed,
            'relay_source' => $episode['source'],
            'lifecycle_status' => $lifecycle?->status,
            'episode_metadata_status' => $lifecycle?->metadata_status,
            'episode_metadata_reason' => $lifecycle?->metadata_reason,
            'opening_data_origin' => $episode['opening_data_origin'],
            'closing_data_origin' => $episode['closing_data_origin'],
            'motion_report_count_observed' => $intervalMotions->count(),
            'motion_true_event_count_observed' => $trueMotions->count(),
            'motion_false_event_count_observed' => $intervalMotions->count() - $trueMotions->count(),
            'motion_event_trace_json' => json_encode(
                $intervalMotions->map(fn ($motion) => [
                    'id' => $motion->id,
                    'event_uuid' => $motion->event_uuid,
                    'episode_id' => $motion->episode_id,
                    'device_session_id' => $motion->device_session_id,
                    'event_sequence' => $motion->event_sequence,
                    'motion_detected' => (bool) $motion->motion_detected,
                    'detected_at' => $motion->detected_at,
                    'device_event_at' => $motion->device_event_at,
                    'created_at' => $motion->created_at,
                    'received_at' => $motion->received_at,
                    'operating_mode' => $motion->operating_mode,
                    'motion_timeout_seconds' => $motion->motion_timeout_seconds,
                    'timestamp_sync_status' => $motion->timestamp_sync_status,
                    'data_origin' => $motion->data_origin,
                ])->values()->all(),
                JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ),
            'first_true_motion_received_at' => $firstTrue?->detected_at,
            'seconds_to_first_true_motion' => $firstTrue !== null && $startedAt !== null
                ? Carbon::parse($firstTrue->detected_at)->getTimestamp() - Carbon::parse($startedAt)->getTimestamp()
                : null,
            'last_true_motion_received_at' => $lastTrue?->detected_at,
            'seconds_since_last_true_motion_at_end' => $lastTrue !== null && $endedAt !== null
                ? Carbon::parse($endedAt)->getTimestamp() - Carbon::parse($lastTrue->detected_at)->getTimestamp()
                : null,
            'motion_telemetry_completeness' => 'unverifiable_no_delivery_audit',
            'relay_transition_completeness' => 'unverifiable_no_delivery_audit',
            'duration_basis' => 'elapsed_between_reported_transitions_not_verified_physical_continuity',
            'energy_record_date_context' => $energyDate,
            'energy_record_id_context' => $energyRecord?->id,
            'energy_record_relay_on_seconds_daily_estimate' => $energyRecord?->relay_on_seconds,
            'energy_record_kwh_daily_estimate' => $energyRecord?->energy_kwh,
            'energy_record_cost_daily_estimate' => $energyRecord?->estimated_cost,
            'current_timeout_context_seconds' => $settings?->motion_timeout_seconds,
            'current_schedule_on_context' => $settings?->schedule_on,
            'current_schedule_off_context' => $settings?->schedule_off,
            'settings_last_updated_at' => $settings?->updated_at,
            'unused_motion_seconds' => null,
            'activity_label' => null,
            'eligibility_status' => $reasons === [] ? 'eligible' : 'unknown',
            'unknown_reason' => implode(';', array_values(array_unique($reasons))),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function writeCsv(string $path, Collection $rows): void
    {
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open dataset CSV: {$path}");
        }

        try {
            fputcsv($handle, self::COLUMNS);

            foreach ($rows as $row) {
                fputcsv($handle, array_map(
                    fn (string $column) => $row[$column] ?? '',
                    self::COLUMNS
                ));
            }
        } finally {
            fclose($handle);
        }
    }
}
