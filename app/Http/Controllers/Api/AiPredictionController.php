<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\RunAiPrediction;
use App\Models\AiPrediction;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AiPredictionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'request_key' => ['required', 'uuid'],
            'duration_seconds' => ['required', 'integer', 'min:0', 'max:86400'],
            'motion_report_count_observed' => ['required', 'integer', 'min:0', 'max:100000'],
            'motion_true_event_count_observed' => ['required', 'integer', 'min:0', 'max:100000'],
            'motion_false_event_count_observed' => ['required', 'integer', 'min:0', 'max:100000'],
            'seconds_to_first_true_motion' => ['required', 'integer', 'min:0', 'max:86400'],
            'relay_source' => ['required', 'string', 'in:automatic,manual,schedule'],
        ]);

        if (! (bool) config('lighting_ai.prediction.demo_mode', true)) {
            return response()->json([
                'success' => false,
                'status' => 'skipped',
                'error_code' => 'DEMO_MODE_DISABLED',
                'message' => 'Synthetic demo predictions are disabled.',
            ], 503);
        }

        $inputFeatures = [
            'duration_seconds' => $validated['duration_seconds'],
            'motion_report_count_observed' => $validated['motion_report_count_observed'],
            'motion_true_event_count_observed' => $validated['motion_true_event_count_observed'],
            'motion_false_event_count_observed' => $validated['motion_false_event_count_observed'],
            'seconds_to_first_true_motion' => $validated['seconds_to_first_true_motion'],
            'relay_source' => $validated['relay_source'],
        ];

        $existing = AiPrediction::where('request_key', $validated['request_key'])->first();

        if ($existing) {
            if (! $this->inputPayloadsMatch($existing->input_features, $inputFeatures)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'REQUEST_PAYLOAD_CONFLICT',
                    'message' => 'The request_key was already used with different input features.',
                    'request_key' => $validated['request_key'],
                ], 409);
            }

            return response()->json([
                'success' => true,
                'duplicate' => true,
                ...$this->predictionResponse($existing),
            ], 200);
        }

        $created = true;

        try {
            $prediction = DB::transaction(function () use ($validated, $inputFeatures) {
                return AiPrediction::create([
                    'uuid' => (string) Str::uuid(),
                    'request_key' => $validated['request_key'],
                    'model_scope' => 'synthetic_demo',
                    'data_origin' => 'synthetic_model',
                    'status' => 'pending',
                    'input_features' => $inputFeatures,
                    'warning' => $this->warning(),
                    'requested_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            if (! $this->isRequestKeyUniqueViolation($exception)) {
                throw $exception;
            }

            $prediction = AiPrediction::where('request_key', $validated['request_key'])->first();

            if (! $prediction) {
                throw $exception;
            }

            if (! $this->inputPayloadsMatch($prediction->input_features, $inputFeatures)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'REQUEST_PAYLOAD_CONFLICT',
                    'message' => 'The request_key was already used with different input features.',
                    'request_key' => $validated['request_key'],
                ], 409);
            }

            $created = false;
        }

        if ($created) {
            RunAiPrediction::dispatch($prediction->id);
            $prediction->refresh();
        }

        return response()->json([
            'success' => true,
            'duplicate' => ! $created,
            'prediction_id' => $prediction->uuid,
            'status' => $prediction->status,
            'model_version' => $prediction->model_version,
            'prediction' => $prediction->predicted_label,
            'probabilities' => $prediction->probabilities,
            'data_origin' => $prediction->data_origin,
            'model_scope' => $prediction->model_scope,
            'warning' => $prediction->warning,
            'error_code' => $prediction->error_code,
        ], $created ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        $predictions = AiPrediction::query()
            ->latest('requested_at')
            ->paginate(min((int) $request->integer('per_page', 20), 100));

        return response()->json([
            'success' => true,
            'predictions' => $predictions->getCollection()->map(
                fn (AiPrediction $prediction) => $this->serialize($prediction)
            )->values(),
            'meta' => [
                'current_page' => $predictions->currentPage(),
                'last_page' => $predictions->lastPage(),
                'per_page' => $predictions->perPage(),
                'total' => $predictions->total(),
            ],
        ]);
    }

    public function show(AiPrediction $prediction): JsonResponse
    {
        return response()->json([
            'success' => true,
            'prediction' => $this->serialize($prediction),
        ]);
    }

    private function serialize(AiPrediction $prediction): array
    {
        return [
            'prediction_id' => $prediction->uuid,
            'request_key' => $prediction->request_key,
            'status' => $prediction->status,
            'model_version' => $prediction->model_version,
            'model_scope' => $prediction->model_scope,
            'data_origin' => $prediction->data_origin,
            'input_features' => $prediction->input_features,
            'prediction' => $prediction->predicted_label,
            'probabilities' => $prediction->probabilities,
            'warning' => $prediction->warning,
            'error_code' => $prediction->error_code,
            'requested_at' => $prediction->requested_at?->toIso8601String(),
            'completed_at' => $prediction->completed_at?->toIso8601String(),
        ];
    }

    private function inputPayloadsMatch(array $original, array $submitted): bool
    {
        ksort($original);
        ksort($submitted);

        return $original === $submitted;
    }

    private function isRequestKeyUniqueViolation(QueryException $exception): bool
    {
        $previous = $exception->getPrevious();
        $message = strtolower($previous?->getMessage() ?? $exception->getMessage());

        $isUniqueViolation = str_contains($message, 'unique constraint')
            || str_contains($message, 'duplicate entry')
            || str_contains($message, 'duplicate key');

        if (! $isUniqueViolation) {
            return false;
        }

        return str_contains($message, 'ai_predictions.request_key')
            || str_contains($message, 'ai_predictions_request_key_unique')
            || str_contains($message, 'for key')
                && str_contains($message, 'request_key');
    }

    private function predictionResponse(AiPrediction $prediction): array
    {
        return [
            'prediction_id' => $prediction->uuid,
            'status' => $prediction->status,
            'model_version' => $prediction->model_version,
            'prediction' => $prediction->predicted_label,
            'probabilities' => $prediction->probabilities,
            'data_origin' => $prediction->data_origin,
            'model_scope' => $prediction->model_scope,
            'warning' => $prediction->warning,
            'error_code' => $prediction->error_code,
        ];
    }

    private function warning(): string
    {
        return 'This model was trained on synthetic records. Predictions are for pipeline testing only and are not validated real-world ESP32 results.';
    }
}
