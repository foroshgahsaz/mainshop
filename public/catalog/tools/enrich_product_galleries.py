#!/usr/bin/env python3
"""Fill images[] / images_thumb[] in catalog JSON by scraping chinibazar product pages."""

from __future__ import annotations

import json
import re
import ssl
import sys
import time
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PRODUCTS_DIR = ROOT / "data" / "products"
BASE = "https://chinibazar.ir"
DATA_IMG_RE = re.compile(r"data/products/([A-Z0-9]+)\.webp", re.I)
UA = "Mozilla/5.0 (compatible; HTE-Catalog-Gallery/1.0)"


def fetch(url: str) -> str:
    ctx = ssl.create_default_context()
    req = urllib.request.Request(url, headers={"User-Agent": UA})
    with urllib.request.urlopen(req, timeout=45, context=ctx) as resp:
        return resp.read().decode("utf-8", errors="replace")


def gallery_ids_from_html(html: str) -> list[str]:
    seen: set[str] = set()
    ordered: list[str] = []
    for m in DATA_IMG_RE.finditer(html):
        fid = m.group(1)
        if fid in seen:
            continue
        seen.add(fid)
        ordered.append(fid)
    return ordered


def urls_for_ids(ids: list[str]) -> tuple[list[str], list[str]]:
    mains = [f"{BASE}/thumb/product_main/products/{fid}.webp" for fid in ids]
    thumbs = [f"{BASE}/thumb/product_thumb/products/{fid}.webp" for fid in ids]
    return mains, thumbs


def enrich_file(path: Path, stats: dict) -> None:
    data = json.loads(path.read_text(encoding="utf-8"))
    products = data.get("products") or []
    changed = False

    for i, product in enumerate(products):
        if not isinstance(product, dict):
            continue
        page_url = (product.get("url") or "").strip()
        if not page_url.startswith("http"):
            continue

        try:
            html = fetch(page_url)
        except Exception as exc:
            print(f"  FAIL {page_url[:60]}…: {exc}", file=sys.stderr)
            stats["fetch_fail"] += 1
            continue

        ids = gallery_ids_from_html(html)
        if not ids:
            stats["no_gallery"] += 1
            continue

        mains, thumbs = urls_for_ids(ids)
        product["images"] = mains
        product["images_thumb"] = thumbs
        product["image"] = mains[0]
        changed = True
        stats["enriched"] += 1
        time.sleep(0.25)

    if changed:
        path.write_text(
            json.dumps(data, ensure_ascii=False, indent=2) + "\n",
            encoding="utf-8",
        )
        stats["files"] += 1


def main() -> int:
    stats = {"files": 0, "enriched": 0, "fetch_fail": 0, "no_gallery": 0}
    for path in sorted(PRODUCTS_DIR.glob("*.json")):
        print(path.name, flush=True)
        enrich_file(path, stats)
    print(stats)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())