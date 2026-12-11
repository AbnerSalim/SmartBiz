
import argparse
import json
from pathlib import Path

import joblib
import pandas as pd
from sklearn.metrics import (
    accuracy_score,
    classification_report,
    confusion_matrix,
    precision_score,
    recall_score,
    f1_score,
)

LABELS = ["Efficient", "Moderate", "Potentially Wasteful"]

PROJECT_ROOT = Path(__file__).resolve().parents[2]

DEFAULT_DATASET = PROJECT_ROOT / "ai" / "data" / "synthetic_episodes.csv"
DEFAULT_MODEL = (
    PROJECT_ROOT
    / "ai"
    / "synthetic_output"
    / "models"
    / "lighting-activity-rf-v1.joblib"
)
DEFAULT_OUTPUT = (
    PROJECT_ROOT
    / "ai"
    / "synthetic_output"
    / "reports"
    / "independent_evaluation_report.json"
)


def main():
    parser = argparse.ArgumentParser(
        description="Independently evaluate the synthetic Random Forest model."
    )
    parser.add_argument("--input", type=Path, default=DEFAULT_DATASET)
    parser.add_argument("--model", type=Path, default=DEFAULT_MODEL)
    parser.add_argument("--output", type=Path, default=DEFAULT_OUTPUT)
    args = parser.parse_args()

    if not args.input.exists():
        raise FileNotFoundError(f"Dataset not found: {args.input}")

    if not args.model.exists():
        raise FileNotFoundError(f"Model not found: {args.model}")

    data = pd.read_csv(args.input)

    required_columns = [
        "data_origin",
        "eligibility_status",
        "activity_label",
        "ended_at",
    ]

    missing = [column for column in required_columns if column not in data.columns]
    if missing:
        raise ValueError(f"Missing required columns: {missing}")

    if not data["data_origin"].eq("synthetic").all():
        raise ValueError("Evaluation stopped: dataset must contain synthetic records only.")

    if not data["eligibility_status"].eq("eligible").all():
        raise ValueError("Evaluation stopped: all records must be eligible.")

    if not data["activity_label"].isin(LABELS).all():
        raise ValueError("Evaluation stopped: dataset contains unknown labels.")

    data["ended_at"] = pd.to_datetime(data["ended_at"], errors="coerce")

    if data["ended_at"].isna().any():
        raise ValueError("Dataset contains invalid ended_at timestamps.")

    data = data.sort_values("ended_at").reset_index(drop=True)

    split_index = int(len(data) * 0.80)
    test_data = data.iloc[split_index:].copy()

    if test_data.empty:
        raise ValueError("No held-out test records available.")

    artifact = joblib.load(args.model)

    if not isinstance(artifact, dict) or "pipeline" not in artifact:
        raise ValueError("Invalid model artifact: pipeline not found.")

    model = artifact["pipeline"]
    features = artifact["features"]

    missing_features = [column for column in features if column not in test_data.columns]
    if missing_features:
        raise ValueError(f"Missing model features: {missing_features}")

    X_test = test_data[features]
    y_test = test_data["activity_label"]
    predictions = model.predict(X_test)

    accuracy = accuracy_score(y_test, predictions)
    precision = precision_score(
        y_test, predictions, labels=LABELS, average="macro", zero_division=0
    )
    recall = recall_score(
        y_test, predictions, labels=LABELS, average="macro", zero_division=0
    )
    f1 = f1_score(
        y_test, predictions, labels=LABELS, average="macro", zero_division=0
    )

    report = {
        "evaluation_type": "independent_synthetic_test_evaluation",
        "model_version": artifact.get("model_version", "unknown"),
        "dataset_type": "synthetic_only",
        "real_sensor_data_included": False,
        "total_synthetic_records": int(len(data)),
        "training_records_excluded_from_evaluation": int(split_index),
        "testing_sample_count": int(len(test_data)),
        "class_labels": LABELS,
        "testing_class_distribution": {
            label: int((y_test == label).sum()) for label in LABELS
        },
        "metrics": {
            "accuracy": float(accuracy),
            "precision_macro": float(precision),
            "recall_macro": float(recall),
            "f1_macro": float(f1),
        },
        "classification_report": classification_report(
            y_test,
            predictions,
            labels=LABELS,
            output_dict=True,
            zero_division=0,
        ),
        "confusion_matrix": confusion_matrix(
            y_test, predictions, labels=LABELS
        ).tolist(),
        "limitations": [
            "Evaluation uses synthetic records only.",
            "Results do not establish real-world model accuracy.",
            "Results do not measure actual electricity savings.",
            "Real ESP32 records were not used in this evaluation.",
        ],
    }

    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(
        json.dumps(report, indent=4),
        encoding="utf-8",
    )

    print("Independent evaluation completed.")
    print(f"Testing records: {len(test_data)}")
    print(f"Accuracy: {accuracy:.4f}")
    print(f"Macro precision: {precision:.4f}")
    print(f"Macro recall: {recall:.4f}")
    print(f"Macro F1-score: {f1:.4f}")
    print(f"Report saved to: {args.output}")


if __name__ == "__main__":
    main()
