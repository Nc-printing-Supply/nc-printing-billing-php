/* Form components (Alpine.data) for editors and dialogs. Loaded after app.js, before Alpine. */
"use strict";

const matches = (q, ...fields) => { q = (q || "").trim().toLowerCase(); return !q || fields.some((f) => String(f ?? "").toLowerCase().includes(q)); };

document.addEventListener("alpine:init", () => {
  // ---------- sales document editor ----------
  Alpine.data("docEditor", (init) => ({
    mode: init.mode, id: init.id, meta: init.meta, nextNo: init.next_no, customers: init.customers, products: init.products,
    reasons: init.reasons, labels: init.labels,
    head: {
      ...init.doc, due_date: init.doc.due_date || "", vat_rate: M.rate(init.doc.vat_rate_bp),
      discount: init.doc.discount ? M.moneyInput(init.doc.discount) : "", deposit: init.doc.deposit ? M.moneyInput(init.doc.deposit) : "",
    },
    lines: init.doc.items.map((i, k) => ({ key: k + 1, product_id: i.product_id, description: i.description, qty: M.qtyInput(i.qty_milli), unit: i.unit,
      price: i.unit_price || init.mode === "edit" ? M.moneyInput(i.unit_price) : "", discount: i.discount ? M.moneyInput(i.discount) : "" })),
    fullPay: { on: true, method: "transfer", reference: "" },
    err: null, fe: {}, saving: "", dirty: false, seq: 1000,
    get note() { return this.head.doc_type === "CN" || this.head.doc_type === "DN"; },
    get standaloneSale() { return this.mode === "new" && !this.head.source_id && (this.head.doc_type === "RE" || this.head.doc_type === "TX"); },
    get parsed() {
      const pl = this.lines.map((l) => ({ qty: M.parseQty(l.qty), price: M.parseMoney(l.price), discount: l.discount.trim() ? M.parseMoney(l.discount) : 0 }));
      const rate = M.parseRate(this.head.vat_rate), discount = this.head.discount.trim() ? M.parseMoney(this.head.discount) : 0;
      const deposit = this.head.deposit.trim() ? M.parseMoney(this.head.deposit) : 0;
      const calc = M.calculate(pl.map((p) => ({ qtyMilli: p.qty ?? 0, unitPrice: p.price ?? 0, discount: p.discount ?? 0 })), discount ?? 0,
        this.head.vat_mode, this.head.vat_mode === "none" ? 0 : rate ?? 0, this.note ? 0 : deposit ?? 0);
      return { pl, rate, discount, deposit, calc };
    },
    init() {
      window.addEventListener("beforeunload", (e) => { if (this.dirty) e.preventDefault(); });
      this.$watch("head", () => { this.dirty = true; this.revalidate(); }, { deep: true });
      this.$watch("lines", () => { this.dirty = true; this.revalidate(); }, { deep: true });
      this.$watch("head.issue_date", (d) => { if (this.mode === "new" && d) api(`/api/documents/next-number?type=${this.head.doc_type}&date=${d}`).then((r) => (this.nextNo = r.doc_no), () => {}); });
      window.addEventListener("party-saved", (e) => { if (e.detail.table !== "customers") return; this.customers.push(e.detail.row); this.pickCustomer(e.detail.row); });
    },
    customerList() { return this.customers.filter((c) => matches(this.head.cust_name, c.name, c.code, c.tax_id)).slice(0, 30); },
    productList(l) { return this.products.filter((p) => matches(l.description, p.name, p.code, p.category)).slice(0, 30); },
    pickCustomer(c) { Object.assign(this.head, { customer_id: c.id, cust_name: c.name, cust_tax_id: c.tax_id, cust_branch: c.branch, cust_address: c.address, cust_contact: c.contact, cust_phone: c.phone }); },
    pickProduct(l, p) { Object.assign(l, { product_id: p.id, description: p.name + (p.description ? "\n" + p.description : ""), unit: p.unit, price: M.moneyInput(p.price) }); },
    addLine() { this.lines.push({ key: ++this.seq, product_id: null, description: "", qty: "1", unit: "", price: "", discount: "" }); },
    removeLine(l) { this.lines = this.lines.length > 1 ? this.lines.filter((x) => x !== l) : [{ key: ++this.seq, product_id: null, description: "", qty: "1", unit: "", price: "", discount: "" }]; },
    /** What a line takes out of stock when the document is issued. */
    stockHint(l, i) {
      const p = l.product_id ? this.products.find((x) => x.id === l.product_id) : null;
      if (!p) return null;
      const q = this.parsed.pl[i].qty ?? 0;
      const uses = [...(p.track_stock ? [{ name: p.name, unit: p.unit, q, bal: p.balance_milli }] : []),
        ...p.components.filter((c) => c.track_stock).map((c) => ({ name: c.name, unit: c.unit, q: Math.round((q * c.qty_milli) / 1000) }))];
      if (!uses.length) return null;
      return (this.head.doc_type !== "QT" && this.head.doc_type !== "DO" ? "ตัดสต็อก: " : "ใช้วัตถุดิบ: ") + uses.map((u) => `${u.name} ${M.qty(u.q)} ${u.unit}` + (u.bal !== undefined && u.q > u.bal ? ` (มี ${M.qty(Math.max(u.bal, 0))})` : "")).join(", ");
    },
    validate() {
      const f = {}, h = this.head, P = this.parsed;
      if (!h.cust_name.trim()) f.cust_name = "กรุณาเลือกหรือกรอกชื่อลูกค้า";
      if (h.cust_tax_id && !/^\d{13}$/.test(h.cust_tax_id.replace(/[-\s]/g, ""))) f.cust_tax_id = "เลขประจำตัวผู้เสียภาษีต้องเป็นตัวเลข 13 หลัก";
      if (h.due_date && h.due_date < h.issue_date) f.due_date = "วันครบกำหนดต้องไม่ก่อนวันที่เอกสาร";
      if (h.vat_mode !== "none" && (P.rate == null || P.rate < 0 || P.rate > 10000)) f.vat_rate_bp = "อัตราภาษีไม่ถูกต้อง";
      if (P.discount == null || P.discount < 0) f.discount = "ส่วนลดไม่ถูกต้อง";
      if (P.deposit == null || P.deposit < 0) f.deposit = "เงินมัดจำไม่ถูกต้อง";
      this.lines.forEach((l, i) => {
        const p = P.pl[i];
        if (!l.description.trim()) f[`items.${i}.description`] = "กรุณากรอกชื่อรายการ";
        if (p.qty == null || p.qty <= 0) f[`items.${i}.qty_milli`] = "จำนวนต้องมากกว่า 0";
        if (p.price == null || p.price < 0) f[`items.${i}.unit_price`] = "ราคาไม่ถูกต้อง";
        if (p.discount == null || p.discount < 0) f[`items.${i}.discount`] = "ส่วนลดไม่ถูกต้อง";
        else if (P.calc.lineAmounts[i] < 0) f[`items.${i}.discount`] = "ส่วนลดมากกว่ายอดรายการ";
      });
      if (!f.discount && P.calc.afterDiscount < 0) f.discount = "ส่วนลดมากกว่ายอดรวม";
      if (!f.deposit && P.calc.amountDue < 0) f.deposit = "มัดจำมากกว่ายอดรวม";
      if (this.note && !h.reason.trim()) f.reason = "กรุณาระบุเหตุผลในการลดหนี้/เพิ่มหนี้";
      if (h.doc_type === "CN" && this.meta.orig_value != null && P.calc.vatBase > this.meta.orig_value) f.items = `ลดหนี้ได้ไม่เกินมูลค่าคงเหลือของเอกสารเดิม ${M.money(this.meta.orig_value)} บาท (ก่อนภาษี)`;
      return f;
    },
    /** After a failed save, re-check on every edit so fixed fields lose their error at once. */
    revalidate() {
      if (!this.err || this.saving) return;
      const f = this.validate(), n = Object.keys(f).length;
      if (!n) { this.err = null; this.fe = {}; }
      else if (Object.keys(f).join() !== Object.keys(this.fe).join()) { this.fe = f; this.err = Object.values(f)[0] + (n > 1 ? ` (และอีก ${n - 1} จุด)` : ""); }
    },
    async save(status) {
      const f = this.validate(), n = Object.keys(f).length;
      if (n) { this.fe = f; this.err = Object.values(f)[0] + (n > 1 ? ` (และอีก ${n - 1} จุด)` : ""); this.$nextTick(() => document.querySelector("[data-form-error]")?.scrollIntoView({ behavior: "smooth", block: "center" })); return; }
      const h = this.head, P = this.parsed;
      const body = {
        doc_type: h.doc_type, doc_no: (h.doc_no || "").trim(), status, issue_date: h.issue_date, due_date: h.due_date || null, reference: h.reference,
        customer_id: h.customer_id, cust_name: h.cust_name, cust_tax_id: h.cust_tax_id, cust_branch: h.cust_branch, cust_address: h.cust_address,
        cust_contact: h.cust_contact, cust_phone: h.cust_phone, vat_mode: h.vat_mode, vat_rate_bp: h.vat_mode === "none" ? 0 : P.rate,
        discount: P.discount, deposit: this.note ? 0 : P.deposit, notes: h.notes, source_id: h.source_id, reason: h.reason || "",
        items: this.lines.map((l, i) => ({ product_id: l.product_id, description: l.description, qty_milli: P.pl[i].qty, unit: l.unit, unit_price: P.pl[i].price, discount: P.pl[i].discount })),
        receive_full_payment: this.standaloneSale && status === "issued" && this.fullPay.on ? { method: this.fullPay.method, reference: this.fullPay.reference } : null,
      };
      this.saving = status;
      const r = await submitForm(this, this.mode === "edit" ? `/api/documents/${this.id}` : "/api/documents", body,
        { success: (r) => `บันทึก${this.labels[h.doc_type]} ${r.doc_no} เรียบร้อยแล้ว`, redirect: (r) => `/app/documents/${r.id}` });
      if (r) this.dirty = false;
      this.saving = r ? status : "";
    },
  }));

  // ---------- customer / vendor dialog (shared) ----------
  Alpine.data("partyForm", (table) => ({
    open: false, table, v: {}, id: null, err: null, fe: {}, saving: false,
    init() { window.addEventListener("open-party", (e) => { if (e.detail.table !== this.table) return; this.show(e.detail.row || {}); }); },
    show(row) { this.id = row.id || null; this.v = { code: "", name: "", tax_id: "", branch: "สำนักงานใหญ่", address: "", contact: "", phone: "", email: "", note: "", ...row }; this.err = null; this.fe = {}; this.open = true; },
    async save() {
      const r = await submitForm(this, `/api/${this.table}` + (this.id ? `/${this.id}` : ""), this.v);
      if (!r) return;
      this.open = false;
      Alpine.store("ui").toast("success", `บันทึก ${r.name} แล้ว`);
      window.dispatchEvent(new CustomEvent("party-saved", { detail: { table: this.table, row: r, isNew: !this.id } }));
    },
  }));

  // ---------- receive payment ----------
  Alpine.data("paymentForm", (docId, balance) => ({
    open: false, v: {}, err: null, fe: {}, saving: false, balance,
    show() { this.v = { paid_at: new Date(Date.now() + 7 * 3600e3).toISOString().slice(0, 10), amount: M.moneyInput(this.balance), method: "transfer", reference: "", note: "", issue_receipt: true }; this.err = null; this.fe = {}; this.open = true; },
    get amt() { return M.parseMoney(this.v.amount); },
    preset(f) { this.v.amount = M.moneyInput(Math.round(this.balance * f)); },
    async save() {
      if (this.amt == null || this.amt <= 0) { this.err = "กรุณากรอกยอดรับชำระให้ถูกต้อง"; this.fe = { amount: "ยอดต้องมากกว่า 0" }; return; }
      if (this.amt > this.balance) { this.err = `ยอดรับชำระเกินยอดคงเหลือ (คงเหลือ ${M.money(this.balance)} บาท)`; this.fe = { amount: `ไม่เกิน ${M.money(this.balance)}` }; return; }
      const r = await submitForm(this, `/api/documents/${docId}/payments`, { ...this.v, amount: this.amt });
      if (r) { flashNext("success", r.receipt_id ? "บันทึกรับชำระและออกใบเสร็จแล้ว" : "บันทึกรับชำระแล้ว"); location.reload(); }
    },
  }));
});

