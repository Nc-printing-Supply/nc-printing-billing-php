/* NC Printing Supply — shared browser code (loaded before Alpine.js). */
"use strict";

// ---------- money: integer satang, milli quantities, basis-point rates (same rules as app/lib/money.php) ----------
const M = (() => {
  function divRoundHalfUp(a, b) {
    const neg = a < 0n !== b < 0n;
    const A = a < 0n ? -a : a, B = b < 0n ? -b : b;
    const q = (A * 2n + B) / (B * 2n);
    return neg ? -q : q;
  }
  function parseDecimal(input, scale) {
    const s = String(input ?? "").replace(/[,\s฿]/g, "").trim();
    if (s === "") return null;
    const m = /^(-)?(\d*)(?:\.(\d*))?$/.exec(s);
    if (!m || (m[2] === "" && (m[3] ?? "") === "")) return null;
    const frac = ((m[3] ?? "") + "0".repeat(scale + 1)).slice(0, scale + 1);
    let v = BigInt(m[2] || "0") * 10n ** BigInt(scale) + BigInt(frac.slice(0, scale) || "0");
    if (Number(frac[scale]) >= 5) v += 1n;
    const n = Number(m[1] ? -v : v);
    return Number.isSafeInteger(n) ? n : null;
  }
  function fmt(v, scale, minFrac, grouping = true) {
    const neg = v < 0, abs = BigInt(Math.abs(Math.round(v))), base = 10n ** BigInt(scale);
    let int = (abs / base).toString(), frac = (abs % base).toString().padStart(scale, "0");
    while (frac.length > minFrac && frac.endsWith("0")) frac = frac.slice(0, -1);
    if (grouping) int = int.replace(/\B(?=(\d{3})+(?!\d))/g, ",");
    return (neg ? "-" : "") + int + (frac ? "." + frac : "");
  }
  const lineAmount = (qtyMilli, price, discount) => Number(divRoundHalfUp(BigInt(qtyMilli) * BigInt(price), 1000n)) - discount;
  function calculate(lines, billDiscount, vatMode, rateBp, deposit) {
    const lineAmounts = lines.map((l) => lineAmount(l.qtyMilli, l.unitPrice, l.discount));
    const subtotal = lineAmounts.reduce((a, b) => a + b, 0);
    const after = subtotal - billDiscount, rate = BigInt(rateBp);
    let vat = 0, base = after, total = after;
    if (vatMode === "exclusive") { vat = Number(divRoundHalfUp(BigInt(after) * rate, 10000n)); total = after + vat; }
    else if (vatMode === "inclusive") { vat = Number(divRoundHalfUp(BigInt(after) * rate, 10000n + rate)); base = after - vat; }
    return { lineAmounts, subtotal, discount: billDiscount, afterDiscount: after, vatBase: base, vat, total, deposit, amountDue: total - deposit };
  }
  const splitInclusive = (total, rateBp) => { const vat = Number(divRoundHalfUp(BigInt(total) * BigInt(rateBp), 10000n + BigInt(rateBp))); return { base: total - vat, vat }; };
  return {
    divRoundHalfUp, calculate, lineAmount, splitInclusive,
    parseMoney: (s) => parseDecimal(s, 2), parseQty: (s) => parseDecimal(s, 3), parseRate: (s) => parseDecimal(s, 2),
    money: (v) => fmt(v, 2, 2), moneyInput: (v) => fmt(v, 2, 2, false), qty: (v) => fmt(v, 3, 0), qtyInput: (v) => fmt(v, 3, 0, false), rate: (v) => fmt(v, 2, 0, false),
    vatFromBase: (base, bp) => Number(divRoundHalfUp(BigInt(base) * BigInt(bp), 10000n)),
  };
})();

const thaiDate = (iso) => { if (!iso) return "-"; const [y, m, d] = iso.slice(0, 10).split("-"); return `${d}/${m}/${Number(y) + 543}`; };

// ---------- API ----------
class ApiError extends Error { constructor(message, status, fields) { super(message); this.status = status; this.fields = fields || {}; } }
const BASE = document.querySelector('meta[name="base-path"]')?.content || "";
async function api(url, opts = {}) {
  let res;
  try {
    res = await fetch(BASE + url, {
      method: opts.method || (opts.body !== undefined ? "POST" : "GET"),
      headers: { "Content-Type": "application/json", "X-CSRF-Token": document.querySelector('meta[name="csrf"]')?.content || "" },
      body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
      credentials: "same-origin",
    });
  } catch { throw new ApiError("เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาตรวจสอบอินเทอร์เน็ตแล้วลองใหม่", 0); }
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    if (res.status === 401 && !url.includes("/auth/login")) location.href = BASE + "/login?next=" + encodeURIComponent(location.pathname);
    throw new ApiError(data.error || "เกิดข้อผิดพลาด กรุณาลองใหม่", res.status, Array.isArray(data.fields) ? {} : data.fields);
  }
  return data;
}

