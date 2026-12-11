<?php

namespace App\Jobs;

use App\Exceptions\AiPredictionException;
use App\Models\AiPrediction;
use App\Services\PythonPredictionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunAiPrediction implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(private readonly int $predictionId)
    {
    }

    public function handle(PythonPredictionService $service): void
    {
        $prediction = AiPrediction::find($this->predictionId);

        if (! $prediction || $prediction->status === 'completed') {
            return;
        }

        $prediction->update([
            'status' => 'running',
            'error_code' => null,
            'error_message' => null,
        ]);

        try {
            $result = $service->predict($prediction->input_features);

            $prediction->update([
                'status' => 'completed',
                'model_version' => $result['model_version'],
                'predicted_label' => $result['predicted_label'],
                'probabilities' => $result['probabilities'],
                'completed_at' => now(),
            ]);
        } catch (AiPredictionException $exception) {
            $prediction->update([
                'status' => 'failed',
                'error_code' => $exception->errorCode,
                'error_message' => $exception->getMessage(),
                'completed_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            $prediction->update([
                'status' => 'failed',
                'error_code' => 'PREDICTION_EXECUTION_ERROR',
                'error_message' => 'An unexpected prediction execution error occurred.',
                'completed_at' => now(),
            ]);
        }
    }
}
