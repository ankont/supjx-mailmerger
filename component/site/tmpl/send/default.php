<?php
defined('_JEXEC') or die;

use Joomla\CMS\Editor\Editor;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \SuperSoft\Component\MailMerger\Site\View\Send\HtmlView $this */

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

$itemid     = (int) ($this->itemid ?? 0);
$iidParam   = $itemid ? ('&Itemid=' . $itemid) : '';
$homeUrl    = Route::_('index.php?option=com_mailmerger&view=send' . $iidParam);

$hasPreview = !empty($this->preview);
$hasSendBox = !empty($this->preview['sendSummary']);
$runSummary = $this->runSummary ?? null;

$defaults   = $this->defaults ?? [];
$secretNeeded = (bool) ($this->secretNeeded ?? false);
$allowed    = (bool) ($this->allowed ?? false);

$editor = Editor::getInstance(\Joomla\CMS\Factory::getApplication()->get('editor', 'tinymce'));
$initialTpl = '';
?>
<div class="com-mailmerger" style="max-width:960px;margin:24px auto;font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Arial,sans-serif">

  <h1 style="margin:0 0 12px"><?php echo Text::_('COM_MAILMERGER_TITLE'); ?></h1>

  <?php if (!$allowed): ?>
    <div style="background:#FEF2F2;border:1px solid #FCA5A5;color:#7F1D1D;padding:12px 14px;border-radius:10px">
      <b>403:</b> <?php echo Text::_('COM_MAILMERGER_ALERT_403'); ?>
    </div>
    <?php return; ?>
  <?php endif; ?>

  <?php if ($runSummary): ?>
    <div style="background:#ECFDF5;border:1px solid #A7F3D0;color:#065F46;padding:12px 14px;border-radius:10px;margin-bottom:16px">
      <div>
        <b><?php echo Text::_('COM_MAILMERGER_SUMMARY_OK'); ?></b>
        <?php echo Text::sprintf(
          'COM_MAILMERGER_SUMMARY_COUNTS',
          (int)$runSummary['total'],
          (int)$runSummary['matched'],
          (int)$runSummary['unmatchedCnt']
        ); ?>
      </div>
      <?php if (!empty($runSummary['unmatchedCnt'])): ?>
        <div style="color:#7C2D12;margin-top:6px">
          <?php echo Text::sprintf('COM_MAILMERGER_SUMMARY_WARN', (int)$runSummary['unmatchedCnt']); ?>
        </div>
      <?php endif; ?>

      <div style="margin-top:10px;display:flex;gap:10px;flex-wrap:wrap">
        <!-- Open preview (modal) -->
        <button id="mm-open-preview"
                style="display:inline-block;padding:8px 12px;border-radius:8px;background:#111827;color:#fff;border:none;cursor:pointer">
          ➜ <?php echo Text::_('COM_MAILMERGER_LINK_PREVIEW'); ?>
        </button>

        <!-- Start sending -->
        <a href="<?php echo Route::_('index.php?option=com_mailmerger&view=send&task=send&token=' . rawurlencode($runSummary['token']) . '&start=0&autogo=1' . $iidParam); ?>"
           style="display:inline-block;padding:8px 12px;border-radius:8px;background:#047857;color:#fff;text-decoration:none">
          <?php echo Text::_('COM_MAILMERGER_BTN_START_SENDING'); ?>
        </a>

        <!-- Show Files Map -->
        <button id="mm-files-btn"
                style="display:inline-block;padding:8px 12px;border-radius:8px;border:1px solid #e5e7eb;background:#fff;color:#111827;cursor:pointer">
          <?php echo Text::_('COM_MAILMERGER_SHOW_FILES_MAP'); ?>
        </button>

        <!-- Reset -->
        <a href="<?php echo $homeUrl; ?>"
           style="display:inline-block;padding:8px 12px;border-radius:8px;border:1px solid #e5e7eb;background:#fff;color:#111827;text-decoration:none">
          <?php echo Text::_('COM_MAILMERGER_RESET'); ?>
        </a>
      </div>

      <!-- Files Map container -->
      <div id="mm-files-container" style="margin-top:12px;display:none"></div>
    </div>
  <?php endif; ?>

  <?php if (!empty($this->preview['sendSummary'])): ?>
    <?php $s = $this->preview['sendSummary']; ?>
    <div style="background:#EFF6FF;border:1px solid #BFDBFE;color:#1E3A8A;padding:12px 14px;border-radius:10px;margin-bottom:16px">
      <div><b><?php echo Text::_('COM_MAILMERGER_SEND_SUMMARY'); ?></b>
        <?php echo Text::sprintf('COM_MAILMERGER_SEND_SENT_OF', (int)$s['sent']); ?>
        <?php if ($s['remaining'] > 0): ?>
          — <?php echo Text::sprintf('COM_MAILMERGER_SEND_REMAINING', (int)$s['remaining']); ?>
        <?php endif; ?>
      </div>
      <?php if (!empty($s['errors'])): ?>
        <div style="margin-top:8px;color:#7C2D12">
          <?php echo Text::sprintf('COM_MAILMERGER_SEND_ERRORS_N', count($s['errors'])); ?>
          <ul style="margin:8px 0 0 18px;padding:0;">
            <?php foreach (array_slice($s['errors'], 0, 5) as $e): ?>
              <li><?php echo h(($e['to'] ?? '?') . ' — ' . ($e['error'] ?? '')); ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
      <div style="margin-top:10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <?php if (!$s['done']): ?>
          <a id="mm-continue-btn" href="<?php echo $s['nextUrl']; ?>"
             style="display:inline-block;padding:8px 12px;border-radius:8px;background:#111827;color:#fff;text-decoration:none">
            <?php echo Text::_('COM_MAILMERGER_BTN_CONTINUE'); ?>
          </a>
          <label for="mm-autogo" style="display:flex;align-items:center;gap:6px;margin-left:8px">
            <input type="checkbox" id="mm-autogo" <?php echo !empty($s['autoGo']) ? 'checked' : ''; ?>>
            <?php echo Text::_('COM_MAILMERGER_AUTOGO'); ?>
          </label>
          <span id="mm-countdown" style="color:#1E3A8A;<?php echo (!empty($s['autoGo']) && $s['delay']>0) ? '' : 'display:none'; ?>">
            <?php echo Text::sprintf('COM_MAILMERGER_AUTOGO_IN', (int)$s['delay']); ?>
          </span>
          <button id="mm-stop" type="button"
                  style="display:none;padding:6px 10px;border-radius:8px;border:1px solid #e5e7eb;background:#fff;cursor:pointer">
            <?php echo Text::_('COM_MAILMERGER_STOP'); ?>
          </button>
        <?php else: ?>
          <span style="color:#065F46"><b><?php echo Text::_('COM_MAILMERGER_DONE'); ?></b></span>
          <a href="<?php echo $homeUrl; ?>"
             style="margin-left:10px;display:inline-block;padding:8px 12px;border-radius:8px;border:1px solid #e5e7eb;background:#fff;color:#111827;text-decoration:none">
            <?php echo Text::_('COM_MAILMERGER_NEW_RUN'); ?>
          </a>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!$s['done']): ?>
    <script>
      (function () {
        var autogo   = <?php echo !empty($s['autoGo']) ? 'true' : 'false'; ?>;
        var delay    = <?php echo (int)$s['delay']; ?>;
        var nextUrl  = <?php echo json_encode($s['nextUrl']); ?>;

        var cb       = document.getElementById('mm-autogo');
        var cdEl     = document.getElementById('mm-countdown');
        var stopBtn  = document.getElementById('mm-stop');
        var timer    = null, left = delay;

        function updateCountdown() {
          if (!cdEl) return;
          cdEl.textContent = <?php echo json_encode(Text::_('COM_MAILMERGER_AUTOGO_IN')); ?>.replace('%s', left);
        }
        function startTimer() {
          if (delay <= 0) { window.location.href = nextUrl; return; }
          left = delay;
          cdEl.style.display = 'inline';
          stopBtn.style.display = 'inline-block';
          updateCountdown();
          timer = setInterval(function () {
            left--;
            if (left <= 0) {
              clearInterval(timer);
              window.location.href = nextUrl;
            } else {
              updateCountdown();
            }
          }, 1000);
        }
        function stopTimer() {
          if (timer) clearInterval(timer);
          cdEl.style.display = 'none';
          stopBtn.style.display = 'none';
        }

        if (cb) {
          cb.addEventListener('change', function () {
            var url = new URL(window.location.href);
            url.searchParams.set('autogo', cb.checked ? '1' : '0');
            window.history.replaceState({}, '', url.toString());
            if (cb.checked) startTimer(); else stopTimer();
          });
        }
        if (stopBtn) stopBtn.addEventListener('click', stopTimer);
        if (autogo) startTimer();
      })();
    </script>
    <?php endif; ?>
  <?php endif; ?>

  <?php if (!$runSummary && !$hasPreview && !$hasSendBox): ?>
    <p style="color:#6b7280;margin:6px 0 16px">
      <?php echo Text::_('COM_MAILMERGER_INTRO'); ?>
    </p>

    <form action="<?php echo Route::_('index.php?option=com_mailmerger&view=send' . $iidParam); ?>"
          method="post" enctype="multipart/form-data"
          style="border:1px solid #e5e7eb;border-radius:12px;padding:18px">
      <div style="display:grid;grid-template-columns:1fr;gap:14px">
        <?php if ($secretNeeded): ?>
          <div>
            <label for="secretpwd" style="display:block;margin:0 0 6px"><?php echo Text::_('COM_MAILMERGER_FIELD_SECRET'); ?></label>
            <input type="password" id="secretpwd" name="secret" autocomplete="off"
                   style="width:100%;max-width:420px;padding:8px;border:1px solid #e5e7eb;border-radius:8px">
          </div>
        <?php endif; ?>

        <div>
          <label for="csvfile" style="display:block;margin:0 0 6px"><?php echo Text::_('COM_MAILMERGER_FIELD_CSV'); ?></label>
          <input type="file" id="csvfile" name="csv" accept=".csv" required
                 style="width:100%;max-width:420px;padding:8px;border:1px solid #e5e7eb;border-radius:8px;background:#fff">
        </div>

        <div>
          <label for="zipfile" style="display:block;margin:0 0 6px"><?php echo Text::_('COM_MAILMERGER_FIELD_ZIP'); ?></label>
          <input type="file" id="zipfile" name="assetszip" accept=".zip"
                 style="width:100%;max-width:420px;padding:8px;border:1px solid #e5e7eb;border-radius:8px;background:#fff">
        </div>


        <?php
          $editor = Editor::getInstance(\Joomla\CMS\Factory::getApplication()->get('editor', 'tinymce'));

          // Μη φορτώνεις εξωτερικά CSS + δώσε ένα απλό εσωτερικό style για καθαρό καμβά
          $editorParams = [
              'content_css'   => [], // override για να μη φορτωθούν urls
              'content_style' => 'body{font:14px/1.5 system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;padding:12px}'
                                . ' img{max-width:100%;height:auto;} p{margin:0 0 0.8em;}',
          ];
        ?>
        <div id="div_template_html">
          <label for="mm_template_html" style="display:block;margin:0 0 6px"><?php echo Text::_('COM_MAILMERGER_FIELD_TEMPLATE_HTML'); ?></label>
          <div id="div_template_file" style="margin:8px 0">
            <label for="mm-template-file" style="margin:6px"><?php echo Text::_('COM_MAILMERGER_FIELD_TEMPLATE_FILE'); ?></label>
            <input type="file" id="mm-template-file" name="template" accept=".html,.htm,.xhtml,.txt"
                   style="width:100%;max-width:420px;padding:8px;border:1px solid #e5e7eb;border-radius:8px;background:#fff">
          </div>
          <?php
            // name, initial, width, height, rows, cols, buttons
            echo $editor->display(
                'template_html',   // textarea name
                $initialTpl,       // αρχικό περιεχόμενο
                '100%', '300', '40', '10',
                false,             // do not use buttons
                'mm_template_html',// element id
                null, null,
                $editorParams
            );
          ?>
        </div>

        <div style="display:flex;gap:16px;flex-wrap:wrap">
          <div>
            <label for="subj_pre" style="display:block;margin:0 0 6px"><?php echo Text::_('COM_MAILMERGER_FIELD_SUBJECT_PREFIX'); ?></label>
            <input type="text" id="subj_pre" name="subject_prefix" value="<?php echo h($defaults['subject_prefix'] ?? ''); ?>"
                   style="width:100%;max-width:360px;padding:8px;border:1px solid #e5e7eb;border-radius:8px">
          </div>
          <div>
            <label for="batch_s" style="display:block;margin:0 0 6px"><?php echo Text::_('COM_MAILMERGER_FIELD_BATCH_SIZE'); ?></label>
            <input type="number" id="batch_s" name="batch_size" min="1" max="500" value="<?php echo (int)($defaults['batch_size'] ?? 30); ?>"
                   style="width:140px;padding:8px;border:1px solid #e5e7eb;border-radius:8px">
          </div>
          <div>
            <label for="batch_d" style="display:block;margin:0 0 6px"><?php echo Text::_('COM_MAILMERGER_FIELD_BATCH_DELAY'); ?></label>
            <input type="number" id="batch_d" name="batch_delay" min="0" max="3600" value="<?php echo (int)($defaults['batch_delay'] ?? 15); ?>"
                   style="width:180px;padding:8px;border:1px solid #e5e7eb;border-radius:8px">
          </div>
        </div>

        <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
          <label for="drun" style="display:flex;align-items:center;gap:8px;margin:0">
            <input type="checkbox" id="drun" name="dryrun" value="1" checked> <?php echo Text::_('COM_MAILMERGER_FIELD_DRYRUN'); ?>
          </label>
          <label for="contd" style="display:flex;align-items:center;gap:8px;margin:0">
            <input type="checkbox" id="contd" name="resume" value="1" checked> <?php echo Text::_('COM_MAILMERGER_FIELD_RESUME'); ?>
          </label>
        </div>

        <div>
          <button type="submit"
                  style="padding:10px 14px;border-radius:10px;border:1px solid #e5e7eb;background:#111827;color:#fff;cursor:pointer">
            <?php echo Text::_('COM_MAILMERGER_BTN_RUN'); ?>
          </button>
        </div>
      </div>

      <input type="hidden" name="option" value="com_mailmerger">
      <input type="hidden" name="view" value="send">
      <input type="hidden" name="mm_action" value="run">
      <?php if ($itemid): ?>
        <input type="hidden" name="Itemid" value="<?php echo (int)$itemid; ?>">
      <?php endif; ?>
      <?php echo HTMLHelper::_('form.token'); ?>
    </form>

    <p style="color:#6b7280;margin-top:10px">
      <?php echo Text::_('COM_MAILMERGER_TIP'); ?>
    </p>
  <?php endif; ?>

  <!-- PREVIEW MODAL (AJAX, 1-based) -->
  <div id="mm-prev-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center;">
    <div style="background:#fff;width:min(1000px,95vw);max-height:90vh;border-radius:12px;overflow:hidden;display:flex;flex-direction:column;">
      <div style="display:flex;gap:8px;align-items:center;justify-content:space-between;padding:8px 12px;border-bottom:1px solid #e5e7eb">
        <div>
          <b><?php echo Text::_('COM_MAILMERGER_PREVIEW_TITLE'); ?></b>
          <span id="mm-prev-counter" style="color:#6b7280"></span>
        </div>
        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
          <button id="mm-first" class="btn-sm">« <?php echo Text::_('COM_MAILMERGER_NAV_FIRST'); ?></button>
          <button id="mm-prev"  class="btn-sm">‹ <?php echo Text::_('COM_MAILMERGER_NAV_PREV'); ?></button>
          <input id="mm-page" type="number" min="1" value="1" style="width:80px;padding:6px;border:1px solid #e5e7eb;border-radius:8px">
          <span>/ <span id="mm-total">?</span></span>
          <button id="mm-go"    class="btn-sm"><?php echo Text::_('COM_MAILMERGER_NAV_GO'); ?></button>
          <button id="mm-next"  class="btn-sm"><?php echo Text::_('COM_MAILMERGER_NAV_NEXT'); ?> ›</button>
          <button id="mm-last"  class="btn-sm"><?php echo Text::_('COM_MAILMERGER_NAV_LAST'); ?> »</button>
          <button id="mm-close" class="btn-sm"><?php echo Text::_('COM_MAILMERGER_CLOSE'); ?></button>
        </div>
      </div>
      <div id="mm-prev-body" style="padding:12px;overflow:auto;background:#fafafa">
        <div id="mm-prev-container" style="min-height:60vh;overflow:auto;background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:12px">
          <h1 id="mm-prev-subject" style="color:#111827">MailMerger message</h1>
          <div id="mm-prev-left"></div>
        </div>
      </div>
    </div>
  </div>

  <style>
    .btn-sm{ padding:6px 10px; border:1px solid #e5e7eb; background:#fff; border-radius:8px; cursor:pointer }
    .btn-sm:hover{ background:#f3f4f6 }
    .mm-badge{
      display:inline-block; padding:2px 6px; border-radius:999px; font-size:12px; line-height:1;
      border:1px solid #e5e7eb; background:#f9fafb; color:#111827;
    }
    .mm-badge--green{ background:#ecfdf5; border-color:#a7f3d0; color:#065f46; }
    .mm-badge--blue { background:#eff6ff; border-color:#bfdbfe; color:#1e3a8a; }
    .mm-badge--gray { background:#f3f4f6; border-color:#e5e7eb; color:#374151; }
    .mm-badge--red  { background:#fef2f2; border-color:#fecaca; color:#7f1d1d; }
  </style>

  <script>
    // -------- PREVIEW MODAL (AJAX, χωρίς format=raw) --------
    (function(){
      var openBtn = document.getElementById('mm-open-preview');
      if (!openBtn) return;

      var modal = document.getElementById('mm-prev-modal');
      var left  = document.getElementById('mm-prev-left');
      var ctr   = document.getElementById('mm-prev-counter');
      var pageI = document.getElementById('mm-page');
      var totalEl = document.getElementById('mm-total');

      var token  = <?php echo json_encode($runSummary['token'] ?? ''); ?>;
      var total  = <?php echo (int)($runSummary['total'] ?? 0); ?>;
      var itemid = <?php echo (int)$itemid; ?>;
      var index  = 0; // 0-based

      totalEl.textContent = total;

      function buildUrl(i){
        var url = 'index.php?option=com_mailmerger&view=send&task=preview&ajax=1'
          + '&token=' + encodeURIComponent(token)
          + '&index=' + i;
        if (itemid) url += '&Itemid=' + itemid;
        return url;
      }

      function load(i){
        if (total <= 0) return;
        index = Math.max(0, Math.min(total-1, i));
        fetch(buildUrl(index), { credentials: 'same-origin' })
          .then(r => r.text())
          .then(html => {
            left.innerHTML = html;
            ctr.textContent = ' (' + (index+1) + ' / ' + total + ')';
            pageI.value = index + 1; // 1-based
            pageI.value = index + 1;
          })
          .then(function(){
            // fetch subject για το ίδιο index
            var sUrl = 'index.php?option=com_mailmerger&view=send&task=subject&ajax=1'
                     + '&token=' + encodeURIComponent(token)
                     + '&index=' + index;
            if (itemid) sUrl += '&Itemid=' + itemid;
            return fetch(sUrl, { credentials:'same-origin' }).then(r => r.json());
          })
          .then(function(data){
            var subjEl = document.getElementById('mm-prev-subject');
            if (!subjEl) return;
            if (data && data.ok && data.subject) {
              subjEl.textContent = data.subject;
            } else {
              subjEl.textContent = '';
            }
          });
      }

      openBtn.addEventListener('click', function(){ modal.style.display='flex'; load(0); });
      document.getElementById('mm-close').addEventListener('click', function(){ modal.style.display='none'; });
      document.getElementById('mm-first').addEventListener('click', function(){ load(0); });
      document.getElementById('mm-prev').addEventListener('click', function(){ load(index-1); });
      document.getElementById('mm-next').addEventListener('click', function(){ load(index+1); });
      document.getElementById('mm-last').addEventListener('click', function(){ load(total-1); });
      document.getElementById('mm-go').addEventListener('click', function(){
        var p = parseInt(pageI.value || '1', 10);
        load(p-1);
      });
      modal.addEventListener('click', function(e){ if (e.target === modal) modal.style.display='none'; });
    })();

    // -------- FILES MAP (AJAX) --------
    (function(){
      var btn  = document.getElementById('mm-files-btn');
      var box  = document.getElementById('mm-files-container');
      if (!btn || !box) return;

      var token  = <?php echo json_encode($runSummary['token'] ?? ''); ?>;
      var itemid = <?php echo (int)($this->itemid ?? 0); ?>;
      var missingOnly = 0;
      var loaded = false;

      function buildUrl() {
        var url = 'index.php?option=com_mailmerger&view=send&task=filesmap&ajax=1&token=' + encodeURIComponent(token) + '&missing=' + missingOnly;
        if (itemid) url += '&Itemid=' + itemid;
        return url;
      }

      function attachHandlers() {
        // toggle missing/all
        var tgl = document.getElementById('mm-files-toggle');
        if (tgl) {
          tgl.addEventListener('click', function(){
            missingOnly = missingOnly ? 0 : 1;
            loadTable();
          });
        }
        // click filename -> preview
        box.querySelectorAll('.mm-file-open').forEach(function(b){
          b.addEventListener('click', function(){
            var row   = b.getAttribute('data-row');
            var field = b.getAttribute('data-field') || '';
            var url = 'index.php?option=com_mailmerger&view=send&task=filepreview&ajax=1'
                    + '&token=' + encodeURIComponent(token)
                    + '&row=' + encodeURIComponent(row)
                    + '&field=' + encodeURIComponent(field);
            if (itemid) url += '&Itemid=' + itemid;

            fetch(url, { credentials: 'same-origin' })
              .then(r => r.json())
              .then(data => {
                if (data && data.ok && data.url) {
                  openAssetPreview(data.url, data.mime || '');
                } else {
                  alert((data && data.error) ? data.error : 'Preview failed');
                }
              });
          });
        });
      }

      function loadTable() {
        fetch(buildUrl(), { credentials: 'same-origin' })
          .then(r => r.text())
          .then(html => { box.innerHTML = html; box.style.display = 'block'; })
          .then(attachHandlers);
      }

      btn.addEventListener('click', function(){
        if (!loaded) { loadTable(); loaded = true; }
        else { box.style.display = (box.style.display === 'none' ? 'block' : 'none'); }
      });
    })();

    // -------- Απλό modal για asset preview (εικόνα/pdf) --------
    function openAssetPreview(url, mime){
      var wrap = document.createElement('div');
      wrap.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:10000;display:flex;align-items:center;justify-content:center';
      var box  = document.createElement('div');
      box.style.cssText = 'background:#fff;width:min(900px,95vw);max-height:90vh;border-radius:12px;overflow:hidden;display:flex;flex-direction:column';
      var bar  = document.createElement('div');
      bar.style.cssText = 'display:flex;justify-content:flex-end;gap:8px;padding:8px 12px;border-bottom:1px solid #e5e7eb';
      var close= document.createElement('button');
      close.className='btn-sm'; close.textContent='<?php echo Text::_('COM_MAILMERGER_CLOSE'); ?>';
      close.onclick = function(){ document.body.removeChild(wrap); };
      bar.appendChild(close);
      var body = document.createElement('div');
      body.style.cssText = 'padding:12px;overflow:auto;background:#fafafa';

      if ((mime||'').indexOf('pdf') === 0 || url.indexOf('data:application/pdf') === 0) {
        var iframe = document.createElement('iframe');
        iframe.src = url; iframe.style.cssText = 'width:100%;height:70vh;border:none;background:#fff';
        body.appendChild(iframe);
      } else {
        var img = document.createElement('img');
        img.src = url; img.style.cssText = 'max-width:100%;height:auto;display:block;margin:0 auto;background:#fff;border:1px solid #e5e7eb';
        body.appendChild(img);
      }

      box.appendChild(bar); box.appendChild(body);
      wrap.appendChild(box);
      wrap.addEventListener('click', function(e){ if (e.target === wrap) document.body.removeChild(wrap); });
      document.body.appendChild(wrap);
    }

    (function(){
      var fileInput = document.getElementById('mm-template-file');
      if (!fileInput) return;

      function setEditorHtml(html){
        if (window.tinymce && tinymce.get('mm_template_html')) {
          tinymce.get('mm_template_html').setContent(html || '');
          // προαιρετικά: scroll στην αρχή
          tinymce.get('mm_template_html').selection.scrollIntoView(true);
        } else {
          var ta = document.getElementById('mm_template_html');
          if (ta) ta.value = html || '';
        }
      }

      function loadFileIntoEditor(file){
        if (!file) return;
        var reader = new FileReader();
        reader.onload = function(e){
          setEditorHtml(e.target.result || '');
        };
        reader.readAsText(file, 'utf-8');
      }

      fileInput.addEventListener('change', function(){
        if (this.files && this.files[0]) loadFileIntoEditor(this.files[0]);
      });
    })();
  </script>
</div>