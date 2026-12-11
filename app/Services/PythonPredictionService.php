<?php

namespace App\Services;

use App\Exceptions\AiPredictionException;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use JsonException;

class PythonPredictionService
{
    private const ACCEPTED_LABELS = [
        'Efficient',
        'Moderate',
        'Potentially Wasteful',
    ];

    public function predict(array $features): array
    {
        if (! (bool) config('lighting_ai.prediction.demo_mode', true)) {
            throw new AiPredictionException(
                'DEMO_MODE_DISABLED',
                'Synthetic demo predictions are disabled.'
            );
        }

        $pythonPath = (string) config('lighting_ai.prediction.python_path');
        $scriptPath = (string) config('lighting_ai.prediction.script_path');
        $modelPath = (string) config('lighting_ai.prediction.model_path');
        $timeout = (int) config('lighting_ai.prediction.timeout_seconds', 30);

        if ($pythonPath === '' || ! is_file($pythonPath)) {
            throw new AiPredictionException(
                'PYTHON_INTERPRETER_NOT_FOUND',
                'The configured Python interpreter is unavailable.'
            );
        }

        if ($scriptPath === '' || ! is_file($scriptPath)) {
            throw new AiPredictionException(
                'PREDICT_SCRIPT_NOT_FOUND',
                'The prediction script is unavailable.'
            );
        }

        if ($modelPath === '' || ! is_file($modelPath)) {
            throw new AiPredictionException(
                'MODEL_NOT_FOUND',
                'The synthetic model artifact is unavailable.'
            );
        }

        $command = [
            $pythonPath,
            $scriptPath,
            '--model',
            $modelPath,
            '--duration',
            (string) $features['duration_seconds'],
            '--motion-reports',
            (string) $features['motion_report_count_observed'],
            '--true-motions',
            (string) $features['motion_true_event_count_observed'],
            '--false-motions',
            (string) $features['motion_false_event_count_observed'],
            '--first-motion',
            (string) $features['seconds_to_first_true_motion'],
            '--relay-source',
            (string) $features['relay_source'],
        ];

        try {
            $result = Process::timeout(max(1, $timeout))->run($command);
        } catch (ProcessTimedOutException) {
            throw new AiPredictionException(
                'PYTHON_TIMEOUT',
                'The Python prediction process timed out.'
            );
        }

        if (! $result->successful()) {
            throw new AiPredictionException(
                'PYTHON_PROCESS_FAILED',
                'The Python prediction process failed.'
            );
        }

        try {
            $output = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new AiPredictionException(
                'INVALID_PYTHON_JSON',
                'The Python prediction process returned invalid JSON.'
            );
        }

        if (! is_array($output)) {
            throw new AiPredictionException(
                'INVALID_PYTHON_OUTPUT',
                'The Python prediction process returned an invalid response.'
            );
        }

        $prediction = $output['prediction'] ?? null;
        if (! is_string($prediction) || ! in_array($prediction, self::ACCEPTED_LABELS, true)) {
            throw new AiPredictionException(
                'INVALID_PREDICTION_LABEL',
                'The Python prediction process returned an unknown classification label.'
            );
        }

        $probabilities = $output['probabilities'] ?? null;
        if (! is_array($probabilities)) {
            throw new AiPredictionException(
                'INVALID_PROBABILITIES',
                'The Python prediction process returned invalid probabilities.'
            );
        }

        $probabilityKeys = array_keys($probabilities);
        sort($probabilityKeys);
        $acceptedKeys = self::ACCEPTED_LABELS;
        sort($acceptedKeys);

        if ($probabilityKeys !== $acceptedKeys) {
            throw new AiPredictionException(
                'INVALID_PROBABILITIES',
                'The Python prediction process must return exactly the Efficient, Moderate, and Potentially Wasteful probability keys.'
            );
        }

        $probabilityTotal = 0.0;

        foreach ($probabilities as $probability) {
            if ((! is_int($probability) && ! is_float($probability))
                || $probability < 0
                || $probability > 1
            ) {
                throw new AiPredictionException(
                    'INVALID_PROBABILITIES',
                    'The Python prediction process returned invalid probabilities.'
                );
            }

            $probabilityTotal += (float) $probability;
        }

        if (abs($probabilityTotal - 1.0) > 0.000001) {
            throw new AiPredictionException(
                'INVALID_PROBABILITIES',
                'The Python prediction probabilities must sum to approximately 1.0.'
            );
        }

        return [
            'model_version' => is_string($output['model_version'] ?? null)
                ? $output['model_version']
                : 'lighting-activity-rf-v1',
            'predicted_label' => $prediction,
            'probabilities' => $probabilities,
        ];
    }
}
