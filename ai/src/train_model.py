#!/usr/bin/env python
"""Train only when the exported dataset contains enough eligible rule labels."""

from __future__ import annotations

import argparse
import csv
import json
import sys
from collections import Counter
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

LABELS = ["Efficient", "Moderate", "Potentially Wasteful"]
NUMERIC_FEATURES = [
    "duration_seconds",
    "motion_report_count_observed",
    "motion_true_event_count_observed",
    "motion_false_event_count_observed",
    "seconds_to_first_true_motion",
]
CATEGORICAL_FEATURES = ["relay_source"]
FEATURES = NUMERIC_FEATURES + CATEGORICAL_FEATURES
RANDOM_STATE = 42
MODEL_VERSION = "lighting-activity-rf-v1"


def load_json(path: Path) -> dict[str, Any]:
    if not path.exists():
        return {}
    with path.open(encoding="utf-8") as file:
        return json.load(file)


def load_rows(path: Path) -> list[dict[str, str]]:
    if not path.exists():
        raise FileNotFoundError(f"Dataset CSV does not exist: {path}")
    with path.open(newline="", encoding="utf-8-sig") as file:
        reader = csv.DictReader(file)
        required = {"activity_label", "eligibility_status", "ended_at", *FEATURES}
        missing = required.difference(reader.fieldnames or [])
        if missing:
            raise ValueError(f"Dataset CSV is missing columns: {', '.join(sorted(missing))}")
        return list(reader)


def empty_report(summary: dict[str, Any], rows: list[dict[str, str]]) -> dict[str, Any]:
    class_counts = Counter(
        row["activity_label"]
        for row in rows
        if row.get("eligibility_status") == "eligible"
        and row.get("activity_label") in LABELS
    )
    raw_counts = summary.get("raw_record_counts", {})
    return {
        "model_version": MODEL_VERSION,
        "generated_at": datetime.now(timezone.utc).isoformat(),
        "training_status": "not_trained",
        "training_reason": None,
        "raw_record_counts": raw_counts,
        "episode_candidate_count": summary.get("episode_candidate_count", len(rows)),
        "eligible_episode_count": sum(class_counts.values()),
        "excluded_unknown_episode_count": summary.get(
            "unknown_episode_count",
            sum(row.get("eligibility_status") == "unknown" for row in rows),
        ),
        "ambiguous_relay_conflict_group_count": summary.get(
            "ambiguous_relay_conflict_group_count", 0
        ),
        "unpaired_relay_record_count": summary.get("unpaired_relay_record_count", 0),
        "unknown_export_row_count": summary.get("unknown_export_row_count", 0),
        "excluded_reasons": summary.get("unknown_reason_counts", {}),
        "class_distribution": {label: class_counts.get(label, 0) for label in LABELS},
        "training_sample_count": 0,
        "testing_sample_count": 0,
        "evaluation": {
            "accuracy": None,
            "precision_macro": None,
            "recall_macro": None,
            "f1_macro": None,
            "classification_report": None,
            "confusion_matrix": None,
            "confusion_matrix_labels": LABELS,
        },
        "feature_importance": [],
        "limitations": summary.get("limitations", []),
        "reliability_note": (
            "Rule-generated labels are policy-derived targets, not independently verified "
            "ground truth. No model metrics are reported unless a valid train/test evaluation runs."
        ),
    }


