<?php

return [
    'label_thresholds' => [
        'efficient_max_unused_motion_seconds' => (int) env(
            'LIGHTING_AI_EFFICIENT_MAX_SECONDS',
            60
        ),
        'moderate_max_unused_motion_seconds' => (int) env(
            'LIGHTING_AI_MODERATE_MAX_SECONDS',
            180
        ),
    ],
    'label_rule_version' => 'lighting-activity-v1',
    'prediction' => [
        'python_path' => env(
            'LIGHTING_AI_PYTHON_PATH',
            'D:\\school\\3rd Year\\docs\\capstone\\System\\LIGHTPROJECT\\.venv\\Scripts\\python.exe'
        ),
        'script_path' => env(
            'LIGHTING_AI_PREDICT_SCRIPT',
            base_path('ai/src/predict.py')
        ),
        'model_path' => env(
            'LIGHTING_AI_MODEL_PATH',
            base_path('ai/synthetic_output/models/lighting-activity-rf-v1.joblib')
        ),
        'timeout_seconds' => (int) env('LIGHTING_AI_PREDICT_TIMEOUT', 30),
        'demo_mode' => filter_var(
            env('LIGHTING_AI_DEMO_MODE', true),
            FILTER_VALIDATE_BOOL
        ),
    ],
];