/** Toast shown after the next page load (sessionStorage is optional; failures are ignored). */
function flashNext(kind, text) { try { sessionStorage.setItem("flash", JSON.stringify([kind, text])); } catch {} }
document.addEventListener("alpine:initialized", () => {
  try { const f = JSON.parse(sessionStorage.getItem("flash") || "null"); if (f) { sessionStorage.removeItem("flash"); Alpine.store("ui").toast(f[0], f[1]); } } catch {}
});

/** Run an action button: confirm (optional), call the API, then reload with a toast. */
async function act(url, body, okText, confirmOpts) {
  if (confirmOpts && !(await Alpine.store("ui").confirm(confirmOpts))) return;
  try { await api(url, { body: body || {} }); flashNext("success", okText); location.reload(); }
  catch (e) { Alpine.store("ui").toast("error", e.message); }
}

document.addEventListener("alpine:init", () => {
  /** Shrinks a 794px-wide A4 page to fit its container. */
  Alpine.data("scaleA4", () => ({
    scale: 1, h: null,
    init() {
      const ro = new ResizeObserver(() => {
        this.scale = Math.min(1, this.$el.clientWidth / 794);
        this.h = (this.$refs.page?.offsetHeight ?? 1123) * this.scale;
      });
      ro.observe(this.$el);
      if (this.$refs.page) ro.observe(this.$refs.page);
    },
  }));
});

