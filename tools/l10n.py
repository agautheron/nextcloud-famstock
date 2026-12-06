#!/usr/bin/env python3
"""Generate l10n/fr.{json,js} from tools/l10n_fr.py and check coverage.

Usage: python3 tools/l10n.py           # write files, fail on missing strings
       python3 tools/l10n.py --check   # only check (used by CI)
"""
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "tools"))
from l10n_fr import FR, PLURALS, PLURAL_FORM  # noqa: E402

PHP_T = re.compile(r"\$(?:this->)?l->t\(\s*'((?:[^'\\]|\\.)*)'")
PHP_N = re.compile(r"\$(?:this->)?l->n\(\s*'((?:[^'\\]|\\.)*)',\s*'((?:[^'\\]|\\.)*)'")
JS_T = re.compile(r"\bt\(\s*'((?:[^'\\]|\\.)*)'")
JS_N = re.compile(r"\bn\(\s*'famstock',\s*'((?:[^'\\]|\\.)*)',\s*'((?:[^'\\]|\\.)*)'")


def extract():
    singles, plurals = set(), set()
    for f in list(ROOT.glob("lib/**/*.php")) + list(ROOT.glob("templates/*.php")):
        src = f.read_text()
        singles |= {m.group(1).replace("\\'", "'") for m in PHP_T.finditer(src)}
        plurals |= {(a.replace("\\'", "'"), b.replace("\\'", "'")) for a, b in PHP_N.findall(src)}
    for f in ROOT.glob("js/*.js"):
        src = f.read_text()
        singles |= {m.group(1).replace("\\'", "'") for m in JS_T.finditer(src)}
        plurals |= {(a.replace("\\'", "'"), b.replace("\\'", "'")) for a, b in JS_N.findall(src)}
    return singles, plurals


def main():
    singles, plurals = extract()
    missing = sorted(singles - FR.keys()) + [f"{a} | {b}" for a, b in sorted(plurals - PLURALS.keys())]
    unused = sorted(FR.keys() - singles)
    if unused:
        print("unused translations (ignored):", *unused, sep="\n  ")
    if missing:
        print("MISSING French translations:", *missing, sep="\n  ")
        sys.exit(1)

    translations = dict(sorted({k: v for k, v in FR.items() if k in singles}.items()))
    for (one, many), forms in PLURALS.items():
        translations[f"_{one}_::_{many}_"] = forms

    json_text = json.dumps({"translations": translations, "pluralForm": PLURAL_FORM}, ensure_ascii=False, indent=4) + "\n"
    js_text = ("OC.L10N.register(\n    \"famstock\",\n    "
               + json.dumps(translations, ensure_ascii=False, indent=4).replace("\n", "\n    ")
               + f",\n\"{PLURAL_FORM}\");\n")

    targets = {ROOT / "l10n/fr.json": json_text, ROOT / "l10n/fr.js": js_text}
    if "--check" in sys.argv:
        stale = [str(p.relative_to(ROOT)) for p, text in targets.items() if not p.exists() or p.read_text() != text]
        if stale:
            print("Out of date, run python3 tools/l10n.py:", *stale)
            sys.exit(1)
        print(f"l10n OK: {len(translations)} strings translated")
        return
    for path, text in targets.items():
        path.write_text(text)
    print(f"wrote l10n/fr.json and l10n/fr.js ({len(translations)} strings)")


if __name__ == "__main__":
    main()
