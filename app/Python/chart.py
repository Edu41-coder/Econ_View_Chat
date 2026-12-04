"""Describe columnas o dibuja un grafico. Lee request.json y solo escribe en la carpeta del trabajo."""
import datetime
import json
import math
import os
import re
import sys
import textwrap

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import clean  # noqa: E402
from clean import Problem, is_missing  # noqa: E402

COLORS = ["#257de0", "#f47230", "#00b894", "#f2a600"]
INK, MUTED, GRID = "#172033", "#667085", "#e4e8ee"
MAX_BARS = 40
ISO = re.compile(r"(\d{4})-(\d{1,2})(?:-(\d{1,2})(?:[ T]\d{2}:\d{2}(?::\d{2})?)?)?\Z")
DAY_FIRST = re.compile(r"(\d{1,2})[/-](\d{1,2})[/-](\d{4})\Z")


def date(text):
    text = text.strip()
    match = ISO.match(text)
    parts = (match[1], match[2], match[3] or 1) if match else None
    if not parts:
        match = DAY_FIRST.match(text)
        parts = (match[3], match[2], match[1]) if match else None
    try:
        return datetime.datetime(*map(int, parts)) if parts else None
    except ValueError:
        return None


def numbers(rows, index, style):
    pattern = clean.COMMA if style == "comma" else clean.POINT
    result = []
    for row in rows:
        text = row[index].strip()
        value = clean.number(text, style) if not is_missing(text) and pattern.match(text) else None
        result.append(value if value is not None and math.isfinite(value) else None)
    return result


def is_year(values):
    values = [v for v in values if v is not None]
    return bool(values) and all(v.is_integer() and 1800 <= v <= 2200 for v in values)


def column(rows, index):
    """Devuelve (clase, valores). La clase es number, year, date o text."""
    present = [row[index] for row in rows if not is_missing(row[index])]
    if present:
        if sum(1 for v in present if date(v)) >= 0.9 * len(present):
            return "date", [None if is_missing(row[index]) else date(row[index]) for row in rows]
        style, _, _ = clean.number_style(present)
        if style:
            values = numbers(rows, index, style)
            if any(v is not None for v in values):
                return "year" if is_year(values) else "number", values
    return "text", [None if is_missing(row[index]) else row[index].strip() for row in rows]


def describe(request, header, rows):
    columns, groups = [], {}
    for index, name in enumerate(header):
        kind, values = column(rows, index)
        groups[index] = len(set(values) - {None})
        columns.append({"index": index, "name": name.strip()[:200], "kind": kind})
    kinds = {}
    for item in columns:
        kinds.setdefault(item["kind"], []).append(item["index"])
    measures = kinds.get("number", [])
    times = kinds.get("date", []) + kinds.get("year", [])
    texts = [i for i in kinds.get("text", []) if 2 <= groups[i] <= 30]
    advice = None
    if measures and times:
        advice = {"type": "line", "reason": "time", "x": times[0], "y": measures[0]}
    elif measures and texts:
        advice = {"type": "bar", "reason": "category", "x": texts[0], "y": measures[0]}
    elif len(measures) > 1:
        advice = {"type": "scatter", "reason": "two_numbers", "x": measures[0], "y": measures[1]}
    elif measures:
        advice = {"type": "histogram", "reason": "one_number", "x": None, "y": measures[0]}
    return {"rows": len(rows), "columns": len(header), "list": columns, "advice": advice}


def numeric(rows, index):
    kind, values = column(rows, index)
    if kind not in ("number", "year"):
        raise Problem("not_numeric")
    return values


def grouped(keys, values, aggregate):
    groups = {}
    for key, value in zip(keys, values):
        if key is not None and value is not None:
            groups.setdefault(key, []).append(value)
    function = math.fsum if aggregate == "sum" else lambda v: math.fsum(v) / len(v)
    return {key: function(items) for key, items in groups.items()}


def spanish(value, _=None):
    text = f"{value:,.10g}"
    return text.translate(str.maketrans(",.", ".,")).replace("-", "−")


def compact(value, _=None):
    for size, suffix in ((1e9, " mil M"), (1e6, " M")):
        if abs(value) >= size:
            return spanish(float(f"{value / size:.4g}")) + suffix
    return spanish(float(f"{value:.6g}"))


