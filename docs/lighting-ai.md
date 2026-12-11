# SmartBiz AI Component

## Overview

The SmartBiz AI component classifies lighting activity into three labels:

- `Efficient`
- `Moderate`
- `Potentially Wasteful`

The component is implemented in Python with pandas and scikit-learn. Joblib saves and loads the trained model. Laravel communicates with the Python prediction script through a queue job and process service.

AI predictions are informational and do not directly control the LED. Manual, automatic, and scheduled relay commands remain separate from prediction processing.

## Primary `ai/src/` pipeline

The primary dataset, training, evaluation, and prediction files are under `ai/src/`:

- `ai/src/generate_synthetic_dataset.py` creates synthetic demo records.
- `ai/src/prepare_dataset.py` prepares eligible real-dataset rows from a Laravel export.
- `ai/src/train_model.py` trains a model when a real eligible dataset is usable.
- `ai/src/evaluate_model.py` independently evaluates the synthetic model.
- `ai/src/predict.py` loads a Joblib model and returns one label and class probabilities.

The Python dependencies are listed in `ai/requirements.txt`:

- pandas
- scikit-learn
- Joblib

## Separate `scripts/` workflow

The project also contains `scripts/train_lighting_activity.py` and `scripts/requirements-ai.txt`. This is a separate training workflow that reads the Laravel export and writes its results under `storage/app/lighting-ai/`.

The primary `ai/src/train_model.py` workflow writes real-model reports under `ai/reports/` and uses `ai/data/real_episodes.csv` as its prepared real dataset output.

These two workflows have different default output locations. They should not be combined or used as if they were the same dataset pipeline.

## Synthetic dataset generation

The synthetic dataset is for testing and demonstration. It is not ESP32 sensor data.

From the Laravel project root, run:

```powershell
python ai/src/generate_synthetic_dataset.py
```

The default script output is:

- `ai/data/synthetic_episodes.csv`
- `ai/reports/synthetic_dataset_report.json`

The default dataset contains 300 records: 100 `Efficient`, 100 `Moderate`, and 100 `Potentially Wasteful`. The generator uses a fixed random seed and simplified assumptions.

Synthetic data must not be mixed with the real-dataset preparation workflow.

## Synthetic model training and evaluation

The primary synthetic model pipeline uses a chronological 80/20 split:

- 240 training records
- 60 testing records

The model uses six input features:

- `duration_seconds`
- `motion_report_count_observed`
- `motion_true_event_count_observed`
- `motion_false_event_count_observed`
- `seconds_to_first_true_motion`
- `relay_source`

The model is a `RandomForestClassifier` configured with 300 decision trees in the synthetic training pipeline. Numeric values are prepared through median imputation, while `relay_source` is converted using one-hot encoding.

Train the primary real-dataset script only after a valid eligible export exists:

```powershell
python ai/src/train_model.py
```

By default, this script reads `storage/app/lighting-ai/episodes.csv` and writes reports under `ai/reports/`.

Evaluate the existing synthetic model independently:

```powershell
python ai/src/evaluate_model.py
```

The existing synthetic model is:

```text
ai/synthetic_output/models/lighting-activity-rf-v1.joblib
```

Evaluation reports are stored under:

```text
ai/synthetic_output/reports/
```

Synthetic evaluation results do not establish real-world accuracy. The results do not measure actual electricity savings or verified ESP32 behavior.

## Current status

The current real-world dataset preparation report contains zero eligible episodes. No valid real-data model is trained or reported.

The Laravel exporter preserves relay episode boundaries, event IDs, motion summaries, settings context, and Unknown reasons. It does not modify source records or invent labels from missing motion reports or estimated energy records.

Rule thresholds are provisional policy configuration, not discovered facts:

- Efficient: unused-motion seconds at or below `LIGHTING_AI_EFFICIENT_MAX_SECONDS` (default 60).
- Moderate: above the Efficient limit and at or below `LIGHTING_AI_MODERATE_MAX_SECONDS` (default 180).
- Potentially Wasteful: above the Moderate limit.

These settings are recorded as policy metadata. They are not applied unless historical timeout and reliable motion coverage become available.

## Generate the dataset

From the Laravel project root, with the MySQL connection configured:

```powershell
php artisan ai:prepare-lighting-dataset
```

