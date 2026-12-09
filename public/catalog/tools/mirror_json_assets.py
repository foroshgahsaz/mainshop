#!/usr/bin/env python3
"""Dev helper: mirror remote image URLs in catalog JSON to public/catalog/assets/."""

from __future__ import annotations

import json
import re
import ssl
import sys
import urllib.request
from pathlib import Path

CATALOG = Path(__file__).resolve().parents[1]
PRODUCTS_DIR = CATALOG / "data" / "products"


def safe_basename(name: str, fallback: str) -> str:
    base = Path(name).name or fallback
    base = re.sub(r"[^a-zA-Z0-9._\-]+", "-", base)
    return base or f"{fallback}.webp"


def mirror_url(url: str, category_slug: str, fallback: str, stats: dict) -> str:
    url = (url or "").strip()
    if not url:
        return ""
    if not url.startswith(("http://", "https://")):
        return url.lstrip("/")

    path = url.split("?", 1)[0]
    basename = safe_basename(path, fallback)
    relative = f"assets/products/{category_slug}/{basename}"
    dest = CATALOG / relative

    if dest.is_file():
        stats["skipped"] += 1
        return relative

    dest.parent.mkdir(parents=True, exist_ok=True)
    def try_download(fetch_url: str) -> bytes | None:
        ctx = ssl.create_default_context()
        req = urllib.request.Request(
            fetch_url,
            headers={"User-Agent": "mainshop-catalog-mirror/1.0"},
        )
        with urllib.request.urlopen(req, timeout=45, context=ctx) as resp:
            data = resp.read()
        return data if data else None

    candidates = [url]
    m = re.search(r"/products/([A-Z0-9]+)\.webp", url, re.I)
    if m:
        fid = m.group(1)
        candidates.append(f"https://chinibazar.ir/data/products/{fid}.webp")

    last_exc: Exception | None = None
    for fetch_url in candidates:
        try:
            data = try_download(fetch_url)
            if not data:
                continue
            dest.write_bytes(data)
            stats["downloaded"] += 1
            return relative
        except Exception as exc:
            last_exc = exc
            continue

    print(f"FAIL {url}: {last_exc}", file=sys.stderr)
    stats["failed"] += 1
    return url


def process_file(path: Path, stats: dict) -> None:
    data = json.loads(path.read_text(encoding="utf-8"))
    slug = data.get("slug") or path.stem

    if data.get("dividerImage"):
        data["dividerImage"] = mirror_url(
            data["dividerImage"], slug, "divider", stats
        )

    for i, product in enumerate(data.get("products") or []):
        if not isinstance(product, dict):
            continue
        if product.get("image"):
            product["image"] = mirror_url(
                product["image"], slug, f"product-{i}-main", stats
            )
        for key in ("images", "images_thumb"):
            if not isinstance(product.get(key), list):
                continue
            for j, u in enumerate(product[key]):
                product[key][j] = mirror_url(
                    u, slug, f"product-{i}-{key}-{j}", stats
                )

    path.write_text(
        json.dumps(data, ensure_ascii=False, indent=2) + "\n",
        encoding="utf-8",
    )
    stats["files"] += 1


def main() -> int:
    stats = {"files": 0, "downloaded": 0, "skipped": 0, "failed": 0}
    for path in sorted(PRODUCTS_DIR.glob("*.json")):
        print(path.name, flush=True)
        process_file(path, stats)
    print(stats)
    return 1 if stats["failed"] else 0


if __name__ == "__main__":
    raise SystemExit(main())