document.addEventListener("alpine:init", () => {
  // ---------- product dialog (stock fields, recipe, photo) ----------
  Alpine.data("productForm", (all) => ({
    open: false, id: null, v: {}, recipe: [], err: null, fe: {}, saving: false, all, uploading: false,
    show(p) {
      p = p || {};
      this.id = p.id || null;
      this.v = { code: p.code || "", name: p.name || "", category: p.category || "", description: p.description || "", unit: p.unit || "ชิ้น",
        price: p.price != null ? M.moneyInput(p.price) : "", active: p.active ?? true, track_stock: !!p.track_stock,
        min_stock: p.min_stock_milli ? M.qtyInput(p.min_stock_milli) : "", cost: p.cost ? M.moneyInput(p.cost) : "", image_id: p.image_id ?? null };
      this.recipe = (p.components || []).map((c) => ({ component_id: String(c.component_id), qty: M.qtyInput(c.qty_milli) }));
      this.err = null; this.fe = {}; this.open = true;
    },
    unitOf(cid) { return this.all.find((x) => String(x.id) === String(cid))?.unit || ""; },
    async pickImage(e) {
      const f = e.target.files?.[0]; e.target.value = "";
      if (!f) return;
      this.uploading = true;
      try { this.v.image_id = await uploadImage(f); } catch (er) { Alpine.store("ui").toast("error", er.message); } finally { this.uploading = false; }
    },
    async save() {
      const price = M.parseMoney(this.v.price || "0"), min = M.parseQty(this.v.min_stock || "0"), cost = M.parseMoney(this.v.cost || "0");
      if (price == null || price < 0) { this.err = "ราคาไม่ถูกต้อง"; this.fe = { price: "กรุณากรอกตัวเลข" }; return; }
      if (min == null || min < 0) { this.err = "จุดสั่งซื้อไม่ถูกต้อง"; this.fe = { min_stock_milli: "กรุณากรอกตัวเลข" }; return; }
      if (cost == null || cost < 0) { this.err = "ต้นทุนไม่ถูกต้อง"; this.fe = { cost: "กรุณากรอกตัวเลข" }; return; }
      const rows = this.recipe.filter((r) => r.component_id || r.qty.trim());
      if (rows.some((r) => !r.component_id)) { this.err = "กรุณาเลือกวัตถุดิบในสูตรให้ครบ"; this.fe = { components: "เลือกวัตถุดิบ" }; return; }
      if (rows.some((r) => !(M.parseQty(r.qty) > 0))) { this.err = "ปริมาณวัตถุดิบในสูตรต้องมากกว่า 0"; this.fe = { components: "ปริมาณต้องมากกว่า 0" }; return; }
      const { min_stock, ...rest } = this.v;
      const body = { ...rest, price, cost, min_stock_milli: min, components: rows.map((r) => ({ component_id: Number(r.component_id), qty_milli: M.parseQty(r.qty) })) };
      const r = await submitForm(this, "/api/products" + (this.id ? `/${this.id}` : ""), body);
      if (r) { flashNext("success", `บันทึก ${r.name} แล้ว`); location.reload(); }
    },
  }));

  // ---------- several photos with captions (stock movements) ----------
  Alpine.data("gallery", (items, opts = {}) => ({
    items: items || [], busy: 0, view: null, max: opts.max || 6, txnId: opts.txnId || null,
    async add(e) {
      const files = [...(e.target.files || [])]; e.target.value = "";
      const room = this.max - this.items.length;
      if (files.length > room) Alpine.store("ui").toast("error", `แนบได้อีก ${room} รูป (สูงสุด ${this.max} รูป)`);
      for (const f of files.slice(0, room)) {
        this.busy++;
        try {
          const item = { image_id: await uploadImage(f), caption: "" };
          if (this.txnId) await api(`/api/stock/txns/${this.txnId}/images`, { body: item });
          this.items.push(item);
        } catch (er) { Alpine.store("ui").toast("error", `${f.name}: ${er.message}`); }
        finally { this.busy--; }
      }
    },
    async remove(it) {
      if (this.txnId) {
        if (!(await Alpine.store("ui").confirm({ title: "ลบรูปภาพ", message: "ต้องการลบรูปนี้ใช่หรือไม่?", confirmText: "ลบ", danger: true }))) return;
        try { await api(`/api/stock/txns/${this.txnId}/images/${it.image_id}/delete`, { body: {} }); Alpine.store("ui").toast("success", "ลบรูปแล้ว"); }
        catch (er) { return Alpine.store("ui").toast("error", er.message); }
      }
      this.items = this.items.filter((x) => x !== it);
    },
  }));
});

