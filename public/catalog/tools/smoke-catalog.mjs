import { chromium } from "playwright";

const base = process.argv[2] || "http://127.0.0.1:8765/catalog/index.html";

const browser = await chromium.launch({ headless: true });
const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
await page.goto(base, { waitUntil: "networkidle" });

await page.locator(".gate-card").filter({ hasText: "اپال" }).click();
await page.locator(".modal-item").filter({ hasText: "FALKEN" }).click();
await page.waitForSelector("#book .product-gallery-thumbs", {
  state: "attached",
  timeout: 20000,
});
await page.waitForFunction(() => {
  const book = window.jQuery && window.jQuery("#book");
  return book && book.turn && book.turn("pages") > 3;
});
await page.evaluate(() => {
  window.jQuery("#book").turn("page", 3);
});
await page.waitForTimeout(600);
const thumbCount = await page.locator(".product-gallery-thumbs__item").count();
console.log("opal-falken gallery thumb buttons:", thumbCount);
if (thumbCount < 6) {
  throw new Error("Expected gallery thumbnails in static JSON");
}

await page.locator("#book").screenshot({
  path: "/opt/cursor/artifacts/catalog-opal-falken-book.png",
});

console.log("smoke ok");
await browser.close();