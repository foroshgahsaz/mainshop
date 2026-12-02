#!/usr/bin/env python3
"""Fetch product listings from chinibazar.ir category pages into static JSON."""

from __future__ import annotations

import json
import re
import ssl
import time
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
DATA = ROOT / "data"
PRODUCTS_DIR = DATA / "products"
CATEGORIES_FILE = DATA / "categories.json"

UA = "Mozilla/5.0 (compatible; MGH-Catalog-Static/1.0)"
CARD_RE = re.compile(
    r'<a href="([^"]+)" class="product-card product-card-link[^"]*">.*?'
    r'<img src="([^"]+)" alt="([^"]*)"[^>]*>.*?'
    r'<h4 class="clothing-card__title">([^<]+)</h4>.*?'
    r'<span class="shop-price__current">([^<]+)',
    re.S,
)


def fetch(url: str) -> str:
    ctx = ssl.create_default_context()
    req = urllib.request.Request(url, headers={"User-Agent": UA})
    with urllib.request.urlopen(req, timeout=45, context=ctx) as resp:
        return resp.read().decode("utf-8", errors="replace")


def parse_products(html: str) -> list[dict]:
    out = []
    seen = set()
    for m in CARD_RE.finditer(html):
        href, image, _alt, title, price = m.groups()
        key = href.split("/")[-1]
        if key in seen:
            continue
        seen.add(key)
        out.append(
            {
                "title": re.sub(r"\s+", " ", title).strip(),
                "image": image.strip(),
                "price": re.sub(r"\s+", " ", price).strip(),
                "url": href.strip(),
            }
        )
    return out


def scrape_category(slug: str, base_url: str, max_pages: int = 15) -> dict:
    products: list[dict] = []
    seen_urls: set[str] = set()
    for page in range(1, max_pages + 1):
        url = base_url if page == 1 else f"{base_url}?p={page}"
        try:
            html = fetch(url)
        except Exception as exc:
            print(f"  warn page {page}: {exc}")
            break
        batch = parse_products(html)
        new = [p for p in batch if p["url"] not in seen_urls]
        if not new:
            break
        for p in new:
            seen_urls.add(p["url"])
        products.extend(new)
        time.sleep(0.35)
    return {
        "slug": slug,
        "sourceUrl": base_url,
        "fetchedAt": datetime.now(timezone.utc).isoformat(),
        "productCount": len(products),
        "products": products,
    }


def main() -> None:
    meta = json.loads(CATEGORIES_FILE.read_text(encoding="utf-8"))
    PRODUCTS_DIR.mkdir(parents=True, exist_ok=True)
    for group in meta["groups"]:
        for child in group["children"]:
            slug = child["slug"]
            print(f"Scraping {slug} …")
            payload = scrape_category(slug, child["url"])
            payload["title"] = child["title"]
            payload["groupTitle"] = group["title"]
            path = PRODUCTS_DIR / f"{slug}.json"
            path.write_text(json.dumps(payload, ensure_ascii=False, indent=2), encoding="utf-8")
            print(f"  -> {payload['productCount']} products -> {path.name}")
    print("Done.")


if __name__ == "__main__":
    main()