/** Show a field-error map as the form's banner ("first message (และอีก N จุด)") and scroll to it. */
function showErrors(ctx, f) {
  const n = Object.keys(f).length;
  ctx.fe = f; ctx.err = Object.values(f)[0] + (n > 1 ? ` (และอีก ${n - 1} จุด)` : "");
  ctx.$nextTick(() => document.querySelector("[data-form-error]")?.scrollIntoView({ behavior: "smooth", block: "center" }));
}

document.addEventListener("alpine:init", () => {
  // ---------- stock receive / issue / adjust ----------
  Alpine.data("stockForm", (init) => ({
    kind: init.kind, po: init.po, products: init.products, vendors: init.vendors, docs: init.docs, images: [],
    head: { txn_date: init.today, vendor_id: init.po?.vendor_id ?? null, vendor_name: init.po?.vendor_name ?? "", document_id: null, doc_search: "", reference: "", note: "" },
    lines: [], seq: 1, err: null, fe: {}, saving: false,
    init() {
      if (this.po) {
        this.lines = this.po.items.map((i) => this.blank({ product_id: i.product_id, search: i.description, po_line_id: i.id, qty: M.qtyInput(i.qty_milli - i.received_milli),
          cost: M.moneyInput(i.unit_price), ordered: i.qty_milli, received: i.received_milli }));
      } else {
        const p = init.product ? this.products.find((x) => x.id === init.product) : null;
        this.lines = [p ? this.blank(this.fromProduct(p, {})) : this.blank()];
      }
    },
    blank(p = {}) { return { key: this.seq++, product_id: null, search: "", po_line_id: null, qty: "", cost: "", note: "", ordered: null, received: 0, ...p }; },
    fromProduct(p, l) { return { product_id: p.id, search: p.name, cost: this.kind === "receive" && p.cost ? M.moneyInput(p.cost) : l.cost || "", qty: this.kind === "adjust" ? M.qtyInput(p.balance_milli) : l.qty || "" }; },
    prod(l) { return l.product_id ? this.products.find((x) => x.id === l.product_id) : null; },
    vendorList() { return this.vendors.filter((v) => matches(this.head.vendor_name, v.name, v.code, v.tax_id)).slice(0, 30); },
    docList() { return this.docs.filter((d) => matches(this.head.doc_search, d.doc_no, d.cust_name)).slice(0, 30); },
    productList(l) { return this.products.filter((p) => (this.kind !== "issue" || p.track_stock) && matches(l.search, p.name, p.code, p.category)).slice(0, 30); },
    pickVendor(v) { this.head.vendor_id = v.id; this.head.vendor_name = v.name; },
    pickDoc(d) { this.head.document_id = d.id; this.head.doc_search = `${d.doc_no} · ${d.cust_name}`; },
    pickProduct(l, p) { Object.assign(l, this.fromProduct(p, l)); },
    addLine() { this.lines.push(this.blank()); },
    removeLine(l) { this.lines = this.lines.length > 1 ? this.lines.filter((x) => x !== l) : [this.blank()]; },
    /** issue: balance after; adjust: difference to the counted quantity. */
    after(l) { const p = this.prod(l), q = M.parseQty(l.qty); if (!p || q == null) return null; return this.kind === "adjust" ? q - p.balance_milli : p.balance_milli - q; },
    afterText(l) { const a = this.after(l); return a == null ? "-" : (this.kind === "adjust" && a > 0 ? "+" : "") + M.qty(a); },
    get totalCost() { return this.lines.reduce((a, l) => a + Math.round(((M.parseQty(l.qty) ?? 0) * (M.parseMoney(l.cost || "0") ?? 0)) / 1000), 0); },
    validate() {
      const f = {};
      if (!this.head.txn_date) f.txn_date = "กรุณาระบุวันที่";
      this.lines.forEach((l, i) => {
        const q = M.parseQty(l.qty), p = this.prod(l);
        if (!l.product_id) f[`lines.${i}.product_id`] = "กรุณาเลือกสินค้าจากรายการ";
        if (q == null || q < 0 || (this.kind !== "adjust" && q === 0)) f[`lines.${i}.qty_milli`] = this.kind === "adjust" ? "กรอกจำนวนที่นับได้" : "จำนวนต้องมากกว่า 0";
        else if (this.kind === "issue" && p && q > p.balance_milli) f[`lines.${i}.qty_milli`] = `คงเหลือ ${M.qty(p.balance_milli)}`;
        else if (l.po_line_id && l.ordered != null && q + l.received > l.ordered) f[`lines.${i}.qty_milli`] = `ค้างรับ ${M.qty(l.ordered - l.received)}`;
        if (this.kind === "receive" && (M.parseMoney(l.cost || "0") ?? -1) < 0) f[`lines.${i}.unit_cost`] = "ต้นทุนไม่ถูกต้อง";
      });
      return f;
    },
    async save() {
      const f = this.validate();
      if (Object.keys(f).length) return showErrors(this, f);
      const h = this.head;
      const body = { kind: this.kind, txn_date: h.txn_date, vendor_id: h.vendor_id, vendor_name: h.vendor_name, po_id: this.po?.id ?? null, document_id: h.document_id,
        reference: h.reference, note: h.note, images: this.images,
        lines: this.lines.map((l) => ({ product_id: l.product_id, po_line_id: l.po_line_id, qty_milli: M.parseQty(l.qty), unit_cost: this.kind === "receive" ? M.parseMoney(l.cost || "0") : 0, note: l.note })) };
      await submitForm(this, "/api/stock/txns", body, { success: (r) => `บันทึก${init.label} ${r.txn_no} แล้ว`, redirect: (r) => (this.po ? `/app/purchase-orders/${this.po.id}` : `/app/stock-moves/${r.id}`) });
    },
  }));
});

