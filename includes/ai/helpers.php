<?php
/** Small database and lookup helpers used by the AI layer. */

function q_stmt(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function q_all(string $sql, array $p = []): array { return q_stmt($sql, $p)->fetchAll(); }
function q_row(string $sql, array $p = []): ?array { return q_stmt($sql, $p)->fetch() ?: null; }
function q_val(string $sql, array $p = []): mixed { $v = q_stmt($sql, $p)->fetchColumn(); return $v === false ? null : $v; }
function q_run(string $sql, array $p = []): int { return q_stmt($sql, $p)->rowCount(); }

function q_insert(string $table, array $row): int
{
    $cols = array_keys($row);
    q_stmt("INSERT INTO `$table` (`" . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($row));
    return (int) db()->lastInsertId();
}

function need(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function me_id(): int { return (int) (current_user()['id'] ?? 0); }
function money(float|string|null $v): string { return format_money($v); }
function day_add(string $date, int $days): string { return date('Y-m-d', strtotime("$date " . ($days >= 0 ? '+' : '') . "$days days")); }
function days_between(string $from, string $to): int { return (int) round((strtotime($to) - strtotime($from)) / 86400); }

/** SQL limiting shipment alias to the user's branch, using positional placeholders. */
function ai_scope(array &$params, string $a = 's'): string
{
    $u = current_user();
    if (!$u || can('branches.all') || empty($u['branch_id'])) return '';
    $params[] = (int) $u['branch_id']; $params[] = (int) $u['branch_id'];
    return " AND ($a.branch_id = ? OR $a.dest_branch_id = ? OR $a.branch_id IS NULL)";
}

/** Find one job by job number, booking ref, B/L / AWB number or container number. */
function ai_find_shipment(string $ref): array
{
    $ref = trim($ref);
    need($ref !== '', 'Give the job number, B/L, AWB, booking or container number.');
    $p = [$ref, $ref, $ref, $ref, $ref]; $sc = ai_scope($p);
    $id = q_val("SELECT s.id FROM shipments s WHERE (s.job_no = ? OR s.booking_ref = ? OR s.master_doc_no = ? OR s.house_doc_no = ?
        OR EXISTS (SELECT 1 FROM shipment_containers sc JOIN containers c ON c.id = sc.container_id WHERE sc.shipment_id = s.id AND c.container_no = ?)) $sc ORDER BY s.id DESC LIMIT 1", $p);
    if (!$id) {
        $p = ["%$ref%"]; $sc = ai_scope($p);
        $hits = q_all("SELECT s.id, s.job_no FROM shipments s WHERE s.job_no LIKE ? $sc ORDER BY s.id DESC LIMIT 6", $p);
        need((bool) $hits, "No job found for \"$ref\".");
        need(count($hits) === 1, 'Several jobs match: ' . implode(', ', array_column($hits, 'job_no')) . '. Say which one.');
        $id = $hits[0]['id'];
    }
    return shipment_get((int) $id);
}

/** Find one record by name or code. */
function ai_find(string $table, string $text, string $nameCol = 'name', string $where = '1'): array
{
    $text = trim($text);
    need($text !== '', "Missing name for $table.");
    $hits = q_all("SELECT * FROM `$table` WHERE ($where) AND (code = ? OR $nameCol = ?) LIMIT 2", [$text, $text]);
    if (!$hits) $hits = q_all("SELECT * FROM `$table` WHERE ($where) AND (code LIKE ? OR $nameCol LIKE ?) ORDER BY $nameCol LIMIT 6", ["%$text%", "%$text%"]);
    $what = rtrim($table, 's');
    need((bool) $hits, "No $what found for \"$text\".");
    need(count($hits) === 1, "Several {$what}s match \"$text\": " . implode(', ', array_column($hits, $nameCol)) . '. Say which one.');
    return $hits[0];
}

function ai_customer(string $text): array { return ai_find('customers', $text, 'name', 'is_active = 1'); }

/** Port by code, name or city ("Guangzhou", "CMB", "Colombo"). Prefers the port type matching the mode. */
function ai_port(string $text, string $mode = 'sea'): array
{
    $text = trim(explode(',', $text)[0]);
    need($text !== '', 'Give the origin and destination.');
    $type = $mode === 'air' ? 'airport' : ($mode === 'sea' ? 'seaport' : 'city');
    $r = q_row('SELECT * FROM ports WHERE is_active = 1 AND (code = ? OR name LIKE ? OR country = ?) ORDER BY (code = ?) DESC, (port_type = ?) DESC, (name LIKE ?) DESC LIMIT 1', [$text, "%$text%", $text, $text, $type, "$text%"]);
    need((bool) $r, "I do not know the port \"$text\". Add it under Master Data → Ports.");
    return $r;
}

/** Share of the carrier's / agent's finished jobs that arrived on or before the ETA. */
function ai_on_time(int $partnerId, string $column = 'carrier_id'): array
{
    $r = q_row("SELECT COUNT(*) n, SUM(ata <= eta) ok FROM shipments WHERE `$column` = ? AND ata IS NOT NULL AND eta IS NOT NULL", [$partnerId]);
    return ['jobs' => (int) $r['n'], 'on_time_pct' => $r['n'] ? (int) round($r['ok'] / $r['n'] * 100) : null];
}

/** Free-time position of containers that are still out. */
function ai_free_time(int $withinDays = 3, ?int $shipmentId = null): array
{
    $today = app_today(); $p = [];
    $sql = "SELECT c.*, GROUP_CONCAT(s.job_no SEPARATOR ', ') jobs, MIN(s.id) sid, MIN(s.branch_id) branch_id FROM containers c
        LEFT JOIN shipment_containers sc ON sc.container_id = c.id LEFT JOIN shipments s ON s.id = sc.shipment_id
        WHERE c.status <> 'empty_returned' AND c.discharge_date IS NOT NULL AND c.empty_return_date IS NULL";
    if ($shipmentId) { $sql .= ' AND sc.shipment_id = ?'; $p[] = $shipmentId; }
    $out = [];
    foreach (q_all($sql . ' GROUP BY c.id', $p) as $c) {
        $demurrage = !$c['gate_out_date'];
        $free = (int) $c[$demurrage ? 'free_days_demurrage' : 'free_days_detention'];
        $from = $demurrage ? $c['discharge_date'] : $c['gate_out_date'];
        $last = day_add($from, $free); $left = days_between($today, $last);
        if ($left > $withinDays && !$shipmentId) continue;
        $rate = (float) $c[$demurrage ? 'demurrage_rate' : 'detention_rate'];
        $out[] = ['container' => $c['container_no'], 'jobs' => $c['jobs'] ?: '—', 'type' => $demurrage ? 'Demurrage' : 'Detention', 'last_free_day' => $last, 'days_left' => $left,
            'accrued' => money(max(0, -$left) * $rate * fx_rate($c['rate_currency'] ?: 'USD')), 'per_day' => fmt_ccy($rate, $c['rate_currency'] ?: 'USD'),
            'accrued_base' => max(0, -$left) * $rate * fx_rate($c['rate_currency'] ?: 'USD'), 'branch_id' => $c['branch_id'], 'link' => $c['sid'] ? '/ops/shipment_view.php?id=' . $c['sid'] : '/ops/demurrage.php'];
    }
    usort($out, fn($a, $b) => $a['days_left'] <=> $b['days_left']);
    return $out;
}

function ai_job_link(int $id, string $tab = ''): string { return '/ops/shipment_view.php?id=' . $id . ($tab ? "&tab=$tab" : ''); }
