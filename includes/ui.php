<?php
/**
 * UI building blocks specific to the freight ERP: badges, form fields, tabs, modals,
 * money in foreign currencies, uploads and the e-mail log.
 */

// ---------------------------------------------------------------------
// Status badges
// ---------------------------------------------------------------------

/** Colored status badge for any document / entity status. */
function status_badge(?string $status): string
{
    $map = [
        // good / done
        'completed' => 'success', 'received' => 'success', 'approved' => 'success', 'paid' => 'success', 'active' => 'success', 'delivered' => 'success', 'accepted' => 'success',
        'won' => 'success', 'cleared' => 'success', 'released' => 'success', 'cargo_released' => 'success', 'settled' => 'success', 'issued' => 'info', 'deconsolidated' => 'success',
        'available' => 'success', 'good' => 'success', 'matched' => 'success', 'converted' => 'success', 'handled' => 'success', 'empty_returned' => 'neutral', 'closed' => 'neutral',
        // in progress
        'booked' => 'info', 'in_progress' => 'info', 'in_transit' => 'orange', 'departed' => 'orange', 'sent' => 'info', 'open' => 'info', 'new' => 'info', 'qualified' => 'info',
        'quoted' => 'info', 'follow_up' => 'warning', 'assigned' => 'info', 'planned' => 'neutral', 'loaded' => 'info', 'in_storage' => 'info', 'investigating' => 'info', 'submitted' => 'info',
        'docs_checked' => 'info', 'declaration_prepared' => 'info', 'on_trip' => 'orange', 'at_port' => 'info', 'arrived' => 'info', 'scheduled' => 'info', 'billed' => 'info', 'estimated' => 'neutral',
        'invoiced' => 'info', 'approved_charge' => 'success',
        // needs attention
        'pending_approval' => 'warning', 'pending' => 'warning', 'pending_review' => 'warning', 'partial' => 'warning', 'draft' => 'neutral', 'unpaid' => 'warning',
        'query' => 'warning', 'examination' => 'warning', 'docs_pending' => 'warning', 'duty_assessed' => 'warning', 'delayed' => 'warning', 'maintenance' => 'warning', 'on_leave' => 'warning',
        'disputed' => 'warning', 'damaged' => 'error', 'short' => 'warning', 'wet' => 'warning', 'under_repair' => 'warning', 'quoted_ins' => 'info', 'booked_c' => 'info', 'in_prog' => 'info',
        'missing' => 'error', 'hold' => 'error', 'revised' => 'neutral', 'expired' => 'error', 'overdue' => 'error',
        // bad
        'cancelled' => 'error', 'rejected' => 'error', 'failed' => 'error', 'lost' => 'error', 'void' => 'error', 'inactive' => 'neutral', 'claimed' => 'warning',
        'high' => 'error', 'normal' => 'neutral', 'low' => 'neutral', 'danger' => 'error', 'warning' => 'warning', 'success' => 'success', 'info' => 'info',
        'not_started' => 'neutral', 'skipped' => 'neutral', 'queued' => 'warning', 'dispatched' => 'neutral', 'empty' => 'neutral', 'done' => 'success', 'checked' => 'success', 'not_required' => 'neutral',
    ];
    $labels = ['pending_approval' => 'Awaiting approval', 'pending_review' => 'In review', 'in_transit' => 'In transit', 'in_progress' => 'In progress', 'docs_pending' => 'Docs pending',
        'docs_checked' => 'Docs checked', 'declaration_prepared' => 'Declaration ready', 'duty_assessed' => 'Duty assessed', 'cargo_released' => 'Cargo released', 'partial' => 'Part paid',
        'follow_up' => 'Follow-up', 'in_storage' => 'In storage', 'empty_returned' => 'Empty returned', 'at_port' => 'At port', 'on_trip' => 'On trip', 'n/a' => 'N/A', 'not_started' => 'Not started',
        'on_leave' => 'On leave', 'not_required' => 'Not required', 'approved_charge' => 'Approved'];
    $s = (string) $status;
    return '<span class="badge badge-' . ($map[$s] ?? 'neutral') . '">' . e($labels[$s] ?? ucwords(str_replace('_', ' ', $s))) . '</span>';
}