async function poDelete(id, no) {
  if (!(await Alpine.store("ui").confirm({ title: "ลบฉบับร่าง", message: `ลบ ${no} ถาวร?`, confirmText: "ลบ", danger: true }))) return;
  try { await api(`/api/purchase-orders/${id}/delete`, { body: {} }); flashNext("success", "ลบฉบับร่างแล้ว"); location.href = BASE + "/app/purchase-orders"; }
  catch (e) { Alpine.store("ui").toast("error", e.message); }
}

document.addEventListener("alpine:init", () => {
  // ---------- purchase order editor ----------
  Alpine.data("poEditor", (init) => ({
    id: init.id, products: init.products, vendors: init.vendors,
    head: { ...init.po, expected_date: init.po.expected_date || "", vat_rate: M.rate(init.po.vat_rate_bp), discount: init.po.discount ? M.moneyInput(init.po.discount) : "" },
    lines: init.po.items.map((i, k) => ({ key: k + 1, product_id: i.product_id, description: i.description, qty: M.qtyInput(i.qty_milli), unit: i.unit,
      price: i.unit_price ? M.moneyInput(i.unit_price) : "", discount: i.discount ? M.moneyInput(i.discount) : "" })),
    seq: 1000, err: null, fe: {}, saving: "",
    init() { window.addEventListener("party-saved", (e) => { if (e.detail.table !== "vendors") return; this.vendors.push(e.detail.row); this.pickVendor(e.detail.row); }); },
    get parsed() {
      const pl = this.lines.map((l) => ({ qty: M.parseQty(l.qty), price: M.parseMoney(l.price || "0"), discount: l.discount.trim() ? M.parseMoney(l.discount) : 0 }));
      const rate = M.parseRate(this.head.vat_rate), discount = this.head.discount.trim() ? M.parseMoney(this.head.discount) : 0;
      const calc = M.calculate(pl.map((p) => ({ qtyMilli: p.qty ?? 0, unitPrice: p.price ?? 0, discount: p.discount ?? 0 })), discount ?? 0, this.head.vat_mode, this.head.vat_mode === "none" ? 0 : rate ?? 0, 0);
      return { pl, rate, discount, calc };
    },
    prod(l) { return l.product_id ? this.products.find((p) => p.id === l.product_id) : null; },
    vendorList() { return this.vendors.filter((v) => matches(this.head.vendor_name, v.name, v.code, v.tax_id)).slice(0, 30); },
    productList(l) { return this.products.filter((p) => matches(l.description, p.name, p.code, p.category)).slice(0, 30); },
    pickVendor(v) { Object.assign(this.head, { vendor_id: v.id, vendor_name: v.name, vendor_tax_id: v.tax_id || "", vendor_branch: v.branch || "", vendor_address: v.address || "", vendor_contact: v.contact || "", vendor_phone: v.phone || "" }); },
    pickProduct(l, p) { Object.assign(l, { product_id: p.id, description: p.name, unit: p.unit, price: p.cost ? M.moneyInput(p.cost) : l.price }); },
    addLine() { this.lines.push({ key: ++this.seq, product_id: null, description: "", qty: "1", unit: "", price: "", discount: "" }); },
    removeLine(l) { this.lines = this.lines.length > 1 ? this.lines.filter((x) => x !== l) : []; if (!this.lines.length) this.addLine(); },
    validate() {
      const f = {}, h = this.head, P = this.parsed, c = P.calc;
      if (!h.vendor_name.trim()) f.vendor_name = "กรุณาเลือกหรือกรอกชื่อผู้จำหน่าย";
      if (h.vendor_tax_id && !/^\d{13}$/.test(h.vendor_tax_id.replace(/[-\s]/g, ""))) f.vendor_tax_id = "เลขประจำตัวผู้เสียภาษีต้องเป็นตัวเลข 13 หลัก";
      if (h.expected_date && h.expected_date < h.order_date) f.expected_date = "วันที่รับของต้องไม่ก่อนวันที่สั่งซื้อ";
      if (h.vat_mode !== "none" && (P.rate == null || P.rate < 0 || P.rate > 10000)) f.vat_rate_bp = "อัตราภาษีไม่ถูกต้อง";
      if (P.discount == null || P.discount < 0) f.discount = "ส่วนลดไม่ถูกต้อง";
      this.lines.forEach((l, i) => {
        const p = P.pl[i];
        if (!l.description.trim()) f[`items.${i}.description`] = "กรุณากรอกชื่อรายการ";
        if (p.qty == null || p.qty <= 0) f[`items.${i}.qty_milli`] = "จำนวนต้องมากกว่า 0";
        if (p.price == null || p.price < 0) f[`items.${i}.unit_price`] = "ราคาไม่ถูกต้อง";
        if (p.discount == null || p.discount < 0) f[`items.${i}.discount`] = "ส่วนลดไม่ถูกต้อง";
        else if (c.lineAmounts[i] < 0) f[`items.${i}.discount`] = "ส่วนลดมากกว่ายอดรายการ";
      });
      if (!f.discount && c.afterDiscount < 0) f.discount = "ส่วนลดมากกว่ายอดรวม";
      return f;
    },
    async save(status) {
      const f = this.validate();
      if (Object.keys(f).length) return showErrors(this, f);
      const h = this.head, P = this.parsed;
      const body = { status, vendor_id: h.vendor_id, vendor_name: h.vendor_name, vendor_tax_id: h.vendor_tax_id, vendor_branch: h.vendor_branch, vendor_address: h.vendor_address,
        vendor_contact: h.vendor_contact, vendor_phone: h.vendor_phone, order_date: h.order_date, expected_date: h.expected_date || null, reference: h.reference,
        vat_mode: h.vat_mode, vat_rate_bp: h.vat_mode === "none" ? 0 : P.rate, discount: P.discount, notes: h.notes,
        items: this.lines.map((l, i) => ({ product_id: l.product_id, description: l.description, qty_milli: P.pl[i].qty, unit: l.unit, unit_price: P.pl[i].price, discount: P.pl[i].discount })) };
      this.saving = status;
      const r = await submitForm(this, this.id ? `/api/purchase-orders/${this.id}` : "/api/purchase-orders", body, { success: (r) => `บันทึกใบสั่งซื้อ ${r.po_no} แล้ว`, redirect: (r) => `/app/purchase-orders/${r.id}` });
      this.saving = r ? status : "";
    },
  }));
});

