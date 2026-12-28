"""Per-method analysis: size, complexity, coupling, feature access, smell evidence."""
import re
from collections import Counter
from structure import SCALARS, resolve

CC_KEYWORDS = {"if", "elseif", "for", "foreach", "while", "case", "catch", "and", "or", "xor"}
CC_OPS = {"&&", "||", "?", "??"}
FLUENT = {"find", "where", "andwhere", "orwhere", "orderby", "select", "addselect", "with", "joinwith",
          "innerjoin", "leftjoin", "asarray", "all", "one", "andfilterwhere", "groupby", "limit",
          "offset", "count", "sum", "createcommand", "bindvalue", "execute", "queryall", "queryone",
          "via", "viatable", "inverseof", "from", "indexby", "distinct", "having", "average", "max",
          "min", "exists", "column", "scalar", "orfilterwhere", "andhaving", "on", "alias",
          "getproperties", "setactivesheetindex", "getactivesheet", "getstyle", "applyfromarray",
          "getcolumndimension", "setautosize", "getrowdimension", "setrowheight", "setwidth",
          "getproperties", "setcreator", "setlastmodifiedby", "settitle", "setsubject",
          "setdescription", "setkeywords", "setcategory", "getfont", "setbold", "mergecells",
          "getalignment", "sethorizontal", "setvertical", "setsize", "setcolor", "getfill",
          "setfilltype", "getstartcolor", "setrgb", "getborders", "getallborders", "setborderstyle",
          "getborderbottom", "getbordertop", "setname", "getdefaultstyle", "getparent", "getcolor",
          # Laravel / Eloquent / Collection / Response fluent methods
          "query", "wherehas", "wheredoesnthave", "wherein", "wherenotin", "wherenotnull", "wherenull",
          "wherebetween", "latest", "oldest", "first", "firstorfail", "findorfail", "get", "paginate",
          "pluck", "create", "update", "delete", "save", "load", "loadmissing", "belongsto", "hasmany",
          "hasone", "belongstomany", "morphto", "morphmany", "lockforupdate", "sharedlock", "sole",
          "value", "chunk", "each", "map", "filter", "reject", "reduce", "flatmap", "sortby",
          "sortbydesc", "values", "keys", "tobase", "toarray", "collect", "merge", "only", "except",
          "witherrors", "withinput", "route", "redirect", "back", "view", "json", "download", "with"}
CHAIN_STOP_PROPS = set()
ASSIGN_OPS = {"=", ".=", "+=", "-=", "*=", "/=", "??=", "%=", "|=", "&=", "^="}
CRYPTIC_OK = {"i", "j", "k", "n", "x", "y", "e", "id", "a", "b"}
CODEY = re.compile(r"(;\s*$|^\s*[\$\}\{\)\]]|->|=>|::|\$\w+\s*[\.\+\-]?=|\bfunction\b|\becho\b|\bprint_r\b|"
                   r"\bvar_dump\b|\bexit\b|\breturn\b|\bforeach\b|\bif\s*\(|\w+\([^)]*\)\s*;?\s*$)")


def _match(b, i, open_, close):
    depth = 0
    n = len(b)
    while i < n:
        t = b[i]
        if t.t == "op":
            if t.v == open_:
                depth += 1
            elif t.v == close:
                depth -= 1
                if depth == 0:
                    return i
        i += 1
    return n - 1


def norm_cond(tokens):
    out = []
    for t in tokens:
        if t.t == "var":
            out.append("$" + t.v)
        elif t.t == "str":
            out.append("'" + t.v + "'")
        else:
            out.append(t.v)
    return " ".join(out)


