"""Merge Xdebug line maps collected by bootstrap.php into a Sonar Clover report."""
from __future__ import annotations

import json
import sys
import time
import xml.etree.ElementTree as ET
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def main() -> int:
    if len(sys.argv) != 3:
        print("usage: export_clover.py COVERAGE_DIRECTORY OUTPUT_XML", file=sys.stderr)
        return 2
    coverage_dir = Path(sys.argv[1])
    output = Path(sys.argv[2])
    if not coverage_dir.is_dir():
        print(f"coverage directory does not exist: {coverage_dir}", file=sys.stderr)
        return 2

    merged: dict[str, dict[int, int]] = {}
    for record_path in sorted(coverage_dir.glob("*.json")):
        try:
            record = json.loads(record_path.read_text(encoding="utf-8"))
        except (OSError, json.JSONDecodeError) as exc:
            print(f"invalid coverage record {record_path.name}: {exc}", file=sys.stderr)
            return 2
        if not isinstance(record, dict):
            continue
        for relative, line_map in record.items():
            if not isinstance(relative, str) or not isinstance(line_map, dict):
                continue
            source = (ROOT / relative).resolve()
            try:
                source.relative_to(ROOT)
            except ValueError:
                continue
            if source.suffix.lower() != ".php" or not source.is_file():
                continue
            lines = merged.setdefault(relative.replace("\\", "/"), {})
            for number, hits in line_map.items():
                try:
                    line_number = int(number)
                    hit_count = int(hits)
                except (TypeError, ValueError):
                    continue
                if line_number > 0 and hit_count != -2:
                    lines[line_number] = max(lines.get(line_number, 0), max(0, hit_count))

    merged = {name: lines for name, lines in merged.items() if lines}
    if not merged:
        print("no executable application lines were collected; refusing to emit empty coverage", file=sys.stderr)
        return 1

    timestamp = int(time.time())
    coverage = ET.Element("coverage", {"generated": str(timestamp), "clover": "3.1"})
    project = ET.SubElement(coverage, "project", {"name": "SOMI Delivery", "timestamp": str(timestamp)})
    total = covered = 0
    for relative, lines in sorted(merged.items()):
        source = (ROOT / relative).resolve()
        file_node = ET.SubElement(project, "file", {"name": source.as_posix()})
        file_covered = sum(hits > 0 for hits in lines.values())
        total += len(lines)
        covered += file_covered
        for number, hits in sorted(lines.items()):
            ET.SubElement(file_node, "line", {"num": str(number), "type": "stmt", "count": str(hits)})
        ET.SubElement(file_node, "metrics", {
            "complexity": "0",
            "methods": "0",
            "coveredmethods": "0",
            "conditionals": "0",
            "coveredconditionals": "0",
            "statements": str(len(lines)),
            "coveredstatements": str(file_covered),
            "elements": str(len(lines)),
            "coveredelements": str(file_covered),
        })
    ET.SubElement(project, "metrics", {
        "files": str(len(merged)),
        "loc": str(total),
        "ncloc": str(total),
        "classes": "0",
        "methods": "0",
        "coveredmethods": "0",
        "conditionals": "0",
        "coveredconditionals": "0",
        "statements": str(total),
        "coveredstatements": str(covered),
        "elements": str(total),
        "coveredelements": str(covered),
    })
    output.parent.mkdir(parents=True, exist_ok=True)
    ET.indent(coverage, space="  ")
    ET.ElementTree(coverage).write(output, encoding="utf-8", xml_declaration=True)
    summary = {"files": len(merged), "executable_lines": total, "covered_lines": covered,
               "coverage_percent": round(covered * 100 / total, 2) if total else 0.0,
               "report": str(output)}
    (output.parent / "summary.json").write_text(json.dumps(summary, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(summary))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