def write_report(path: Path, report: dict[str, Any]) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(report, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")


def train(rows: list[dict[str, str]], report: dict[str, Any], output_dir: Path) -> int:
    import joblib
    import pandas as pd
    from sklearn.compose import ColumnTransformer
    from sklearn.ensemble import RandomForestClassifier
    from sklearn.impute import SimpleImputer
    from sklearn.metrics import (
        accuracy_score,
        classification_report,
        confusion_matrix,
        precision_recall_fscore_support,
    )
    from sklearn.pipeline import Pipeline
    from sklearn.preprocessing import OneHotEncoder

    eligible = [
        row
        for row in rows
        if row.get("eligibility_status") == "eligible"
        and row.get("activity_label") in LABELS
    ]
    ordered = sorted(eligible, key=lambda row: row["ended_at"])
    split_at = int(len(ordered) * 0.8)
    training_rows = ordered[:split_at]
    testing_rows = ordered[split_at:]
    training_counts = Counter(row["activity_label"] for row in training_rows)
    testing_counts = Counter(row["activity_label"] for row in testing_rows)
    missing_train_classes = [
        label for label in LABELS if training_counts.get(label, 0) < 5
    ]
    missing_test_classes = [
        label for label in LABELS if testing_counts.get(label, 0) < 2
    ]

    report["training_sample_count"] = len(training_rows)
    report["testing_sample_count"] = len(testing_rows)
    report["training_class_distribution"] = {
        label: training_counts.get(label, 0) for label in LABELS
    }
    report["testing_class_distribution"] = {
        label: testing_counts.get(label, 0) for label in LABELS
    }

    if missing_train_classes or missing_test_classes:
        issues = []
        if missing_train_classes:
            issues.append(
                "fewer than five training examples for: "
                + ", ".join(missing_train_classes)
            )
        if missing_test_classes:
            issues.append(
                "fewer than two chronological test examples for: "
                + ", ".join(missing_test_classes)
            )
        report["training_reason"] = "; ".join(issues)
        return 2

    numeric_pipeline = Pipeline(
        steps=[("imputer", SimpleImputer(strategy="median"))]
    )
    categorical_pipeline = Pipeline(
        steps=[
            ("imputer", SimpleImputer(strategy="most_frequent")),
            ("onehot", OneHotEncoder(handle_unknown="ignore")),
        ]
    )
    preprocessor = ColumnTransformer(
        transformers=[
            ("numeric", numeric_pipeline, NUMERIC_FEATURES),
            ("categorical", categorical_pipeline, CATEGORICAL_FEATURES),
        ]
    )
    largest_class = max(training_counts.values())
    smallest_class = min(training_counts.values())
    class_weight = (
        "balanced" if smallest_class / largest_class < 0.5 else None
    )
    classifier = RandomForestClassifier(
        n_estimators=300,
        random_state=RANDOM_STATE,
        class_weight=class_weight,
    )
    model = Pipeline(
        steps=[("preprocessor", preprocessor), ("classifier", classifier)]
    )

    train_frame = pd.DataFrame(training_rows)
    test_frame = pd.DataFrame(testing_rows)
    x_train = train_frame[FEATURES].copy()
    x_test = test_frame[FEATURES].copy()
    for column in NUMERIC_FEATURES:
        x_train[column] = pd.to_numeric(x_train[column], errors="coerce")
        x_test[column] = pd.to_numeric(x_test[column], errors="coerce")
    y_train = train_frame["activity_label"]
    y_test = test_frame["activity_label"]

    model.fit(x_train, y_train)
    predictions = model.predict(x_test)
    precision, recall, f1, _ = precision_recall_fscore_support(
        y_test,
        predictions,
        labels=LABELS,
        average="macro",
        zero_division=0,
    )
    report["evaluation"] = {
        "accuracy": float(accuracy_score(y_test, predictions)),
        "precision_macro": float(precision),
        "recall_macro": float(recall),
        "f1_macro": float(f1),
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
        "confusion_matrix_labels": LABELS,
    }
    transformed_names = model.named_steps["preprocessor"].get_feature_names_out()
    importances = model.named_steps["classifier"].feature_importances_
    report["feature_importance"] = sorted(
        [
            {"feature": str(name), "importance": float(importance)}
            for name, importance in zip(transformed_names, importances, strict=True)
        ],
        key=lambda item: item["importance"],
        reverse=True,
    )
    report["training_status"] = "trained"
    report["training_reason"] = None
    report["class_weight"] = class_weight
    report["random_state"] = RANDOM_STATE

    model_dir = output_dir / "models"
    model_dir.mkdir(parents=True, exist_ok=True)
    model_path = model_dir / f"{MODEL_VERSION}.joblib"
    joblib.dump(
        {
            "model_version": MODEL_VERSION,
            "features": FEATURES,
            "target_labels": LABELS,
            "pipeline": model,
        },
        model_path,
    )
    report["model_path"] = str(model_path)
    return 0


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument(
        "--input",
        type=Path,
        default=Path("storage/app/lighting-ai/episodes.csv"),
    )
    parser.add_argument(
        "--summary",
        type=Path,
        default=Path("storage/app/lighting-ai/dataset_summary.json"),
    )
    parser.add_argument(
        "--output-dir",
        type=Path,
        default=Path("ai"),
    )
    args = parser.parse_args()

    try:
        rows = load_rows(args.input)
        report = empty_report(load_json(args.summary), rows)
    except (OSError, ValueError, json.JSONDecodeError) as error:
        print(f"Dataset validation failed: {error}", file=sys.stderr)
        return 1

    if report["eligible_episode_count"] == 0:
        report["training_reason"] = (
            "No eligible labeled episodes were exported; refusing to create "
            "training data or a model."
        )
        write_report(args.output_dir / "reports" / "evaluation_report.json", report)
        print(report["training_reason"])
        return 0
    if any(report["class_distribution"][label] == 0 for label in LABELS):
        report["training_reason"] = (
            "The eligible dataset must contain all three target classes."
        )
        write_report(args.output_dir / "reports" / "evaluation_report.json", report)
        print(report["training_reason"])
        return 0

    try:
        status = train(rows, report, args.output_dir)
    except ImportError as error:
        report["training_reason"] = (
            f"Missing Python ML dependency: {error.name}. "
            "Install ai/requirements.txt to train."
        )
        write_report(args.output_dir / "reports" / "evaluation_report.json", report)
        print(report["training_reason"], file=sys.stderr)
        return 1

    write_report(args.output_dir / "reports" / "evaluation_report.json", report)
    if status == 2:
        print(report["training_reason"])
        return 0
    print(f"Trained model saved to {report['model_path']}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
