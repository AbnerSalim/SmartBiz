#!/usr/bin/env python
"""Validate and prepare trusted real lighting episodes without inventing labels."""

from __future__ import annotations

import argparse
import csv
csv.field_size_limit(10000000)
import json
from collections import Counter
from datetime import datetime, timezone
from pathlib import Path

LABELS = ["Efficient", "Moderate", "Potentially Wasteful"]

REQUIRED_COLUMNS = {
    "activity_label",
    "eligibility_status",
    "ended_at",
    "duration_seconds",
    "motion_report_count_observed",
    "motion_true_event_count_observed",
    "motion_false_event_count_observed",
    "seconds_to_first_true_motion",
    "relay_source",
}


def load_summary(path: Path) -> dict:
    if not path.exists():
        return {}
    with path.open(encoding="utf-8") as file:
        return json.load(file)


def prepare_dataset(input_path: Path, output_path: Path) -> dict:
    if not input_path.exists():
        raise FileNotFoundError(f"Input dataset not found: {input_path}")

    with input_path.open(newline="", encoding="utf-8-sig") as file:
        reader = csv.DictReader(file)
        if not reader.fieldnames:
            raise ValueError("Input CSV has no header.")

        missing = REQUIRED_COLUMNS.difference(reader.fieldnames)
        if missing:
            raise ValueError(
                f"Missing required columns: {', '.join(sorted(missing))}"
            )

        rows = list(reader)
        fieldnames = reader.fieldnames

        if "data_origin" in fieldnames:
            synthetic_rows = sum(row.get("data_origin") == "synthetic" for row in rows)
            if synthetic_rows:
                raise ValueError(
                    "Synthetic records are prohibited in the real ESP32 dataset pipeline."
                )

    prepared_rows = []
    rejected_unknown = 0
    rejected_invalid_label = 0

    for row in rows:
        if row.get("eligibility_status") != "eligible":
            rejected_unknown += 1
            continue

        if row.get("activity_label") not in LABELS:
            rejected_invalid_label += 1
            continue

        prepared_rows.append(row)

    output_path.parent.mkdir(parents=True, exist_ok=True)

    with output_path.open("w", newline="", encoding="utf-8") as file:
        writer = csv.DictWriter(file, fieldnames=fieldnames)
        writer.writeheader()
        writer.writerows(prepared_rows)

    class_counts = Counter(row["activity_label"] for row in prepared_rows)

    return {
        "generated_at": datetime.now(timezone.utc).isoformat(),
        "source_dataset": str(input_path),
        "prepared_dataset": str(output_path),
        "source_row_count": len(rows),
        "prepared_row_count": len(prepared_rows),
        "excluded_unknown_count": rejected_unknown,
        "excluded_invalid_label_count": rejected_invalid_label,
        "class_distribution": {
            label: class_counts.get(label, 0) for label in LABELS
        },
        "label_generation_performed": False,
        "synthetic_data_included": False,
        "preparation_status": (
            "ready_for_training" if prepared_rows else "no_eligible_records"
        ),
        "note": (
            "Only Laravel-exported eligible records with recognized labels "
            "were included. No labels were generated or modified."
        ),
    }


def main() -> int:
    parser = argparse.ArgumentParser(
        description="Prepare validated real lighting episodes for AI training."
    )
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
        "--unknown-input",
        type=Path,
        default=Path("storage/app/lighting-ai/unknown_episodes.csv"),
    )
    parser.add_argument(
        "--output",
        type=Path,
        default=Path("ai/data/real_episodes.csv"),
    )
    parser.add_argument(
        "--report",
        type=Path,
        default=Path("ai/reports/dataset_preparation_report.json"),
    )
    args = parser.parse_args()

    try:
        summary = load_summary(args.summary)
        report = prepare_dataset(args.input, args.output)
    except (OSError, ValueError, json.JSONDecodeError) as error:
        print(f"Dataset preparation failed: {error}")
        return 1

    if args.unknown_input.exists():
        with args.unknown_input.open(newline="", encoding="utf-8-sig") as file:
            report["separate_unknown_export_row_count"] = sum(1 for _ in csv.DictReader(file))
    else:
        report["separate_unknown_export_row_count"] = 0

    report["source_summary"] = summary
    args.report.parent.mkdir(parents=True, exist_ok=True)
    args.report.write_text(
        json.dumps(report, indent=2, ensure_ascii=False) + "\n",
        encoding="utf-8",
    )

    print(f"Source records: {report['source_row_count']}")
    print(f"Prepared records: {report['prepared_row_count']}")
    print(f"Excluded unknown records: {report['excluded_unknown_count']}")
    print(f"Prepared dataset: {args.output}")
    print(f"Preparation report: {args.report}")
    print(f"Status: {report['preparation_status']}")

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