def analyze_method(ci, m, known):
    ns = ci.namespace
    uses = ci.uses
    b = m.body
    n = len(b)
    r = {"name": m.name, "vis": m.vis, "static": m.static, "abstract": m.abstract,
         "line": m.line, "end_line": m.end_line, "nparams": len(m.params),
         "param_names": [p[0] for p in m.params]}
    code_lines = set()
    for t in m.sig:
        code_lines.add(t.line)
    for t in b:
        code_lines.add(t.line)
    if not m.abstract:
        code_lines.add(m.end_line)
    r["sloc"] = len(code_lines)
    r["loc"] = m.end_line - m.line + 1
    r["code_lines"] = sorted(code_lines)

    cc = 1
    depth = 0
    maxdepth = 0
    switches = 0
    cases = 0
    props = set()           # own $this->prop accesses (non-call)
    own_calls = set()
    own_acc = 0             # accesses to own features (props + own calls)
    atfd = 0                # foreign data accesses (properties / getters)
    foreign_prov = set()    # foreign data providers (receivers)
    called = set()          # distinct called method names
    refs = Counter()        # class fqcn -> kind count
    arr_keys = 0
    yii_app = 0
    chains = []
    conds = []
    var_occ = Counter()
    var_pos = {}
    stmts = 0
    globals_used = 0
    static_calls = []
    compact_uses = 0

    def addref(name):
        low = name.lower()
        if low in SCALARS or low in ("self", "static", "parent"):
            return
        refs[resolve(name, ns, uses, known)] += 1

    # signature types
    for _, types, _d in m.params:
        for tk in types:
            addref(tk.v)
    for tk in m.rettype:
        if tk.t == "id":
            addref(tk.v)

    i = 0
    while i < n:
        t = b[i]
        nxt = b[i + 1] if i + 1 < n else None
        prv = b[i - 1] if i > 0 else None
        if t.t == "op":
            v = t.v
            if v == "{":
                depth += 1
                maxdepth = max(maxdepth, depth)
            elif v == "}":
                depth -= 1
            elif v in CC_OPS:
                cc += 1
            elif v == ";":
                stmts += 1
        elif t.t == "id":
            lv = t.v.lower()
            if lv in CC_KEYWORDS and not (prv and prv.t == "op" and prv.v in ("->", "::", "?->")):
                cc += 1
                if lv in ("if", "elseif", "while") and nxt and nxt.t == "op" and nxt.v == "(":
                    e = _match(b, i + 1, "(", ")")
                    conds.append(norm_cond(b[i + 2:e]))
            elif lv == "switch":
                switches += 1
            elif lv == "global":
                globals_used += 1
            elif lv == "new" and nxt and nxt.t == "id":
                if nxt.v.lower() not in ("static", "self", "parent", "class"):
                    addref(nxt.v)
            elif lv == "instanceof" and nxt and nxt.t == "id":
                addref(nxt.v)
            elif lv == "catch" and nxt and nxt.v == "(":
                e = _match(b, i + 1, "(", ")")
                for tk in b[i + 2:e]:
                    if tk.t == "id":
                        addref(tk.v)
            elif lv == "compact" and nxt and nxt.v == "(":
                e = _match(b, i + 1, "(", ")")
                for tk in b[i + 2:e]:
                    if tk.t == "str":
                        var_occ[tk.v] += 1
            elif nxt and nxt.t == "op" and nxt.v == "::" and not (prv and prv.t == "op" and prv.v in ("->", "?->")):
                if lv not in ("self", "static", "parent"):
                    addref(t.v)
                    if t.v.lstrip("\\") == "Yii" and i + 2 < n and b[i + 2].t == "var" and b[i + 2].v == "app":
                        yii_app += 1
                    if i + 2 < n and b[i + 2].t == "id" and i + 3 < n and b[i + 3].v == "(":
                        called.add(b[i + 2].v)
                        static_calls.append((resolve(t.v, ns, uses, known), b[i + 2].v))
                        # chain after the static call
                        e = _match(b, i + 3, "(", ")")
                        if e + 1 < n and b[e + 1].t == "op" and b[e + 1].v in ("->", "?->"):
                            hops = _hops(b, e + 1)
                            _record_chain(chains, t.line, t.v + "::" + b[i + 2].v + "()", hops)
                            for hname, is_call, _ in hops:
                                if is_call:
                                    called.add(hname)
                                elif True:
                                    atfd += 1
                                    foreign_prov.add("static:" + t.v)
                                if is_call and re.match(r"^(get|has|is)[A-Z_]", hname):
                                    atfd += 1
                                    foreign_prov.add("static:" + t.v)
                else:
                    if i + 2 < n and b[i + 2].t == "id" and i + 3 < n and b[i + 3].v == "(":
                        called.add(b[i + 2].v)
                        if lv in ("self", "static", "parent"):
                            own_calls.add(b[i + 2].v)
        elif t.t == "var":
            name = t.v
            var_occ[name] += 1
            if name not in var_pos:
                var_pos[name] = i
            if nxt and nxt.t == "op" and nxt.v == "[" and i + 2 < n and b[i + 2].t == "str" and i + 3 < n \
                    and b[i + 3].v == "]":
                arr_keys += 1
            if nxt and nxt.t == "op" and nxt.v in ("->", "?->"):
                hops = _hops(b, i + 1)
                if name == "this":
                    if hops:
                        h0, call0, _ = hops[0]
                        if call0:
                            own_calls.add(h0)
                        else:
                            props.add(h0)
                        own_acc += 1
                        rest = hops[1:]
                        recv = "this." + h0
                    else:
                        rest = []
                        recv = "this"
                    for hname, is_call, _ in rest:
                        if is_call:
                            called.add(hname)
                            if re.match(r"^(get|has|is)[A-Z_]", hname):
                                atfd += 1
                                foreign_prov.add(recv)
                        else:
                            atfd += 1
                            foreign_prov.add(recv)
                    if rest:
                        _record_chain(chains, t.line, "$this->" + hops[0][0], rest)
                else:
                    for hname, is_call, _ in hops:
                        if is_call:
                            called.add(hname)
                            if re.match(r"^(get|has|is)[A-Z_]", hname):
                                atfd += 1
                                foreign_prov.add(name)
                        else:
                            atfd += 1
                            foreign_prov.add(name)
                    _record_chain(chains, t.line, "$" + name, hops)
        elif t.t == "str":
            for vn in t.x or []:
                var_occ[vn] += 1
        i += 1

    # unused parameters / locals
    unused_params = [p[0] for p in m.params if var_occ.get(p[0], 0) == 0]
    unused_locals = []
    pnames = {p[0] for p in m.params}
    for name, cnt in var_occ.items():
        if cnt != 1 or name == "this" or name in pnames:
            continue
        pos = var_pos.get(name)
        if pos is None:
            continue
        nx = b[pos + 1] if pos + 1 < n else None
        pv = b[pos - 1] if pos > 0 else None
        if nx and nx.t == "op" and nx.v in ASSIGN_OPS and not (pv and (pv.v in ("as", "=>", "&", "(", ",", "[", "use")
                                                                       or pv.t == "id")):
            unused_locals.append(name)

    # data-class-ish / delegation / accessor detection
    simple_accessor = False
    delegate = False
    if not m.abstract:
        if stmts <= 1 and n <= 12:
            toks = [x.v for x in b]
            if toks[:2] == ["return", "this"] or (b and b[0].t == "var" and b[0].v == "this"):
                simple_accessor = True
            if b and b[0].t == "id" and b[0].v.lower() == "return" and n >= 6 and b[1].t == "var" \
                    and b[1].v == "this" and b[2].v == "->" and b[4].v == "->" and b[5].t == "id":
                delegate = True
            if b and b[0].t == "id" and b[0].v.lower() == "return" and n >= 5 and b[1].t == "var" \
                    and b[1].v == "this" and b[2].v == "->" and b[3].t == "id" and b[4].v == "(":
                pass

    laa = own_acc / float(own_acc + atfd) if (own_acc + atfd) else 1.0
    cryptic = []
    for name in var_occ:
        if name == "this":
            continue
        if (len(name) <= 2 and name.lower() not in CRYPTIC_OK) or re.search(r"[a-z]\d$", name):
            cryptic.append(name)

    r.update({
        "cc": cc, "maxdepth": maxdepth, "switches": switches, "stmts": stmts,
        "props": sorted(props), "own_calls": sorted(own_calls), "own_acc": own_acc,
        "atfd": atfd, "fdp": len(foreign_prov), "laa": round(laa, 2),
        "called": sorted(called), "refs": dict(refs), "arr_keys": arr_keys,
        "yii_app": yii_app, "chains": chains, "conds": conds,
        "unused_params": unused_params, "unused_locals": sorted(unused_locals),
        "accessor": simple_accessor, "delegate": delegate, "globals": globals_used,
        "cryptic": sorted(cryptic), "static_calls": static_calls,
    })
    return r


