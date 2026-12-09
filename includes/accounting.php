<?php
/**
 * Double-entry accounting engine (base currency = LKR).
 *
 *   Customer invoice       Dr Accounts Receivable          Cr Freight/Service Revenue, Cr Output VAT, Cr Disbursements recovered
 *   Customer receipt       Dr Bank / Cash                  Cr Accounts Receivable (+/- FX gain/loss, Cr Customer advances)
 *   Credit note            Dr Revenue adjustments, VAT     Cr Accounts Receivable
 *   Supplier bill          Dr Direct job costs, Input VAT, Disbursements paid on behalf   Cr Accounts Payable
 *   Supplier payment       Dr Accounts Payable             Cr Bank / Cash (+/- FX gain/loss)
 *   Expense                Dr Expense account              Cr Bank / Cash
 *   Depreciation           Dr Depreciation expense         Cr Accumulated depreciation
 */

function acct_id(string $code): int
{
    static $cache = [];
    if (!isset($cache[$code])) {
        $s = db()->prepare('SELECT id FROM accounts WHERE code = :c');
        $s->execute([':c' => $code]);
        $id = $s->fetchColumn();
        if (!$id) throw new RuntimeException("Account $code is missing from the chart of accounts.");
        $cache[$code] = (int) $id;
    }
    return $cache[$code];
}

/** GL account a payment method settles into, by currency (cash → 1000; USD bank → 1020; otherwise 1010). */
function method_account(string $method, string $currency = 'LKR'): string
{
    if ($method === 'cash') return '1000';
    return $currency === 'USD' ? '1020' : '1010';
}

/**
 * Post a balanced journal entry. $lines = [ [accountCode, debit, credit, memo?], ... ].
 * Must run inside the caller's transaction. Returns the entry id (or null when all lines are zero).
 */
function post_journal(PDO $pdo, string $date, string $description, ?string $refType, ?int $refId, ?string $refNo, array $lines): ?int
{
    $dr = 0.0; $cr = 0.0; $clean = [];
    foreach ($lines as $l) {
        $d = round2((float) ($l[1] ?? 0)); $c = round2((float) ($l[2] ?? 0));
        if ($d < 0 || $c < 0) { throw new RuntimeException('Journal amounts cannot be negative.'); }
        if ($d == 0.0 && $c == 0.0) continue;
        $dr += $d; $cr += $c;
        $clean[] = [$l[0], $d, $c, $l[3] ?? null];
    }
    if (!$clean) return null;
    if (abs($dr - $cr) > 0.011) {
        throw new RuntimeException(sprintf('Unbalanced journal for %s (Dr %.2f / Cr %.2f).', $description, $dr, $cr));
    }
    // absorb sub-cent rounding into the largest line so the entry balances exactly
    if (abs($dr - $cr) > 0.0001) {
        $diff = round2($dr - $cr);
        usort($clean, fn($a, $b) => max($b[1], $b[2]) <=> max($a[1], $a[2]));
        if ($diff > 0) $clean[0][2] += $diff; else $clean[0][1] += -$diff;
        usort($clean, fn($a, $b) => 0);
    }
    $no = next_no('journal', 'JV');
    $pdo->prepare('INSERT INTO journal_entries (je_no, entry_date, description, ref_type, ref_id, ref_no, created_by) VALUES (:n,:d,:ds,:rt,:ri,:rn,:u)')
        ->execute([':n' => $no, ':d' => $date, ':ds' => mb_substr($description, 0, 255), ':rt' => $refType, ':ri' => $refId, ':rn' => $refNo, ':u' => current_user()['id'] ?? null]);
    $id = (int) $pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO journal_lines (entry_id, account_id, debit, credit, memo) VALUES (:e,:a,:d,:c,:m)');
    foreach ($clean as [$code, $d, $c, $memo]) {
        $ins->execute([':e' => $id, ':a' => acct_id($code), ':d' => $d, ':c' => $c, ':m' => $memo]);
    }
    return $id;
}

function is_debit_nature(string $type): bool { return in_array($type, ['asset', 'expense', 'cogs'], true); }

