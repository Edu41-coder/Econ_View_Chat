"""Analiza o limpia un archivo. Lee request.json y solo escribe en la carpeta del trabajo."""
import collections
import csv
import datetime
import json
import os
import re
import resource
import statistics
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import formats  # noqa: E402

MISSING = {"", "na", "n/a", "nan", "null", "none", "#n/a", "n.d.", "s/d", "..", "..."}
MAX_FINDINGS = 200
POINT = re.compile(r"[+-]?(\d+|\d{1,3}(,\d{3})+)(\.\d+)?([eE][+-]?\d+)?\Z")
COMMA = re.compile(r"[+-]?(\d+|\d{1,3}(\.\d{3})+)(,\d+)?([eE][+-]?\d+)?\Z")


class Problem(Exception):
    """Error con un código que PHP sabe explicar."""


def limits(request):
    memory = request["memory_mb"] * 1024 * 1024
    resource.setrlimit(resource.RLIMIT_AS, (memory, memory))
    resource.setrlimit(resource.RLIMIT_CPU, (request["timeout"], request["timeout"]))
    size = request["output_mb"] * 1024 * 1024
    resource.setrlimit(resource.RLIMIT_FSIZE, (size, size))


def is_missing(value):
    return value.strip().lower() in MISSING


# --- Lectura: todo son textos

def cell_text(value):
    if value is None:
        return ""
    if isinstance(value, bool):
        return "TRUE" if value else "FALSE"
    if isinstance(value, float):
        return str(int(value)) if value.is_integer() and abs(value) < 1e15 else repr(value)
    if isinstance(value, datetime.datetime):
        midnight = value.time() == datetime.time()
        return value.date().isoformat() if midnight else value.isoformat(sep=" ", timespec="seconds")
    if isinstance(value, (datetime.date, datetime.time)):
        return value.isoformat()
    return str(value)


def read_csv(request):
    encoding = "utf-8-sig" if request["encoding"] == "UTF-8" else "cp1252"
    csv.field_size_limit(64 * 1024 * 1024)
    with open(request["input"], newline="", encoding=encoding, errors="replace") as file:
        for row in csv.reader(file, delimiter=request["delimiter"]):
            if row:
                yield row


SHEET_COLUMN = "Hoja"


def main_sheet(sheets, request):
    """Las hojas con titulos y al menos una fila. Sin combine_sheets, solo la primera (conjuntos antiguos)."""
    found = []
    total = 0
    for name, sheet in sheets:
        rows = []
        for row in sheet:
            row = [cell_text(value) for value in row]
            if any(value != "" for value in row):
                rows.append(row)
                total += 1
                if total > request["max_rows"] + len(found) + 1:
                    raise Problem("too_large")
        if len(rows) > 1:
            width = max(max(i for i, v in enumerate(row) if v != "") for row in rows) + 1
            rows = [row[:width] for row in rows]
            if not request.get("combine_sheets"):
                return rows
            found.append((str(name), rows))
        else:
            total -= len(rows)
    if not found:
        raise Problem("empty")
    if len(found) == 1:
        return found[0][1]
    return combine_sheets(found)


def combine_sheets(found):
    """Apila las hojas en una tabla. Las columnas con el mismo titulo se juntan; la primera dice de que hoja viene la fila."""
    header, places, layouts = [], {}, []
    for _, rows in found:
        seen, layout = {}, []
        for title in rows[0]:
            label = title.strip()
            seen[label] = seen.get(label, 0) + 1
            key = (label.casefold(), seen[label])
            if key not in places:
                places[key] = len(header)
                header.append(label)
            layout.append(places[key])
        layouts.append(layout)
    taken = {title.casefold() for title in header}
    column = SHEET_COLUMN
    while column.casefold() in taken:
        column += " (origen)"
    table = [[column] + header]
    for (name, rows), layout in zip(found, layouts):
        for row in rows[1:]:
            values = [""] * len(header)
            for value, place in zip(row, layout):
                values[place] = value
            table.append([name] + values)
    return table


def read_xlsx(request):
    try:
        import openpyxl
    except ImportError:
        raise Problem("library")
    book = openpyxl.load_workbook(request["input"], read_only=True, data_only=True)

    def rows(sheet):
        sheet.reset_dimensions()
        return sheet.iter_rows(values_only=True)

    return main_sheet(((sheet.title, rows(sheet)) for sheet in book.worksheets), request)


