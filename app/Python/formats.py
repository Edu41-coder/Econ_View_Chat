"""Convierte JSON, XML y SQL en una tabla de textos. Nunca ejecuta lo que contienen."""
import collections
import json
import re
from xml.etree import ElementTree
from xml.parsers import expat


class Unreadable(Exception):
    """Su texto es un codigo de error que PHP sabe explicar."""


def read_text(path):
    with open(path, "rb") as file:
        data = file.read()
    if data.startswith((b"\xff\xfe", b"\xfe\xff")):
        return data.decode("utf-16", "replace")
    if b"\0" in data:
        raise Unreadable("content")
    try:
        return data.decode("utf-8-sig")
    except UnicodeDecodeError:
        return data.decode("cp1252", "replace")


def table(records, request):
    """Une registros con campos distintos en una sola tabla."""
    names = {}
    for record in records:
        for name in record:
            names.setdefault(name, len(names))
        if len(names) > request["max_columns"]:
            raise Unreadable("too_large")
    if not records or not names:
        raise Unreadable("no_table")
    if len(records) > request["max_rows"]:
        raise Unreadable("too_large")
    return [list(names)] + [[record.get(name, "") for name in names] for record in records]


# --- JSON

def scalar(value):
    if value is None:
        return ""
    if isinstance(value, bool):
        return "TRUE" if value else "FALSE"
    if isinstance(value, (list, dict)):
        return json.dumps(value, ensure_ascii=False)
    return str(value)


def flatten(value, prefix="", depth=0):
    result = {}
    for key, item in value.items():
        name = f"{prefix}{key}"
        if isinstance(item, dict) and item and depth < 5:
            result.update(flatten(item, name + ".", depth + 1))
        else:
            result[name] = scalar(item)
    return result


def json_lists(value, depth=0):
    """Listas de registros, por orden de aparicion."""
    if depth > 6:
        return
    if isinstance(value, list):
        if value and sum(isinstance(item, dict) for item in value) >= 0.9 * len(value):
            yield value
        for item in value[:50]:
            yield from json_lists(item, depth + 1)
    elif isinstance(value, dict):
        for item in value.values():
            yield from json_lists(item, depth + 1)


def grid(value):
    return isinstance(value, list) and len(value) > 1 and all(isinstance(row, list) for row in value) \
        and not any(isinstance(cell, (list, dict)) for row in value for cell in row)


def read_json(request):
    text = read_text(request["input"])
    # Los numeros se guardan tal como estan escritos, sin redondear.
    options = {"parse_float": str, "parse_int": str, "parse_constant": str}
    try:
        data = json.loads(text, **options)
    except ValueError:
        try:
            data = [json.loads(line, **options) for line in text.splitlines() if line.strip()]
        except ValueError:
            raise Unreadable("content")
    if grid(data):
        return [[scalar(cell) for cell in row] for row in data]
    best = max(json_lists(data), key=len, default=None)
    if isinstance(data, dict):
        # {"anio": [2020, 2021], "valor": [1, 2]}
        columns = {k: v for k, v in data.items()
                   if isinstance(v, list) and v and not any(isinstance(i, (list, dict)) for i in v)}
        lengths = {len(v) for v in columns.values()}
        if len(columns) > 1 and len(lengths) == 1 and (best is None or len(best) < min(lengths)):
            return [list(columns)] + [[scalar(v) for v in row] for row in zip(*columns.values())]
        inner = next((v for v in data.values() if grid(v)), None)
        if best is None and inner is not None:
            return [[scalar(cell) for cell in row] for row in inner]
    if best is None:
        raise Unreadable("no_table")
    return table([flatten(item) for item in best if isinstance(item, dict)], request)


# --- XML

def local(tag):
    return tag.rsplit("}", 1)[-1]