/** Balance in the account's natural direction (assets/expenses: Dr-Cr, others: Cr-Dr). */
function account_balance(string $code, ?string $from = null, ?string $to = null): float
{
    $sql = 'SELECT a.type, COALESCE(SUM(jl.debit),0) d, COALESCE(SUM(jl.credit),0) c
            FROM accounts a LEFT JOIN journal_lines jl ON jl.account_id = a.id
            LEFT JOIN journal_entries je ON je.id = jl.entry_id
            WHERE a.code = :c' . ($from ? ' AND je.entry_date >= :f' : '') . ($to ? ' AND je.entry_date <= :t' : '') . ' GROUP BY a.id';
    $p = [':c' => $code];
    if ($from) $p[':f'] = $from;
    if ($to) $p[':t'] = $to;
    $s = db()->prepare($sql);
    $s->execute($p);
    $r = $s->fetch();
    if (!$r) return 0.0;
    return is_debit_nature($r['type']) ? (float) $r['d'] - (float) $r['c'] : (float) $r['c'] - (float) $r['d'];
}

/** Natural-direction balances for all accounts in a period. [code => [id,code,name,type,debit,credit,balance]] */
function account_balances(?string $from = null, ?string $to = null): array
{
    $cond = ($from ? ' AND je.entry_date >= :f' : '') . ($to ? ' AND je.entry_date <= :t' : '');
    $p = [];
    if ($from) $p[':f'] = $from;
    if ($to) $p[':t'] = $to;
    $s = db()->prepare("SELECT a.id, a.code, a.name, a.type, COALESCE(SUM(x.debit),0) AS debit, COALESCE(SUM(x.credit),0) AS credit
        FROM accounts a LEFT JOIN (SELECT jl.account_id, jl.debit, jl.credit FROM journal_lines jl JOIN journal_entries je ON je.id = jl.entry_id WHERE 1=1 $cond) x ON x.account_id = a.id
        GROUP BY a.id ORDER BY a.code");
    $s->execute($p);
    $out = [];
    foreach ($s->fetchAll() as $r) {
        $r['balance'] = is_debit_nature($r['type']) ? (float) $r['debit'] - (float) $r['credit'] : (float) $r['credit'] - (float) $r['debit'];
        $out[$r['code']] = $r;
    }
    return $out;
}

/** Profit & loss from the general ledger for a period. */
function gl_pnl(string $from, string $to): array
{
    $b = account_balances($from, $to);
    $rev = []; $cogs = []; $opex = []; $other = [];
    $revT = $cogsT = $opexT = $otherT = 0.0;
    foreach ($b as $code => $r) {
        $code = (string) $code;
        if (abs($r['balance']) < 0.005) continue;
        if ($r['type'] === 'revenue') { if (in_array($code, ['4900', '4910'], true)) { $other[] = $r; $otherT += $r['balance']; } else { $rev[] = $r; $revT += $r['balance']; } }
        elseif ($r['type'] === 'cogs') { $cogs[] = $r; $cogsT += $r['balance']; }
        elseif ($r['type'] === 'expense') { if ($code === '6910') { $other[] = ['balance' => -$r['balance']] + $r; $otherT -= $r['balance']; } else { $opex[] = $r; $opexT += $r['balance']; } }
    }
    $gross = $revT - $cogsT;
    $net = $gross + $otherT - $opexT;
    return ['revenue' => $revT, 'revenue_lines' => $rev, 'cogs' => $cogsT, 'cogs_lines' => $cogs, 'gross_profit' => $gross, 'gross_margin' => $revT > 0 ? $gross / $revT * 100 : 0,
        'other_income' => $otherT, 'other_lines' => $other, 'opex' => $opex, 'opex_total' => $opexT, 'net_profit' => $net, 'net_margin' => $revT > 0 ? $net / $revT * 100 : 0];
}

/** Position of the cash and bank accounts (all currencies, in base currency). */
function cash_position(): array
{
    return ['cash' => account_balance('1000'), 'bank' => account_balance('1010') + account_balance('1020')];
}

function bank_account_codes(): array { return ['1000' => 'Cash on hand', '1010' => 'Bank – LKR', '1020' => 'Bank – USD']; }

/** Direct-method cash flow: movements through cash/bank accounts grouped by what caused them. */
function cash_flow(string $from, string $to): array
{
    $codes = "'1000','1010','1020'";
    $open = (float) db()->query("SELECT COALESCE(SUM(jl.debit - jl.credit),0) FROM journal_lines jl JOIN journal_entries je ON je.id = jl.entry_id JOIN accounts a ON a.id = jl.account_id WHERE a.code IN ($codes) AND je.entry_date < " . db()->quote($from))->fetchColumn();
    $s = db()->prepare("SELECT COALESCE(je.ref_type,'other') AS rt, COALESCE(SUM(jl.debit - jl.credit),0) AS net FROM journal_lines jl JOIN journal_entries je ON je.id = jl.entry_id JOIN accounts a ON a.id = jl.account_id
        WHERE a.code IN ($codes) AND je.entry_date BETWEEN :f AND :t GROUP BY rt");
    $s->execute([':f' => $from, ':t' => $to]);
    $by = array_column($s->fetchAll(), 'net', 'rt');
    $g = fn(string ...$k) => array_sum(array_map(fn($x) => (float) ($by[$x] ?? 0), $k));
    $operating = ['Receipts from customers' => $g('payment'), 'Payments to suppliers & agents' => $g('supplier_payment'), 'Operating expenses paid' => $g('expense'), 'Other operating movements' => $g('other', 'journal', 'depreciation')];
    $investing = ['Purchase of fixed assets' => $g('asset_purchase')];
    $financing = ['Owner capital / drawings' => $g('fund_transfer')];
    $net = array_sum($operating) + array_sum($investing) + array_sum($financing);
    $known = ['payment', 'supplier_payment', 'expense', 'other', 'journal', 'depreciation', 'asset_purchase', 'fund_transfer'];
    $unclassified = 0.0; foreach ($by as $k => $v) if (!in_array($k, $known, true)) $unclassified += (float) $v;
    if (abs($unclassified) > 0.005) { $operating['Other operating movements'] += $unclassified; $net += $unclassified; }
    return ['opening' => $open, 'operating' => $operating, 'investing' => $investing, 'financing' => $financing, 'net' => $net, 'closing' => $open + $net];
}

/** Statement lines for an account code between dates (running balance). */
function ledger_lines(string $code, ?string $from, ?string $to): array
{
    $acc = db()->prepare('SELECT * FROM accounts WHERE code = :c'); $acc->execute([':c' => $code]); $a = $acc->fetch();
    if (!$a) return ['account' => null, 'opening' => 0, 'lines' => []];
    $natural = is_debit_nature($a['type']) ? 1 : -1;
    $open = 0.0;
    if ($from) {
        $o = db()->prepare('SELECT COALESCE(SUM(jl.debit - jl.credit),0) FROM journal_lines jl JOIN journal_entries je ON je.id = jl.entry_id WHERE jl.account_id = :a AND je.entry_date < :f');
        $o->execute([':a' => $a['id'], ':f' => $from]);
        $open = (float) $o->fetchColumn() * $natural;
    }
    $q = 'SELECT je.id AS entry_id, je.je_no, je.entry_date, je.description, je.ref_type, je.ref_id, je.ref_no, jl.debit, jl.credit, jl.memo
          FROM journal_lines jl JOIN journal_entries je ON je.id = jl.entry_id WHERE jl.account_id = :a'
        . ($from ? ' AND je.entry_date >= :f' : '') . ($to ? ' AND je.entry_date <= :t' : '') . ' ORDER BY je.entry_date, je.id, jl.id';
    $p = [':a' => $a['id']];
    if ($from) $p[':f'] = $from;
    if ($to) $p[':t'] = $to;
    $s = db()->prepare($q);
    $s->execute($p);
    $run = $open; $lines = [];
    foreach ($s->fetchAll() as $r) {
        $run += ((float) $r['debit'] - (float) $r['credit']) * $natural;
        $r['balance'] = $run;
        $lines[] = $r;
    }
    return ['account' => $a, 'opening' => $open, 'lines' => $lines];
}

/** Where a journal's source document lives (for drill-down links). */
function journal_ref_link(?string $type, ?int $id): ?string
{
    $map = ['invoice' => '/finance/invoice_view.php?id=', 'payment' => '/finance/payments.php?highlight=', 'credit_note' => '/finance/credit_notes.php?highlight=',
        'supplier_bill' => '/finance/bill_view.php?id=', 'supplier_payment' => '/finance/bill_payments.php?highlight=', 'expense' => '/finance/expenses.php?highlight=',
        'partner_note' => '/partners/partner_view.php?tab=notes&id=', 'asset_purchase' => '/finance/assets.php', 'depreciation' => '/finance/assets.php'];
    return $type && $id && isset($map[$type]) ? $map[$type] . $id : null;
}

// ---------------------------------------------------------------------
// Expenses (office / overhead; job costs go through supplier bills)
// ---------------------------------------------------------------------
function expense_record(int $categoryId, string $date, float $amount, string $method, ?string $payee, ?string $reference, ?string $description, ?int $branchId = null, ?string $filePath = null): int
{
    $pdo = db();
    if ($amount <= 0) throw new RuntimeException('Expense amount must be greater than zero.');
    $cat = $pdo->prepare('SELECT ec.*, a.code AS acct_code FROM expense_categories ec JOIN accounts a ON a.id = ec.account_id WHERE ec.id = :id');
    $cat->execute([':id' => $categoryId]);
    $c = $cat->fetch();
    if (!$c) throw new RuntimeException('Choose an expense category.');
    $started = !$pdo->inTransaction();
    if ($started) $pdo->beginTransaction();
    try {
        $no = next_no('expense', 'EXP');
        $pdo->prepare('INSERT INTO expenses (exp_no, category_id, expense_date, amount, method, payee, reference, description, branch_id, file_path, created_by) VALUES (:n,:c,:d,:a,:m,:p,:r,:ds,:b,:f,:u)')
            ->execute([':n' => $no, ':c' => $categoryId, ':d' => $date, ':a' => $amount, ':m' => $method, ':p' => $payee ?: null, ':r' => $reference ?: null, ':ds' => $description ?: null, ':b' => $branchId, ':f' => $filePath, ':u' => current_user()['id'] ?? null]);
        $id = (int) $pdo->lastInsertId();
        post_journal($pdo, $date, $c['name'] . ($payee ? ' · ' . $payee : ''), 'expense', $id, $no, [
            [$c['acct_code'], $amount, 0, $description], [method_account($method), 0, $amount],
        ]);
        if ($started) $pdo->commit();
    } catch (Throwable $e) { if ($started && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    log_activity('expense_create', "$no · {$c['name']} · " . format_money($amount) . ($payee ? " · $payee" : ''), 'expense', $id);
    return $id;
}

/** Owner capital / drawings / bank deposit / bank withdrawal. */
function fund_transfer(string $kind, string $date, float $amount, string $note): void
{
    $pdo = db();
    if ($amount <= 0) throw new RuntimeException('Amount must be greater than zero.');
    $map = [
        'capital_cash'   => ['Owner capital introduced (cash)',   [['1000', $amount, 0], ['3000', 0, $amount]]],
        'capital_bank'   => ['Owner capital introduced (bank)',   [['1010', $amount, 0], ['3000', 0, $amount]]],
        'drawings_cash'  => ['Owner drawings (cash)',             [['3000', $amount, 0], ['1000', 0, $amount]]],
        'drawings_bank'  => ['Owner drawings (bank)',             [['3000', $amount, 0], ['1010', 0, $amount]]],
        'bank_deposit'   => ['Cash deposited to bank',            [['1010', $amount, 0], ['1000', 0, $amount]]],
        'bank_withdraw'  => ['Cash withdrawn from bank',          [['1000', $amount, 0], ['1010', 0, $amount]]],
        'usd_purchase'   => ['Transfer LKR bank → USD bank',      [['1020', $amount, 0], ['1010', 0, $amount]]],
    ];
    if (!isset($map[$kind])) throw new RuntimeException('Unknown transfer type.');
    $pdo->beginTransaction();
    try {
        $id = post_journal($pdo, $date, $map[$kind][0] . ($note ? ' · ' . $note : ''), 'fund_transfer', null, null, $map[$kind][1]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    log_activity('fund_transfer', $map[$kind][0] . ' · ' . format_money($amount) . ($note ? ' · ' . $note : ''), 'journal', $id);
}

// ---------------------------------------------------------------------
// Fixed assets
// ---------------------------------------------------------------------
function asset_register(string $name, string $category, string $date, float $cost, float $salvage, int $lifeMonths, string $method, ?string $notes = null): int
{
    $pdo = db();
    if ($cost <= 0) throw new RuntimeException('Enter the asset cost.');
    $pdo->beginTransaction();
    try {
        $no = next_no('asset', 'FA');
        $pdo->prepare('INSERT INTO fixed_assets (asset_no, name, category, purchase_date, cost, salvage_value, useful_life_months, notes, created_by) VALUES (:n,:nm,:c,:d,:co,:s,:l,:nt,:u)')
            ->execute([':n' => $no, ':nm' => $name, ':c' => $category, ':d' => $date, ':co' => $cost, ':s' => $salvage, ':l' => max(1, $lifeMonths), ':nt' => $notes, ':u' => current_user()['id'] ?? null]);
        $id = (int) $pdo->lastInsertId();
        post_journal($pdo, $date, "Fixed asset purchased: $name", 'asset_purchase', $id, $no, [['1500', $cost, 0, $name], [method_account($method), 0, $cost]]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    log_activity('asset_create', "$no · $name · " . format_money($cost), 'asset', $id);
    return $id;
}

/** Straight-line depreciation for every active asset up to and including the given month (YYYY-MM). Returns number of entries posted. */
function run_depreciation(string $period): int
{
    $pdo = db(); $n = 0;
    $assets = $pdo->query("SELECT * FROM fixed_assets WHERE status = 'active'")->fetchAll();
    $pdo->beginTransaction();
    try {
        foreach ($assets as $a) {
            $start = substr($a['purchase_date'], 0, 7);
            if ($start >= $period) continue;   // depreciation starts the month after purchase
            $monthly = round2(((float) $a['cost'] - (float) $a['salvage_value']) / (int) $a['useful_life_months']);
            $done = $pdo->prepare('SELECT period FROM asset_depreciation WHERE asset_id = :a'); $done->execute([':a' => $a['id']]);
            $donePeriods = $done->fetchAll(PDO::FETCH_COLUMN);
            for ($p = date('Y-m', strtotime($start . '-01 +1 month')); $p <= $period; $p = date('Y-m', strtotime($p . '-01 +1 month'))) {
                if (in_array($p, $donePeriods, true)) continue;
                $room = (float) $a['cost'] - (float) $a['salvage_value'] - (float) $a['accumulated_dep'];
                $amt = min($monthly, $room);
                if ($amt <= 0.004) break;
                $je = post_journal($pdo, date('Y-m-t', strtotime($p . '-01')), 'Depreciation ' . $a['name'] . ' ' . $p, 'depreciation', (int) $a['id'], $a['asset_no'], [['6060', $amt, 0], ['1510', 0, $amt]]);
                $pdo->prepare('INSERT INTO asset_depreciation (asset_id, period, amount) VALUES (:a,:p,:m)')->execute([':a' => $a['id'], ':p' => $p, ':m' => $amt]);
                $pdo->prepare('UPDATE fixed_assets SET accumulated_dep = accumulated_dep + :m WHERE id = :a')->execute([':m' => $amt, ':a' => $a['id']]);
                $a['accumulated_dep'] += $amt; $n++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    if ($n) log_activity('depreciation_run', "Posted $n depreciation entries up to $period", 'asset', null);
    return $n;
}
