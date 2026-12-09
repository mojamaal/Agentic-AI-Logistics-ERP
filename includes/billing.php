<?php
/**
 * Billing engine: customer invoices from approved selling charges, receipts, credit notes,
 * supplier bills matched to the job cost sheet (with variance control), supplier payments
 * and partner (agent) debit / credit notes. Everything posts to the double-entry ledger.
 */

// ---------------------------------------------------------------------
// Customer invoices
// ---------------------------------------------------------------------
/** Approved, not-yet-invoiced selling charges on a job, grouped by currency. */
function billable_charges(int $sid): array
{
    $s = db()->prepare("SELECT c.*, cc.rev_account FROM shipment_charges c LEFT JOIN charge_codes cc ON cc.id = c.charge_code_id WHERE c.shipment_id = :s AND c.side = 'sell' AND c.status = 'approved' ORDER BY c.id");
    $s->execute([':s' => $sid]);
    return $s->fetchAll();
}

/** Create (and optionally issue) an invoice from the selected approved charges of a job (all in one currency). */
function invoice_create_from_charges(int $sid, array $chargeIds, ?string $invoiceDate = null, bool $issue = true, ?string $notes = null): int
{
    $pdo = db();
    $s = shipment_get($sid);
    if (!$s) throw new RuntimeException('Shipment not found.');
    $chargeIds = array_values(array_filter(array_map('intval', $chargeIds)));
    if (!$chargeIds) throw new RuntimeException('Select the charges to invoice.');
    $in = implode(',', $chargeIds);
    $rows = $pdo->query("SELECT c.*, cc.rev_account FROM shipment_charges c LEFT JOIN charge_codes cc ON cc.id = c.charge_code_id WHERE c.shipment_id = $sid AND c.side = 'sell' AND c.status = 'approved' AND c.id IN ($in) ORDER BY c.id")->fetchAll();
    if (count($rows) !== count($chargeIds)) throw new RuntimeException('Some selected charges are not approved or were already invoiced.');
    $ccys = array_unique(array_column($rows, 'currency'));
    if (count($ccys) > 1) throw new RuntimeException('An invoice can only contain one currency. Invoice ' . implode(' and ', $ccys) . ' charges separately.');
    $ccy = $ccys[0]; $rate = fx_rate($ccy);
    $date = $invoiceDate ?: app_today();
    $cust = $pdo->prepare('SELECT * FROM customers WHERE id = :i'); $cust->execute([':i' => $s['customer_id']]); $cust = $cust->fetch();
    $due = date('Y-m-d', strtotime($date . ' +' . (int) $cust['payment_terms_days'] . ' days'));
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $no = next_no('invoice', 'INV');
        $sub = 0; $tax = 0;
        $pdo->prepare("INSERT INTO invoices (invoice_no, customer_id, shipment_id, invoice_date, due_date, currency, exchange_rate, status, notes, branch_id, issued_by) VALUES (:n,:c,:s,:d,:du,:cu,:r,'draft',:nt,:b,:u)")
            ->execute([':n' => $no, ':c' => $s['customer_id'], ':s' => $sid, ':d' => $date, ':du' => $due, ':cu' => $ccy, ':r' => $rate, ':nt' => $notes, ':b' => $s['branch_id'], ':u' => current_user()['id'] ?? null]);
        $iid = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO invoice_lines (invoice_id, shipment_id, charge_id, description, qty, unit_price, amount, tax_rate, tax_amount, account_code) VALUES (:i,:s,:c,:d,:q,:u,:a,:tr,:ta,:ac)');
        foreach ($rows as $r) {
            $ta = round2((float) $r['amount'] * (float) $r['tax_rate'] / 100);
            $sub += (float) $r['amount']; $tax += $ta;
            $ins->execute([':i' => $iid, ':s' => $sid, ':c' => $r['id'], ':d' => $r['description'], ':q' => $r['qty'], ':u' => $r['unit_price'], ':a' => $r['amount'], ':tr' => $r['tax_rate'], ':ta' => $ta, ':ac' => $r['is_disbursement'] ? '1150' : ($r['rev_account'] ?: '4050')]);
        }
        $pdo->prepare('UPDATE invoices SET subtotal = :s, tax = :t, total = :tt WHERE id = :i')->execute([':s' => round2($sub), ':t' => round2($tax), ':tt' => round2($sub + $tax), ':i' => $iid]);
        $pdo->exec("UPDATE shipment_charges SET status = 'invoiced', invoice_id = $iid WHERE id IN ($in)");
        log_activity('invoice_create', "Invoice $no for {$s['job_no']} · " . fmt_ccy($sub + $tax, $ccy), 'invoice', $iid);
        if ($issue) invoice_issue($iid);
        if ($own) $pdo->commit();
        return $iid;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Issue a draft invoice: post to the ledger (Dr AR, Cr revenue + output tax). */
function invoice_issue(int $iid): void
{
    $pdo = db();
    $inv = $pdo->prepare('SELECT * FROM invoices WHERE id = :i'); $inv->execute([':i' => $iid]); $inv = $inv->fetch();
    if (!$inv) throw new RuntimeException('Invoice not found.');
    if ($inv['status'] !== 'draft') throw new RuntimeException('Only draft invoices can be issued.');
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $r = (float) $inv['exchange_rate'];
        $lines = $pdo->prepare('SELECT account_code, SUM(amount) a FROM invoice_lines WHERE invoice_id = :i GROUP BY account_code'); $lines->execute([':i' => $iid]);
        $jl = [['1100', round2((float) $inv['total'] * $r), 0, $inv['invoice_no']]];
        foreach ($lines->fetchAll() as $l) $jl[] = [$l['account_code'], 0, round2((float) $l['a'] * $r)];
        if ((float) $inv['tax'] > 0) $jl[] = ['2100', 0, round2((float) $inv['tax'] * $r), 'Output tax'];
        $je = post_journal($pdo, $inv['invoice_date'], 'Invoice ' . $inv['invoice_no'], 'invoice', $iid, $inv['invoice_no'], $jl);
        $pdo->prepare("UPDATE invoices SET status = 'issued' WHERE id = :i")->execute([':i' => $iid]);
        $sh = $inv['shipment_id'] ? shipment_get((int) $inv['shipment_id']) : null;
        if ($sh) {
            task_done_by_key('inv:' . $sh['id']);
            notify(null, null, (int) $inv['customer_id'], 'New invoice ' . $inv['invoice_no'], fmt_ccy($inv['total'], $inv['currency']) . ' · due ' . fmt_date($inv['due_date']), '/portal/invoices.php', 'info');
        }
        log_activity('invoice_issue', "Issued {$inv['invoice_no']} · " . fmt_ccy($inv['total'], $inv['currency']), 'invoice', $iid);
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function invoice_void(int $iid, string $reason): void
{
    $pdo = db();
    $inv = $pdo->prepare('SELECT * FROM invoices WHERE id = :i'); $inv->execute([':i' => $iid]); $inv = $inv->fetch();
    if (!$inv || $inv['status'] === 'void') throw new RuntimeException('Invoice not found or already void.');
    if ((float) $inv['paid'] > 0 || (float) $inv['credited'] > 0) throw new RuntimeException('This invoice has payments or credit notes against it — raise a credit note instead.');
    if (trim($reason) === '') throw new RuntimeException('Give a reason for voiding the invoice.');
    $pdo->beginTransaction();
    try {
        if ($inv['status'] !== 'draft') {
            $je = $pdo->prepare("SELECT id FROM journal_entries WHERE ref_type = 'invoice' AND ref_id = :i"); $je->execute([':i' => $iid]);
            foreach ($je->fetchAll(PDO::FETCH_COLUMN) as $jid) {
                $ls = $pdo->query("SELECT a.code, jl.debit, jl.credit FROM journal_lines jl JOIN accounts a ON a.id = jl.account_id WHERE jl.entry_id = $jid")->fetchAll();
                post_journal($pdo, app_today(), 'Void ' . $inv['invoice_no'], 'invoice', $iid, $inv['invoice_no'], array_map(fn($l) => [$l['code'], $l['credit'], $l['debit']], $ls));
            }
        }
        $pdo->prepare("UPDATE invoices SET status = 'void' WHERE id = :i")->execute([':i' => $iid]);
        $pdo->prepare("UPDATE shipment_charges SET status = 'approved', invoice_id = NULL WHERE invoice_id = :i")->execute([':i' => $iid]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    log_activity('invoice_void', "Voided {$inv['invoice_no']} — $reason", 'invoice', $iid, 'Status', $inv['status'], 'void', $reason);
}

function invoice_outstanding(array $inv): float { return round2((float) $inv['total'] - (float) $inv['paid'] - (float) $inv['credited']); }

// ---------------------------------------------------------------------
// Customer receipts
// ---------------------------------------------------------------------
/**
 * Record a customer payment and allocate it to invoices ($alloc: [invoice_id => amount in the INVOICE currency's terms == payment currency]).
 * The payment currency must match the invoices it settles. Any unallocated part stays as a customer advance.
 * Realised exchange difference = bank value at today's rate − AR value at the invoice rate.
 */
function payment_record(int $customerId, string $date, string $method, string $currency, float $rate, float $amount, array $alloc, ?string $reference = null, ?string $notes = null): int
{
    $pdo = db();
    if ($amount <= 0) throw new RuntimeException('Enter the amount received.');
    $alloc = array_filter(array_map('floatval', $alloc), fn($a) => $a > 0.004);
    if (array_sum($alloc) - $amount > 0.005) throw new RuntimeException('Allocated amount exceeds the amount received.');
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $no = next_no('receipt', 'RCT');
        $pdo->prepare('INSERT INTO payments (receipt_no, customer_id, pay_date, method, currency, exchange_rate, amount, allocated, reference, notes, created_by) VALUES (:n,:c,:d,:m,:cu,:r,:a,0,:ref,:nt,:u)')
            ->execute([':n' => $no, ':c' => $customerId, ':d' => $date, ':m' => $method, ':cu' => $currency, ':r' => $rate, ':a' => $amount, ':ref' => $reference, ':nt' => $notes, ':u' => current_user()['id'] ?? null]);
        $pid = (int) $pdo->lastInsertId();
        $arBase = 0.0; $allocated = 0.0;
        foreach ($alloc as $iid => $amt) {
            $inv = $pdo->prepare('SELECT * FROM invoices WHERE id = :i AND customer_id = :c FOR UPDATE'); $inv->execute([':i' => $iid, ':c' => $customerId]); $inv = $inv->fetch();
            if (!$inv || !in_array($inv['status'], ['issued', 'partial'], true)) throw new RuntimeException('Invoice #' . $iid . ' cannot receive payments.');
            if ($inv['currency'] !== $currency) throw new RuntimeException("Invoice {$inv['invoice_no']} is in {$inv['currency']}; record the receipt in {$inv['currency']}.");
            if ($amt - invoice_outstanding($inv) > 0.005) throw new RuntimeException("Allocation exceeds the balance of {$inv['invoice_no']} (" . fmt_ccy(invoice_outstanding($inv), $currency) . ').');
            $pdo->prepare('INSERT INTO payment_allocations (payment_id, invoice_id, amount) VALUES (:p,:i,:a)')->execute([':p' => $pid, ':i' => $iid, ':a' => $amt]);
            $paid = round2((float) $inv['paid'] + $amt);
            $left = round2((float) $inv['total'] - $paid - (float) $inv['credited']);
            $pdo->prepare('UPDATE invoices SET paid = :p, status = :s WHERE id = :i')->execute([':p' => $paid, ':s' => $left <= 0.004 ? 'paid' : 'partial', ':i' => $iid]);
            $arBase += round2($amt * (float) $inv['exchange_rate']); $allocated += $amt;
        }
        $pdo->prepare('UPDATE payments SET allocated = :a WHERE id = :i')->execute([':a' => $allocated, ':i' => $pid]);
        $bankBase = round2($amount * $rate);
        $advBase = round2(($amount - $allocated) * $rate);
        $fx = round2($bankBase - $arBase - $advBase);          // + gain / - loss
        $jl = [[method_account($method, $currency), $bankBase, 0, $no]];
        if ($arBase > 0) $jl[] = ['1100', 0, $arBase];
        if ($advBase > 0) $jl[] = ['2300', 0, $advBase, 'Customer advance'];
        if ($fx > 0) $jl[] = ['4910', 0, $fx, 'Realised exchange gain']; elseif ($fx < 0) $jl[] = ['6910', -$fx, 0, 'Realised exchange loss'];
        post_journal($pdo, $date, 'Receipt ' . $no, 'payment', $pid, $no, $jl);
        log_activity('payment_receive', "Receipt $no · " . fmt_ccy($amount, $currency) . ($reference ? " · $reference" : ''), 'payment', $pid);
        if ($own) $pdo->commit();
        return $pid;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Apply an unallocated customer advance (or part of it) to open invoices in the same currency. */
function payment_apply_advance(int $paymentId, array $alloc): void
{
    $pdo = db();
    $p = $pdo->prepare('SELECT * FROM payments WHERE id = :i FOR UPDATE'); $p->execute([':i' => $paymentId]); $p = $p->fetch();
    if (!$p) throw new RuntimeException('Receipt not found.');
    $alloc = array_filter(array_map('floatval', $alloc), fn($a) => $a > 0.004);
    $free = round2((float) $p['amount'] - (float) $p['allocated']);
    if (!$alloc || array_sum($alloc) - $free > 0.005) throw new RuntimeException('Nothing to apply, or the amount exceeds the unallocated balance (' . fmt_ccy($free, $p['currency']) . ').');
    $pdo->beginTransaction();
    try {
        $ar = 0.0; $adv = 0.0;
        foreach ($alloc as $iid => $amt) {
            $inv = $pdo->prepare('SELECT * FROM invoices WHERE id = :i AND customer_id = :c FOR UPDATE'); $inv->execute([':i' => $iid, ':c' => $p['customer_id']]); $inv = $inv->fetch();
            if (!$inv || !in_array($inv['status'], ['issued', 'partial'], true) || $inv['currency'] !== $p['currency']) throw new RuntimeException('Invoice #' . $iid . ' cannot receive this advance.');
            if ($amt - invoice_outstanding($inv) > 0.005) throw new RuntimeException("Amount exceeds the balance of {$inv['invoice_no']}.");
            $pdo->prepare('INSERT INTO payment_allocations (payment_id, invoice_id, amount) VALUES (:p,:i,:a)')->execute([':p' => $paymentId, ':i' => $iid, ':a' => $amt]);
            $paid = round2((float) $inv['paid'] + $amt);
            $pdo->prepare('UPDATE invoices SET paid = :p, status = :s WHERE id = :i')->execute([':p' => $paid, ':s' => round2((float) $inv['total'] - $paid - (float) $inv['credited']) <= 0.004 ? 'paid' : 'partial', ':i' => $iid]);
            $ar += round2($amt * (float) $inv['exchange_rate']); $adv += round2($amt * (float) $p['exchange_rate']);
        }
        $pdo->prepare('UPDATE payments SET allocated = allocated + :a WHERE id = :i')->execute([':a' => array_sum($alloc), ':i' => $paymentId]);
        $fx = round2($adv - $ar);
        post_journal($pdo, app_today(), 'Advance applied · ' . $p['receipt_no'], 'payment', $paymentId, $p['receipt_no'], array_filter([['2300', $adv, 0], ['1100', 0, $ar], $fx > 0 ? ['4910', 0, $fx] : null, $fx < 0 ? ['6910', -$fx, 0] : null]));
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    log_activity('payment_apply', 'Applied advance from ' . $p['receipt_no'], 'payment', $paymentId);
}

function credit_note_issue(int $invoiceId, float $amount, string $reason, ?string $date = null): int
{
    $pdo = db();
    $inv = $pdo->prepare('SELECT * FROM invoices WHERE id = :i FOR UPDATE'); $inv->execute([':i' => $invoiceId]); $inv = $inv->fetch();
    if (!$inv || !in_array($inv['status'], ['issued', 'partial', 'paid'], true)) throw new RuntimeException('Credit notes can only be raised against issued invoices.');
    if ($amount <= 0 || $amount - ((float) $inv['total'] - (float) $inv['credited']) > 0.005) throw new RuntimeException('Enter an amount up to the invoice total (' . fmt_ccy((float) $inv['total'] - (float) $inv['credited'], $inv['currency']) . ').');
    if (trim($reason) === '') throw new RuntimeException('Give the reason for the credit note.');
    $date = $date ?: app_today();
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $no = next_no('credit_note', 'CN');
        $taxPart = (float) $inv['total'] > 0 ? round2($amount * (float) $inv['tax'] / (float) $inv['total']) : 0;
        $pdo->prepare('INSERT INTO credit_notes (cn_no, customer_id, invoice_id, note_date, currency, exchange_rate, amount, tax_amount, reason, created_by) VALUES (:n,:c,:i,:d,:cu,:r,:a,:t,:rs,:u)')
            ->execute([':n' => $no, ':c' => $inv['customer_id'], ':i' => $invoiceId, ':d' => $date, ':cu' => $inv['currency'], ':r' => $inv['exchange_rate'], ':a' => $amount, ':t' => $taxPart, ':rs' => $reason, ':u' => current_user()['id'] ?? null]);
        $cid = (int) $pdo->lastInsertId();
        $credited = round2((float) $inv['credited'] + $amount);
        $left = round2((float) $inv['total'] - (float) $inv['paid'] - $credited);
        $pdo->prepare('UPDATE invoices SET credited = :c, status = :s WHERE id = :i')->execute([':c' => $credited, ':s' => $left <= 0.004 ? 'paid' : ((float) $inv['paid'] > 0 ? 'partial' : $inv['status']), ':i' => $invoiceId]);
        $r = (float) $inv['exchange_rate'];
        post_journal($pdo, $date, 'Credit note ' . $no . ' · ' . $inv['invoice_no'], 'credit_note', $cid, $no, [['4100', round2(($amount - $taxPart) * $r), 0, $reason], ['2100', round2($taxPart * $r), 0], ['1100', 0, round2($amount * $r)]]);
        log_activity('credit_note', "Credit note $no · " . fmt_ccy($amount, $inv['currency']) . " against {$inv['invoice_no']} — $reason", 'invoice', $invoiceId);
        if ($own) $pdo->commit();
        return $cid;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

// ---------------------------------------------------------------------
// Supplier bills (accounts payable) with expected-vs-billed control
// ---------------------------------------------------------------------
/**
 * Record a supplier bill. $lines: [ ['shipment_id'=>?, 'charge_id'=>?, 'charge_code_id'=>?, 'description'=>, 'amount'=>, 'tax_amount'=>?] ].
 * A line matched to a buy charge on a job is compared with the expected (estimated) amount; a variance above the
 * tolerance flags the bill and (when the rule is enabled) holds it for manager review.
 */
function bill_create(int $partnerId, ?string $supplierRef, string $billDate, ?string $dueDate, string $currency, array $lines, ?string $notes = null, ?string $filePath = null): int
{
    $pdo = db();
    $partner = $pdo->prepare('SELECT * FROM partners WHERE id = :i'); $partner->execute([':i' => $partnerId]); $partner = $partner->fetch();
    if (!$partner) throw new RuntimeException('Choose the supplier.');
    $lines = array_values(array_filter($lines, fn($l) => (float) ($l['amount'] ?? 0) > 0));
    if (!$lines) throw new RuntimeException('Add at least one bill line with an amount.');
    if ($supplierRef) {
        $dup = $pdo->prepare("SELECT bill_no FROM supplier_bills WHERE partner_id = :p AND supplier_ref = :r AND status <> 'void'"); $dup->execute([':p' => $partnerId, ':r' => $supplierRef]);
        if ($b = $dup->fetchColumn()) throw new RuntimeException("This supplier invoice number was already recorded as $b.");
    }
    $due = $dueDate ?: date('Y-m-d', strtotime($billDate . ' +' . (int) $partner['payment_terms_days'] . ' days'));
    $tolPct = (float) (approval_rule('supplier_variance')['threshold'] ?? 5);
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $no = next_no('bill', 'BILL');
        $sub = 0; $tax = 0; $variance = false; $notesV = [];
        $pdo->prepare("INSERT INTO supplier_bills (bill_no, partner_id, supplier_ref, bill_date, due_date, currency, exchange_rate, status, notes, file_path, created_by) VALUES (:n,:p,:r,:d,:du,:c,:x,'pending_review',:nt,:f,:u)")
            ->execute([':n' => $no, ':p' => $partnerId, ':r' => $supplierRef ?: null, ':d' => $billDate, ':du' => $due, ':c' => $currency, ':x' => fx_rate($currency), ':nt' => $notes, ':f' => $filePath, ':u' => current_user()['id'] ?? null]);
        $bid = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO supplier_bill_lines (bill_id, shipment_id, charge_id, charge_code_id, description, amount, expected_amount, tax_amount, account_code) VALUES (:b,:s,:c,:cc,:d,:a,:e,:t,:ac)');
        foreach ($lines as $l) {
            $amt = round2((float) $l['amount']); $exp = null; $acct = '5090'; $cc = $l['charge_code_id'] ?? null; $chg = null;
            if (!empty($l['charge_id'])) {
                $c = $pdo->prepare("SELECT c.*, cc.cost_account FROM shipment_charges c LEFT JOIN charge_codes cc ON cc.id = c.charge_code_id WHERE c.id = :i AND c.side = 'buy'"); $c->execute([':i' => $l['charge_id']]); $c = $c->fetch();
                if ($c) {
                    $chg = (int) $c['id']; $cc = $cc ?: $c['charge_code_id'];
                    if ($c['currency'] === $currency) $exp = (float) $c['amount']; else $exp = round2((float) $c['amount_base'] / max(0.000001, fx_rate($currency)));
                    $acct = $c['is_disbursement'] ? '1150' : ($c['cost_account'] ?: '5090');
                    if ($exp > 0 && $amt - $exp > max(0.5, $exp * $tolPct / 100)) { $variance = true; $notesV[] = $c['description'] . ': billed ' . fmt_ccy($amt, $currency) . ' vs expected ' . fmt_ccy($exp, $currency); }
                    elseif ($exp > 0 && $exp - $amt > max(0.5, $exp * $tolPct / 100)) { $notesV[] = $c['description'] . ': billed ' . fmt_ccy($amt, $currency) . ' below expected ' . fmt_ccy($exp, $currency); }
                }
            } elseif ($cc) { $a = $pdo->prepare('SELECT cost_account, category FROM charge_codes WHERE id = :i'); $a->execute([':i' => $cc]); if ($a = $a->fetch()) $acct = $a['category'] === 'disbursement' ? '1150' : $a['cost_account']; }
            $ta = round2((float) ($l['tax_amount'] ?? 0));
            $sub += $amt; $tax += $ta;
            $ins->execute([':b' => $bid, ':s' => $l['shipment_id'] ?: null, ':c' => $chg, ':cc' => $cc ?: null, ':d' => mb_substr((string) $l['description'], 0, 200), ':a' => $amt, ':e' => $exp, ':t' => $ta, ':ac' => $acct]);
        }
        $pdo->prepare('UPDATE supplier_bills SET subtotal = :s, tax = :t, total = :tt, variance_flag = :v WHERE id = :i')->execute([':s' => $sub, ':t' => $tax, ':tt' => round2($sub + $tax), ':v' => $variance ? 1 : 0, ':i' => $bid]);
        log_activity('bill_create', "Supplier bill $no · {$partner['name']} · " . fmt_ccy($sub + $tax, $currency) . ($supplierRef ? " · ref $supplierRef" : ''), 'supplier_bill', $bid);
        $rule = approval_rule('supplier_variance');
        if ($variance && $rule && $rule['enabled']) {
            approval_request('supplier_variance', 'supplier_bill', $bid, "Supplier bill $no differs from expected cost", implode('; ', array_slice($notesV, 0, 3)), '/finance/bill_view.php?id=' . $bid);
        } else {
            bill_approve($bid, true);
        }
        if ($own) $pdo->commit();
        return $bid;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Approve a bill: post Dr costs / Cr AP and confirm the matched job costs (actual amounts). */
function bill_approve(int $bid, bool $auto = false): void
{
    $pdo = db();
    $b = $pdo->prepare('SELECT b.*, p.name AS partner_name FROM supplier_bills b JOIN partners p ON p.id = b.partner_id WHERE b.id = :i'); $b->execute([':i' => $bid]); $b = $b->fetch();
    if (!$b) throw new RuntimeException('Bill not found.');
    if (!in_array($b['status'], ['pending_review', 'disputed'], true)) throw new RuntimeException('This bill is already approved.');
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $r = (float) $b['exchange_rate'];
        $ls = $pdo->prepare('SELECT * FROM supplier_bill_lines WHERE bill_id = :i'); $ls->execute([':i' => $bid]); $ls = $ls->fetchAll();
        $byAcct = []; $inputTax = 0.0;
        foreach ($ls as $l) {
            $byAcct[$l['account_code']] = ($byAcct[$l['account_code']] ?? 0) + round2((float) $l['amount'] * $r);
            $inputTax += round2((float) $l['tax_amount'] * $r);
            if ($l['charge_id']) {
                $pdo->prepare("UPDATE shipment_charges SET actual_amount = :a, actual_base = :ab, status = 'billed', bill_id = :b, partner_id = COALESCE(partner_id, :p) WHERE id = :c")
                    ->execute([':a' => $l['amount'], ':ab' => round2((float) $l['amount'] * $r), ':b' => $bid, ':p' => $b['partner_id'], ':c' => $l['charge_id']]);
            } elseif ($l['shipment_id']) {
                // an unplanned cost billed by the supplier becomes a (billed) buy charge on the job
                $pdo->prepare("INSERT INTO shipment_charges (shipment_id, side, charge_code_id, description, partner_id, qty, unit_price, currency, exchange_rate, amount, amount_base, actual_amount, actual_base, status, bill_id, is_disbursement, source, created_by)
                    VALUES (:s,'buy',:cc,:d,:p,1,:a,:cu,:r,:a2,:ab,:a3,:ab2,'billed',:b,:di,'manual',:u)")
                    ->execute([':s' => $l['shipment_id'], ':cc' => $l['charge_code_id'], ':d' => $l['description'], ':p' => $b['partner_id'], ':a' => $l['amount'], ':cu' => $b['currency'], ':r' => $r, ':a2' => $l['amount'], ':ab' => round2((float) $l['amount'] * $r),
                        ':a3' => $l['amount'], ':ab2' => round2((float) $l['amount'] * $r), ':b' => $bid, ':di' => $l['account_code'] === '1150' ? 1 : 0, ':u' => current_user()['id'] ?? null]);
            }
        }
        $jl = [];
        foreach ($byAcct as $code => $amt) $jl[] = [$code, $amt, 0, $b['partner_name']];
        if ($inputTax > 0) $jl[] = ['1210', $inputTax, 0, 'Input tax'];
        $jl[] = ['2000', 0, round2((float) $b['total'] * $r), $b['bill_no']];
        post_journal($pdo, $b['bill_date'], 'Supplier bill ' . $b['bill_no'] . ' · ' . $b['partner_name'], 'supplier_bill', $bid, $b['bill_no'], $jl);
        $pdo->prepare("UPDATE supplier_bills SET status = 'approved', approved_by = :u WHERE id = :i")->execute([':u' => current_user()['id'] ?? null, ':i' => $bid]);
        log_activity('bill_approve', $b['bill_no'] . ($auto ? ' posted (within expected cost)' : ' approved') . ' · ' . fmt_ccy($b['total'], $b['currency']), 'supplier_bill', $bid);
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function bill_outstanding(array $b): float { return round2((float) $b['total'] - (float) $b['paid']); }

/** Pay supplier bills ($alloc [bill_id => amount in bill currency]). FX difference is booked to gain/loss. */
function supplier_payment_record(int $partnerId, string $date, string $method, string $currency, float $rate, float $amount, array $alloc, ?string $reference = null, ?string $notes = null): int
{
    $pdo = db();
    $alloc = array_filter(array_map('floatval', $alloc), fn($a) => $a > 0.004);
    if ($amount <= 0 || !$alloc) throw new RuntimeException('Choose the bills to pay and enter the amounts.');
    if (abs(array_sum($alloc) - $amount) > 0.005) throw new RuntimeException('The amounts allocated to bills must equal the payment amount.');
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $no = next_no('supplier_payment', 'PAY');
        $pdo->prepare('INSERT INTO supplier_payments (pay_no, partner_id, pay_date, method, currency, exchange_rate, amount, reference, notes, created_by) VALUES (:n,:p,:d,:m,:c,:r,:a,:ref,:nt,:u)')
            ->execute([':n' => $no, ':p' => $partnerId, ':d' => $date, ':m' => $method, ':c' => $currency, ':r' => $rate, ':a' => $amount, ':ref' => $reference, ':nt' => $notes, ':u' => current_user()['id'] ?? null]);
        $pid = (int) $pdo->lastInsertId();
        $apBase = 0.0;
        foreach ($alloc as $bid => $amt) {
            $b = $pdo->prepare('SELECT * FROM supplier_bills WHERE id = :i AND partner_id = :p FOR UPDATE'); $b->execute([':i' => $bid, ':p' => $partnerId]); $b = $b->fetch();
            if (!$b || !in_array($b['status'], ['approved', 'partial'], true)) throw new RuntimeException('Bill #' . $bid . ' is not approved for payment.');
            if ($b['currency'] !== $currency) throw new RuntimeException("Bill {$b['bill_no']} is in {$b['currency']}.");
            if ($amt - bill_outstanding($b) > 0.005) throw new RuntimeException("Amount exceeds the balance of {$b['bill_no']}.");
            $pdo->prepare('INSERT INTO supplier_payment_allocations (payment_id, bill_id, amount) VALUES (:p,:b,:a)')->execute([':p' => $pid, ':b' => $bid, ':a' => $amt]);
            $paid = round2((float) $b['paid'] + $amt);
            $pdo->prepare('UPDATE supplier_bills SET paid = :p, status = :s WHERE id = :i')->execute([':p' => $paid, ':s' => round2((float) $b['total'] - $paid) <= 0.004 ? 'paid' : 'partial', ':i' => $bid]);
            $apBase += round2($amt * (float) $b['exchange_rate']);
        }
        $bankBase = round2($amount * $rate);
        $fx = round2($apBase - $bankBase);   // paid less than booked = gain
        $jl = [['2000', $apBase, 0, $no], [method_account($method, $currency), 0, $bankBase]];
        if ($fx > 0) $jl[] = ['4910', 0, $fx, 'Realised exchange gain']; elseif ($fx < 0) $jl[] = ['6910', -$fx, 0, 'Realised exchange loss'];
        post_journal($pdo, $date, 'Supplier payment ' . $no, 'supplier_payment', $pid, $no, $jl);
        log_activity('supplier_payment', "Payment $no · " . fmt_ccy($amount, $currency) . ($reference ? " · $reference" : ''), 'supplier_payment', $pid);
        if ($own) $pdo->commit();
        return $pid;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Partner (agent) debit / credit note. debit = the partner owes us (reduces what we owe); credit = we owe the partner. */
function partner_note_issue(int $partnerId, string $kind, float $amount, string $currency, string $reason, ?int $shipmentId = null, ?string $date = null): int
{
    $pdo = db();
    if ($amount <= 0) throw new RuntimeException('Enter the amount.');
    if (trim($reason) === '') throw new RuntimeException('Give the reason / description.');
    $date = $date ?: app_today(); $r = fx_rate($currency); $base = round2($amount * $r);
    $own = !$pdo->inTransaction() ? $pdo->beginTransaction() : false;
    try {
        $no = next_no($kind === 'debit' ? 'debit_note' : 'credit_note_p', $kind === 'debit' ? 'DN' : 'PCN');
        $pdo->prepare('INSERT INTO partner_notes (note_no, partner_id, shipment_id, kind, note_date, currency, exchange_rate, amount, reason, created_by) VALUES (:n,:p,:s,:k,:d,:c,:r,:a,:rs,:u)')
            ->execute([':n' => $no, ':p' => $partnerId, ':s' => $shipmentId, ':k' => $kind, ':d' => $date, ':c' => $currency, ':r' => $r, ':a' => $amount, ':rs' => $reason, ':u' => current_user()['id'] ?? null]);
        $nid = (int) $pdo->lastInsertId();
        $jl = $kind === 'debit' ? [['2000', $base, 0, $reason], ['5050', 0, $base]] : [['5050', $base, 0, $reason], ['2000', 0, $base]];
        post_journal($pdo, $date, ($kind === 'debit' ? 'Debit note ' : 'Credit note ') . $no, 'partner_note', $nid, $no, $jl);
        log_activity('partner_note', "$no · " . strtoupper($kind) . ' note ' . fmt_ccy($amount, $currency) . " — $reason", 'partner', $partnerId);
        if ($own) $pdo->commit();
        return $nid;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Net position with a partner in base currency: positive = we owe them. */
function partner_balance(int $partnerId): array
{
    $pdo = db();
    $q = fn(string $sql) => (function () use ($pdo, $sql, $partnerId) { $s = $pdo->prepare($sql); $s->execute([':p' => $partnerId]); return round2((float) $s->fetchColumn()); })();
    $bills = $q("SELECT COALESCE(SUM((total - paid) * exchange_rate),0) FROM supplier_bills WHERE partner_id = :p AND status IN ('approved','partial')");
    $pending = $q("SELECT COALESCE(SUM(total * exchange_rate),0) FROM supplier_bills WHERE partner_id = :p AND status IN ('pending_review','disputed')");
    $debit = $q("SELECT COALESCE(SUM(amount * exchange_rate),0) FROM partner_notes WHERE partner_id = :p AND kind = 'debit' AND status <> 'void'");
    $credit = $q("SELECT COALESCE(SUM(amount * exchange_rate),0) FROM partner_notes WHERE partner_id = :p AND kind = 'credit' AND status <> 'void'");
    return ['bills' => $bills, 'pending' => $pending, 'debit' => $debit, 'credit' => $credit, 'net_payable' => round2($bills - $debit + $credit)];
}
