"""Token based clone (duplicated code) detection across the whole corpus."""
from collections import defaultdict

W = 40          # window size in tokens
MIN_IDS = 6     # ignore windows that are mostly punctuation / literals
MIN_REGION_LINES = 6   # a clone must span at least this many lines


def normalise(toks):
    out = []
    for t in toks:
        if t.t == "var":
            out.append("$")
        elif t.t == "str":
            out.append("S")
        elif t.t == "num":
            out.append("N")
        elif t.t == "id":
            out.append(t.v.lower())
        else:
            out.append(t.v)
    return out


def detect(parsed):
    files = {}
    for rel, text, classes, comments, toks in parsed:
        files[rel] = (toks, normalise(toks))
    index = defaultdict(list)
    for rel, (toks, norm) in files.items():
        n = len(norm)
        for i in range(0, n - W + 1):
            win = norm[i:i + W]
            if sum(1 for x in win if x == "$" or (x[:1].isalpha())) < MIN_IDS:
                continue
            index[hash(tuple(win))].append((rel, i))
    dup_tokens = {rel: bytearray(len(v[1])) for rel, v in files.items()}
    lines_ab = defaultdict(set)
    region_seed = defaultdict(list)     # rel -> [(token_index, [(other_rel, other_line)])]
    for h, occ in index.items():
        if len(occ) < 2:
            continue
        kept = []
        last = {}
        for rel, i in sorted(occ):
            if rel in last and i < last[rel] + W:
                continue
            last[rel] = i
            kept.append((rel, i))
        if len(kept) < 2:
            continue
        for rel, i in kept:
            toks = files[rel][0]
            for k in range(i, i + W):
                dup_tokens[rel][k] = 1
            wl = {toks[k].line for k in range(i, i + W)}
            partners = []
            for rel2, j in kept:
                if (rel2, j) == (rel, i):
                    continue
                partners.append((rel2, files[rel2][0][j].line))
                if rel2 != rel:
                    lines_ab[(rel, rel2)].update(wl)
            region_seed[rel].append((i, partners, len(kept), len({r for r, _ in kept})))
    result = {}
    for rel, (toks, norm) in files.items():
        per_line_total = defaultdict(int)
        per_line_dup = defaultdict(int)
        for k, t in enumerate(toks):
            per_line_total[t.line] += 1
            if dup_tokens[rel][k]:
                per_line_dup[t.line] += 1
        dup_lines = sorted(l for l in per_line_total
                           if per_line_dup[l] >= 0.6 * per_line_total[l] and per_line_total[l] >= 2)
        # regions: contiguous duplicated lines
        regions = []
        seeds = sorted(region_seed.get(rel, []))
        cur = None
        for l in dup_lines:
            if cur and l - cur[1] <= 2:
                cur[1] = l
            else:
                if cur:
                    regions.append(cur)
                cur = [l, l]
        if cur:
            regions.append(cur)
        # ignore tiny blocks (framework boilerplate such as rules()/tableName())
        regions = [r for r in regions if r[1] - r[0] + 1 >= MIN_REGION_LINES]
        keep = set()
        for s, e in regions:
            keep.update(l for l in dup_lines if s <= l <= e)
        dup_lines = sorted(keep)
        out_regions = []
        for s, e in regions:
            partners = {}
            spread = 1
            nfiles = 1
            for i, plist, cnt, nf in seeds:
                ln = toks[i].line
                if s <= ln <= e:
                    spread = max(spread, cnt)
                    nfiles = max(nfiles, nf)
                    for rel2, l2 in plist:
                        partners.setdefault(rel2, l2)
            out_regions.append({"start": s, "end": e, "spread": spread, "files": nfiles,
                                "partners": [{"file": f, "line": ln} for f, ln in list(partners.items())[:5]]})
        result[rel] = {"dup_lines": dup_lines, "regions": out_regions}
    pairs = {}
    for (a, b), ls in lines_ab.items():
        pairs[(a, b)] = len(ls)
    return result, pairs
