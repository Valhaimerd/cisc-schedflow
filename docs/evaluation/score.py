"""Score anonymous ITSD 85 responses. Python standard library only."""
import csv
import re
import sys
from decimal import Decimal, ROUND_HALF_UP
from pathlib import Path

SUS = [f"SUS{i}" for i in range(1, 11)]
GROUPS = dict(zip(["Functional suitability", "Performance efficiency", "Usability", "Reliability", "Security"], "FPURS"))
HEADER = ["respondent"] + SUS + [f"{prefix}{i}" for prefix in GROUPS.values() for i in range(1, 4)]


def read_rows(path):
    seen = set()
    with path.open(encoding="utf-8-sig", newline="") as source:
        reader = csv.DictReader(source)
        if reader.fieldnames != HEADER:
            raise ValueError("Use the header from responses-template.csv.")
        for row in reader:
            if None in row or any(value is None for value in row.values()):
                raise ValueError(f"Wrong number of fields on line {reader.line_num}.")
            code = row.pop("respondent").strip()
            if not re.fullmatch(r"R[1-9][0-9]*", code) or code in seen:
                raise ValueError(f"Missing, invalid or duplicate respondent code on line {reader.line_num}.")
            seen.add(code)
            values = {}
            for field, raw in row.items():
                rating = raw.strip()
                if rating and rating not in {"1", "2", "3", "4", "5"}:
                    raise ValueError(f"Expected 1–5 or blank in {field} on line {reader.line_num}.")
                values[field] = int(rating) if rating else None
            yield values


def report(rows):
    results = {key: [] for key in ["SUS", *GROUPS]}
    for row in rows:
        if all(row[key] is not None for key in SUS):
            total = sum(row[k] - 1 if i % 2 == 0 else 5 - row[k] for i, k in enumerate(SUS))
            results["SUS"].append(Decimal(total) * Decimal("2.5"))
        for label, prefix in GROUPS.items():
            ratings = [row[f"{prefix}{i}"] for i in range(1, 4)]
            if None not in ratings:
                results[label].append(Decimal(sum(ratings)) / 3)
    print(f"Respondents: {len(rows)}")
    for scale, values in results.items():
        if not values:
            print(f"{scale}: n=0, no score")
            continue
        mean = (sum(values) / len(values)).quantize(Decimal("0.01"), rounding=ROUND_HALF_UP)
        bands = [("4.20", "Excellent"), ("3.40", "Very Good"), ("2.60", "Good"), ("1.80", "Fair"), ("1.00", "Poor")]
        description = "0–100 scale" if scale == "SUS" else next(label for lower, label in bands if mean >= Decimal(lower))
        print(f"{scale}: n={len(values)}, mean={mean}, {description}")


if __name__ == "__main__":
    if len(sys.argv) != 2:
        sys.exit("Usage: python score.py responses.csv")
    try:
        report(list(read_rows(Path(sys.argv[1]))))
    except (ValueError, OSError) as err:
        sys.exit(str(err))