def reject_doctype(data):
    """Un DOCTYPE puede declarar entidades peligrosas."""
    def stop(*_):
        raise Unreadable("content")
    parser = expat.ParserCreate()
    parser.StartDoctypeDeclHandler = stop
    try:
        parser.Parse(data, True)
    except expat.ExpatError:
        raise Unreadable("content")


def xml_fields(element, prefix=""):
    result = {prefix + local(k): v for k, v in element.attrib.items()} if prefix or not element.get("name") else {}
    for child in element:
        name = prefix + (child.get("name") or local(child.tag))
        base, number = name, 2
        while name in result:
            name, number = f"{base}_{number}", number + 1
        if len(child):
            result.update(xml_fields(child, name + "."))
        else:
            text = (child.text or "").strip()
            attributes = {f"{name}.{local(k)}": v for k, v in child.attrib.items() if k != "name"}
            if text or not attributes:
                result[name] = text
            result.update(attributes)
    return result


def read_xml(request):
    with open(request["input"], "rb") as file:
        data = file.read()
    reject_doctype(data)
    root = ElementTree.fromstring(data)
    if local(root.tag).lower() in ("html", "svg"):
        raise Unreadable("content")
    groups = collections.OrderedDict()
    stack = [(root, (), {})]
    while stack:
        element, path, inherited = stack.pop()
        path += (element.tag,)
        if len(path) > 60:
            raise Unreadable("content")
        has_text = bool((element.text or "").strip())
        if len(path) > 1 and (len(element) or (element.attrib and not has_text)):
            groups.setdefault(path, []).append((element, inherited))
        own = {**inherited, **{local(k): v for k, v in element.attrib.items()}} if len(path) > 1 else {}
        stack.extend((child, path, own) for child in reversed(element))
    # El elemento que mas se repite es la fila; si empatan, el exterior.
    best = max(groups, key=lambda p: (len(groups[p]), -len(p)), default=None)
    if best is None:
        raise Unreadable("no_table")
    return table([{**inherited, **xml_fields(element)} for element, inherited in groups[best]], request)


# --- SQL

NAME = r'(?:`[^`]+`|"[^"]+"|\[[^\]]+\]|[\w$]+)'
FULL = rf"{NAME}(?:\s*\.\s*{NAME})*"
INSERT = re.compile(rf"(?:INSERT|REPLACE)\s+(?:\w+\s+)?INTO\s+({FULL})\s*(\([^()]*\))?\s*VALUES\s*", re.I)
CREATE = re.compile(rf"CREATE\s+(?:\w+\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?({FULL})\s*\(", re.I)
COPY = re.compile(rf"COPY\s+({FULL})\s*(\([^()]*\))?\s+FROM\s+stdin[^;]*;[^\n]*\n", re.I)
SKIP = re.compile(r"(?:\s+|--[^\n]*|#[^\n]*|/\*.*?\*/)+", re.S)
ESCAPES = {"n": "\n", "r": "\r", "t": "\t", "0": "", "Z": ""}


def clean_name(name):
    last = re.findall(NAME, name)[-1]
    return last[1:-1] if last[0] in '`"[' else last


def names(group):
    return [clean_name(n) for n in re.findall(NAME, group[1:-1])] if group else None


def created_columns(text, start):
    depth, part, parts, quote = 1, "", [], None
    for char in text[start:start + 200000]:
        if quote:
            quote = None if char == quote else quote
        elif char in "'\"`":
            quote = char
        elif char == "(":
            depth += 1
        elif char == ")":
            depth -= 1
            if depth == 0:
                break
        if char == "," and depth == 1 and not quote:
            parts.append(part)
            part = ""
        else:
            part += char
    result = []
    for part in parts + [part]:
        part = SKIP.sub(" ", part).strip()
        match = re.match(NAME, part)
        if match and match[0].upper() not in ("PRIMARY", "UNIQUE", "KEY", "INDEX", "CONSTRAINT", "FOREIGN", "CHECK", "FULLTEXT", "SPATIAL"):
            result.append(clean_name(match[0]))
    return result


