<?php
/** Copilot scripts on every page, and the dock at the bottom centre (the full-page assistant has its own composer). */
require_once __DIR__ . '/ai/ui.php';
if (!can_any(['ai.use', 'portal.access'])) return;
if (empty($isAssistantPage)): ?>
<div class="cp-dock no-print" id="cpDock">
  <section class="cp-panel" id="cpPanel" hidden aria-label="Caliship AI copilot">
    <header class="cp-panel-h"><span class="cp-orb"><?= icon('sparkles', 19) ?></span><div><div class="tt">Caliship AI</div><div class="cp-menu" id="cpMenu"></div></div>
      <div class="acts"><button class="cp-icon-btn" type="button" id="cpNew" title="New chat" aria-label="New chat"><?= icon('plus', 17) ?></button><button class="cp-icon-btn" type="button" id="cpExpand" title="Open full page" aria-label="Open full page"<?= can('ai.use') ? '' : ' hidden' ?>><?= icon('maximize-2', 16) ?></button><button class="cp-icon-btn" type="button" id="cpClose" title="Close" aria-label="Close"><?= icon('chevron-down', 18) ?></button></div></header>
    <div class="cp-body" id="cpBody" aria-live="polite"></div>
  </section>
  <?= ai_composer_html('cp') ?>
</div>
<?php endif; ?>
<script>window.CALISHIP_AI = <?= json_encode(ai_client_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="<?= e(app_url('/assets/js/copilot.js')) ?>?v=1"></script>
