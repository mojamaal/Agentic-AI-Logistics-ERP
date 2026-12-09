<?php
/**
 * Basic mode: when no Gemini key is set, answer common questions by matching words to a read tool
 * and printing the real data. No language model is involved, so nothing is invented.
 */

function ai_basic_route(string $msg): array
{
    $m = mb_strtolower($msg);
    $job = preg_match('/\b(imp|exp)-\d{4}-\d{3,6}\b/i', $msg, $x) ? strtoupper($x[0]) : null;
    if (can('portal.access')) return preg_match('/invoice|pay|bill|quot/u', $m) ? ['my_invoices', []] : ['my_shipments', $job ? ['ref' => $job] : []];
    if ($job) return preg_match('/why|delay|late|ඇයි|ஏன்/u', $m) ? ['explain_delay', ['ref' => $job]] : ['shipment_details', ['ref' => $job]];
    $lane = preg_match('/\bfrom\s+([a-z ]+?)\s+to\s+([a-z ]+?)(?=\s+(?:for|with|by)\b|\s*[?.,!]|\s*$)/iu', $msg, $l) ? ['origin' => trim($l[1]), 'destination' => trim($l[2]), 'mode' => preg_match('/\bair\b/u', $m) ? 'air' : 'sea'] : null;
    if (preg_match('/\bplan|proposal|wants? to ship/u', $m)) {
        // A customer named in the message plus a lane is enough for the multi-agent plan.
        $customer = null;
        foreach (q_all('SELECT name FROM customers WHERE is_active = 1') as $c) if (str_contains($m, mb_strtolower(implode(' ', array_slice(explode(' ', $c['name']), 0, 2))))) { $customer = $c['name']; break; }
        if ($lane && $customer && can('quotes.create')) {
            if (preg_match('/\b(20GP|40GP|40HC|LCL)\b/i', $msg, $x)) $lane['equipment'] = strtoupper($x[1]);
            if (preg_match('/([\d.]+)\s*(?:cbm|m3)/iu', $msg, $x)) $lane['volume_cbm'] = (float) $x[1];
            if (preg_match('/([\d.]+)\s*kg/iu', $msg, $x)) $lane['weight_kg'] = (float) $x[1];
            return ['plan_shipment', ['customer' => $customer] + $lane];
        }
        if ($lane) return ['compare_rates', $lane];
        return ['_help', []];
    }
    if (preg_match('/rate|tariff|price/u', $m)) return $lane ? ['compare_rates', $lane] : ['rate_watch', []];
    if (preg_match('/shipping less|inactive|declining/u', $m)) return ['sales_overview', []];
    $rules = [
        '/demurrage|detention|container|vgm|sailing|cut.?off/u' => ['ocean_overview', []],
        '/delay|late|overdue deliver|at risk|ප්‍රමාද|தாமத/u' => ['find_shipments', ['when' => 'delayed']],
        '/arriv|ළඟා|வரு/u' => ['find_shipments', ['when' => 'arriving']],
        '/depart|sailing|leaving/u' => ['find_shipments', ['when' => 'departing']],
        '/document|missing|paperwork|ලේඛන|ஆவண/u' => ['missing_documents', []],
        '/overdue|receivable|owe|collect|outstanding|හිඟ|நிலுவை/u' => ['receivables', []],
        '/supplier|payable/u' => ['payables', []],
        '/unbilled|not invoiced|leak/u' => ['unbilled_work', []],
        '/fall|drop|decreas|why.*profit/u' => ['profit_trend', []],
        '/profit|margin|losing|loss|ලාභ|லாப/u' => ['job_profitability', []],
        '/custom|clearance|රේගු|சுங்க/u' => ['customs_status', []],
        '/transport|truck|trip|vehicle|driver|deliver/u' => ['transport_status', []],
        '/warehouse|storage|consol/u' => ['warehouse_status', []],
        '/agent|carrier perf|performance/u' => ['partner_performance', []],
        '/air|flight|awb/u' => ['air_overview', []],
        '/quot|lead|pipeline|sales|follow/u' => ['sales_overview', []],
        '/staff|leave|payroll|commission|employee/u' => ['hr_overview', []],
        '/shipment|job|active/u' => ['find_shipments', ['when' => 'active']],
    ];
    foreach ($rules as $re => $r) if (preg_match($re, $m)) return $r;
    return ['daily_briefing', []];
}