def short(text, length=28):
    text = " ".join(text.split())
    return text if len(text) <= length else text[: length - 1] + "…"


def own_fonts_only(folder):
    """Buscar las letras de todo el ordenador tarda varios segundos: bastan las de Matplotlib."""
    walk = os.walk
    os.environ["PATH"] = ""
    os.walk = lambda top, *a, **k: walk(top, *a, **k) if str(top).startswith(folder) else iter(())
    try:
        import matplotlib.font_manager  # noqa: F401
    finally:
        os.walk = walk


def draw(request, header, rows):
    try:
        import matplotlib
        matplotlib.use("Agg")
        own_fonts_only(matplotlib.get_data_path())
        import matplotlib.pyplot as plt
        from matplotlib.ticker import FuncFormatter, MaxNLocator
        import matplotlib.dates as mdates
    except ImportError:
        raise Problem("matplotlib")
    plt.rcParams.update({
        "text.parse_math": False, "font.size": 11, "text.color": INK, "axes.labelcolor": MUTED,
        "xtick.color": MUTED, "ytick.color": MUTED, "axes.edgecolor": GRID, "font.family": "DejaVu Sans",
    })
    kind, x, ys, aggregate = request["type"], request["x"], request["y"], request["aggregate"]
    figure, axis = plt.subplots(figsize=(10, 5.6), dpi=130, layout="constrained")
    for side in ("top", "right", "left"):
        axis.spines[side].set_visible(False)
    axis.tick_params(length=0)
    axis.set_axisbelow(True)
    names = [short(header[i].strip()) or request["unnamed"].replace("{number}", str(i + 1)) for i in ys]
    x_name = "" if x is None else short(header[x].strip(), 60)
    series = [numeric(rows, i) for i in ys]
    number_axis, horizontal, repeated = axis.yaxis, False, False
    skipped = 0

    if kind == "histogram":
        values = [v for v in series[0] if v is not None]
        skipped = len(rows) - len(values)
        if not values:
            raise Problem("no_data")
        axis.hist(values, bins=min(40, max(5, math.ceil(math.log2(len(values))) + 1)),
                  color=COLORS[0], edgecolor="white", linewidth=1.5)
        if not is_year(values):
            axis.xaxis.set_major_formatter(FuncFormatter(compact))
        axis.set_xlabel(names[0])
        axis.set_ylabel(request["count_axis"])
    elif kind == "scatter":
        x_values = numeric(rows, x)
        points = [(a, b) for a, b in zip(x_values, series[0]) if a is not None and b is not None]
        skipped = len(rows) - len(points)
        if not points:
            raise Problem("no_data")
        many = len(points) > 500
        axis.scatter(*zip(*points), s=16 if many else 48, alpha=0.35 if many else 0.85,
                     color=COLORS[0], edgecolor="none" if many else "white", linewidth=1)
        if not is_year(x_values):
            axis.xaxis.set_major_formatter(FuncFormatter(compact))
        axis.set_xlabel(x_name)
        axis.set_ylabel(names[0])
    else:
        x_kind, keys = column(rows, x)
        tables = [grouped(keys, values, aggregate) for values in series]
        skipped = sum(1 for i, key in enumerate(keys) if key is None or all(v[i] is None for v in series))
        repeated = any(len(t) < sum(1 for k, v in zip(keys, s) if k is not None and v is not None)
                       for t, s in zip(tables, series))
        order = [k for k in dict.fromkeys(keys) if any(k in t for t in tables)]
        if not order:
            raise Problem("no_data")
        if x_kind != "text":
            order.sort()
        if x_kind == "date":
            label = "%d/%m/%Y" if any(k.day != 1 for k in order) else "%m/%Y"
            labels = [k.strftime(label) for k in order]
        elif x_kind == "year":
            labels = [str(int(k)) for k in order]
        else:
            labels = [spanish(k) for k in order] if x_kind == "number" else [short(k) for k in order]
        if kind == "line":
            positions = order if x_kind != "text" else list(range(len(order)))
            for i, table in enumerate(tables):
                # Un hueco en los datos se ve como un hueco en la linea.
                values = [table.get(k, math.nan) for k in order]
                axis.plot(positions, values, color=COLORS[i], linewidth=2, solid_capstyle="round",
                          solid_joinstyle="round", marker="o", markeredgecolor="white",
                          markersize=7 if len(order) <= 40 else 0, label=" " + names[i])
                if not any(not math.isnan(a) and not math.isnan(b) for a, b in zip(values, values[1:])):
                    axis.lines[-1].set_markersize(7)
            if x_kind == "date":
                locator = mdates.AutoDateLocator(maxticks=9)
                axis.xaxis.set_major_locator(locator)
                span = (order[-1] - order[0]).days
                axis.xaxis.set_major_formatter(mdates.DateFormatter("%Y" if span > 3650 else "%m/%Y" if span > 180 else "%d/%m/%Y"))
            elif x_kind == "text":
                step = max(1, math.ceil(len(order) / 12))
                axis.set_xticks(positions[::step], labels[::step])
            else:
                axis.xaxis.set_major_locator(MaxNLocator(9, integer=x_kind == "year"))
                axis.xaxis.set_major_formatter(FuncFormatter((lambda v, _: str(int(v))) if x_kind == "year" else compact))
        else:
            if len(order) > MAX_BARS:
                raise Problem("too_many")
            horizontal = x_kind == "text" and (max(map(len, labels)) > 10 or len(order) > 12)
            size = min(0.8 / len(ys), 0.6)
            for i, table in enumerate(tables):
                places = [p + (i - (len(ys) - 1) / 2) * size for p in range(len(order))]
                values = [table.get(k, math.nan) for k in order]
                method = axis.barh if horizontal else axis.bar
                bars = method(places, values, size, color=COLORS[i], edgecolor="white", linewidth=1.5, label=" " + names[i])
                if len(ys) == 1 and len(order) <= 12:
                    texts = ["" if math.isnan(v) else compact(v) for v in values]
                    axis.bar_label(bars, texts, padding=3, color=INK, fontsize=9)
            if horizontal:
                figure.set_size_inches(10, max(4.5, 1.6 + 0.32 * len(order) * max(1, len(ys) * 0.6)))
                axis.set_yticks(range(len(order)), labels)
                axis.invert_yaxis()
                number_axis = axis.xaxis
            else:
                step = max(1, math.ceil(len(order) / 14))
                axis.set_xticks(list(range(len(order)))[::step], labels[::step])
                longest = max(map(len, labels))
                if longest * min(len(order), 14) > 110:
                    axis.tick_params(axis="x", rotation=35)
        if len(ys) > 1:
            handles, _ = axis.get_legend_handles_labels()
            axis.legend(handles, [" " + n for n in names], loc="lower left", bbox_to_anchor=(0, 1), ncols=min(len(ys), 2 if max(map(len, names)) > 18 else 4),
                        frameon=False, borderaxespad=0.2)
        value_name = names[0] if len(ys) == 1 else ""
        if repeated:
            value_name = (value_name + " (" + request[aggregate + "_of"] + ")").strip()
        (axis.set_ylabel if horizontal else axis.set_xlabel)(x_name)
        (axis.set_xlabel if horizontal else axis.set_ylabel)(value_name)

    number_axis.set_major_formatter(FuncFormatter(compact))
    axis.grid(axis="x" if horizontal else "y", color=GRID, linewidth=0.8)
    if kind == "scatter":
        axis.grid(axis="x", color=GRID, linewidth=0.8)
    if kind == "histogram":
        axis.yaxis.set_major_locator(MaxNLocator(integer=True))
    figure.get_layout_engine().set(w_pad=0.15, h_pad=0.15)
    figure.suptitle("\n".join(textwrap.wrap(request["title"], 75)[:3]), x=0.01, ha="left", fontsize=14, fontweight="bold")
    figure.supxlabel(short(request["footer"], 110), x=0.01, ha="left", fontsize=8.5, color=MUTED)
    figure.savefig(os.path.join(request["directory"], "output.png"), facecolor="white")
    return {"rows": len(rows), "columns": len(header), "skipped": skipped, "aggregated": repeated}


def main():
    directory = sys.argv[1]
    with open(os.path.join(directory, "request.json"), encoding="utf-8") as file:
        request = json.load(file)
    clean.limits(request)
    request["directory"] = directory
    try:
        header, rows = clean.load(request)
        result = (describe if request["operation"] == "describe" else draw)(request, header, rows)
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