const THAI_MONTHS = ["มกราคม", "กุมภาพันธ์", "มีนาคม", "เมษายน", "พฤษภาคม", "มิถุนายน", "กรกฎาคม", "สิงหาคม", "กันยายน", "ตุลาคม", "พฤศจิกายน", "ธันวาคม"];
const periodLabel = (p) => { const [y, m] = p.split("-").map(Number); return `${THAI_MONTHS[m - 1]} ${y + 543}`; };
const addMonths = (p, n) => { const [y, m] = p.split("-").map(Number); const t = y * 12 + m - 1 + n; return `${Math.floor(t / 12)}-${String((t % 12) + 1).padStart(2, "0")}`; };
const monthDiff = (a, b) => { const [ay, am] = a.split("-").map(Number), [by, bm] = b.split("-").map(Number); return (by - ay) * 12 + (bm - am); };

document.addEventListener("alpine:init", () => {
  // ---------- purchase (input VAT) dialog ----------
  Alpine.data("purchaseForm", (init) => ({
    open: false, id: null, docNo: "", v: {}, err: null, fe: {}, saving: false, vendors: init.vendors, win: init.window,
    init() {
      window.addEventListener("party-saved", (e) => { if (e.detail.table !== "vendors") return; this.vendors.push(e.detail.row); this.pickVendor(e.detail.row); });
      if (init.prefill) this.show(init.prefill);
    },
    show(p) {
      const today = init.today;
      this.id = p.id || null; this.docNo = p.doc_no || "";
      this.v = { vendor_id: p.vendor_id ?? null, vendor_name: p.vendor_name || "", vendor_tax_id: p.vendor_tax_id || "", vendor_branch: p.vendor_branch || "",
        tax_invoice_no: p.tax_invoice_no || "", tax_invoice_date: p.tax_invoice_date || today, tax_period: p.tax_period || today.slice(0, 7), category: p.category || "",
        description: p.description || "", rate: M.rate(p.vat_rate_bp ?? 700), mode: "base", amount: p.vat_base != null ? M.moneyInput(p.vat_base) : "",
        vat: p.vat != null ? M.moneyInput(p.vat) : "", vatTouched: p.id != null || p.vat != null, claimable: p.claimable ?? true, paid: p.paid ?? false,
        paid_date: p.paid_date || today, notes: p.notes || "" };
      this.err = null; this.fe = {}; this.open = true;
    },
    vendorList() { return this.vendors.filter((x) => matches(this.v.vendor_name, x.name, x.code, x.tax_id)).slice(0, 30); },
    pickVendor(x) { Object.assign(this.v, { vendor_id: x.id, vendor_name: x.name, vendor_tax_id: x.tax_id || "", vendor_branch: x.branch || "" }); this.clear("vendor_name", "vendor_tax_id"); },
    /** drop errors for fields just edited; the banner goes once none remain */
    clear(...keys) {
      if (!this.err) return;
      const left = Object.fromEntries(Object.entries(this.fe).filter(([k]) => !keys.includes(k)));
      if (Object.keys(left).length === Object.keys(this.fe).length) return;
      this.fe = left; this.err = Object.keys(left).length ? Object.values(left)[0] : null;
    },
    get calc() {
      const bp = M.parseRate(this.v.rate), amt = M.parseMoney(this.v.amount || "0");
      let base = amt ?? 0, autoVat = 0;
      if (bp != null && amt != null) { if (this.v.mode === "total") ({ base, vat: autoVat } = M.splitInclusive(amt, bp)); else autoVat = M.vatFromBase(amt, bp); }
      const vat = this.v.vatTouched ? M.parseMoney(this.v.vat || "0") : autoVat;
      return { bp, amt, base, autoVat, vat, total: base + (vat ?? 0) };
    },
    claimErr(date, period) { const d = monthDiff(date.slice(0, 7), period); return d < 0 ? "เดือนภาษีต้องไม่ก่อนเดือนที่ออกใบกำกับภาษี" : d > this.win ? `ใช้สิทธิ์ภาษีซื้อได้ภายใน ${this.win} เดือนนับจากเดือนที่ออกใบกำกับภาษี` : null; },
    get periodErr() { return this.v.claimable && this.v.tax_invoice_date ? this.claimErr(this.v.tax_invoice_date, this.v.tax_period) : null; },
    periods() {
      const ps = Array.from({ length: this.win + 1 }, (_, i) => addMonths((this.v.tax_invoice_date || init.today).slice(0, 7), i));
      return !this.v.tax_period || ps.includes(this.v.tax_period) ? ps : [this.v.tax_period, ...ps];
    },
    onDate() {
      const d = this.v.tax_invoice_date;
      // keep the claim month unless it is no longer valid for the new invoice date
      if (d && this.claimErr(d, this.v.tax_period)) this.v.tax_period = d.slice(0, 7);
      this.clear("tax_invoice_date", "tax_period");
    },
    async save() {
      const c = this.calc, v = this.v;
      if (c.amt == null || c.amt <= 0) { this.err = "กรุณากรอกจำนวนเงินให้ถูกต้อง"; this.fe = { amount: "ต้องมากกว่า 0" }; return; }
      if (c.bp == null) { this.err = "อัตราภาษีไม่ถูกต้อง"; this.fe = { rate: "ไม่ถูกต้อง" }; return; }
      if (c.vat == null || c.vat < 0) { this.err = "ยอดภาษีไม่ถูกต้อง"; this.fe = { vat: "ไม่ถูกต้อง" }; return; }
      const body = { vendor_id: v.vendor_id, vendor_name: v.vendor_name, vendor_tax_id: v.vendor_tax_id, vendor_branch: v.vendor_branch, tax_invoice_no: v.tax_invoice_no.trim(),
        tax_invoice_date: v.tax_invoice_date, tax_period: v.tax_period, category: v.category, description: v.description, vat_rate_bp: c.bp,
        vat_base: c.base, vat: c.vat, claimable: v.claimable, paid: v.paid, paid_date: v.paid ? v.paid_date : null, notes: v.notes };
      const r = await submitForm(this, "/api/purchases" + (this.id ? `/${this.id}` : ""), body);
      if (r) { flashNext("success", this.id ? `แก้ไข ${r.doc_no} แล้ว` : `บันทึกภาษีซื้อ ${r.doc_no} แล้ว`); const u = new URL(location.href); u.searchParams.delete("po"); location.href = u.toString(); }
      else if (this.fe.vat_base) this.fe = { ...this.fe, amount: this.fe.vat_base };
    },
  }));
});

