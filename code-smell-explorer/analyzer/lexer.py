"""Minimal PHP lexer (no external dependencies available in the sandbox).

Produces a flat token list plus a list of comments.  It is not a full PHP
parser; it is precise enough for structural metrics on conventional
(PHP 5.6 - 7.x style) Yii2 code.
"""
import re


class Tok:
    __slots__ = ("t", "v", "line", "x")

    def __init__(self, t, v, line, x=None):
        self.t = t        # var | id | num | str | op
        self.v = v        # text (variable name without '$')
        self.line = line
        self.x = x        # for str tokens: list of interpolated variable names

    def __repr__(self):
        return "%s:%s@%d" % (self.t, self.v, self.line)


IDENT = re.compile(r"\\?[A-Za-z_\u0080-\uffff][\w\u0080-\uffff]*(?:\\[A-Za-z_\u0080-\uffff][\w\u0080-\uffff]*)*")
NUM = re.compile(r"0[xX][0-9a-fA-F_]+|0[bB][01_]+|(?:\d[\d_]*\.?\d*|\.\d+)(?:[eE][+-]?\d+)?")
SQ = re.compile(r"'(?:[^'\\]|\\.)*'", re.S)
DQ = re.compile(r'"(?:[^"\\]|\\.)*"', re.S)
BQ = re.compile(r"`(?:[^`\\]|\\.)*`", re.S)
HEREDOC = re.compile(r"<<<[ \t]*(['\"]?)([A-Za-z_]\w*)\1\r?\n")
INTERP = re.compile(r"\$([A-Za-z_]\w*)")
OPEN_TAG = re.compile(r"<\?php|<\?=", re.I)
OPS3 = ("<=>", "**=", "...", "<<=", ">>=", "??=", "?->", "===", "!==")
OPS2 = ("->", "=>", "::", "++", "--", "+=", "-=", "*=", "/=", ".=", "%=", "&=", "|=", "^=",
        "==", "!=", "<>", "<=", ">=", "&&", "||", "??", "<<", ">>", "**")


def scan(text):
    """Return (tokens, comments).  comments = [(start_line, end_line, text)]"""
    toks = []
    comments = []
    n = len(text)
    i = 0
    line = 1
    in_php = False
    while i < n:
        if not in_php:
            m = OPEN_TAG.search(text, i)
            if not m:
                break
            line += text.count("\n", i, m.end())
            i = m.end()
            in_php = True
            continue
        c = text[i]
        if c == "\n":
            line += 1
            i += 1
            continue
        if c in " \t\r\f\v":
            i += 1
            continue
        if text.startswith("?>", i):
            in_php = False
            toks.append(Tok("op", ";", line))
            i += 2
            if i < n and text[i] == "\n":
                line += 1
                i += 1
            continue
        if text.startswith("#[", i):
            # PHP 8 attribute #[...]: skip balanced brackets including strings
            j = i + 2
            depth = 1
            while j < n and depth > 0:
                ch = text[j]
                if ch == "\n":
                    line += 1
                    j += 1
                elif ch == "'":
                    m = SQ.match(text, j)
                    if m:
                        line += m.group(0).count("\n")
                        j = m.end()
                    else:
                        j += 1
                elif ch == '"':
                    m = DQ.match(text, j)
                    if m:
                        line += m.group(0).count("\n")
                        j = m.end()
                    else:
                        j += 1
                elif ch == "[":
                    depth += 1
                    j += 1
                elif ch == "]":
                    depth -= 1
                    j += 1
                else:
                    j += 1
            i = j
            continue
        if c == "#" or text.startswith("//", i):
            j = i
            while j < n and text[j] != "\n" and not text.startswith("?>", j):
                j += 1
            comments.append((line, line, text[i:j]))
            i = j
            continue
        if text.startswith("/*", i):
            j = text.find("*/", i + 2)
            j = n if j < 0 else j + 2
            seg = text[i:j]
            nl = seg.count("\n")
            comments.append((line, line + nl, seg))
            line += nl
            i = j
            continue
        if c == "$":
            m = IDENT.match(text, i + 1)
            if m and "\\" not in m.group(0):
                toks.append(Tok("var", m.group(0), line))
                i = m.end()
            else:
                toks.append(Tok("op", "$", line))
                i += 1
            continue
        if c == "'":
            m = SQ.match(text, i)
            if m:
                toks.append(Tok("str", m.group(0)[1:-1], line, []))
                line += m.group(0).count("\n")
                i = m.end()
                continue
        if c == '"':
            m = DQ.match(text, i)
            if m:
                body = m.group(0)[1:-1]
                toks.append(Tok("str", body, line, INTERP.findall(body)))
                line += m.group(0).count("\n")
                i = m.end()
                continue
        if c == "`":
            m = BQ.match(text, i)
            if m:
                toks.append(Tok("str", m.group(0)[1:-1], line, INTERP.findall(m.group(0))))
                line += m.group(0).count("\n")
                i = m.end()
                continue
        if text.startswith("<<<", i):
            m = HEREDOC.match(text, i)
            if m:
                label = m.group(2)
                end = re.compile(r"(?m)^[ \t]*" + re.escape(label) + r"\b").search(text, m.end())
                j = end.end() if end else n
                body = text[m.end():end.start()] if end else text[m.end():]
                toks.append(Tok("str", body, line, INTERP.findall(body) if m.group(1) != "'" else []))
                line += text.count("\n", i, j)
                i = j
                continue
        if c.isdigit() or (c == "." and i + 1 < n and text[i + 1].isdigit()):
            m = NUM.match(text, i)
            if m and m.end() > i:
                toks.append(Tok("num", m.group(0), line))
                i = m.end()
                continue
        m = IDENT.match(text, i)
        if m:
            toks.append(Tok("id", m.group(0), line))
            i = m.end()
            continue
        op = text[i:i + 3]
        if op in OPS3:
            toks.append(Tok("op", op, line))
            i += 3
            continue
        op = text[i:i + 2]
        if op in OPS2:
            toks.append(Tok("op", op, line))
            i += 2
            continue
        toks.append(Tok("op", c, line))
        i += 1
    return toks, comments