/** Invoice status including the derived "overdue". */
function invoice_status_badge(array $inv): string
{
    $open = (float) $inv['total'] - (float) $inv['paid'] - (float) $inv['credited'];
    if (in_array($inv['status'], ['issued', 'partial'], true) && $open > 0.005 && $inv['due_date'] < app_today()) return '<span class="badge badge-error">Overdue</span>';
    return status_badge($inv['status']);
}

function margin_badge(float $pct): string
{
    $cls = $pct < 0 ? 'error' : ($pct < (float) setting('min_margin_pct', '10') ? 'warning' : 'success');
    return '<span class="badge badge-' . $cls . '">' . number_format($pct, 1) . '%</span>';
}

/** "in 3 days" / "2 days overdue" badge for a due date. */
function due_badge(?string $date, bool $done = false): string
{
    if (!$date) return '<span class="text-muted">—</span>';
    if ($done) return '<span class="text-muted">' . e(fmt_date($date)) . '</span>';
    $d = (int) floor((strtotime($date) - strtotime(app_today())) / 86400);
    if ($d < 0) return '<span class="text-error strong">' . e(fmt_date($date)) . ' · ' . abs($d) . 'd late</span>';
    if ($d <= 2) return '<span class="text-warning strong">' . e(fmt_date($date)) . ' · ' . ($d === 0 ? 'today' : $d . 'd') . '</span>';
    return e(fmt_date($date));
}

// ---------------------------------------------------------------------
// Currency
// ---------------------------------------------------------------------

function base_currency(): string { return setting('base_currency', 'LKR'); }

function currency_rates(): array
{
    static $c = null;
    if ($c === null) { $c = []; foreach (db()->query('SELECT code, rate_to_base, symbol, name FROM currencies WHERE is_active = 1 ORDER BY is_base DESC, code') as $r) $c[$r['code']] = $r; }
    return $c;
}

/** Exchange rate: 1 unit of $ccy in base currency. */
function fx_rate(string $ccy): float
{
    if ($ccy === base_currency()) return 1.0;
    return (float) (currency_rates()[$ccy]['rate_to_base'] ?? 1);
}

/** "USD 1,250.00" */
function fmt_ccy(float|string|null $amount, ?string $ccy = null): string
{
    $n = (float) $amount;
    return ($n < 0 ? '-' : '') . ($ccy ?: base_currency()) . ' ' . number_format(abs($n), 2);
}

function ccy_options(?string $selected = null): string
{
    $h = '';
    foreach (currency_rates() as $code => $c) $h .= '<option value="' . e($code) . '"' . ($code === $selected ? ' selected' : '') . '>' . e($code) . '</option>';
    return $h;
}

// ---------------------------------------------------------------------
// Forms
// ---------------------------------------------------------------------

/** <option> list from [value => label]. */
function pair_options(array $pairs, $selected = null, ?string $blank = null): string
{
    $h = $blank !== null ? '<option value="">' . e($blank) . '</option>' : '';
    foreach ($pairs as $v => $l) $h .= '<option value="' . e((string) $v) . '"' . ((string) $v === (string) $selected && $selected !== null && $selected !== '' ? ' selected' : '') . '>' . e((string) $l) . '</option>';
    return $h;
}

/** [id => label] from rows. $label may be a column name or a closure. */
function rows_to_pairs(array $rows, string $idKey = 'id', string|Closure $label = 'name'): array
{
    $o = [];
    foreach ($rows as $r) $o[$r[$idKey]] = $label instanceof Closure ? $label($r) : $r[$label];
    return $o;
}

