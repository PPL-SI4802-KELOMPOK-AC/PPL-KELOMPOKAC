"""Structural parser: namespace / use / class / member extraction from tokens."""
from lexer import scan

MODIFIERS = {"public", "protected", "private", "static", "abstract", "final", "var", "readonly"}
SCALARS = {"int", "integer", "string", "bool", "boolean", "float", "double", "array", "callable",
           "iterable", "object", "mixed", "void", "self", "static", "null", "false", "true",
           "parent", "never"}
GLOBAL_BUILTINS = {"DateTime", "DateInterval", "DatePeriod", "DateTimeImmutable", "DateTimeZone",
                   "Exception", "Throwable", "InvalidArgumentException", "RuntimeException",
                   "LogicException", "ArrayObject", "ArrayIterator", "Closure", "stdClass",
                   "Countable", "Iterator", "IteratorAggregate", "JsonSerializable", "PDO",
                   "SplFileObject", "Traversable"}


class Method:
    def __init__(self):
        self.name = ""
        self.vis = "public"
        self.static = False
        self.abstract = False
        self.line = 0
        self.end_line = 0
        self.params = []        # [(name, type_tokens, has_default)]
        self.rettype = []
        self.body = []          # tokens inside braces
        self.sig = []           # tokens of signature


class ClassInfo:
    def __init__(self):
        self.kind = "class"
        self.name = ""
        self.fqcn = ""
        self.namespace = ""
        self.abstract = False
        self.final = False
        self.extends = []       # resolved fqcn
        self.implements = []
        self.traits = []
        self.line = 0
        self.end_line = 0
        self.methods = []
        self.props = []         # [(name, vis, static, line, has_default, type_tokens)]
        self.consts = []
        self.uses = {}
        self.file = ""
        self.type_refs = []     # raw names from property types


def _match(toks, i, open_, close):
    """toks[i] is open_; return index of the matching close."""
    depth = 0
    n = len(toks)
    while i < n:
        t = toks[i]
        if t.t == "op":
            if t.v == open_:
                depth += 1
            elif t.v == close:
                depth -= 1
                if depth == 0:
                    return i
        i += 1
    return n - 1


def resolve(name, namespace, uses, known=None):
    """Resolve a (possibly qualified) class name to a fully qualified one."""
    if not name:
        return name
    if name.startswith("\\"):
        return name[1:]
    lname = name.lower()
    if lname in ("self", "static", "parent"):
        return name
    first, _, rest = name.partition("\\")
    if first in uses:
        return uses[first] + ("\\" + rest if rest else "")
    if "\\" in name:
        return (namespace + "\\" if namespace else "") + name
    cand = (namespace + "\\" if namespace else "") + name
    if known and cand in known:
        return cand
    if name in GLOBAL_BUILTINS:
        return name
    return cand


def _qualified_run(toks, i):
    """Collect comma separated names starting at i until '{' or ';'."""
    names = []
    while i < len(toks) and not (toks[i].t == "op" and toks[i].v in ("{", ";")):
        if toks[i].t == "id":
            if toks[i].v.lower() in ("extends", "implements"):
                break
            names.append(toks[i].v)
        i += 1
    return names, i


def parse_file(path, text):
    toks, comments = scan(text)
    classes = []
    namespace = ""
    uses = {}
    i = 0
    n = len(toks)
    while i < n:
        t = toks[i]
        if t.t == "id":
            lv = t.v.lower()
            if lv == "namespace" and i + 1 < n and toks[i + 1].t == "id":
                namespace = toks[i + 1].v.lstrip("\\")
                i += 2
                continue
            if lv == "use":
                j = i + 1
                names = []
                while j < n and not (toks[j].t == "op" and toks[j].v == ";"):
                    names.append(toks[j])
                    j += 1
                cur = None
                alias = None
                k = 0
                parts = []
                curparts = []
                for tk in names:
                    if tk.t == "op" and tk.v == ",":
                        parts.append(curparts)
                        curparts = []
                    else:
                        curparts.append(tk)
                parts.append(curparts)
                for p in parts:
                    ids = [x.v for x in p if x.t == "id"]
                    if not ids or ids[0].lower() in ("function", "const"):
                        continue
                    if "as" in [x.lower() for x in ids] and len(ids) >= 3:
                        fq = ids[0].lstrip("\\")
                        alias = ids[-1]
                    else:
                        fq = ids[0].lstrip("\\")
                        alias = fq.split("\\")[-1]
                    uses[alias] = fq
                i = j + 1
                continue
            mods = set()
            j = i
            while j < n and toks[j].t == "id" and toks[j].v.lower() in ("abstract", "final", "readonly"):
                mods.add(toks[j].v.lower())
                j += 1
            if j < n and toks[j].t == "id" and toks[j].v.lower() in ("class", "interface", "trait", "enum") \
                    and j + 1 < n and toks[j + 1].t == "id":
                ci = ClassInfo()
                ci.kind = toks[j].v.lower()
                ci.name = toks[j + 1].v
                ci.namespace = namespace
                ci.fqcn = (namespace + "\\" if namespace else "") + ci.name
                ci.abstract = "abstract" in mods or ci.kind == "interface"
                ci.final = "final" in mods
                ci.line = t.line
                ci.uses = dict(uses)
                ci.file = path
                k = j + 2
                while k < n and not (toks[k].t == "op" and toks[k].v == "{"):
                    kv = toks[k].v.lower() if toks[k].t == "id" else ""
                    if kv in ("extends", "implements"):
                        names, k2 = _qualified_run(toks, k + 1)
                        # names may include following keyword boundaries; split
                        target = ci.extends if kv == "extends" else ci.implements
                        for nm in names:
                            target.append(resolve(nm, namespace, uses))
                        if kv == "extends" and ci.kind == "interface":
                            ci.implements.extend(ci.extends)
                            ci.extends = []
                        k = k2
                        continue
                    k += 1
                if k >= n:
                    break
                end = _match(toks, k, "{", "}")
                ci.end_line = toks[end].line
                _parse_body(ci, toks, k + 1, end, namespace, uses)
                classes.append(ci)
                i = end + 1
                continue
        i += 1
    return classes, comments, toks