def read_xls(request):
    try:
        import xlrd
    except ImportError:
        raise Problem("library")
    book = xlrd.open_workbook(request["input"], on_demand=True)

    def value(cell):
        if cell.ctype in (xlrd.XL_CELL_EMPTY, xlrd.XL_CELL_BLANK, xlrd.XL_CELL_ERROR):
            return None
        if cell.ctype == xlrd.XL_CELL_BOOLEAN:
            return bool(cell.value)
        if cell.ctype == xlrd.XL_CELL_DATE:
            if cell.value < 1:
                return (datetime.datetime.min + datetime.timedelta(days=cell.value)).time().replace(microsecond=0)
            try:
                return xlrd.xldate.xldate_as_datetime(cell.value, book.datemode)
            except (ValueError, OverflowError):
                return cell.value
        return cell.value

    def rows(sheet):
        for index in range(sheet.nrows):
            yield [value(cell) for cell in sheet.row(index)]

    names = book.sheet_names()
    return main_sheet(((names[i], rows(book.sheet_by_index(i))) for i in range(book.nsheets)), request)


def load(request):
    reader = {"csv": read_csv, "xlsx": read_xlsx, "xls": read_xls, "json": formats.read_json,
              "xml": formats.read_xml, "sql": formats.read_sql}[request["format"]]
    rows = []
    try:
        source = reader(request)
    except formats.Unreadable as error:
        raise Problem(str(error))
    except RecursionError:
        raise Problem("content")
    for row in source:
        rows.append(row)
        if len(rows) > request["max_rows"] + 1 or len(row) > request["max_columns"]:
            raise Problem("too_large")
    if len(rows) < 2:
        raise Problem("empty")
    width = max(len(row) for row in rows)
    for row in rows:
        row.extend([""] * (width - len(row)))
    return rows[0], rows[1:]


# --- Numeros

def number(text, style):
    text = text.strip()
    if style == "comma":
        return float(text.replace(".", "").replace(",", "."))
    return float(text.replace(",", ""))


def number_style(values):
    """Devuelve (estilo, seguro, no numericos). Sin estilo, la columna es de texto."""
    point = {v for v in values if POINT.match(v.strip())}
    comma = {v for v in values if COMMA.match(v.strip())}
    total = len(values)
    counts = {
        "point": sum(1 for v in values if v in point),
        "comma": sum(1 for v in values if v in comma),
    }
    style = "comma" if counts["comma"] > counts["point"] else "point"
    if total == 0 or counts[style] < 0.9 * total:
        return None, False, 0
    sure = counts["comma"] != counts["point"] or all(
        number(v, "point") == number(v, "comma") for v in point & comma
    )
    return style, sure, total - counts[style]


def column_style(rows, index):
    return number_style([row[index] for row in rows if not is_missing(row[index])])


def number_text(value, style):
    text = f"{value:.10g}"
    return text.replace(".", ",") if style == "comma" else text


def inspect(request, header, rows):
    return {"rows": len(rows), "columns": len(header), "headers": [name[:200] for name in header],
            "table": request.get("table", "")[:200], "tables": request.get("tables", 1)}


# --- Analisis

def row_key(row):
    return tuple(value.strip() for value in row)


def analyze(request, header, rows):
    findings = []

    def add(kind, scope, count, column=None, **details):
        findings.append({
            "type": kind, "scope": scope, "count": count, "column": column,
            "name": "" if column is None else header[column].strip()[:200], "details": details,
        })

    repeated = len(rows) - len({row_key(row) for row in rows})
    if repeated:
        add("duplicate_rows", "dataset", repeated)

    seen = set()
    for index, name in enumerate(header):
        key = name.strip().lower()
        if key == "" or key in seen:
            add("invalid_column_name", "column", 1, index, reason="empty" if key == "" else "repeated")
        seen.add(key)

    for index in range(len(header)):
        missing = sum(1 for row in rows if is_missing(row[index]))
        style, sure, wrong = column_style(rows, index)
        if missing:
            percent = 100 * missing / len(rows)
            high = percent > request["threshold"]
            add("high_missing_column" if high else "missing_values", "column", missing, index,
                percent=round(percent, 1), numeric=bool(style and sure))
        if wrong:
            examples = []
            for row in rows:
                value = row[index]
                if not is_missing(value) and not (POINT if style == "point" else COMMA).match(value.strip()):
                    if value.strip()[:40] not in examples:
                        examples.append(value.strip()[:40])
                if len(examples) == 3:
                    break
            add("invalid_type", "column", wrong, index, examples=examples)
    order = ["duplicate_rows", "invalid_column_name", "high_missing_column", "missing_values", "invalid_type"]
    findings.sort(key=lambda f: order.index(f["type"]))
    return {"rows": len(rows), "columns": len(header), "total": len(findings), "findings": findings[:MAX_FINDINGS]}