function ports_list(): array
{
    static $p = null;
    if ($p === null) $p = db()->query('SELECT id, code, name, country, port_type FROM ports WHERE is_active = 1 ORDER BY country, name')->fetchAll();
    return $p;
}
function port_pairs(?string $type = null): array
{
    $o = [];
    foreach (ports_list() as $p) { if ($type && $p['port_type'] !== $type) continue; $o[$p['id']] = $p['name'] . ', ' . $p['country'] . ' (' . $p['code'] . ')'; }
    return $o;
}
function partner_pairs(string|array $types = []): array
{
    $types = (array) $types;
    $sql = 'SELECT id, name, partner_type FROM partners WHERE is_active = 1' . ($types ? " AND partner_type IN ('" . implode("','", array_map(fn($t) => preg_replace('/\W/', '', $t), $types)) . "')" : '') . ' ORDER BY name';
    return rows_to_pairs(db()->query($sql)->fetchAll());
}
function customer_pairs(): array { return rows_to_pairs(db()->query('SELECT id, CONCAT(name, " (", code, ")") AS name FROM customers WHERE is_active = 1 ORDER BY name')->fetchAll()); }
function user_pairs(?array $roles = null): array
{
    $sql = "SELECT id, full_name FROM users WHERE is_active = 1 AND role <> 'customer'" . ($roles ? " AND role IN ('" . implode("','", array_map(fn($t) => preg_replace('/\W/', '', $t), $roles)) . "')" : '') . ' ORDER BY full_name';
    return rows_to_pairs(db()->query($sql)->fetchAll(), 'id', 'full_name');
}
function branch_pairs(): array { return rows_to_pairs(db()->query('SELECT id, name FROM branches WHERE is_active = 1 ORDER BY id')->fetchAll()); }
function charge_code_pairs(?string $category = null): array
{
    $sql = 'SELECT id, CONCAT(code, " · ", name) AS name FROM charge_codes WHERE is_active = 1' . ($category ? " AND category = '" . preg_replace('/\W/', '', $category) . "'" : '') . ' ORDER BY category, code';
    return rows_to_pairs(db()->query($sql)->fetchAll());
}

/** A form group with a text-like input. */
function fld(string $label, string $name, $value = '', string $type = 'text', string $attrs = '', string $hint = '', bool $optional = false): string
{
    return '<div class="form-group"><label for="f_' . e($name) . '">' . e($label) . ($optional ? ' <span class="label-opt">(optional)</span>' : '') . '</label>'
        . '<input class="form-control" id="f_' . e($name) . '" type="' . e($type) . '" name="' . e($name) . '" value="' . e((string) $value) . '" ' . $attrs . '>'
        . ($hint !== '' ? '<div class="form-hint">' . $hint . '</div>' : '') . '</div>';
}

/** A form group with a select. $pairs is [value => label]. */
function sel(string $label, string $name, array $pairs, $selected = null, ?string $blank = null, string $attrs = '', string $hint = '', bool $optional = false): string
{
    return '<div class="form-group"><label for="f_' . e($name) . '">' . e($label) . ($optional ? ' <span class="label-opt">(optional)</span>' : '') . '</label>'
        . '<select class="form-control" id="f_' . e($name) . '" name="' . e($name) . '" ' . $attrs . '>' . pair_options($pairs, $selected, $blank) . '</select>'
        . ($hint !== '' ? '<div class="form-hint">' . $hint . '</div>' : '') . '</div>';
}

function txt(string $label, string $name, $value = '', int $rows = 3, string $attrs = '', bool $optional = true): string
{
    return '<div class="form-group"><label for="f_' . e($name) . '">' . e($label) . ($optional ? ' <span class="label-opt">(optional)</span>' : '') . '</label><textarea class="form-control" id="f_' . e($name) . '" name="' . e($name) . '" rows="' . $rows . '" ' . $attrs . '>' . e((string) $value) . '</textarea></div>';
}

/** Segmented radio group. */
function seg(string $name, array $pairs, $selected, string $attrs = ''): string
{
    $h = '<div class="segmented">';
    foreach ($pairs as $v => $l) $h .= '<label><input type="radio" name="' . e($name) . '" value="' . e((string) $v) . '"' . ((string) $v === (string) $selected ? ' checked' : '') . ' ' . $attrs . '><span>' . e((string) $l) . '</span></label>';
    return $h . '</div>';
}

