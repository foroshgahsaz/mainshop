import { chromium } from "playwright";

const base = process.argv[2] || "http://127.0.0.1:8765/catalog/index.html";
const cases = [
  { group: "بلور", item: null, slug: "blor-pazirayi" },
  { group: "اپال", item: "پارس", slug: "pars-apal" },
  { group: "اپال", item: "لنوکس", slug: "lenox" },
  { group: "اپال", item: "FALKEN", slug: "opal-falken" },
];

const browser = await chromium.launch({ headless: true });
const page = await browser.newPage({ viewport: { width: 390, height: 844 } });

for (const c of cases) {
  await page.goto(base, { waitUntil: "networkidle" });
  await page.locator(".gate-card").filter({ hasText: c.group }).click();
  if (c.item) {
    await page.locator(".modal-item").filter({ hasText: c.item }).click();
  }
  await page.waitForSelector("#book.ready", { timeout: 15000 });
  await page.evaluate(() => window.jQuery("#book").turn("page", 2));
  await page.waitForTimeout(600);
  const hero = page.locator(".page.category--has-hero .category-hero img").first();
  const count = await hero.count();
  const src = count ? await hero.getAttribute("src") : null;
  const nw =
    count > 0 ? await hero.evaluate((el) => el.naturalWidth || 0) : 0;
  const hasClass = await page.locator(".category--has-hero").count();
  console.log(
    c.slug,
    hasClass > 0 && nw > 0 ? "OK" : "FAIL",
    "hasHero=" + hasClass,
    "nw=" + nw,
    "src=" + (src || "")
  );
}

await browser.close();