The command writes:

- `storage/app/lighting-ai/episodes.csv`: eligible rows only; currently header-only.
- `storage/app/lighting-ai/unknown_episodes.csv`: excluded/Unknown episode candidates, ambiguous relay timestamp groups, and unpaired relay boundary records, with source IDs and reasons. Together these rows retain every current relay event ID.
- `storage/app/lighting-ai/dataset_summary.json`: raw event counts, candidate and eligibility counts, reason counts, thresholds, and limitations.

Relay events are ordered by device, `changed_at`, and ID. A start requires a known OFF followed by ON. Ambiguous same-timestamp opposing states, unknown starts, and episodes still open at export are retained as Unknown entries. `duration_seconds` is populated only for a structurally bounded episode, but current delivery completeness is still unverified, so these rows remain Unknown; `reported_transition_elapsed_seconds` records the raw timestamp difference and must not be interpreted as proof the light stayed ON continuously. Motion feature timestamps are treated as received/report timestamps, not exact physical sensor times. Motion event counts describe records observed in the database, not complete physical transitions.

The current settings values and their `updated_at` time are exported as context only; they are never applied retroactively. Schedule and manual source episodes remain Unknown unless historical intent can be established. Daily energy-record values for an episode's start date are copied as context only. They are estimates derived from relay time and bulb wattage; no electrical current sensor exists.

The summary's Unknown reason counts are non-exclusive: one episode may have multiple independent blockers. Relay conflict groups and unpaired relay boundary records are reported separately from episode counts.

## Device event metadata contract

The existing authenticated `/api/device/motion` and `/api/device/relay` routes remain in place. New metadata fields are optional, so legacy firmware payloads remain accepted. New firmware should send a unique `event_uuid` for each event and reuse that same ID verbatim when retrying it. Replaying a stored event returns HTTP 200 with `duplicate: true`; reusing its ID with a different payload returns HTTP 409. Sequence numbers are scoped to a `device_session_id`; stale relay sequence submissions within that same session are rejected with HTTP 409 rather than changing the latest relay state.

Example motion request (no credentials shown):

```json
{
  "event_uuid": "33333333-3333-4333-8333-333333333333",
  "episode_id": "aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa",
  "device_session_id": "bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb",
  "event_sequence": 12,
  "motion_detected": true,
  "device_event_at": "2026-12-10T07:00:00Z",
  "timestamp_sync_status": "synchronized",
  "operating_mode": "AUTO",
  "motion_timeout_seconds": 30
}
```

Example relay ON/OFF request shape:

```json
{
  "event_uuid": "44444444-4444-4444-8444-444444444444",
  "episode_id": "aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa",
  "device_session_id": "bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb",
  "event_sequence": 13,
  "is_on": false,
  "source": "automatic",
  "device_event_at": "2026-12-10T07:02:00Z",
  "timestamp_sync_status": "synchronized",
  "operating_mode": "AUTO",
  "motion_timeout_seconds": 30
}
```

`device_event_at` is nullable and is never substituted with server time. `received_at` is recorded separately on new API rows. The pre-existing `detected_at` / `changed_at` fields keep their legacy behavior for existing application screens; they are not proof of device event time. Missing sync status means unknown. The API does not fill the event timeout from current settings: firmware must send the value actually in effect, or the dataset will exclude the event. An episode is usable only when automatic ON, its motion records, and its closing OFF all carry the same client-generated episode UUID and compatible AUTO/timeout metadata. Manual/schedule source or non-AUTO mode is excluded.

The API persists IDs and metadata but does not generate an episode ID for the ESP32. Only firmware can assign an identifier before sending the motion and relay records that must share it. The current repository does not contain ESP32 firmware source, so firmware episode lifecycle, persistent retry queue, FIFO delivery, reboot/session-ID behavior, and accurate event-clock synchronization have not been implemented or verified. The firmware source file (Arduino `.ino` / PlatformIO `src/main.cpp` and any associated headers) is required before safely implementing those pieces. A session sequence guard cannot detect a stale submission from an earlier session if the device clock is unsynchronized; firmware must drain its durable queue in order and coordinate reboot/session semantics.