/** Hidden inputs + CSRF + action for small POST buttons. */
function post_btn(string $action, array $fields, string $label, string $class = 'btn btn-secondary btn-sm', string $confirm = '', string $iconName = '', string $target = ''): string
{
    $h = '<form method="post" class="inline-form"' . ($target ? ' action="' . e(app_url($target)) . '"' : '') . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field() . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">';
    return $h . '<button type="submit" class="' . e($class) . '">' . ($iconName ? icon($iconName, 14) . ' ' : '') . e($label) . '</button></form>';
}

function btn_link(string $href, string $label, string $iconName = '', string $class = 'btn btn-secondary btn-sm'): string
{
    return '<a class="' . e($class) . '" href="' . e(app_url($href)) . '">' . ($iconName ? icon($iconName, 14) . ' ' : '') . e($label) . '</a>';
}

function modal_btn(string $id, string $label, string $iconName = '', string $class = 'btn btn-secondary btn-sm'): string
{
    return '<button type="button" class="' . e($class) . '" data-modal-open="#' . e($id) . '">' . ($iconName ? icon($iconName, 14) . ' ' : '') . e($label) . '</button>';
}

function modal_start(string $id, string $title, string $size = ''): void
{
    echo '<div class="modal-overlay" id="' . e($id) . '" hidden><div class="modal ' . e($size) . '" role="dialog" aria-label="' . e($title) . '"><div class="modal-header"><h3>' . e($title) . '</h3><button type="button" class="modal-close" data-modal-close aria-label="Close">&times;</button></div>';
}
function modal_end(): void { echo '</div></div>'; }

/** Tab bar driven by ?tab=. $tabs: key => [label, icon, badge?] ; returns the active key. */
function render_tabs(array $tabs, string $default, array $keep = []): string
{
    $active = input($_GET, 'tab', $default);
    if (!isset($tabs[$active])) $active = $default;
    echo '<nav class="subnav" aria-label="Sections">';
    foreach ($tabs as $k => $t) {
        $q = array_merge($keep, ['tab' => $k]);
        echo '<a class="subnav-item' . ($k === $active ? ' active' : '') . '" href="?' . e(http_build_query($q)) . '">' . (!empty($t[1]) ? icon($t[1], 15) : '') . '<span>' . e($t[0]) . '</span>'
            . (!empty($t[2]) ? '<span class="tab-count">' . e((string) $t[2]) . '</span>' : '') . '</a>';
    }
    echo '</nav>';
    return $active;
}

function filter_chips(string $param, array $options, string $current, array $counts = []): string
{
    $h = '<div class="chip-group">';
    foreach ($options as $k => $l) {
        $h .= '<a class="chip' . ((string) $k === $current ? ' active' : '') . '" href="' . e(query_with([$param => $k === '' ? null : $k, 'page' => null])) . '">' . e($l) . (isset($counts[$k]) ? ' <span class="chip-count">' . (int) $counts[$k] . '</span>' : '') . '</a>';
    }
    return $h . '</div>';
}

// ---------------------------------------------------------------------
// Shipment-related display helpers
// ---------------------------------------------------------------------

function mode_icon(string $mode): string { return ['sea' => 'ship', 'air' => 'plane', 'road' => 'truck'][$mode] ?? 'package'; }
function mode_label(string $mode): string { return ['sea' => 'Sea freight', 'air' => 'Air freight', 'road' => 'Road / land'][$mode] ?? ucfirst($mode); }

/** "Guangzhou → Colombo" compact route. */
function route_html(?string $origin, ?string $dest): string
{
    return '<span class="route"><span>' . e($origin ?: '—') . '</span>' . icon('arrow-right', 13) . '<span>' . e($dest ?: '—') . '</span></span>';
}

function fmt_kg(float|string|null $v): string { return number_format((float) $v, 1) . ' kg'; }
function fmt_cbm(float|string|null $v): string { return number_format((float) $v, 2) . ' CBM'; }

function shipment_link(array|int $s, ?string $label = null): string
{
    if (is_array($s)) return '<a class="link mono" href="' . e(app_url('/ops/shipment_view.php?id=' . $s['id'])) . '">' . e($label ?? $s['job_no']) . '</a>';
    return '<a class="link" href="' . e(app_url('/ops/shipment_view.php?id=' . $s)) . '">' . e((string) $label) . '</a>';
}

