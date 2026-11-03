// End-to-end browser test of the main workflows: BASE=http://127.0.0.1:8088 E2E_PASSWORD=... npx tsx e2e.ts
import { chromium, type Page } from "playwright-core";
const BASE = process.env.BASE || "http://127.0.0.1:8080";
const EMAIL = process.env.E2E_EMAIL || "admin@example.com";
const PASS = process.env.E2E_PASSWORD || "ChangeMe123!";
const stamp = String(Date.now()).slice(-6);
let n = 0, failed = 0;
const check = (ok: boolean, what: string) => { n++; if (!ok) failed++; console.log(`${ok ? "  ✓" : "  ✗"} ${what}`); };
const text = async (p: Page, sel: string) => (await p.locator(sel).first().innerText()).trim();

(async () => {
  const b = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || "/opt/pw-browsers/chromium-1194/chrome-linux/chrome" });
  const p = await b.newPage({ viewport: { width: 1366, height: 900 } });
  const errors: string[] = [];
  p.on("pageerror", (e) => errors.push(`${p.url()}: ${e.message}`));
  p.on("dialog", (d) => d.dismiss());

  // login: wrong password, then right
  await p.goto(BASE + "/app");
  check(p.url().includes("/login"), "ยังไม่ล็อกอิน → ไปหน้าเข้าสู่ระบบ");
  await p.fill("#email", EMAIL); await p.fill("#password", "wrong-password"); await p.click('button[type="submit"]');
  await p.waitForSelector("text=ไม่ถูกต้อง"); check(true, "รหัสผิด → แจ้งเตือน");
  await p.fill("#password", PASS); await p.click('button[type="submit"]'); await p.waitForURL(/\/app$/);
  check(true, "เข้าสู่ระบบ");

  // product with recipe: material (tracked) + service using 2 per unit
  const mat = `กระดาษอาร์ต ${stamp}`, svc = `พิมพ์ใบปลิว ${stamp}`;
  for (const [name, track] of [[mat, true], [svc, false]] as const) {
    await p.goto(BASE + "/app/products"); await p.click("main button:has-text('เพิ่มสินค้า/บริการ')");
    await p.fill("#p-name", name); await p.fill("#p-unit", track ? "แผ่น" : "ชุด"); await p.fill("#p-price", track ? "0" : "150");
    if (track) { await p.check("text=ติดตามสต็อก"); await p.fill("#p-cost", "5"); }
    else { await p.click("text=เพิ่มวัตถุดิบ"); await p.selectOption('select[aria-label="วัตถุดิบที่ 1"]', { label: `${mat} (แผ่น)` }); await p.fill('input[aria-label="ปริมาณวัตถุดิบที่ 1"]', "2"); }
    await p.locator("[role=dialog]:visible button.btn-primary").click(); await p.waitForSelector(`text=${name}`);
  }
  check(true, "สร้างวัตถุดิบและสินค้าที่มีสูตร");

  // receive 100 sheets
  await p.goto(BASE + "/app/stock-moves/new?kind=receive");
  await p.getByLabel("สินค้ารายการที่ 1").fill(mat); await p.keyboard.press("Enter");
  await p.getByLabel("จำนวน รายการที่ 1").fill("100"); await p.click("text=บันทึกรับเข้า"); await p.waitForURL(/stock-moves\/\d+$/);
  check((await text(p, "h1")).startsWith("รับเข้า GR"), "รับของเข้า 100 แผ่น");

  // quotation → invoice (stock cut) → payment with receipt
  await p.goto(BASE + "/app/documents/new?type=QT");
  await p.fill("#cust", `ลูกค้า e2e ${stamp}`);
  await p.getByLabel("รายละเอียดรายการที่ 1").fill(svc); await p.keyboard.press("Enter");
  await p.getByLabel("จำนวน รายการที่ 1").fill("10");
  await p.click("button:has-text('บันทึกใบเสนอราคา')"); await p.waitForURL(/documents\/\d+$/);
  const qt = await text(p, "h1"); check(/QT/.test(qt), `ใบเสนอราคา ${qt}`);
  await p.click("text=สร้างใบแจ้งหนี้จากเอกสารนี้"); await p.waitForURL(/type=IV/);
  await p.click("button:has-text('บันทึกใบแจ้งหนี้')"); await p.waitForURL(/documents\/\d+$/);
  const iv = await text(p, "h1"); check(/IV/.test(iv), `ใบแจ้งหนี้ ${iv}`);
  check(await p.locator("text=1,605.00").count() > 0, "ยอดรวม 1,500 + VAT 7% = 1,605.00");
  await p.goto(BASE + "/app/stock?q=" + encodeURIComponent(mat));
  check((await text(p, "table.tbl tbody tr td.num")).startsWith("80"), "ตัดสต็อกอัตโนมัติ 20 แผ่น → คงเหลือ 80");
  await p.goBack(); await p.click("main button:has-text('รับชำระ')");
  await p.fill("#pay-amt", "605"); await p.locator("[role=dialog]:visible button.btn-primary").click();
  await p.waitForSelector("text=คงเหลือ"); await p.waitForLoadState("networkidle");
  check(await p.locator("text=ชำระบางส่วน").count() > 0, "รับชำระบางส่วน 605 → สถานะชำระบางส่วน + ออกใบเสร็จ");

  // purchase order → receive → input VAT from PO
  await p.goto(BASE + "/app/purchase-orders/new");
  await p.fill("#vend", `ร้านกระดาษ ${stamp}`); await p.click("text=เพิ่มผู้จำหน่ายใหม่");
  await p.locator("[role=dialog]:visible button.btn-primary").click(); await p.waitForTimeout(400);
  await p.getByLabel("รายการที่ 1", { exact: true }).fill(mat); await p.keyboard.press("Enter"); await p.getByLabel("จำนวน รายการที่ 1").fill("50");
  await p.click("text=บันทึกและสั่งซื้อ"); await p.waitForURL(/purchase-orders\/\d+$/);
  const po = await text(p, "h1"); check(/PO/.test(po), po);
  await p.click("a:has-text('รับของ')"); await p.click("text=บันทึกรับเข้า"); await p.waitForURL(/purchase-orders\/\d+$/);
  check(await p.locator("text=รับครบแล้ว").count() > 0, "รับของครบตามใบสั่งซื้อ");
  await p.click("text=บันทึกภาษีซื้อจากใบสั่งซื้อนี้");
  await p.fill("#pu-tax", "0105555" + stamp); await p.fill("#pu-no", "TI-" + stamp);
  await p.locator("[role=dialog]:visible button.btn-primary").click(); await p.waitForURL(/purchases$/);
  check(await p.locator(`text=ร้านกระดาษ ${stamp}`).count() > 0, "บันทึกภาษีซื้อจากใบสั่งซื้อ");

  // tax invoice from the invoice, then the VAT report
  await p.goto(BASE + "/app/tax-report?tab=pending");
  await p.locator(`tr:has-text("${iv.replace("ใบแจ้งหนี้ ", "").split(" ")[0]}") >> text=ออกใบกำกับภาษี`).click();
  await p.click("button:has-text('บันทึกใบกำกับภาษี')"); await p.waitForURL(/documents\/\d+$/);
  check(/TX/.test(await text(p, "h1")), "ออกใบกำกับภาษีจากใบแจ้งหนี้");
  await p.goto(BASE + "/app/tax-report"); check(await p.locator("text=ภาษีที่").count() > 0, "สรุป ภ.พ.30");
  await p.goto(BASE + "/app/sales-report?tab=products");
  check(await p.locator(`text=${svc}`).count() > 0, "รายงานการขายตามสินค้า");

  // printing
  const [pr] = await Promise.all([p.waitForEvent("popup"), p.goto(BASE + "/app/purchase-orders").then(() => p.click(`text=${po.replace("ใบสั่งซื้อ ", "").split(" ")[0]}`)).then(() => p.click("text=พิมพ์ / PDF"))]);
  await pr.waitForLoadState(); check(await pr.locator("text=PURCHASE ORDER").count() > 0, "หน้าพิมพ์ใบสั่งซื้อ A4"); await pr.close();

  // mobile layout: no horizontal scroll
  await p.setViewportSize({ width: 390, height: 844 });
  for (const path of ["/app", "/app/invoices", "/app/stock", "/app/tax-report", "/app/settings"]) {
    await p.goto(BASE + path);
    const over = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    check(over <= 1, `มือถือ ${path} ไม่ล้นจอ (${over}px)`);
  }
  check(errors.length === 0, "ไม่มี JavaScript error" + (errors.length ? "\n" + errors.join("\n") : ""));
  await b.close();
  console.log(failed ? `\n${failed} / ${n} FAILED` : `\n✓ ${n} checks passed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
