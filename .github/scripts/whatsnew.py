"""Check whatsnew.yml and write it as JSON for www.pharweb.fr.

Usage: python3 whatsnew.py whatsnew.yml <version of setup.php> <out.json> <product>
Stops with an error when the file is malformed or has no entry for the
version being published.
"""
import json, re, sys
import yaml

SECTIONS = ("new", "improved", "fixed", "security")
LANGS = ("fr", "en")

src, version, out, product = sys.argv[1:5]
data = yaml.safe_load(open(src, encoding="utf-8"))
if not isinstance(data, list) or not data:
    sys.exit("::error::whatsnew.yml: a list of versions is expected")
versions, seen = [], set()
for e in data:
    v = str(e.get("version", ""))
    if not re.fullmatch(r"\d+\.\d+\.\d+", v) or v in seen:
        sys.exit(f"::error::whatsnew.yml: bad or repeated version {v!r}")
    seen.add(v)
    d = str(e.get("date", ""))
    if not re.fullmatch(r"\d{4}-\d{2}-\d{2}", d):
        sys.exit(f"::error::whatsnew.yml: version {v}: date YYYY-MM-DD expected")
    unknown = set(e) - {"version", "date", *SECTIONS}
    if unknown:
        sys.exit(f"::error::whatsnew.yml: version {v}: unknown keys {sorted(unknown)}")
    item = {"version": v, "date": d}
    for s in SECTIONS:
        if s not in e:
            continue
        sec = e[s]
        for l in LANGS:
            lines = sec.get(l) if isinstance(sec, dict) else None
            if not lines or not all(isinstance(x, str) and x.strip() for x in lines):
                sys.exit(f"::error::whatsnew.yml: version {v}, {s}: lines in {l} expected")
        if len(sec["fr"]) != len(sec["en"]):
            sys.exit(f"::error::whatsnew.yml: version {v}, {s}: not as many lines in fr and en")
        item[s] = {l: [x.strip() for x in sec[l]] for l in LANGS}
    if len(item) == 2:
        sys.exit(f"::error::whatsnew.yml: version {v}: no section")
    versions.append(item)
key = lambda v: tuple(int(x) for x in v.split("."))
if [x["version"] for x in versions] != sorted((x["version"] for x in versions), key=key, reverse=True):
    sys.exit("::error::whatsnew.yml: versions must be listed newest first")
if versions[0]["version"] != version:
    sys.exit(f"::error::whatsnew.yml: first entry is {versions[0]['version']}, setup.php gives {version}")
json.dump({"product": product, "versions": versions}, open(out, "w", encoding="utf-8"), ensure_ascii=False, indent=1)
print(f"{len(versions)} versions, last {version}")
