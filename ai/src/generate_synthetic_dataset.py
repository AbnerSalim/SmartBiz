
#!/usr/bin/env python
"""Generate clearly identified synthetic lighting activity records.

These records are for pipeline testing only. They are not real ESP32 data.
"""

from __future__ import annotations

import argparse
import csv
import json
import random
from datetime import datetime, timedelta, timezone
from pathlib import Path

LABELS = ["Efficient", "Moderate", "Potentially Wasteful"]
RANDOM_SEED = 42


def generate_records(samples_per_class: int) -> list[dict]:
    rng = random.Random(RANDOM_SEED)
    rows = []
    start = datetime(2026, 1, 1, tzinfo=timezone.utc)

    for label in LABELS:
        for index in range(samples_per_class):
            if label == "Efficient":
                unused_seconds = rng.randint(5, 60)
            elif label == "Moderate":
                unused_seconds = rng.randint(61, 180)
            else:
                unused_seconds = rng.randint(181, 600)

            duration = unused_seconds + rng.randint(30, 300)
            true_events = rng.randint(1, 12)
            false_events = rng.randint(0, 8)
            motion_reports = true_events + false_events
            first_motion = rng.randint(0, min(duration, 30))

            ended_at = start + timedelta(minutes=(index * 3 + LABELS.index(label)) * 5)

            rows.append({
                "record_id": f"SYN-{len(rows) + 1:04d}",
                "data_origin": "synthetic",
                "eligibility_status": "eligible",
                "activity_label": label,
                "duration_seconds": duration,
                "motion_report_count_observed": motion_reports,
                "motion_true_event_count_observed": true_events,
                "motion_false_event_count_observed": false_events,
                "seconds_to_first_true_motion": first_motion,
                "relay_source": "automatic",
                "ended_at": ended_at.isoformat(),
                "simulated_unused_motion_seconds": unused_seconds,
            })

    rng.shuffle(rows)
    return rows


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--samples-per-class", type=int, default=100)
    parser.add_argument(
        "--output",
        type=Path,
        default=Path("ai/data/synthetic_episodes.csv"),
    )
    parser.add_argument(
        "--report",
        type=Path,
        default=Path("ai/reports/synthetic_dataset_report.json"),
    )
    args = parser.parse_args()

    if args.samples_per_class < 10:
        parser.error("--samples-per-class must be at least 10")

    rows = generate_records(args.samples_per_class)

    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.report.parent.mkdir(parents=True, exist_ok=True)

    columns = list(rows[0].keys())
    with args.output.open("w", newline="", encoding="utf-8") as file:
        writer = csv.DictWriter(file, fieldnames=columns)
        writer.writeheader()
        writer.writerows(rows)

    distribution = {
        label: sum(row["activity_label"] == label for row in rows)
        for label in LABELS
    }

    report = {
        "dataset_type": "synthetic",
        "data_origin": "synthetic",
        "generated_at": datetime.now(timezone.utc).isoformat(),
        "random_seed": RANDOM_SEED,
        "total_records": len(rows),
        "samples_per_class": args.samples_per_class,
        "class_distribution": distribution,
        "label_generation_performed": True,
        "synthetic_data_included": True,
        "real_sensor_data_included": False,
        "purpose": "Testing the Random Forest training and evaluation pipeline only.",
        "limitations": [
            "Records are simulated and are not ESP32 observations.",
            "Features are generated using simplified assumptions.",
            "Evaluation results cannot establish real-world model accuracy.",
            "Synthetic records must never be mixed with the real dataset.",
        ],
    }

    args.report.write_text(
        json.dumps(report, indent=2),
        encoding="utf-8",
    )

    print(f"Generated records: {len(rows)}")
    print(f"Class distribution: {distribution}")
    print(f"Synthetic dataset: {args.output}")
    print(f"Generation report: {args.report}")
    print("Data origin: synthetic only")

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
