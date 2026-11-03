// Quick browser smoke test: loads pages, reports JS errors, saves screenshots.
import { chromium } from "playwright-core";
import { mkdirSync } from "node:fs";
const BASE = process.env.BASE || "http://127.0.0.1:8080";
const OUT = process.env.OUT || "test-output/smoke";
mkdirSync(OUT, { recursive: true });
const pages = process.argv.slice(2);
(async () => {
  const b = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || "/opt/pw-browsers/chromium-1194/chrome-linux/chrome" });
  const p = await b.newPage({ viewport: { width: 1366, height: 860 } });
  const errors: string[] = [];
  p.on("pageerror", (e) => errors.push(`${p.url()}: ${e.message}`));
  p.on("console", (m) => { if (m.type() === "error") errors.push(`${p.url()}: console ${m.text()}`); });
  await p.goto(BASE + "/login");
  await p.fill("#email", "admin@example.com");
  await p.fill("#password", "ChangeMe123!");
  await p.click('button[type="submit"]');
  await p.waitForURL(BASE + "/app");
  let i = 0;
  for (const path of pages) {
    await p.goto(BASE + path);
    await p.waitForLoadState("networkidle");
    await p.screenshot({ path: `${OUT}/${String(++i).padStart(2, "0")}${path.replace(/[^a-z0-9]+/gi, "-")}.png`, fullPage: true });
  }
  console.log(errors.length ? errors.join("\n") : "no JS errors");
  await b.close();
})();
