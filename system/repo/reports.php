<?php
declare(strict_types=1);

/**
 * Output VAT rows: issued tax invoices, plus credit notes (−) and debit notes (+) issued
 * against a tax invoice. Cancelled ones stay listed with zero amounts (Revenue Dept. format).
 */
function sales_tax_rows_sql(): string
{
    return "SELECT d.id, d.doc_type, d.doc_no, d.issue_date, d.cust_name, d.cust_tax_id, d.cust_branch, d.status, d.reason,
              src.doc_no AS source_no, src.issue_date AS source_date,
              CAST(CASE WHEN d.status = 'void' THEN 0 WHEN d.doc_type = 'CN' THEN -d.vat_base ELSE d.vat_base END AS SIGNED) AS vat_base,
              CAST(CASE WHEN d.status = 'void' THEN 0 WHEN d.doc_type = 'CN' THEN -d.vat ELSE d.vat END AS SIGNED) AS vat
            FROM documents d LEFT JOIN documents src ON src.id = d.source_id
            WHERE d.status <> 'draft' AND (d.doc_type = 'TX' OR (d.doc_type IN ('CN','DN') AND src.doc_type = 'TX'))";
}

function tax_report(string $period): array
{
    $sales = all('SELECT * FROM (' . sales_tax_rows_sql() . ") r WHERE DATE_FORMAT(r.issue_date, '%Y-%m') = ? ORDER BY r.issue_date, r.doc_no", [$period]);
    $purchases = all('SELECT id, doc_no, tax_invoice_no, tax_invoice_date, vendor_name, vendor_tax_id, vendor_branch, vat_base, vat, description
                      FROM purchases WHERE claimable = 1 AND tax_period = ? ORDER BY tax_invoice_date, id', [$period]);
    $non = one('SELECT COUNT(*) AS n, CAST(COALESCE(SUM(vat), 0) AS SIGNED) AS vat FROM purchases WHERE claimable = 0 AND tax_period = ?', [$period]);
    $sb = array_sum(array_column($sales, 'vat_base'));
    $sv = array_sum(array_column($sales, 'vat'));
    $pv = array_sum(array_column($purchases, 'vat'));
    $notes = array_filter($sales, fn($r) => $r['doc_type'] !== 'TX' && $r['status'] !== 'void');
    return ['period' => $period, 'sales' => $sales, 'purchases' => $purchases, 'summary' => [
        'sales_base' => $sb, 'output_vat' => $sv, 'purchase_base' => array_sum(array_column($purchases, 'vat_base')), 'input_vat' => $pv, 'net' => $sv - $pv,
        'credit_notes' => array_sum(array_map(fn($r) => (int)$r['vat'], array_filter($notes, fn($r) => $r['doc_type'] === 'CN'))),
        'debit_notes' => array_sum(array_map(fn($r) => (int)$r['vat'], array_filter($notes, fn($r) => $r['doc_type'] === 'DN'))),
        'non_claimable_count' => (int)$non['n'], 'non_claimable_vat' => (int)$non['vat'],
    ]];
}

/** Output / input VAT per month of a year (ภ.พ.30 overview). */
function tax_year(int $year): array
{
    $out = [];
    for ($m = 1; $m <= 12; $m++) $out[sprintf('%04d-%02d', $year, $m)] = ['sales_base' => 0, 'output_vat' => 0, 'input_vat' => 0];
    foreach (all("SELECT DATE_FORMAT(r.issue_date, '%Y-%m') AS p, SUM(r.vat_base) AS b, SUM(r.vat) AS v FROM (" . sales_tax_rows_sql() . ') r WHERE YEAR(r.issue_date) = ? GROUP BY p', [$year]) as $r)
        if (isset($out[$r['p']])) { $out[$r['p']]['sales_base'] = (int)$r['b']; $out[$r['p']]['output_vat'] = (int)$r['v']; }
    foreach (all('SELECT tax_period AS p, SUM(vat) AS v FROM purchases WHERE claimable = 1 AND tax_period LIKE ? GROUP BY tax_period', ["$year-%"]) as $r)
        if (isset($out[$r['p']])) $out[$r['p']]['input_vat'] = (int)$r['v'];
    $rows = [];
    foreach ($out as $p => $r) $rows[] = ['period' => $p] + $r + ['net' => $r['output_vat'] - $r['input_vat']];
    return $rows;
}

/** VAT invoices without a tax invoice yet; paid ones first (services: tax point is payment). */
function pending_tax_invoices(): array
{
    return all('SELECT x.id, x.doc_no, x.issue_date, x.cust_name, x.vat_base, x.vat, x.total, x.paid, x.net_due, x.pay_status,
                  (SELECT MAX(paid_at) FROM payments p WHERE p.document_id = x.id) AS last_paid
                FROM (' . doc_select_sql() . ") x
                WHERE x.doc_type = 'IV' AND x.is_sale_root = 1 AND x.status NOT IN ('draft','void') AND x.vat > 0
                  AND NOT EXISTS (SELECT 1 FROM documents t WHERE t.source_id = x.id AND t.doc_type = 'TX' AND t.status <> 'void')
                ORDER BY (x.paid > 0) DESC, x.issue_date");
}

/** Detailed sales report for a date range (sales roots, credit notes −, debit notes +). */
function sales_report(string $from, string $to, ?int $customerId, ?int $productId): array
{
    $scopeArgs = [$from, $to, $customerId, $customerId, $productId, $productId];
    $scope = "SELECT x.id, x.doc_type, x.doc_no, x.issue_date, x.customer_id, x.cust_name, x.pay_status, x.subtotal, x.deposit,
                x.vat_base * x.sgn AS vat_base, x.vat * x.sgn AS vat, x.total * x.sgn AS total, x.sgn,
                CASE WHEN x.is_sale_root = 1 THEN GREATEST(x.net_due - x.paid, 0) ELSE 0 END AS outstanding,
                CASE WHEN x.is_sale_root = 1 THEN x.paid ELSE 0 END AS paid_root
              FROM (SELECT y.*, CASE WHEN y.doc_type = 'CN' THEN -1 ELSE 1 END AS sgn FROM (" . doc_select_sql() . ") y) x
              WHERE (x.is_sale_root = 1 OR x.doc_type IN ('CN','DN')) AND x.status NOT IN ('void','draft') AND x.issue_date BETWEEN ? AND ?
                AND (? IS NULL OR x.customer_id = ?)
                AND (? IS NULL OR EXISTS (SELECT 1 FROM document_items i WHERE i.document_id = x.id AND i.product_id = ?))";
    $cost = "(SELECT COALESCE(ROUND(SUM(-l.qty * l.unit_cost)), 0) FROM stock_lines l JOIN stock_txns t ON t.id = l.txn_id WHERE t.document_id = s.id AND t.kind = 'issue' AND t.status = 'posted')";
    $docs = all("SELECT s.*, s.paid_root AS paid, CAST($cost AS SIGNED) AS cost FROM ($scope) s ORDER BY s.issue_date, s.id", $scopeArgs);
    $products = all("SELECT i.product_id, COALESCE(p.name, i.description) AS name, COALESCE(p.code, '') AS code, COALESCE(p.category, '') AS category, MAX(i.unit) AS unit,
            SUM(i.qty * s.sgn) AS qty, CAST(SUM(i.amount * s.sgn) AS SIGNED) AS gross,
            CAST(COALESCE(SUM(ROUND(i.amount * s.vat_base / NULLIF(s.subtotal, 0))), 0) AS SIGNED) AS net, COUNT(DISTINCT s.id) AS docs,
            CAST(COALESCE(SUM((SELECT ROUND(SUM(-l.qty * l.unit_cost)) FROM stock_lines l JOIN stock_txns t ON t.id = l.txn_id WHERE l.doc_item_id = i.id AND t.status = 'posted')), 0) AS SIGNED) AS cost
          FROM ($scope) s JOIN document_items i ON i.document_id = s.id LEFT JOIN products p ON p.id = i.product_id
          WHERE (? IS NULL OR i.product_id = ?)
          GROUP BY i.product_id, COALESCE(p.name, i.description), COALESCE(p.code, ''), COALESCE(p.category, '') ORDER BY net DESC", [...$scopeArgs, $productId, $productId]);
    foreach ($products as &$p) $p['qty_milli'] = dec_to_milli($p['qty']);
    unset($p);
    $customers = all("SELECT s.customer_id, s.cust_name AS name, COUNT(*) AS docs, CAST(SUM(s.vat_base) AS SIGNED) AS net, CAST(SUM(s.vat) AS SIGNED) AS vat,
            CAST(SUM(s.total) AS SIGNED) AS total, CAST(SUM(s.paid_root) AS SIGNED) AS paid, CAST(SUM(s.outstanding) AS SIGNED) AS outstanding, CAST(SUM($cost) AS SIGNED) AS cost
          FROM ($scope) s GROUP BY s.customer_id, s.cust_name ORDER BY net DESC", $scopeArgs);
    $materials = all("SELECT p.id AS product_id, p.code, p.name, p.unit, SUM(-l.qty) AS qty, CAST(ROUND(SUM(-l.qty * l.unit_cost)) AS SIGNED) AS cost,
            SUM(CASE WHEN t.auto = 1 THEN -l.qty ELSE 0 END) AS auto_qty
          FROM stock_lines l JOIN stock_txns t ON t.id = l.txn_id AND t.status = 'posted' AND t.kind = 'issue' JOIN products p ON p.id = l.product_id
          WHERE t.txn_date BETWEEN ? AND ? AND (? IS NULL OR t.document_id IN (SELECT id FROM documents WHERE customer_id = ?))
          GROUP BY p.id, p.code, p.name, p.unit ORDER BY cost DESC", [$from, $to, $customerId, $customerId]);
    foreach ($materials as &$m) { $m['qty_milli'] = dec_to_milli($m['qty']); $m['auto_milli'] = dec_to_milli($m['auto_qty']); }
    unset($m);
    // daily for ≤ 62 days, otherwise monthly — every period listed so the chart's time axis stays even
    $daily = (strtotime($to) - strtotime($from)) / 86400 <= 62;
    $trend = [];
    $cur = new DateTimeImmutable($daily ? $from : substr($from, 0, 7) . '-01');
    $end = new DateTimeImmutable($to);
    while ($cur <= $end) { $trend[$cur->format($daily ? 'Y-m-d' : 'Y-m')] = ['docs' => 0, 'net' => 0, 'vat' => 0, 'total' => 0, 'cost' => 0]; $cur = $cur->modify($daily ? '+1 day' : '+1 month'); }
    $rows = [];
    foreach ($docs as $d) {
        $k = $daily ? $d['issue_date'] : substr($d['issue_date'], 0, 7);
        if (!isset($trend[$k])) continue;
        $trend[$k]['docs'] += is_note($d['doc_type']) ? 0 : 1;
        foreach (['net' => 'vat_base', 'vat' => 'vat', 'total' => 'total', 'cost' => 'cost'] as $a => $b) $trend[$k][$a] += (int)$d[$b];
    }
    foreach ($trend as $p => $r) $rows[] = ['period' => $p] + $r;
    $sales = array_filter($docs, fn($d) => !is_note($d['doc_type']));
    $net = array_sum(array_column($docs, 'vat_base'));
    $costSum = array_sum(array_column($docs, 'cost'));
    $total = array_sum(array_column($docs, 'total'));
    return ['bucket' => $daily ? 'day' : 'month', 'documents' => $docs, 'products' => $products, 'customers' => $customers, 'materials' => $materials, 'trend' => $rows,
        'summary' => ['docs' => count($sales), 'notes' => count($docs) - count($sales), 'customers' => count(array_unique(array_map(fn($d) => $d['customer_id'] ?? 'n:' . $d['cust_name'], $docs))),
            'net' => $net, 'vat' => array_sum(array_column($docs, 'vat')), 'total' => $total, 'paid' => array_sum(array_column($docs, 'paid')),
            'outstanding' => array_sum(array_column($docs, 'outstanding')), 'cost' => $costSum, 'profit' => $net - $costSum,
            'docs_without_cost' => count(array_filter($sales, fn($d) => (int)$d['cost'] === 0)), 'avg_per_doc' => count($sales) ? intdiv($total, count($sales)) : 0]];
}

function dashboard(int $year, ?int $month): array
{
    $from = $month ? sprintf('%04d-%02d-01', $year, $month) : "$year-01-01";
    $to = $month ? date('Y-m-d', strtotime("$from +1 month")) : ($year + 1) . '-01-01';
    $sales = "(is_sale_root = 1 OR doc_type IN ('CN','DN')) AND status NOT IN ('void','draft')";
    $sgn = "CASE WHEN doc_type = 'CN' THEN -1 ELSE 1 END";
    $k = one("SELECT CAST(COALESCE(SUM(total * $sgn), 0) AS SIGNED) AS sales, SUM(is_sale_root) AS sales_count, CAST(COALESCE(SUM(vat * $sgn), 0) AS SIGNED) AS vat
              FROM documents WHERE $sales AND issue_date >= ? AND issue_date < ?", [$from, $to]);
    $p = one('SELECT CAST(COALESCE(SUM(amount), 0) AS SIGNED) AS received, COUNT(*) AS received_count FROM payments WHERE paid_at >= ? AND paid_at < ?', [$from, $to]);
    $o = one("SELECT CAST(COALESCE(SUM(x.net_due - x.paid), 0) AS SIGNED) AS outstanding, COUNT(*) AS outstanding_count,
              CAST(COALESCE(SUM(CASE WHEN x.pay_status = 'overdue' THEN x.net_due - x.paid END), 0) AS SIGNED) AS overdue, SUM(x.pay_status = 'overdue') AS overdue_count
              FROM (" . doc_select_sql() . ") x WHERE x.pay_status IN ('unpaid','partial','overdue') AND x.doc_type <> 'QT'");
    $monthly = array_fill(1, 12, ['sales' => 0, 'received' => 0]);
    foreach (all("SELECT MONTH(issue_date) AS m, SUM(total * $sgn) AS s FROM documents WHERE $sales AND YEAR(issue_date) = ? GROUP BY m", [$year]) as $r) $monthly[(int)$r['m']]['sales'] = (int)$r['s'];
    foreach (all('SELECT MONTH(paid_at) AS m, SUM(amount) AS s FROM payments WHERE YEAR(paid_at) = ? GROUP BY m', [$year]) as $r) $monthly[(int)$r['m']]['received'] = (int)$r['s'];
    $quotes = one("SELECT COUNT(*) AS n, CAST(COALESCE(SUM(total), 0) AS SIGNED) AS total FROM documents WHERE doc_type = 'QT' AND status = 'issued'");
    return [
        'sales' => (int)$k['sales'], 'sales_count' => (int)$k['sales_count'], 'vat' => (int)$k['vat'], 'received' => (int)$p['received'], 'received_count' => (int)$p['received_count'],
        'outstanding' => (int)$o['outstanding'], 'outstanding_count' => (int)$o['outstanding_count'], 'overdue' => (int)$o['overdue'], 'overdue_count' => (int)$o['overdue_count'],
        'pending_quotes' => (int)$quotes['n'], 'pending_quotes_total' => (int)$quotes['total'], 'monthly' => $monthly,
        'recent' => all('SELECT x.* FROM (' . doc_select_sql() . ') x ORDER BY x.created_at DESC, x.id DESC LIMIT 8'),
        'receivables' => all('SELECT x.* FROM (' . doc_select_sql() . ") x WHERE x.pay_status IN ('unpaid','partial','overdue') AND x.doc_type <> 'QT' ORDER BY x.due_date IS NULL, x.due_date, x.issue_date LIMIT 8"),
        'stock_alert' => low_stock(),
    ];
}
