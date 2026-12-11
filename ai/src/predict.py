
#!/usr/bin/env python
"""Predict lighting activity using a saved Random Forest model."""

from __future__ import annotations

import argparse
import json
from pathlib import Path

import joblib
import pandas as pd

FEATURES = [
    "duration_seconds",
    "motion_report_count_observed",
    "motion_true_event_count_observed",
    "motion_false_event_count_observed",
    "seconds_to_first_true_motion",
    "relay_source",
]

DEFAULT_MODEL = Path(
    "ai/synthetic_output/models/lighting-activity-rf-v1.joblib"
)


def predict(model_path: Path, values: dict) -> dict:
    if not model_path.exists():
        raise FileNotFoundError(f"Model not found: {model_path}")

    artifact = joblib.load(model_path)

    if not isinstance(artifact, dict) or "pipeline" not in artifact:
        raise ValueError("Invalid model artifact: missing pipeline.")

    model = artifact["pipeline"]
    expected_features = artifact.get("features", FEATURES)

    missing = set(expected_features) - set(values)
    if missing:
        raise ValueError(f"Missing features: {', '.join(sorted(missing))}")

    frame = pd.DataFrame([
        {key: values[key] for key in expected_features}
    ])

    prediction = model.predict(frame)[0]

    probabilities = {}
    if hasattr(model, "predict_proba"):
        raw = model.predict_proba(frame)[0]
        probabilities = {
            str(label): round(float(probability), 4)
            for label, probability in zip(model.classes_, raw)
        }

    return {
        "model_version": artifact.get("model_version"),
        "prediction": str(prediction),
        "probabilities": probabilities,
        "data_origin": "synthetic_model",
        "model_path": str(model_path),
        "warning": (
            "This model was trained on synthetic records. "
            "Predictions are for pipeline testing only, "
            "not validated real-world lighting recommendations."
        ),
    }


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--model", type=Path, default=DEFAULT_MODEL)
    parser.add_argument("--duration", type=int, default=180)
    parser.add_argument("--motion-reports", type=int, default=5)
    parser.add_argument("--true-motions", type=int, default=3)
    parser.add_argument("--false-motions", type=int, default=2)
    parser.add_argument("--first-motion", type=int, default=10)
    parser.add_argument("--relay-source", default="automatic")

    args = parser.parse_args()

    values = {
        "duration_seconds": args.duration,
        "motion_report_count_observed": args.motion_reports,
        "motion_true_event_count_observed": args.true_motions,
        "motion_false_event_count_observed": args.false_motions,
        "seconds_to_first_true_motion": args.first_motion,
        "relay_source": args.relay_source,
    }

    try:
        result = predict(args.model, values)
    except (FileNotFoundError, ValueError, OSError) as error:
        parser.exit(1, f"Prediction failed: {error}\n")

    print(json.dumps(result, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
