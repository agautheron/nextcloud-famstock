#!/usr/bin/env python3
"""Build the CI test matrix from appinfo/info.xml and the Nextcloud server branches.

Outputs (GitHub Actions `key=json` lines on stdout):
  supported  integration cells for every Nextcloud version declared in info.xml
             (sqlite everywhere, plus mysql and pgsql on the newest version)
  next       integration cells for newer stable branches and master, run with
             `app:enable --force` to detect upcoming incompatibilities early
  unit       (php, ocp branch) pairs for unit tests and static analysis

Run locally:  python3 .github/scripts/nc_matrix.py
"""
import json
import re
import subprocess
import sys
import urllib.request
import xml.etree.ElementTree as ET
from pathlib import Path

SERVER_REPO = "https://github.com/nextcloud/server.git"
RAW = "https://raw.githubusercontent.com/nextcloud/server/{branch}/lib/versioncheck.php"
MAX_TESTED_PHP = (8, 4)  # newest PHP we ask setup-php for


def app_constraints(info_xml: Path):
    root = ET.parse(info_xml).getroot()
    nc = root.find("dependencies/nextcloud")
    php = root.find("dependencies/php")
    nc_min = int(nc.get("min-version"))
    nc_max = int(nc.get("max-version"))
    php_min = tuple(int(x) for x in php.get("min-version", "8.1").split("."))
    return nc_min, nc_max, php_min


def stable_branches():
    out = subprocess.run(
        ["git", "ls-remote", "--heads", SERVER_REPO, "stable*"],
        check=True, capture_output=True, text=True,
    ).stdout
    versions = set()
    for line in out.splitlines():
        m = re.search(r"refs/heads/stable(\d+)$", line)
        if m:
            versions.add(int(m.group(1)))
    return sorted(versions)


def php_range(branch: str):
    """(min, max_exclusive) PHP versions accepted by a server branch."""
    with urllib.request.urlopen(RAW.format(branch=branch), timeout=30) as r:
        src = r.read().decode()
    lo = int(re.search(r"PHP_VERSION_ID < (\d+)", src).group(1))
    hi = int(re.search(r"PHP_VERSION_ID >= (\d+)", src).group(1))
    as_tuple = lambda v: (v // 10000, (v // 100) % 100)  # noqa: E731
    return as_tuple(lo), as_tuple(hi)


def newest_php(branch: str):
    lo, hi = php_range(branch)
    major, minor = hi
    best = (major, minor - 1) if minor > 0 else (major - 1, 4)
    best = min(best, MAX_TESTED_PHP)
    return best if best >= lo else lo


def fmt(v):
    return f"{v[0]}.{v[1]}"


def main():
    info = Path(__file__).resolve().parents[2] / "appinfo" / "info.xml"
    nc_min, nc_max, app_php_min = app_constraints(info)
    branches = stable_branches()

    supported, nxt, unit = [], [], []
    in_range = [v for v in branches if nc_min <= v <= nc_max]
    if not in_range:
        sys.exit(f"no stable branch between {nc_min} and {nc_max}")

    for v in in_range:
        branch = f"stable{v}"
        php = fmt(newest_php(branch))
        supported.append({"server": branch, "php": php, "db": "sqlite"})
        unit.append({"ocp": branch, "php": php})
        if v == in_range[-1]:
            supported.append({"server": branch, "php": php, "db": "mysql"})
            supported.append({"server": branch, "php": php, "db": "pgsql"})

    # oldest supported server with the oldest PHP the app accepts
    oldest = f"stable{in_range[0]}"
    lo, _ = php_range(oldest)
    php_low = fmt(max(lo, app_php_min))
    supported.append({"server": oldest, "php": php_low, "db": "sqlite"})
    unit.append({"ocp": oldest, "php": php_low})

    for v in branches:
        if v > nc_max:
            nxt.append({"server": f"stable{v}", "version": str(v), "php": fmt(newest_php(f"stable{v}")), "db": "sqlite"})
    nxt.append({"server": "master", "version": "master", "php": fmt(newest_php("master")), "db": "sqlite"})

    print("supported=" + json.dumps(supported))
    print("next=" + json.dumps(nxt))
    print("unit=" + json.dumps(unit))
    print(f"Supported Nextcloud {nc_min}-{nc_max}; newer branches: {[c['server'] for c in nxt]}", file=sys.stderr)


if __name__ == "__main__":
    main()