// ---------- CSV (BOM so Excel shows Thai) ----------
function downloadCsv(name, header, rows) {
  const esc = (v) => `"${String(v ?? "").replaceAll('"', '""')}"`;
  const csv = "﻿" + [header, ...rows].map((r) => r.map(esc).join(",")).join("\r\n");
  const a = Object.assign(document.createElement("a"), { href: URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" })), download: name });
  a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}
/** Export an HTML table (data-csv rows) to CSV. */
function tableCsv(table, name) {
  const rows = [...table.querySelectorAll("tr")].filter((r) => !r.hasAttribute("data-csv-skip"))
    .map((r) => [...r.children].filter((c) => !c.hasAttribute("data-csv-skip")).map((c) => (c.dataset.csv ?? c.innerText).trim()));
  downloadCsv(name, rows[0] || [], rows.slice(1));
}

// ---------- images: shrink in the browser before upload ----------
async function prepareImage(file) {
  if (!/^image\//.test(file.type) && !/\.(jpe?g|png|webp|heic|heif)$/i.test(file.name)) throw new Error("กรุณาเลือกไฟล์รูปภาพ (JPG, PNG หรือ WEBP)");
  if (file.size > 25e6) throw new Error("ไฟล์รูปใหญ่เกิน 25 MB");
  let src;
  try { src = await createImageBitmap(file, { imageOrientation: "from-image" }); }
  catch {
    try {
      src = await new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = URL.createObjectURL(file); });
    } catch { throw new Error("เปิดไฟล์รูปนี้ไม่ได้ (เช่น HEIC บนคอมพิวเตอร์) กรุณาแปลงเป็น JPG หรือ PNG ก่อน"); }
  }
  const draw = (max, q) => {
    const sw = src.naturalWidth || src.width, sh = src.naturalHeight || src.height, k = Math.min(1, max / Math.max(sw, sh));
    const c = Object.assign(document.createElement("canvas"), { width: Math.max(1, Math.round(sw * k)), height: Math.max(1, Math.round(sh * k)) });
    const x = c.getContext("2d"); x.fillStyle = "#fff"; x.fillRect(0, 0, c.width, c.height); x.imageSmoothingQuality = "high"; x.drawImage(src, 0, 0, c.width, c.height);
    return { url: c.toDataURL("image/jpeg", q), w: c.width, h: c.height };
  };
  let full = draw(1600, 0.82);
  for (const q of [0.7, 0.6, 0.5]) if (full.url.length > 1_900_000) full = draw(1400, q);
  const thumb = draw(320, 0.75);
  if (src.close) src.close();
  if (full.url.length > 1_990_000) throw new Error("รูปภาพใหญ่เกินไปแม้ย่อแล้ว กรุณาเลือกรูปอื่น");
  return { data_url: full.url, thumb_data_url: thumb.url, width: full.w, height: full.h };
}
async function uploadImage(file) { return (await api("/api/images", { body: await prepareImage(file) })).id; }
const imageUrl = (id, thumb) => `${BASE}/media/${id}${thumb ? "?thumb=1" : ""}`;

// ---------- Alpine: toasts, confirm, combobox ----------
document.addEventListener("alpine:init", () => {
  Alpine.store("ui", {
    toasts: [],
    confirmBox: null,
    toast(kind, text) {
      const id = Date.now() + Math.random();
      this.toasts.push({ id, kind, text });
      setTimeout(() => (this.toasts = this.toasts.filter((t) => t.id !== id)), kind === "error" ? 6000 : 3500);
    },
    confirm(opts) { return new Promise((resolve) => (this.confirmBox = { ...opts, resolve })); },
    closeConfirm(v) { this.confirmBox?.resolve(v); this.confirmBox = null; },
  });

  /** Keyboard + open state for a suggestion list: x-data="cb()" then nav($event, list, pickFn). */
  Alpine.data("cb", () => ({
    open: false, active: 0,
    nav(e, list, pick) {
      if (e.key === "ArrowDown") { e.preventDefault(); this.open = true; this.active = Math.min(this.active + 1, list.length - 1); }
      else if (e.key === "ArrowUp") { e.preventDefault(); this.active = Math.max(this.active - 1, 0); }
      else if (e.key === "Enter" && this.open && list[this.active]) { e.preventDefault(); pick(list[this.active]); this.open = false; }
      else if (e.key === "Escape") this.open = false;
      else if (e.key.length === 1 || e.key === "Backspace") { this.active = 0; this.open = true; }
    },
  }));
});

/** Standard save-a-form flow: clears errors, calls API, shows toast, redirects. */
async function submitForm(ctx, url, body, { method, success, redirect, onOk } = {}) {
  ctx.saving = ctx.saving || true; ctx.err = null; ctx.fe = {};
  try {
    const r = await api(url, { method, body });
    if (success) Alpine.store("ui").toast("success", typeof success === "function" ? success(r) : success);
    if (onOk) onOk(r);
    if (redirect) setTimeout(() => (location.href = BASE + (typeof redirect === "function" ? redirect(r) : redirect)), success ? 350 : 0);
    else ctx.saving = false;
    return r;
  } catch (e) {
    ctx.err = e.message; ctx.fe = e.fields || {}; ctx.saving = false;
    setTimeout(() => document.querySelector("[data-form-error]")?.scrollIntoView({ behavior: "smooth", block: "center" }), 0);
    return null;
  }
}