def sql_rows(text, position, value):
    """Lee (a, b), (c, d)... Devuelve las filas y la posicion final."""
    rows = []
    skip = lambda at: (SKIP.match(text, at).end() if SKIP.match(text, at) else at)
    while True:
        position = skip(position)
        if text[position:position + 1] != "(":
            return rows, position
        position, row = position + 1, []
        while True:
            position = skip(position)
            match = value.match(text, position)
            if not match:
                raise Unreadable("content")
            row.append(match)
            position = skip(match.end())
            mark = text[position:position + 1]
            position += 1
            if mark == ")":
                break
            if mark != ",":
                raise Unreadable("content")
        rows.append(row)
        position = skip(position)
        if text[position:position + 1] != ",":
            return rows, position
        position += 1


def sql_value(match, backslash):
    if match["string"] is not None:
        text = match["string"][1:-1].replace("''", "'")
        return re.sub(r"\\(.)", lambda m: ESCAPES.get(m[1], m[1]), text, flags=re.S) if backslash else text
    raw = match["raw"].strip()
    return "" if raw.upper() == "NULL" else raw


def read_sql(request):
    text = read_text(request["input"])
    # MySQL usa la barra invertida como escape; las demas bases de datos no.
    backslash = "`" in text
    string = r"'(?:[^'\\]|\\.|'')*'" if backslash else r"'(?:[^']|'')*'"
    value = re.compile(rf"(?:[NEBX]|_\w+\s*|(?:DATE|TIMESTAMP)\s+)?(?P<string>{string})(?=\s*[,)]|\s*::)(?:::[\w ]+)?|(?P<raw>(?:[^,()'])+(?:\([^()]*\))?)", re.S | re.I)
    headers, tables, columns = {}, {}, {}
    token = re.compile(rf"{string}|--[^\n]*|/\*.*?\*/|\b(?:INSERT|REPLACE|CREATE|COPY)\b", re.S | re.I)
    position, total = 0, 0
    while True:
        found = token.search(text, position)
        if not found:
            break
        start, position = found.start(), found.end()
        create = CREATE.match(text, start)
        copy = COPY.match(text, start)
        insert = INSERT.match(text, start)
        if create:
            columns[clean_name(create[1])] = created_columns(text, create.end())
        elif copy:
            end = text.find("\n\\.", copy.end() - 1)
            if end < 0:
                raise Unreadable("content")
            rows = [["" if cell == "\\N" else re.sub(r"\\(.)", lambda m: ESCAPES.get(m[1], m[1]), cell) for cell in line.split("\t")]
                    for line in text[copy.end():end].splitlines()]
            name, listed, position = clean_name(copy[1]), names(copy[2]), end + 3
            total += add(tables, headers, name, listed, rows)
        elif insert:
            rows, position = sql_rows(text, insert.end(), value)
            rows = [[sql_value(cell, backslash) for cell in row] for row in rows]
            total += add(tables, headers, clean_name(insert[1]), names(insert[2]), rows)
        if total > request["max_rows"]:
            raise Unreadable("too_large")
    name = max(tables, key=lambda n: len(tables[n]), default=None)
    if name is None or not tables[name]:
        raise Unreadable("no_table")
    records = tables[name]
    width = max(len(row) for row, _ in records)
    listed = headers[name] or columns.get(name) or []
    if len(listed) < width:
        listed = listed + [f"columna_{i + 1}" for i in range(len(listed), width)]
    request["table"], request["tables"] = name, len(tables)
    if all(own is None or own == listed for _, own in records):
        return [listed] + [row for row, _ in records]
    return table([dict(zip(own or listed, row)) for row, own in records], request)


def add(tables, headers, name, listed, rows):
    tables.setdefault(name, []).extend((row, listed) for row in rows)
    headers[name] = headers.get(name) or listed
    return len(rows)
