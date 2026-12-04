"""Prepara lo que el chat envía a Claude sobre una versión: resumen por columna, una muestra y la tabla en CSV.

Lee request.json y solo escribe en la carpeta del trabajo (manifest.json y output.csv).
"""
import collections
import csv
import io
import json
import math
import os
import statistics
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import chart  # noqa: E402
import clean  # noqa: E402
from clean import Problem  # noqa: E402

TOP_VALUES = 5
TEXT_LENGTH = 80


def rounded(value):
    return float(f"{value:.10g}")


def column_summary(rows, index, name):
    kind, values = chart.column(rows, index)
    present = [v for v in values if v is not None]
    item = {"name": name.strip()[:200], "kind": kind, "missing": len(values) - len(present)}
    if not present:
        return item
    if kind in ("number", "year"):
        item.update({
            "min": rounded(min(present)), "max": rounded(max(present)),
            "mean": rounded(math.fsum(present) / len(present)), "median": rounded(statistics.median(present)),
            "first": rounded(present[0]), "last": rounded(present[-1]),
        })
        if len(present) > 1:
            item["stdev"] = rounded(statistics.stdev(present))
    elif kind == "date":
        item.update({"min": min(present).date().isoformat(), "max": max(present).date().isoformat()})
    else:
        counts = collections.Counter(present)
        item["distinct"] = len(counts)
        item["top"] = [[value[:TEXT_LENGTH], count] for value, count in counts.most_common(TOP_VALUES)]
    return item


def as_csv(rows):
    buffer = io.StringIO()
    csv.writer(buffer, lineterminator="\n").writerows(rows)
    return buffer.getvalue()


def sample(header, rows, max_rows, max_bytes):
    """Primeras filas que caben en el tamaño máximo, con la cabecera."""
    text = as_csv([header])
    taken = 0
    for row in rows[:max_rows]:
        line = as_csv([[cell[:500] for cell in row]])
        if len(text.encode()) + len(line.encode()) > max_bytes:
            break
        text += line
        taken += 1
    return text, taken


def summarize(request, header, rows):
    columns = [column_summary(rows, index, name) for index, name in enumerate(header)]
    text, taken = sample(header, rows, request["sample_rows"], request["sample_bytes"])
    with open(os.path.join(request["directory"], "output.csv"), "w", encoding="utf-8", newline="") as file:
        writer = csv.writer(file, lineterminator="\n")
        writer.writerow(header)
        writer.writerows(rows)
    return {"rows": len(rows), "columns": len(header), "list": columns, "sample": text, "sample_rows": taken}


def main():
    directory = sys.argv[1]
    with open(os.path.join(directory, "request.json"), encoding="utf-8") as file:
        request = json.load(file)
    clean.limits(request)
    request["directory"] = directory
    try:
        header, rows = clean.load(request)
        result = summarize(request, header, rows)
    except Problem as problem:
        result = {"error": str(problem)}
    except MemoryError:
        result = {"error": "too_large"}
    except Exception as error:  # no se guarda el mensaje: podria contener datos
        result = {"error": "internal", "kind": type(error).__name__}
    result["python"] = sys.version.split()[0]
    with open(os.path.join(directory, "manifest.json"), "w", encoding="utf-8") as file:
        json.dump(result, file, allow_nan=False)


if __name__ == "__main__":
    main()