function user_name(?int $id): string
{
    static $c = [];
    if (!$id) return '—';
    if (!isset($c[$id])) { $s = db()->prepare('SELECT full_name FROM users WHERE id = :i'); $s->execute([':i' => $id]); $c[$id] = (string) ($s->fetchColumn() ?: '—'); }
    return $c[$id];
}

// ---------------------------------------------------------------------
// Uploads (stored under /uploads, served only through docs/file.php)
// ---------------------------------------------------------------------

/** Save an uploaded file. Returns ['path','name','mime','size'] or an error string. */
function save_upload(?array $file, string $subdir, array $allowedExt = ['pdf', 'png', 'jpg', 'jpeg', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt']): array|string|null
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) return 'The file could not be uploaded (error ' . (int) $file['error'] . ').';
    if ($file['size'] > MAX_UPLOAD_BYTES) return 'The file is larger than ' . (MAX_UPLOAD_BYTES / 1048576) . ' MB.';
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) return 'Files of type .' . $ext . ' are not allowed. Allowed: ' . implode(', ', $allowedExt) . '.';
    $subdir = preg_replace('/[^a-z0-9_\/-]/i', '', $subdir);
    $dir = UPLOAD_DIR . $subdir . '/';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . $name)) return 'Could not store the uploaded file.';
    return ['path' => $subdir . '/' . $name, 'name' => mb_substr(basename($file['name']), 0, 190), 'mime' => mime_content_type($dir . $name) ?: 'application/octet-stream', 'size' => (int) $file['size']];
}

function attachment_add(string $entityType, int $entityId, array $up, ?string $kind = null, ?string $caption = null): int
{
    db()->prepare('INSERT INTO attachments (entity_type, entity_id, kind, file_path, orig_name, mime, size, caption, uploaded_by) VALUES (:t,:i,:k,:p,:n,:m,:s,:c,:u)')
        ->execute([':t' => $entityType, ':i' => $entityId, ':k' => $kind, ':p' => $up['path'], ':n' => $up['name'], ':m' => $up['mime'], ':s' => $up['size'], ':c' => $caption, ':u' => current_user()['id'] ?? null]);
    return (int) db()->lastInsertId();
}

function attachment_list(string $entityType, int $entityId): array
{
    $s = db()->prepare('SELECT * FROM attachments WHERE entity_type = :t AND entity_id = :i ORDER BY id DESC');
    $s->execute([':t' => $entityType, ':i' => $entityId]);
    return $s->fetchAll();
}

function file_url(string $kind, int $id): string { return app_url('/docs/file.php?k=' . $kind . '&id=' . $id); }

// ---------------------------------------------------------------------
// E-mail (logged). Uses PHP mail(); when no mail server is configured the message is kept as "queued".
// ---------------------------------------------------------------------

function send_logged_mail(string $to, string $subject, string $body, ?string $entityType = null, ?int $entityId = null): string
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid e-mail address.');
    $from = setting('company_email', 'no-reply@caliship.local');
    $headers = 'From: ' . setting('company_name', APP_NAME) . ' <' . $from . ">\r\nContent-Type: text/plain; charset=UTF-8";
    $status = 'queued'; $err = null;
    if (setting('mail_enabled', '0') === '1') {
        $ok = @mail($to, $subject, $body, $headers);
        $status = $ok ? 'sent' : 'failed'; if (!$ok) $err = 'The mail server rejected the message.';
    } else { $err = 'Outgoing mail is not enabled (Settings → Notifications); the message is stored in the e-mail log.'; }
    db()->prepare('INSERT INTO email_log (entity_type, entity_id, to_email, subject, body, status, error, sent_by) VALUES (:t,:i,:to,:s,:b,:st,:er,:u)')
        ->execute([':t' => $entityType, ':i' => $entityId, ':to' => $to, ':s' => $subject, ':b' => $body, ':st' => $status, ':er' => $err, ':u' => current_user()['id'] ?? null]);
    return $status;
}

/** Generic CSV download helper. */
function csv_download(string $filename, array $header, array $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9_.-]/i', '_', $filename) . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $header);
    foreach ($rows as $r) fputcsv($out, array_values($r));
    fclose($out);
    exit;
}
