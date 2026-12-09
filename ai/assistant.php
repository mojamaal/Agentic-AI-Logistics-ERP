<?php
/** Full-page AI assistant: chat history on the left, conversation and composer on the right. */
require_once __DIR__ . '/../includes/ai/core.php';
require_once __DIR__ . '/../includes/ai/ui.php';
require_permission('ai.use');
$isAssistantPage = true; $bodyClass = 'assistant-page'; $pageTitle = 'AI Assistant';
$mem = memory_status() === 'ok';
require __DIR__ . '/../includes/header.php';
?>
<div class="as-shell" id="asShell">
  <aside class="as-side" aria-label="Chat history">
    <div class="as-side-h">
      <button class="btn btn-primary" type="button" id="asNew"><?= icon('plus', 17) ?> New chat</button>
      <div class="as-search"><?= icon('search', 16) ?><input type="search" id="asSearch" placeholder="Search chats" aria-label="Search chats"></div>
    </div>
    <nav class="as-list" id="asList"><div class="as-empty">Loading…</div></nav>
    <div class="as-foot"><div><span class="dot <?= $mem ? '' : 'off' ?>"></span><?= $mem ? 'TencentDB Agent Memory' : 'Built-in memory (gateway off)' ?></div><button type="button" id="asForget">Forget what it remembers about me</button></div>
  </aside>
  <div class="as-scrim" id="asScrim"></div>
  <section class="as-main">
    <header class="as-top">
      <button class="cp-icon-btn" type="button" id="asSideBtn" aria-label="Show or hide chat history" title="Chat history"><?= icon('panel-left', 18) ?></button>
      <div class="as-title" id="asTitle">New chat</div>
      <div class="cp-menu" id="asMenu"></div>
      <div class="cp-menu"><button class="cp-icon-btn" type="button" data-menu id="asMore" aria-label="Chat options" disabled><?= icon('more-horizontal', 18) ?></button>
        <div class="cp-menu-list right narrow" hidden><button type="button" class="row" id="asRename"><?= icon('pencil', 15) ?> Rename</button><button type="button" class="row" id="asPin"><?= icon('pin', 15) ?> Pin or unpin</button><button type="button" class="row danger" id="asDelete"><?= icon('trash-2', 15) ?> Delete</button></div></div>
    </header>
    <div class="as-thread" id="asThread"><div class="in" id="asBody" aria-live="polite"></div></div>
    <div class="as-composer"><div><?= ai_composer_html('as') ?><div class="as-note"><?= ai_ready() ? 'Caliship AI shows you every change before it happens (unless you allow it to act). Everything it does is logged. It can make mistakes, so check important details.' : 'Basic mode: add GEMINI_API_KEY to the .env file for full AI answers. Data shown is real.' ?></div></div></div>
  </section>
</div>
<?php require __DIR__ . '/../includes/footer.php';