def _parse_body(ci, toks, i, end, namespace, uses):
    while i < end:
        t = toks[i]
        start_line = t.line
        mods = set()
        while i < end and toks[i].t == "id" and toks[i].v.lower() in MODIFIERS:
            mods.add(toks[i].v.lower())
            i += 1
        if i >= end:
            break
        t = toks[i]
        if t.t == "id" and t.v.lower() == "function":
            m = Method()
            m.line = start_line if mods else t.line
            j = i + 1
            if toks[j].t == "op" and toks[j].v == "&":
                j += 1
            m.name = toks[j].v
            j += 1
            m.vis = "private" if "private" in mods else ("protected" if "protected" in mods else "public")
            m.static = "static" in mods
            m.abstract = "abstract" in mods or ci.kind == "interface"
            # params
            p_end = _match(toks, j, "(", ")")
            m.params = _parse_params(toks[j + 1:p_end], namespace, uses)
            m.sig = toks[i:p_end + 1]
            k = p_end + 1
            ret = []
            if k < end and toks[k].t == "op" and toks[k].v == ":":
                k += 1
                while k < end and not (toks[k].t == "op" and toks[k].v in ("{", ";")):
                    ret.append(toks[k])
                    k += 1
            m.rettype = ret
            if k < end and toks[k].t == "op" and toks[k].v == "{":
                b_end = _match(toks, k, "{", "}")
                m.body = toks[k + 1:b_end]
                m.end_line = toks[b_end].line
                i = b_end + 1
            else:
                m.abstract = True
                m.end_line = toks[k].line if k < len(toks) else m.line
                i = k + 1
            ci.methods.append(m)
            continue
        if t.t == "id" and t.v.lower() == "const":
            while i < end and not (toks[i].t == "op" and toks[i].v == ";"):
                if toks[i].t == "id" and i + 1 < end and toks[i + 1].t == "op" and toks[i + 1].v == "=":
                    ci.consts.append(toks[i].v)
                i += 1
            i += 1
            continue
        if t.t == "id" and t.v.lower() == "use":
            j = i + 1
            while j < end and not (toks[j].t == "op" and toks[j].v in (";", "{")):
                if toks[j].t == "id":
                    ci.traits.append(resolve(toks[j].v, namespace, uses))
                j += 1
            if j < end and toks[j].v == "{":
                j = _match(toks, j, "{", "}")
            i = j + 1
            continue
        # property (optionally typed)
        j = i
        type_toks = []
        while j < end and toks[j].t != "var" and not (toks[j].t == "op" and toks[j].v == ";"):
            if toks[j].t == "id":
                type_toks.append(toks[j])
            j += 1
        if j < end and toks[j].t == "var":
            vis = "private" if "private" in mods else ("protected" if "protected" in mods else "public")
            while j < end and not (toks[j].t == "op" and toks[j].v == ";"):
                if toks[j].t == "var":
                    has_def = j + 1 < end and toks[j + 1].t == "op" and toks[j + 1].v == "="
                    ci.props.append((toks[j].v, vis, "static" in mods, toks[j].line, has_def, type_toks))
                    ci.type_refs.extend(x.v for x in type_toks)
                if toks[j].t == "op" and toks[j].v in ("[", "("):
                    j = _match(toks, j, toks[j].v, "]" if toks[j].v == "[" else ")")
                j += 1
            i = j + 1
            continue
        i = j + 1


def _parse_params(toks, namespace, uses):
    params = []
    depth = 0
    cur = []
    pieces = []
    for t in toks:
        if t.t == "op" and t.v in ("(", "[", "{"):
            depth += 1
        elif t.t == "op" and t.v in (")", "]", "}"):
            depth -= 1
        if t.t == "op" and t.v == "," and depth == 0:
            pieces.append(cur)
            cur = []
        else:
            cur.append(t)
    if cur:
        pieces.append(cur)
    for p in pieces:
        name = None
        types = []
        has_def = False
        for idx, t in enumerate(p):
            if t.t == "var" and name is None:
                name = t.v
                has_def = any(x.t == "op" and x.v == "=" for x in p[idx + 1:])
                break
            if t.t == "id" and t.v.lower() not in MODIFIERS:
                types.append(t)
        if name:
            params.append((name, types, has_def))
    return params
