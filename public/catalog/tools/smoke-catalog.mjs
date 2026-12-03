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

const mainBefore = await page.locator("#book .product-img").first().getAttribute("src");
const secondThumb = page.locator(".product-gallery-thumbs__item").nth(1);
await secondThumb.click();
await page.waitForTimeout(800);
const mainAfter = await page.locator("#book .product-img").first().getAttribute("src");
if (!mainAfter || mainAfter.includes("/catalog/catalog/")) {
  throw new Error("Thumb click produced double /catalog/ path: " + mainAfter);
}
if (!mainAfter || !mainAfter.includes("/catalog/assets/")) {
  throw new Error("Thumb click did not set main image to /catalog/assets/: " + mainAfter);
}
const dataSrc = await secondThumb.getAttribute("data-gallery-src");
if (dataSrc && dataSrc.indexOf("/catalog/") === 0) {
  throw new Error("data-gallery-src should be relative JSON path, not /catalog/: " + dataSrc);
}
if (mainAfter === mainBefore && dataSrc && dataSrc !== mainBefore) {
  throw new Error("Expected main src to change after thumb click");
}
const loaded = await page.evaluate(() => {
  const img = document.querySelector("#book .product-img");
  return img && img.naturalWidth > 0;
});
if (!loaded) {
  throw new Error("Main product image failed to load after thumb click");
}

await page.locator("#book").screenshot({
  path: "/opt/cursor/artifacts/catalog-opal-falken-book.png",
});

console.log("smoke ok", { mainAfter });
await browser.close();