<?php

namespace Tests\Feature;

use App\Exceptions\AiPredictionException;
use App\Models\AiPrediction;
use App\Models\User;
use App\Services\PythonPredictionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PDOException;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class AiPredictionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('lighting_ai.prediction.demo_mode', true);
        config()->set(
            'lighting_ai.prediction.python_path',
            'D:\\school\\3rd Year\\docs\\capstone\\System\\LIGHTPROJECT\\.venv\\Scripts\\python.exe'
        );
        config()->set(
            'lighting_ai.prediction.script_path',
            base_path('ai/src/predict.py')
        );
        config()->set(
            'lighting_ai.prediction.model_path',
            base_path('ai/synthetic_output/models/lighting-activity-rf-v1.joblib')
        );
        config()->set('lighting_ai.prediction.timeout_seconds', 30);

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_api_routes_require_authentication(): void
    {
        auth()->forgetGuards();

        $this->postJson('/api/ai/predictions', $this->demoFeatures())
            ->assertUnauthorized();
    }

    public function test_valid_demo_prediction_is_saved_and_returned(): void
    {
        Process::fake([
            '*' => Process::result(json_encode([
                'model_version' => 'lighting-activity-rf-v1',
                'prediction' => 'Moderate',
                'probabilities' => [
                    'Efficient' => 0.20,
                    'Moderate' => 0.65,
                    'Potentially Wasteful' => 0.15,
                ],
            ])),
        ]);

        $response = $this->postJson('/api/ai/predictions', [
            'request_key' => '11111111-1111-4111-8111-111111111111',
            ...$this->demoFeatures(),
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('prediction', 'Moderate')
            ->assertJsonPath('data_origin', 'synthetic_model')
            ->assertJsonPath('model_scope', 'synthetic_demo')
            ->assertJsonFragment(['Efficient' => 0.2]);

        $this->assertDatabaseHas('ai_predictions', [
            'request_key' => '11111111-1111-4111-8111-111111111111',
            'status' => 'completed',
            'predicted_label' => 'Moderate',
            'model_scope' => 'synthetic_demo',
            'data_origin' => 'synthetic_model',
        ]);
        $this->assertNotNull(AiPrediction::first()->completed_at);
    }

    public function test_duplicate_request_key_returns_existing_prediction(): void
    {
        Process::fake([
            '*' => Process::result(json_encode([
                'model_version' => 'lighting-activity-rf-v1',
                'prediction' => 'Efficient',
                'probabilities' => [
                    'Efficient' => 0.70,
                    'Moderate' => 0.20,
                    'Potentially Wasteful' => 0.10,
                ],
            ])),
        ]);

        $payload = [
            'request_key' => '22222222-2222-4222-8222-222222222222',
            ...$this->demoFeatures(),
        ];

        $this->postJson('/api/ai/predictions', $payload)->assertCreated();
        $this->postJson('/api/ai/predictions', $payload)
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertDatabaseCount('ai_predictions', 1);
    }

    public function test_duplicate_request_key_with_different_payload_returns_conflict(): void
    {
        AiPrediction::create([
            'uuid' => 'aaaa1111-1111-4111-8111-111111111111',
            'request_key' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd',
            'model_scope' => 'synthetic_demo',
            'data_origin' => 'synthetic_model',
            'status' => 'completed',
            'input_features' => $this->demoFeatures(),
            'predicted_label' => 'Moderate',
            'probabilities' => [
                'Efficient' => 0.20,
                'Moderate' => 0.65,
                'Potentially Wasteful' => 0.15,
            ],
            'warning' => 'Synthetic demo warning.',
            'requested_at' => now(),
            'completed_at' => now(),
        ]);

        $changedPayload = [
            'request_key' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd',
            ...$this->demoFeatures(),
            'duration_seconds' => 360,
        ];

        $this->postJson('/api/ai/predictions', $changedPayload)
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'REQUEST_PAYLOAD_CONFLICT')
            ->assertJsonPath('request_key', 'dddddddd-dddd-4ddd-8ddd-dddddddddddd');

        $this->assertDatabaseCount('ai_predictions', 1);
    }

    public function test_request_key_unique_constraint_fallback_returns_existing_prediction(): void
    {
        $requestKey = 'f0f0f0f0-f0f0-4f0f-8f0f-f0f0f0f0f0f0';
        $features = $this->demoFeatures();

        $databaseManager = DB::getFacadeRoot();

        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(function () use ($requestKey, $features): never {
                AiPrediction::create([
                    'uuid' => 'f1f1f1f1-f1f1-4f1f-8f1f-f1f1f1f1f1f1',
                    'request_key' => $requestKey,
                    'model_scope' => 'synthetic_demo',
                    'data_origin' => 'synthetic_model',
                    'status' => 'completed',
                    'input_features' => $features,
                    'predicted_label' => 'Moderate',
                    'probabilities' => [
                        'Efficient' => 0.20,
                        'Moderate' => 0.65,
                        'Potentially Wasteful' => 0.15,
                    ],
                    'warning' => 'Synthetic demo warning.',
                    'requested_at' => now(),
                    'completed_at' => now(),
                ]);

                $pdoException = new PDOException(
                    "Duplicate entry '{$requestKey}' for key 'ai_predictions_ai_predictions_request_key_unique'",
                    1062
                );

                throw new QueryException(
                    'mysql',
                    'insert into `ai_predictions` (`request_key`) values (?)',
                    [$requestKey],
                    $pdoException
                );
            });

        $this->postJson('/api/ai/predictions', [
            'request_key' => $requestKey,
            ...$features,
        ])
            ->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('prediction', 'Moderate');

        DB::swap($databaseManager);
        $this->assertDatabaseCount('ai_predictions', 1);
    }

    public function test_unrelated_database_exception_is_rethrown(): void
    {
        $requestKey = 'f2f2f2f2-f2f2-4f2f-8f2f-f2f2f2f2f2f2';

        $databaseManager = DB::getFacadeRoot();

        DB::shouldReceive('transaction')
            ->once()
            ->andThrow(new QueryException(
                'mysql',
                'insert into `ai_predictions` (`uuid`) values (?)',
                ['collision'],
                new PDOException('Database connection failed', 2002)
            ));

        $this->withoutExceptionHandling();

        try {
            $this->postJson('/api/ai/predictions', [
                'request_key' => $requestKey,
                ...$this->demoFeatures(),
            ]);
            $this->fail('Expected an unrelated QueryException to be rethrown.');
        } catch (QueryException $exception) {
            $this->assertInstanceOf(QueryException::class, $exception);
        } finally {
            DB::swap($databaseManager);
        }
    }

    public function test_prediction_history_routes_return_saved_records(): void
    {
        $prediction = AiPrediction::create([
            'uuid' => '33333333-3333-4333-8333-333333333333',
            'request_key' => '44444444-4444-4444-8444-444444444444',
            'model_version' => 'lighting-activity-rf-v1',
            'model_scope' => 'synthetic_demo',
            'data_origin' => 'synthetic_model',
            'status' => 'completed',
            'input_features' => $this->demoFeatures(),
            'predicted_label' => 'Efficient',
            'probabilities' => [
                'Efficient' => 0.80,
                'Moderate' => 0.15,
                'Potentially Wasteful' => 0.05,
            ],
            'warning' => 'Synthetic demo warning.',
            'requested_at' => now(),
            'completed_at' => now(),
        ]);

        $this->getJson('/api/ai/predictions')
            ->assertOk()
            ->assertJsonPath('predictions.0.prediction_id', $prediction->uuid)
            ->assertJsonPath('predictions.0.data_origin', 'synthetic_model');

        $this->getJson('/api/ai/predictions/'.$prediction->uuid)
            ->assertOk()
            ->assertJsonPath('prediction.prediction', 'Efficient');
    }

    public function test_missing_python_interpreter_is_saved_as_failed(): void
    {
        config()->set('lighting_ai.prediction.python_path', 'D:\\missing\\python.exe');

        $this->postJson('/api/ai/predictions', [
            'request_key' => '55555555-5555-4555-8555-555555555555',
            ...$this->demoFeatures(),
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'PYTHON_INTERPRETER_NOT_FOUND');
    }

    public function test_missing_model_is_saved_as_failed(): void
    {
        config()->set('lighting_ai.prediction.model_path', base_path('ai/synthetic_output/models/missing.joblib'));

        $this->postJson('/api/ai/predictions', [
            'request_key' => '66666666-6666-4666-8666-666666666666',
            ...$this->demoFeatures(),
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'MODEL_NOT_FOUND');
    }

    public function test_failed_process_is_saved_as_failed(): void
    {
        Process::fake([
            '*' => Process::result('', 'process error', 1),
        ]);

        $this->postJson('/api/ai/predictions', [
            'request_key' => '77777777-7777-4777-8777-777777777777',
            ...$this->demoFeatures(),
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'PYTHON_PROCESS_FAILED');
    }

    public function test_invalid_json_is_saved_as_failed(): void
    {
        Process::fake([
            '*' => Process::result('{not-json'),
        ]);

        $this->postJson('/api/ai/predictions', [
            'request_key' => '88888888-8888-4888-8888-888888888888',
            ...$this->demoFeatures(),
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'INVALID_PYTHON_JSON');
    }

    public function test_invalid_prediction_label_is_saved_as_failed(): void
    {
        Process::fake([
            '*' => Process::result(json_encode([
                'model_version' => 'lighting-activity-rf-v1',
                'prediction' => 'Unknown',
                'probabilities' => [],
            ])),
        ]);

        $this->postJson('/api/ai/predictions', [
            'request_key' => '99999999-9999-4999-8999-999999999999',
            ...$this->demoFeatures(),
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'INVALID_PREDICTION_LABEL');
    }

    public function test_missing_probability_key_is_saved_as_failed(): void
    {
        Process::fake([
            '*' => Process::result(json_encode([
                'model_version' => 'lighting-activity-rf-v1',
                'prediction' => 'Moderate',
                'probabilities' => [
                    'Efficient' => 0.20,
                    'Moderate' => 0.80,
                ],
            ])),
        ]);

        $this->postJson('/api/ai/predictions', [
            'request_key' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee',
            ...$this->demoFeatures(),
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'INVALID_PROBABILITIES');

        $this->assertDatabaseCount('ai_predictions', 1);
    }

    public function test_extra_probability_key_is_saved_as_failed(): void
    {
        Process::fake([
            '*' => Process::result(json_encode([
                'model_version' => 'lighting-activity-rf-v1',
                'prediction' => 'Moderate',
                'probabilities' => [
                    'Efficient' => 0.20,
                    'Moderate' => 0.65,
                    'Potentially Wasteful' => 0.15,
                    'Unknown' => 0.00,
                ],
            ])),
        ]);

        $this->postJson('/api/ai/predictions', [
            'request_key' => 'eeee1111-1111-4111-8111-111111111111',
            ...$this->demoFeatures(),
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'INVALID_PROBABILITIES');
    }

    public function test_string_probability_is_saved_as_failed(): void
    {
        Process::fake([
            '*' => Process::result(json_encode([
                'model_version' => 'lighting-activity-rf-v1',
                'prediction' => 'Moderate',
                'probabilities' => [
                    'Efficient' => '0.20',
                    'Moderate' => 0.65,
                    'Potentially Wasteful' => 0.15,
                ],
            ])),
        ]);

        $this->postJson('/api/ai/predictions', [
            'request_key' => 'eeee2222-2222-4222-8222-222222222222',
            ...$this->demoFeatures(),
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'INVALID_PROBABILITIES');
    }

    public function test_probabilities_must_sum_to_one(): void
    {
        Process::fake([
            '*' => Process::result(json_encode([
                'model_version' => 'lighting-activity-rf-v1',
                'prediction' => 'Moderate',
                'probabilities' => [
                    'Efficient' => 0.20,
                    'Moderate' => 0.40,
                    'Potentially Wasteful' => 0.20,
                ],
            ])),
        ]);

        $this->postJson('/api/ai/predictions', [
            'request_key' => 'eeee3333-3333-4333-8333-333333333333',
            ...$this->demoFeatures(),
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'INVALID_PROBABILITIES');
    }

    public function test_probability_out_of_range_is_saved_as_failed(): void
    {
        Process::fake([
            '*' => Process::result(json_encode([
                'model_version' => 'lighting-activity-rf-v1',
                'prediction' => 'Moderate',
                'probabilities' => [
                    'Efficient' => 0.20,
                    'Moderate' => 1.20,
                    'Potentially Wasteful' => -0.40,
                ],
            ])),
        ]);

        $this->postJson('/api/ai/predictions', [
            'request_key' => 'eeee4444-4444-4444-8444-444444444444',
            ...$this->demoFeatures(),
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'INVALID_PROBABILITIES');
    }

    public function test_python_timeout_is_saved_as_failed(): void
    {
        $this->mock(PythonPredictionService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('predict')
                ->once()
                ->andThrow(new AiPredictionException(
                    'PYTHON_TIMEOUT',
                    'The Python prediction process timed out.'
                ));
        });

        $this->postJson('/api/ai/predictions', [
            'request_key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            ...$this->demoFeatures(),
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error_code', 'PYTHON_TIMEOUT');
    }

    public function test_demo_mode_can_return_service_unavailable(): void
    {
        config()->set('lighting_ai.prediction.demo_mode', false);

        $this->postJson('/api/ai/predictions', [
            'request_key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
            ...$this->demoFeatures(),
        ])
            ->assertStatus(503)
            ->assertJsonPath('error_code', 'DEMO_MODE_DISABLED');

        $this->assertDatabaseCount('ai_predictions', 0);
    }

    public function test_feature_validation_rejects_missing_explicit_demo_features(): void
    {
        $this->postJson('/api/ai/predictions', [
            'request_key' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'duration_seconds',
                'motion_report_count_observed',
                'motion_true_event_count_observed',
                'motion_false_event_count_observed',
                'seconds_to_first_true_motion',
                'relay_source',
            ]);

        $this->assertDatabaseCount('ai_predictions', 0);
    }

    private function demoFeatures(): array
    {
        return [
            'duration_seconds' => 180,
            'motion_report_count_observed' => 5,
            'motion_true_event_count_observed' => 3,
            'motion_false_event_count_observed' => 2,
            'seconds_to_first_true_motion' => 10,
            'relay_source' => 'automatic',
        ];
    }
}
