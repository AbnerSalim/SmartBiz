from __future__ import annotations

import csv
import importlib.util
import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path


PROJECT_ROOT = Path(__file__).resolve().parents[2]
AI_SRC = PROJECT_ROOT / "ai" / "src"
LABELS = {"Efficient", "Moderate", "Potentially Wasteful"}


def load_module(name: str, filename: str):
    spec = importlib.util.spec_from_file_location(name, AI_SRC / filename)
    if spec is None or spec.loader is None:
        raise RuntimeError(f"Unable to load {filename}")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


prepare_dataset = load_module("prepare_dataset", "prepare_dataset.py")
generate_synthetic_dataset = load_module(
    "generate_synthetic_dataset", "generate_synthetic_dataset.py"
)
train_model = load_module("train_model", "train_model.py")
predict = load_module("predict", "predict.py")


class SyntheticRealSeparationTests(unittest.TestCase):
    def test_synthetic_records_are_rejected_by_real_preparation(self):
        with tempfile.TemporaryDirectory() as temp_dir:
            output = Path(temp_dir) / "real_output.csv"
            with self.assertRaisesRegex(ValueError, "Synthetic records"):
                prepare_dataset.prepare_dataset(
                    PROJECT_ROOT / "ai" / "data" / "synthetic_episodes.csv",
                    output,
                )
            self.assertFalse(output.exists())

    def test_real_header_only_dataset_prepares_zero_rows(self):
        with tempfile.TemporaryDirectory() as temp_dir:
            temp_dir = Path(temp_dir)
            output = temp_dir / "prepared.csv"
            report = prepare_dataset.prepare_dataset(
                PROJECT_ROOT / "ai" / "data" / "real_episodes.csv",
                output,
            )

            self.assertEqual(report["prepared_row_count"], 0)
            self.assertEqual(report["source_row_count"], 0)
            self.assertFalse(report["synthetic_data_included"])
            self.assertTrue(output.exists())

    def test_synthetic_generator_creates_300_marked_records(self):
        with tempfile.TemporaryDirectory() as temp_dir:
            temp_dir = Path(temp_dir)
            output = temp_dir / "synthetic.csv"
            rows = generate_synthetic_dataset.generate_records(100)

            with output.open("w", newline="", encoding="utf-8") as file:
                writer = csv.DictWriter(file, fieldnames=list(rows[0].keys()))
                writer.writeheader()
                writer.writerows(rows)

            self.assertEqual(len(rows), 300)
            self.assertEqual({row["data_origin"] for row in rows}, {"synthetic"})
            self.assertEqual(
                {label: sum(row["activity_label"] == label for row in rows)
                 for label in train_model.LABELS},
                {"Efficient": 100, "Moderate": 100, "Potentially Wasteful": 100},
            )


class ModelArtifactTests(unittest.TestCase):
    def test_existing_model_artifact_loads_with_required_fields(self):
        import joblib

        model_path = (
            PROJECT_ROOT
            / "ai"
            / "synthetic_output"
            / "models"
            / "lighting-activity-rf-v1.joblib"
        )
        artifact = joblib.load(model_path)

        self.assertIsInstance(artifact, dict)
        self.assertIn("pipeline", artifact)
        self.assertIn("features", artifact)
        self.assertIn("target_labels", artifact)
        self.assertTrue(set(train_model.FEATURES).issubset(set(artifact["features"])))

    def test_missing_pipeline_artifact_is_rejected(self):
        import joblib

        with tempfile.TemporaryDirectory() as temp_dir:
            model_path = Path(temp_dir) / "invalid.joblib"
            joblib.dump({"features": train_model.FEATURES}, model_path)

            with self.assertRaisesRegex(ValueError, "missing pipeline"):
                predict.predict(model_path, self._valid_values())

    def test_missing_features_are_rejected(self):
        model_path = (
            PROJECT_ROOT
            / "ai"
            / "synthetic_output"
            / "models"
            / "lighting-activity-rf-v1.joblib"
        )
        with self.assertRaisesRegex(ValueError, "Missing features"):
            predict.predict(model_path, {"duration_seconds": 180})

    def test_prediction_output_has_valid_label_and_synthetic_warning(self):
        model_path = (
            PROJECT_ROOT
            / "ai"
            / "synthetic_output"
            / "models"
            / "lighting-activity-rf-v1.joblib"
        )
        result = predict.predict(model_path, self._valid_values())

        self.assertIn(result["prediction"], LABELS)
        self.assertEqual(result["data_origin"], "synthetic_model")
        self.assertIn("synthetic", result["warning"].lower())
        self.assertEqual(set(result["probabilities"]) - LABELS, set())

    @staticmethod
    def _valid_values():
        return {
            "duration_seconds": 180,
            "motion_report_count_observed": 5,
            "motion_true_event_count_observed": 3,
            "motion_false_event_count_observed": 2,
            "seconds_to_first_true_motion": 10,
            "relay_source": "automatic",
        }


class TrainingAndEvaluationTests(unittest.TestCase):
    def test_temporary_training_preserves_chronological_split_and_artifact(self):
        with tempfile.TemporaryDirectory() as temp_dir:
            temp_dir = Path(temp_dir)
            rows = generate_synthetic_dataset.generate_records(100)
            synthetic_csv = temp_dir / "synthetic.csv"

            with synthetic_csv.open("w", newline="", encoding="utf-8") as file:
                writer = csv.DictWriter(file, fieldnames=list(rows[0].keys()))
                writer.writeheader()
                writer.writerows(rows)

            loaded_rows = train_model.load_rows(synthetic_csv)
            report = train_model.empty_report({}, loaded_rows)
            status = train_model.train(loaded_rows, report, temp_dir)

            self.assertEqual(status, 0)
            self.assertEqual(report["training_sample_count"], 240)
            self.assertEqual(report["testing_sample_count"], 60)
            self.assertTrue((temp_dir / "models" / "lighting-activity-rf-v1.joblib").exists())

    def test_independent_evaluation_writes_temporary_synthetic_report(self):
        with tempfile.TemporaryDirectory() as temp_dir:
            temp_dir = Path(temp_dir)
            dataset = PROJECT_ROOT / "ai" / "data" / "synthetic_episodes.csv"
            model = (
                PROJECT_ROOT
                / "ai"
                / "synthetic_output"
                / "models"
                / "lighting-activity-rf-v1.joblib"
            )
            output = temp_dir / "independent_evaluation_report.json"

            completed = subprocess.run(
                [
                    sys.executable,
                    str(AI_SRC / "evaluate_model.py"),
                    "--input",
                    str(dataset),
                    "--model",
                    str(model),
                    "--output",
                    str(output),
                ],
                cwd=PROJECT_ROOT,
                capture_output=True,
                text=True,
                check=False,
            )

            self.assertEqual(completed.returncode, 0, completed.stderr)
            self.assertTrue(output.exists())

            report = json.loads(output.read_text(encoding="utf-8"))
            self.assertEqual(report["dataset_type"], "synthetic_only")
            self.assertFalse(report["real_sensor_data_included"])
            self.assertEqual(report["testing_sample_count"], 60)
            self.assertEqual(set(report["class_labels"]), LABELS)

            for metric in ("accuracy", "precision_macro", "recall_macro", "f1_macro"):
                value = report["metrics"][metric]
                self.assertGreaterEqual(value, 0.0)
                self.assertLessEqual(value, 1.0)

            self.assertIn("do not establish real-world", " ".join(report["limitations"]).lower())


if __name__ == "__main__":
    unittest.main()