document.addEventListener("alpine:init", () => {
  // ---------- settings ----------
  Alpine.data("settingsForm", (init) => ({
    s: init.s, tab: init.tab, rate: M.rate(init.s.default_vat_rate_bp), err: null, fe: {}, saving: false,
    preview(f) {
      const [y, m, d] = init.today.split("-"), be = String(Number(y) + 543);
      const map = { "{PREFIX}": f.prefix, "{YYYY}": y, "{YY}": y.slice(2), "{BBBB}": be, "{BB}": be.slice(2), "{MM}": m, "{DD}": d, "{SEQ}": "1".padStart(Math.min(8, Math.max(1, Number(f.digits) || 1)), "0") };
      return f.pattern.replace(/\{(PREFIX|YYYY|YY|BBBB|BB|MM|DD|SEQ)\}/g, (k) => map[k]);
    },
    async onLogo(e) {
      const file = e.target.files?.[0]; e.target.value = "";
      if (!file) return;
      if (!/^image\/(png|jpeg|webp|svg\+xml)$/.test(file.type)) return Alpine.store("ui").toast("error", "รองรับเฉพาะไฟล์ PNG, JPG, WEBP หรือ SVG");
      if (file.size > 3_000_000) return Alpine.store("ui").toast("error", "ไฟล์ใหญ่เกิน 3 MB");
      const dataUrl = await new Promise((res) => { const r = new FileReader(); r.onload = () => res(r.result); r.readAsDataURL(file); });
      if (file.type === "image/svg+xml") { this.s.logo_data_url = dataUrl; return; }
      const img = new Image(); // shrink large photos so documents stay light
      img.onload = () => {
        const k = Math.min(1, 400 / Math.max(img.width, img.height));
        const c = Object.assign(document.createElement("canvas"), { width: Math.round(img.width * k), height: Math.round(img.height * k) });
        c.getContext("2d").drawImage(img, 0, 0, c.width, c.height);
        this.s.logo_data_url = c.toDataURL("image/png");
      };
      img.src = dataUrl;
    },
    async save() {
      const bp = M.parseRate(this.rate);
      if (bp == null || bp < 0 || bp > 10000) { this.tab = "docs"; return showErrors(this, { default_vat_rate_bp: "อัตราภาษีไม่ถูกต้อง" }); }
      const r = await submitForm(this, "/api/settings", { ...this.s, default_vat_rate_bp: bp }, { success: "บันทึกการตั้งค่าแล้ว" });
      if (r) { this.s = r; this.rate = M.rate(r.default_vat_rate_bp); return; }
      const k = Object.keys(this.fe)[0] || "";
      this.tab = k.startsWith("bank") ? "bank" : k.startsWith("doc_formats") || k.startsWith("default") ? "docs" : k ? "company" : this.tab;
    },
  }));

  // ---------- import a backup / export from the old system ----------
  Alpine.data("backupPanel", () => ({
    file: null, busy: false, result: "",
    async run() {
      if (!(await Alpine.store("ui").confirm({ title: "นำเข้าและแทนที่ข้อมูล", message: `ข้อมูลปัจจุบันทั้งหมดจะถูกลบและแทนที่ด้วยข้อมูลจากไฟล์ ${this.file.name} — ดำเนินการต่อหรือไม่?`, confirmText: "นำเข้า", danger: true }))) return;
      this.busy = true; this.result = "";
      try {
        const res = await fetch(BASE + "/api/admin/import", { method: "POST", body: this.file, headers: { "Content-Type": "application/octet-stream", "X-CSRF-Token": document.querySelector('meta[name="csrf"]')?.content || "" } });
        const j = await res.json().catch(() => ({ error: `เซิร์ฟเวอร์ตอบกลับผิดปกติ (${res.status})` }));
        if (!res.ok) throw new Error(j.error || "นำเข้าไม่สำเร็จ");
        this.result = "นำเข้าสำเร็จ: " + Object.entries(j.counts).filter(([, n]) => n).map(([k, n]) => `${k} ${n}`).join(", ") + "\nกำลังพาไปหน้าเข้าสู่ระบบ...";
        setTimeout(() => (location.href = BASE + "/login"), 2500);
      } catch (e) { this.result = ""; Alpine.store("ui").toast("error", e.message); }
      finally { this.busy = false; }
    },
  }));
});