The additive migration `2026_12_10_150000_add_episode_delivery_metadata_to_event_tables` adds nullable metadata columns and indexes. Existing historical rows remain unchanged with the new columns set to `NULL`. For legacy motion requests, `detected_at` retains its existing server-time fallback for dashboard compatibility; it must not be interpreted as a known physical event time when `device_event_at` is absent.

## Real-world dataset preparation and eligibility

From the Laravel project root, export eligible and Unknown episodes:

```powershell
php artisan ai:prepare-lighting-dataset
```

This command writes exports under `storage/app/lighting-ai/`:

- `episodes.csv` contains eligible rows.
- `unknown_episodes.csv` contains excluded and Unknown episode rows.
- `dataset_summary.json` contains counts, reasons, thresholds, and limitations.

Then prepare the real-dataset file:

```powershell
python ai/src/prepare_dataset.py
```

The script reads the Laravel export and writes `ai/data/real_episodes.csv`. This file can contain private or real sensor-derived data and is excluded from GitHub by `.gitignore`.

The real-dataset preparation script includes only rows marked eligible and with recognized labels. It does not generate or change labels. Synthetic records are rejected in the real preparation workflow.

A row remains ineligible or Unknown when data is incomplete or ambiguous, including missing historical settings, missing motion delivery evidence, unknown relay boundaries, inconsistent metadata, or unverifiable physical ON duration.

Rule thresholds are policy settings rather than verified real-world facts:

- `Efficient`: unused motion time at or below 60 seconds by default.
- `Moderate`: above 60 seconds and at or below 180 seconds by default.
- `Potentially Wasteful`: above 180 seconds.

## Separate script workflow

The separate workflow in `scripts/` is:

```powershell
python -m pip install -r scripts/requirements-ai.txt
python scripts/train_lighting_activity.py
```

Its training script reads eligible rows, requires all three labels, uses a chronological 80/20 split, validates feature columns, imputes missing values, encodes `relay_source`, and trains a seeded Random Forest.

It requires at least five training examples and two testing examples for each class. It writes `evaluation_report.json` under `storage/app/lighting-ai/` and saves a model only when the data passes its checks.

For the current project, this workflow is not a substitute for real ESP32 validation. The current export has no eligible rows, so training should not be reported as successful.

## Laravel integration

Laravel AI integration is implemented through:

- `app/Http/Controllers/Api/AiPredictionController.php`
- `app/Jobs/RunAiPrediction.php`
- `app/Services/PythonPredictionService.php`
- `ai/src/predict.py`
- `ai/synthetic_output/models/lighting-activity-rf-v1.joblib`

The API routes are protected by Sanctum and are registered in `routes/api.php`:

- `POST /api/ai/predictions`
- `GET /api/ai/predictions`
- `GET /api/ai/predictions/{prediction}`

`AiPredictionController` validates the six prediction features, creates or finds an `AiPrediction` record, and dispatches `RunAiPrediction` for new requests.

`RunAiPrediction` is a Laravel queue job. It marks the prediction as running, calls `PythonPredictionService`, and saves completed labels and probabilities. It saves an error status and code if Python execution or output validation fails.

`PythonPredictionService`:

- Loads configured Python, script, model, and timeout values.
- Runs `ai/src/predict.py` with the six input features.
- Reads the Python JSON output.
- Checks that the label and probability values are valid.
- Saves only results accepted by the configured synthetic demo rules.

The AI routes and demo behavior are controlled by `config/lighting_ai.php` and local `.env` values. Configuration values and credentials must stay private.

## Queue processing

After dispatching a prediction, Laravel queue processing must be running:

```powershell
php artisan queue:listen --tries=1 --timeout=0
```

The combined development command also starts the queue listener:

```powershell
composer run dev
```

A prediction record can show `pending`, `running`, `completed`, or `failed` status.

## Dashboard prediction display

The dashboard Blade view in `resources/views/dashboard/index.blade.php` displays:

- A warning that the data is synthetic demo data.
- The latest predicted label.
- The model version.
- The prediction timestamp.
- The probability for each of the three classes.
- A recent prediction history table.

The dashboard does not use AI output to send relay commands.

## Energy and LED limitations

Energy records in this project are estimates based on relay ON time and configured bulb wattage. They are not direct electrical measurements.

AI predictions are informational. They do not directly turn the LED on or off. LED ON/OFF commands use the separate Laravel device-command workflow and ESP32 API routes.
