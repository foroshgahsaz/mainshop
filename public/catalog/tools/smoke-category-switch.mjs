import { chromium } from "playwright";

const base = process.argv[2] || "http://127.0.0.1:8765/catalog/index.html";

const browser = await chromium.launch({ headless: true });
const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
await page.goto(base, { waitUntil: "networkidle" });

await page.locator(".gate-card").filter({ hasText: "اپال" }).click();
await page.locator(".modal-item").filter({ hasText: "FALKEN" }).click();
await page.waitForSelector("#book.ready", { timeout: 15000 });

await page.locator("#btn-categories").click({ force: true });
await page.waitForSelector("#category-gate", { state: "visible" });

await page.locator(".gate-card").filter({ hasText: "سرویس چینی" }).click();
await page.locator(".modal-item").filter({ hasText: "والاس" }).click();

await page.waitForSelector("body.mode-catalog", { timeout: 20000 });

await page.waitForFunction(
  () => !document.querySelector("#gate-loading.is-visible"),
  null,
  { timeout: 20000 }
);
await page.waitForSelector("#book.ready", { timeout: 20000 });
const pages = await page.locator("#book .page.product").count();
console.log("valas product pages:", pages);
if (pages < 1) {
  throw new Error("Expected valas catalog after switch");
}

console.log("category switch smoke ok");
await browser.close();