# --- Limpieza

def apply(request, header, rows):
    decisions = request["decisions"]
    styles = {d["column"]: column_style(rows, d["column"]) for d in decisions if d["column"] is not None}

    for decision in decisions:
        if decision["type"] != "duplicate_rows" or decision["action"] == "keep":
            continue
        last = decision["action"] == "keep_last_duplicate"
        kept, seen = [], set()
        for row in reversed(rows) if last else rows:
            key = row_key(row)
            if key not in seen:
                seen.add(key)
                kept.append(row)
        rows = kept[::-1] if last else kept

    dropped = {d["column"] for d in decisions if d["action"] == "drop_column"}
    for decision in decisions:
        if decision["action"] != "drop_rows" or decision["column"] in dropped:
            continue
        index = decision["column"]
        if decision["type"] == "invalid_type":
            pattern = COMMA if styles[index][0] == "comma" else POINT
            rows = [r for r in rows if is_missing(r[index]) or pattern.match(r[index].strip())]
        else:
            rows = [r for r in rows if not is_missing(r[index])]

    for decision in decisions:
        if decision["column"] in dropped:
            continue
        if decision["type"] == "invalid_column_name":
            if decision["action"] == "fill_value":
                header[decision["column"]] = decision["value"]
        elif decision["action"].startswith("fill_"):
            fill(rows, decision, styles[decision["column"]])

    keep = [i for i in range(len(header)) if i not in dropped]
    if not rows or not keep:
        raise Problem("nothing_left")
    with open(os.path.join(request["directory"], "output.csv"), "w", newline="", encoding="utf-8") as file:
        writer = csv.writer(file, lineterminator="\n")
        writer.writerow([header[i] for i in keep])
        writer.writerows([row[i] for i in keep] for row in rows)
    return {"rows": len(rows), "columns": len(keep)}


def fill(rows, decision, style):
    index, action = decision["column"], decision["action"]
    present = [row[index] for row in rows if not is_missing(row[index])]
    if action in ("fill_forward", "fill_backward"):
        previous = None
        for row in rows if action == "fill_forward" else reversed(rows):
            if not is_missing(row[index]):
                previous = row[index]
            elif previous is not None:
                row[index] = previous
        return
    if action == "fill_value":
        value = decision["value"]
    elif not present:
        return
    elif action == "fill_mode":
        value = collections.Counter(present).most_common(1)[0][0]
    else:
        name, sure, _ = style
        if not (name and sure):
            raise Problem("not_numeric")
        pattern = COMMA if name == "comma" else POINT
        numbers = [number(v, name) for v in present if pattern.match(v.strip())]
        if not numbers:
            return
        function = statistics.fmean if action == "fill_mean" else statistics.median
        value = number_text(function(numbers), name)
    for row in rows:
        if is_missing(row[index]):
            row[index] = value


def main():
    directory = sys.argv[1]
    with open(os.path.join(directory, "request.json"), encoding="utf-8") as file:
        request = json.load(file)
    limits(request)
    request["directory"] = directory
    try:
        header, rows = load(request)
        operation = {"inspect": inspect, "analyze": analyze, "apply": apply}[request["operation"]]
        result = operation(request, header, rows)
    except Problem as problem:
        result = {"error": str(problem)}
    except MemoryError:
        result = {"error": "too_large"}
    except Exception as error:  # no se guarda el mensaje: podria contener datos
        result = {"error": "internal", "kind": type(error).__name__}
    result["python"] = sys.version.split()[0]
    with open(os.path.join(directory, "manifest.json"), "w", encoding="utf-8") as file:
        json.dump(result, file)


if __name__ == "__main__":
    main()
