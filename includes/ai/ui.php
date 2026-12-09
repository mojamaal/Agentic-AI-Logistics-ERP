<?php
/** Small helpers for drawing the copilot. Kept separate so ordinary pages do not load the agent engine. */

function ai_composer_html(string $prefix): string
{
    return '<div class="cp-composer-wrap"><form class="cp-composer" id="' . $prefix . 'Form" autocomplete="off"><span class="lead" aria-hidden="true">' . icon('sparkles', 18) . '</span>'
        . '<textarea id="' . $prefix . 'Input" rows="1" maxlength="4000" aria-label="Message Caliship AI"></textarea><input type="file" accept=".csv,.xlsx,.pdf,.png,.jpg,.jpeg,.webp" hidden>'
        . '<button class="cp-round" type="button" data-file title="Attach a document" aria-label="Attach a document">' . icon('paperclip', 19) . '</button><button class="cp-round" type="button" data-voice title="Speak your message" aria-label="Speak your message">' . icon('mic', 20) . '</button>'
        . '<button class="cp-round cp-send" type="submit" id="' . $prefix . 'Send" data-no-busy aria-label="Send">' . icon('arrow-up', 21) . '</button></form></div>';
}

function ai_client_config(): array
{
    $u = current_user();
    $s = db()->prepare('SELECT autonomy, language FROM ai_preferences WHERE user_id = ?'); $s->execute([$u['id']]);
    $r = $s->fetch() ?: ['autonomy' => 'ask', 'language' => 'auto'];
    $o = ['ask' => 0, 'safe' => 1, 'trusted' => 2]; $max = setting('ai_max_autonomy', 'trusted');
    if ($o[$r['autonomy']] > ($o[$max] ?? 2)) $r['autonomy'] = $max;
    $group = ['owner' => 'owner', 'sales_manager' => 'sales', 'sales' => 'sales', 'ops_manager' => 'ops', 'operations' => 'ops', 'documentation' => 'docs', 'customs' => 'docs', 'transport' => 'transport', 'warehouse' => 'transport', 'accountant' => 'finance', 'customer' => 'customer'][$u['role']] ?? 'ops';
    return ['userId' => (int) $u['id'], 'firstName' => explode(' ', $u['full_name'])[0], 'group' => $group, 'autonomy' => $r['autonomy'], 'max' => $max, 'language' => $r['language'], 'base' => parse_url(APP_URL, PHP_URL_PATH) ?: ''];
}