def _hops(b, i):
    """b[i] is '->' ; return [(name, is_call, index)] along the chain."""
    n = len(b)
    hops = []
    while i < n and b[i].t == "op" and b[i].v in ("->", "?->"):
        if i + 1 >= n or b[i + 1].t not in ("id", "var"):
            break
        name = b[i + 1].v
        j = i + 2
        is_call = False
        if j < n and b[j].t == "op" and b[j].v == "(":
            j = _match(b, j, "(", ")") + 1
            is_call = True
        while j < n and b[j].t == "op" and b[j].v == "[":
            j = _match(b, j, "[", "]") + 1
        hops.append((name, is_call, i))
        i = j
    return hops


def _record_chain(chains, line, root, hops):
    nonfluent = [h for h in hops if h[0].lower() not in FLUENT]
    if len(hops) >= 3 and len(nonfluent) >= 3:
        chains.append({"line": line, "root": root, "hops": [h[0] for h in hops]})


def comment_stats(comments, first, last):
    """Comment lines and commented-out-code lines within [first,last]."""
    clines = 0
    code = 0
    code_ranges = []
    for s, e, text in comments:
        if e < first or s > last:
            continue
        lines = text.split("\n")
        for k, raw in enumerate(lines):
            ln = s + k
            if ln < first or ln > last:
                continue
            clines += 1
            body = raw.strip()
            body = re.sub(r"^(//+|#+|/\*+|\*+/?|\*)\s*", "", body)
            body = re.sub(r"\*/\s*$", "", body).strip()
            if not body or body.startswith("@") or len(body) < 3:
                continue
            if CODEY.search(body) and not re.match(r"^[A-Za-z][A-Za-z ,.'\-:]+$", body):
                code += 1
                code_ranges.append(ln)
    return clines, code, code_ranges