/** Print a tool result as markdown: simple values as bullets, lists as small tables. */
function ai_basic_render(array $data): string
{
    $label = fn($k) => ucfirst(str_replace('_', ' ', (string) $k));
    $cell = fn($v) => str_replace(['|', "\n"], ['/', ' '], is_array($v) ? implode(', ', $v) : (string) ($v === null || $v === '' ? '—' : $v));
    $facts = []; $blocks = [];
    foreach ($data as $k => $v) {
        if (in_array($k, ['link', 'note', 'rule', 'caution', 'instruction', '_actions'], true)) { if ($k === 'link' && isset($data['proposal'])) $blocks[] = "[Open the full plan]($v)"; continue; }
        if ($k === 'agent_findings') { foreach ($v as $agent => $lines) $blocks[] = "**$agent**
" . implode("
", array_map(fn($x) => '- ' . $cell($x), (array) $lines)); continue; }
        if (!is_array($v)) { if ($v !== null && $v !== '') $facts[] = '- **' . $label($k) . ':** ' . $cell($v); continue; }
        if (!$v) { $blocks[] = '**' . $label($k) . ':** none'; continue; }
        if (!array_is_list($v)) { $blocks[] = '**' . $label($k) . ':** ' . implode(', ', array_map(fn($kk, $vv) => $label($kk) . ' ' . $cell($vv), array_keys($v), $v)); continue; }
        if (!is_array($v[0])) { $blocks[] = '**' . $label($k) . "**\n" . implode("\n", array_map(fn($x) => '- ' . $cell($x), $v)); continue; }
        $cols = array_slice(array_values(array_diff(array_keys($v[0]), ['link', 'rate_id'])), 0, 6);
        $t = '**' . $label($k) . "**\n\n| " . implode(' | ', array_map($label, $cols)) . " |\n|" . str_repeat('---|', count($cols)) . "\n";
        foreach (array_slice($v, 0, 10) as $row) {
            $cells = array_map(fn($c) => $cell($row[$c] ?? null), $cols);
            if (!empty($row['link'])) $cells[0] = "[{$cells[0]}]({$row['link']})";
            $t .= '| ' . implode(' | ', $cells) . " |\n";
        }
        $blocks[] = $t . (count($v) > 10 ? "\n_" . (count($v) - 10) . ' more not shown._' : '');
    }
    return trim(implode("\n", $facts) . "\n\n" . implode("\n\n", $blocks));
}

/** Same shape as ai_run(). */
function ai_basic(string $message, callable $emit, ?int $conversationId): array
{
    [$name, $args] = ai_basic_route($message);
    $tools = ai_allowed_tools();
    if ($name === '_help') {
        $res = [];
        $text = 'To plan a shipment, tell me the customer and the lane, for example: **Plan one 40HC from Shanghai to Colombo for ABC Furniture**.';
    } else {
        $res = ai_call_tool($name, $args, $tools, $conversationId, $emit);
        $text = isset($res['error']) ? $res['error'] : ai_basic_render($res);
    }
    $text .= "\n\n_Basic mode: add a Gemini API key to `.env` for full conversation, reasoning and actions._";
    $emit('text', $text);
    return ['text' => $text, 'actions' => $res['_actions'] ?? [], 'steps' => [['agent' => ai_agents()[$tools[$name]['agent'] ?? ''][0] ?? 'Copilot', 'tool' => $name, 'ok' => !isset($res['error'])]]];
}
