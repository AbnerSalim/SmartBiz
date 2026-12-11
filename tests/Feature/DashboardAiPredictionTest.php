<?php

namespace Tests\Feature;

use App\Models\AiPrediction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAiPredictionTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_handles_empty_ai_prediction_history(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('AI Prediction')
            ->assertSee('Synthetic Demo Data')
            ->assertSee('No AI predictions have been recorded yet.')
            ->assertSee('No prediction history is available.');
    }

    public function test_dashboard_displays_latest_prediction_probabilities_and_history(): void
    {
        AiPrediction::create([
            'uuid' => 'f1f1f1f1-f1f1-4f1f-8f1f-f1f1f1f1f1f1',
            'request_key' => 'f2f2f2f2-f2f2-4f2f-8f2f-f2f2f2f2f2f2',
            'model_version' => 'lighting-activity-rf-v1',
            'model_scope' => 'synthetic_demo',
            'data_origin' => 'synthetic_model',
            'status' => 'completed',
            'input_features' => [
                'duration_seconds' => 180,
                'motion_report_count_observed' => 5,
                'motion_true_event_count_observed' => 3,
                'motion_false_event_count_observed' => 2,
                'seconds_to_first_true_motion' => 10,
                'relay_source' => 'automatic',
            ],
            'predicted_label' => 'Moderate',
            'probabilities' => [
                'Efficient' => 0.20,
                'Moderate' => 0.65,
                'Potentially Wasteful' => 0.15,
            ],
            'warning' => 'Synthetic demo warning.',
            'requested_at' => now()->subMinute(),
            'completed_at' => now(),
        ]);

        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Moderate')
            ->assertSee('lighting-activity-rf-v1')
            ->assertSee('20.0%')
            ->assertSee('65.0%')
            ->assertSee('15.0%')
            ->assertSee('Prediction History')
            ->assertSee('Synthetic Demo Data')
            ->assertSee('not validated real-world ESP32 results or actual electricity savings');
    }
}
