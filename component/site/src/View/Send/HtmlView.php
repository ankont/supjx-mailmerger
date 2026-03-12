<?php
declare(strict_types=1);

namespace SuperSoft\Component\MailMerger\Site\View\Send;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use SuperSoft\Component\MailMerger\Site\Helper\Mailer;
use SuperSoft\Component\MailMerger\Site\Helper\Runtime;
use SuperSoft\Component\MailMerger\Site\Helper\Template as Tpl;

class HtmlView extends BaseHtmlView
{
    protected $params;
    protected $user;
    protected bool $allowed = false;
    protected bool $secretNeeded = false;
    protected array $defaults = [];

    protected ?array $runSummary = null;
    protected ?array $preview = null;

    protected int $itemid = 0;

    public function display($tpl = null)
    {
        $app        = Factory::getApplication();
        $this->params = $app->getParams('com_mailmerger');
        $this->user   = $app->getIdentity();

        // Itemid για SEF prefix
        $menu      = $app->getMenu();
        $active    = $menu->getActive();
        $this->itemid = $active ? (int)$active->id : 0;

        // ACL
        $allowedGroupsCsv = (string) ($this->params->get('allowed_group_ids', ''));
        $allowedGroupIds  = array_filter(array_map('intval', array_map('trim', explode(',', $allowedGroupsCsv))));
        $this->allowed = false;
        if ($this->user && (int)$this->user->id > 0) {
            $userGroups   = $this->user->getAuthorisedGroups();
            $this->allowed = !$allowedGroupIds ? true : (bool) array_intersect($allowedGroupIds, $userGroups);
        }
        $this->secretNeeded = (bool) $this->params->get('secret_hash');

        // defaults
        $this->defaults = [
            'subject_prefix' => (string) $this->params->get('subject_prefix', ''),
            'batch_size'     => (int)    $this->params->get('batch_size', 30),
            'batch_delay'    => (int)    $this->params->get('batch_delay', 15),
        ];

        $input    = $app->getInput();
        $task     = $input->getCmd('task', '');
        $isPost   = strtoupper($input->getMethod()) === 'POST';
        $mmAction = $input->post->getCmd('mm_action', $input->post->getCmd('action', ''));

        // ---------- RUN (POST) ----------
        if ($this->allowed && $isPost && $mmAction === 'run') {
            if (!Session::checkToken()) {
                throw new \RuntimeException(Text::_('COM_MAILMERGER_ERR_INVALID_SESSION_TOKEN'), 403);
            }
            if ($this->secretNeeded) {
                $secretHash = (string)$this->params->get('secret_hash', '');
                $secretTry  = (string)$input->post->get('secret', '');
                if (!$secretHash || !password_verify($secretTry, $secretHash)) {
                    throw new \RuntimeException(Text::_('COM_MAILMERGER_ERR_BAD_SECRET'), 403);
                }
            }

            [$workdir, $token] = Runtime::createWorkspace((int)$this->user->id);
            $assetsDir = $workdir . '/assets';

            $csvPath  = $workdir . '/data.csv';
            $tplPath  = $workdir . '/template.html';
            $zipPath  = $workdir . '/assets.zip';

            // CSV
            if (!isset($_FILES['csv']) || empty($_FILES['csv']['name'])) {
                throw new \RuntimeException(Text::_('COM_MAILMERGER_ERR_NO_CSV'));
            }
            Runtime::saveUploaded($_FILES['csv'], $csvPath);

            // Template από editor ή upload
            $templateHtml = (string) $input->post->get('template_html', '', 'raw');
            if ($templateHtml !== '') {
                file_put_contents($tplPath, $templateHtml);
            } else {
                if (isset($_FILES['template_file']) && !empty($_FILES['template_file']['name'])) {
                    Runtime::saveUploaded($_FILES['template_file'], $tplPath);
                    $templateHtml = (string) file_get_contents($tplPath);
                } else {
                    throw new \RuntimeException(Text::_('COM_MAILMERGER_ERR_NO_TEMPLATE'), 400);
                }
            }

            // ZIP προαιρετικό
            if (isset($_FILES['assetszip']) && !empty($_FILES['assetszip']['name'])) {
                Runtime::saveUploaded($_FILES['assetszip'], $zipPath);
            } else {
                $zipPath = null;
            }

            // Ανάλυση CSV / unzip / auto-match
            $csv    = Runtime::readCsv($csvPath);
            $header = $csv['header']; $rows = $csv['rows'];

            $assetFiles   = Runtime::extractZip($zipPath, $assetsDir);
            $match        = Runtime::autoMatchAssets($rows, $assetFiles, $header);
            $rowsMatched  = $match['rows'];

            // Υπολογισμός unmatched βάσει {file:...|fallback}
            $unmatchedIdx = [];
            $fileTokens   = Tpl::scanFileTokens($templateHtml);
            if ($fileTokens) {
                foreach ($rowsMatched as $i => $row) {
                    $rowOk = true;
                    foreach ($fileTokens as $tok) {
                        $info = Tpl::resolveFileInfo($row, $assetsDir, $tok['col'], $tok['fallback'] ?? '');
                        if (($info['url'] ?? '') === '') { $rowOk = false; break; }
                    }
                    if (!$rowOk) $unmatchedIdx[] = $i;
                }
            }
            $matchedCnt = count($rowsMatched) - count($unmatchedIdx);

            // --- Files map για όλες τις γραμμές (ελαφρύ, χωρίς data URIs)
            $filesMap = [];
            if ($fileTokens) {
                // email column
                $emailKey = null;
                foreach ($header as $hcol) {
                    if (preg_match('/^email$/i', (string)$hcol)) { $emailKey = $hcol; break; }
                }
                foreach ($rowsMatched as $i => $rrow) {
                    $email = $emailKey && !empty($rrow[$emailKey]) ? (string)$rrow[$emailKey] : '';
                    foreach ($fileTokens as $tok) {
                        $info = Tpl::resolveFileInfo($rrow, $assetsDir, $tok['col'], $tok['fallback'] ?? '');
                        $filesMap[] = [
                            'row'      => $i,
                            'email'    => $email,
                            'field'    => (string)$info['label'],
                            'source'   => (string)$info['source'],             // column|asset|fallback|missing
                            'filename' => (string)($info['filename'] ?? ''),   // ΜΟΝΟ filename
                            'status'   => ($info['url'] ?? '') !== '' ? 'ok' : 'missing',
                        ];
                    }
                }
            }
            file_put_contents($workdir . '/filesmap.json', json_encode($filesMap, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            // Αποθήκευση state
            $prefix = (string) $input->post->get('subject_prefix', $this->defaults['subject_prefix'], 'raw');
            $prefix = trim(strip_tags($prefix));                  // κράτα UTF-8, βγάλε tags/περιττά κενά
            $prefix = preg_replace('/\s+/u', ' ', $prefix);       // κανονικοποίησε τα κενά (με unicode flag)
            $state = [
                'created'  => time(),
                'user_id'  => (int)$this->user->id,
                'header'   => $header,
                'rows'     => $rowsMatched,
                'assetsDir'=> $assetsDir,
                'template' => $templateHtml,
                'options'  => [
                    'subject_prefix' => $prefix,
                    'batch_size'     => (int)$input->post->getInt('batch_size', $this->defaults['batch_size']),
                    'batch_delay'    => (int)$input->post->getInt('batch_delay', $this->defaults['batch_delay']),
                    'dryrun'         => (bool)$input->post->getInt('dryrun', 1),
                    'resume'         => (bool)$input->post->getInt('resume', 1),
                ],
            ];
            file_put_contents($workdir . '/state.json', json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            $this->runSummary = [
                'token'        => $token,
                'workdir'      => $workdir,
                'total'        => count($rowsMatched),
                'matched'      => $matchedCnt,
                'unmatchedCnt' => count($unmatchedIdx),
                'unmatchedIdx' => $unmatchedIdx,
            ];
        }

        // ---------- PREVIEW ----------
        if ($this->allowed && $task === 'preview') {
            $token = (string) $input->get('token', '');

            // υποστήριξη 1-based page
            $index = $input->getInt('index', null);
            $page  = $input->getInt('page', null);
            if ($page !== null) { $index = max(0, $page - 1); }
            if ($index === null) { $index = 0; }

            $workdir   = rtrim(\JPATH_SITE, '/\\') . '/tmp/com_mailmerger/' . basename($token);
            $statePath = $workdir . '/state.json';
            if (!is_file($statePath)) {
                throw new \RuntimeException(Text::_('COM_MAILMERGER_ERR_PREVIEW_NOT_FOUND'), 404);
            }
            $state = json_decode((string)file_get_contents($statePath), true);
            if (!is_array($state)) {
                throw new \RuntimeException(Text::_('COM_MAILMERGER_ERR_STATE_CORRUPT'), 500);
            }

            $rows      = $state['rows'] ?? [];
            $total     = count($rows);
            if ($total === 0) {
                throw new \RuntimeException(Text::_('COM_MAILMERGER_ERR_NO_ROWS'), 400);
            }
            if ($index > $total - 1) $index = $total - 1;

            $row       = $rows[$index];
            $template  = (string)($state['template'] ?? '');
            $assetsDir = (string)($state['assetsDir'] ?? ($workdir . '/assets'));

            $htmlRendered = Tpl::render($template, $row, $assetsDir);

            // πλοήγηση urls
            $iid = $this->itemid ? ('&Itemid=' . $this->itemid) : '';
            $firstUrl = Route::_('index.php?option=com_mailmerger&view=send&task=preview&token=' . rawurlencode($token) . '&index=0' . $iid);
            $prevUrl  = Route::_('index.php?option=com_mailmerger&view=send&task=preview&token=' . rawurlencode($token) . '&index=' . max(0, $index - 1) . $iid);
            $nextUrl  = Route::_('index.php?option=com_mailmerger&view=send&task=preview&token=' . rawurlencode($token) . '&index=' . min($total - 1, $index + 1) . $iid);
            $lastUrl  = Route::_('index.php?option=com_mailmerger&view=send&task=preview&token=' . rawurlencode($token) . '&index=' . ($total - 1) . $iid);

            $filesInfo = [];
            foreach (Tpl::scanFileTokens($template) as $tok) {
                $filesInfo[] = Tpl::resolveFileInfo($row, $assetsDir, $tok['col'], $tok['fallback'] ?? '');
            }

            $this->preview = [
                'token'   => $token,
                'index'   => $index,
                'total'   => $total,
                'html'    => $htmlRendered,
                'files'   => $filesInfo,
                'hasPrev' => $index > 0,
                'hasNext' => $index < $total - 1,
                'firstUrl'=> $firstUrl,
                'prevUrl' => $prevUrl,
                'nextUrl' => $nextUrl,
                'lastUrl' => $lastUrl,
            ];

            // AJAX modal: επιστρέφουμε μόνο το rendered HTML
            if ((int)$app->input->getInt('ajax', 0) === 1 && (int)$app->input->getInt('files', 0) === 0) {
                $app->setHeader('Content-Type', 'text/html; charset=utf-8', true);
                echo $this->preview['html'] ?? '';
                $app->close(); // τερματίζουμε νωρίς για να μη φορτωθεί το layout
            }

            // AJAX files panel snippet (αν χρειαστεί ποτέ)
            if ((int)$app->input->getInt('ajax', 0) === 1 && (int)$app->input->getInt('files', 0) === 1) {
                $app->setHeader('Content-Type', 'text/html; charset=utf-8', true);
                echo $this->renderFilesPanel($this->preview['files'] ?? []);
                $app->close();
            }
        }

        // ---------- FILESMAP (AJAX) ----------
        if ($this->allowed && $task === 'filesmap' && (int)$app->input->getInt('ajax', 0) === 1) {
            $token = (string) $app->input->get('token', '');
            $workdir   = rtrim(\JPATH_SITE, '/\\') . '/tmp/com_mailmerger/' . basename($token);
            $mapPath   = $workdir . '/filesmap.json';
            $statePath = $workdir . '/state.json';

            $app->setHeader('Content-Type','text/html; charset=utf-8', true);

            if (!is_file($mapPath) || !is_file($statePath)) {
                echo '<div style="padding:8px;color:#b91c1c">'.Text::_('COM_MAILMERGER_ERR_PREVIEW_NOT_FOUND').'</div>';
                $app->close();
            }

            $filesMap  = json_decode((string)file_get_contents($mapPath), true) ?: [];
            $state     = json_decode((string)file_get_contents($statePath), true) ?: [];
            $totalRows = isset($state['rows']) ? count((array)$state['rows']) : 0;

            $missingOnly = (int)$app->input->getInt('missing', 0) === 1;
            if ($missingOnly) {
                $filesMap = array_values(array_filter($filesMap, fn($r) => ($r['status'] ?? '') === 'missing'));
            }

            echo $this->renderFilesMapTable($filesMap, $totalRows, $missingOnly);
            $app->close();
        }

        // ---------- FILEPREVIEW (AJAX JSON) ----------
        if ($this->allowed && $task === 'filepreview' && (int)$app->input->getInt('ajax', 0) === 1) {
            $token = (string) $app->input->get('token', '');
            $rowIx = max(0, (int)$app->input->getInt('row', 0));
            $field = mb_strtolower((string) $app->input->get('field', ''), 'UTF-8');

            $workdir   = rtrim(\JPATH_SITE, '/\\') . '/tmp/com_mailmerger/' . basename($token);
            $statePath = $workdir . '/state.json';

            $app->setHeader('Content-Type','application/json; charset=utf-8', true);

            if (!is_file($statePath)) {
                echo json_encode(['ok'=>false,'error'=>Text::_('COM_MAILMERGER_ERR_PREVIEW_NOT_FOUND')]);
                $app->close();
            }
            $state = json_decode((string)file_get_contents($statePath), true) ?: [];
            $rows  = (array)($state['rows'] ?? []);
            $tpl   = (string)($state['template'] ?? '');
            $assetsDir = (string)($state['assetsDir'] ?? ($workdir . '/assets'));

            if (!isset($rows[$rowIx])) {
                echo json_encode(['ok'=>false,'error'=>Text::_('COM_MAILMERGER_ERR_NO_ROWS')]);
                $app->close();
            }

            // εντόπισε fallback για το συγκεκριμένο field
            $fallback = '';
            foreach (Tpl::scanFileTokens($tpl) as $tok) {
                if (strcasecmp($tok['col'], $field) === 0) { $fallback = $tok['fallback'] ?? ''; break; }
            }

            $info = Tpl::resolveFileInfo($rows[$rowIx], $assetsDir, $field, $fallback);

            if (!empty($info['url'])) {
                echo json_encode(['ok'=>true, 'url'=>$info['url'], 'mime'=>$info['mime'] ?? '' ]);
            } else {
                echo json_encode(['ok'=>false, 'error'=>Text::_('COM_MAILMERGER_STATUS_MISSING')]);
            }
            $app->close();
        }

        // ---------- SEND (batch) ----------
        if ($this->allowed && $task === 'send') {
            $token  = (string) $input->get('token', '');
            $start  = max(0, (int) $input->getInt('start', 0));
            $autoGo = (int)  $input->getInt('autogo', 0);

            $workdir   = rtrim(\JPATH_SITE, '/\\') . '/tmp/com_mailmerger/' . basename($token);
            $statePath = $workdir . '/state.json';
            if (!is_file($statePath)) {
                throw new \RuntimeException(Text::_('COM_MAILMERGER_ERR_PREVIEW_NOT_FOUND'), 404);
            }
            $state = json_decode((string)file_get_contents($statePath), true);
            if (!is_array($state)) {
                throw new \RuntimeException(Text::_('COM_MAILMERGER_ERR_STATE_CORRUPT'), 500);
            }

            $rows      = $state['rows'] ?? [];
            $total     = count($rows);
            if ($total === 0) {
                throw new \RuntimeException(Text::_('COM_MAILMERGER_ERR_NO_ROWS'), 400);
            }
            if ($start > $total - 1) { $start = $total - 1; }

            $assetsDir   = (string)($state['assetsDir'] ?? ($workdir . '/assets'));
            $template    = (string)($state['template'] ?? '');
            $opts        = (array)($state['options'] ?? []);
            $batchSize   = max(1, (int)($opts['batch_size'] ?? 30));
            $delaySecs   = max(0, (int)($opts['batch_delay'] ?? 0));

            // mailer από config
            $paramsArr = [
                'mail_from'      => (string)$this->params->get('mail_from', ''),
                'mail_from_name' => (string)$this->params->get('mail_from_name', ''),
                'on_behalf_mode' => (int)$this->params->get('on_behalf_mode', 0),
                'smtp_user'      => (string)$this->params->get('smtp_user', ''),
            ];
            $debugLogPath = $workdir . '/smtp.log';
            $mailer = Mailer::make($paramsArr, $this->user, $debugLogPath);

            // Στείλε μέχρι batchSize
            $sent = 0; $errors = [];

            for ($i = $start; $i < $total && $sent < $batchSize; $i++) {
                $row = $rows[$i];

                // Παραλήπτης: Email (ψάξε στήλη 'Email' case-insensitive)
                $to = '';
                foreach (array_keys($row) as $k) {
                    if (preg_match('/^email$/i', (string)$k)) { $to = (string)$row[$k]; break; }
                }
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = ['index'=>$i,'to'=>$to,'error'=>'Invalid email'];
                    continue;
                }

                // subject
                $subject = $this->makeSubject($row, $opts);

                // HTML σώμα (με αντικαταστάσεις)
                $html = Tpl::render($template, $row, $assetsDir);
                $alt  = Mailer::makeAlt($html);

                try {
                    $mailer->clearAllRecipients();
                    $mailer->clearAttachments();
                    $mailer->addAddress($to);
                    $mailer->setSubject($subject);
                    $mailer->setBody($html);
                    $mailer->AltBody = $alt;

                    // Χρησιμοποίησε send() (πέφτει σε Exception αν αποτύχει)
                    $ok = $mailer->send(); // επιστρέφει true/false

                    if (!$ok) {
                        $errors[] = [
                            'index' => $i,
                            'to'    => $to,
                            'error' => $mailer->ErrorInfo ?: 'send failed (no ErrorInfo)',
                        ];
                    }
                } catch (\Throwable $e) {
                    $ok = false;
                    $errors[] = [
                        'index' => $i,
                        'to'    => $to,
                        'error' => $e->getMessage(), // πιο περιγραφικό από ErrorInfo
                    ];
                }

                $sent++;
                // progress μικρό αρχείο
                file_put_contents($workdir . '/progress.json', json_encode([
                    'last_index' => $i,
                    'sent'       => $sent,
                    'errors'     => $errors,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }

            // Ετοίμασε summary για template
            $nextStart = $start + $sent;
            $iid = $this->itemid ? ('&Itemid=' . $this->itemid) : '';
            $this->preview = [
                'sendSummary' => [
                    'start'     => $start,
                    'sent'      => $sent,
                    'errors'    => $errors,
                    'remaining' => max(0, $total - $nextStart),
                    'nextUrl'   => Route::_('index.php?option=com_mailmerger&view=send&task=send&token=' . rawurlencode($token) . '&start=' . $nextStart . '&autogo=' . (int)$autoGo . $iid),
                    'done'      => $nextStart >= $total,
                    'autoGo'    => (bool)$autoGo,
                    'delay'     => $delaySecs,
                ],
            ];
        }

        // --- SUBJECT (AJAX JSON) ---
        if ($this->allowed && $task === 'subject' && (int)$app->input->getInt('ajax', 0) === 1) {
            $token = (string) $app->input->get('token', '');
            $index = max(0, (int)$app->input->getInt('index', 0));

            $workdir   = rtrim(\JPATH_SITE, '/\\') . '/tmp/com_mailmerger/' . basename($token);
            $statePath = $workdir . '/state.json';

            $app->setHeader('Content-Type','application/json; charset=utf-8', true);

            if (!is_file($statePath)) {
                echo json_encode(['ok'=>false,'error'=>Text::_('COM_MAILMERGER_ERR_PREVIEW_NOT_FOUND')]); $app->close();
            }
            $state = json_decode((string)file_get_contents($statePath), true) ?: [];
            $rows  = (array)($state['rows'] ?? []);
            $opts  = (array)($state['options'] ?? []);

            if (!isset($rows[$index])) {
                echo json_encode(['ok'=>false,'error'=>Text::_('COM_MAILMERGER_ERR_NO_ROWS')]); $app->close();
            }

            $subject = $this->makeSubject($rows[$index], $opts);
            echo json_encode(['ok'=>true, 'subject'=>$subject]);
            $app->close();
        }

        parent::display($tpl);
    }

    private function makeSubject(array $row, array $opts): string
    {
        $prefix = (string)($opts['subject_prefix'] ?? '');
        $prefix = trim(preg_replace('/\s+/u', ' ', $prefix));
        $subject = $prefix !== '' ? $prefix : '';
        // Μικρό έξτρα: αν υπάρχει subject_name, πρόσθεσέ το στο θέμα (προαιρετικό)
        if (!empty($row['subject_name'])) {
            $subject .= (!empty($subject)?' — ':'') . (string)$row['subject_name'];
        }
        return trim($subject);
    }

    // -------- optional: παλιό per-record files panel snippet --------
    private function renderFilesPanel(array $files): string
    {
        if (empty($files)) return '<div style="padding:8px;color:#6b7280">—</div>';
        $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
        $srcText = function($src){
            return match($src){
                'column'   => Text::_('COM_MAILMERGER_SRC_COLUMN'),
                'asset'    => Text::_('COM_MAILMERGER_SRC_ASSET'),
                'fallback' => Text::_('COM_MAILMERGER_SRC_FALLBACK'),
                default    => Text::_('COM_MAILMERGER_SRC_MISSING'),
            };
        };
        $out  = '<div style="padding:8px">';
        $out .= '<div style="font-weight:600;margin-bottom:6px">'.$h(Text::_('COM_MAILMERGER_FILES_PANEL_TITLE')).'</div>';
        $out .= '<table style="width:100%;border-collapse:collapse">';
        $out .= '<thead><tr style="border-bottom:1px solid #e5e7eb;text-align:left;">';
        $out .= '<th style="padding:6px 4px;">'.$h(Text::_('COM_MAILMERGER_FILES_COL_TOKEN')).'</th>';
        $out .= '<th style="padding:6px 4px;">'.$h(Text::_('COM_MAILMERGER_FILES_COL_SOURCE')).'</th>';
        $out .= '<th style="padding:6px 4px;">'.$h(Text::_('COM_MAILMERGER_FILES_COL_ACTIONS')).'</th>';
        $out .= '</tr></thead><tbody>';
        foreach ($files as $fi) {
            $label = $h($fi['label'] ?? '');
            $src   = $h($fi['source'] ?? '');
            $mime  = (string)($fi['mime'] ?? '');
            $url   = (string)($fi['url'] ?? '');
            $has   = $url !== '';
            $out .= '<tr style="border-bottom:1px solid #f3f4f6">';
            $out .= '<td style="padding:6px 4px;font-family:monospace">'.$label.'</td>';
            $out .= '<td style="padding:6px 4px">'.$h($srcText($src)).'</td>';
            $out .= '<td style="padding:6px 4px">';
            if ($has) {
                $out .= '<a href="'.$h($url).'" target="_blank" style="margin-right:8px">'.Text::_('COM_MAILMERGER_FILES_OPEN_NEW').'</a>';
            } else {
                $out .= '<span style="color:#b91c1c">'.Text::_('COM_MAILMERGER_SRC_MISSING').'</span>';
            }
            $out .= '</td></tr>';
        }
        $out .= '</tbody></table></div>';
        return $out;
    }

    // -------- Files Map table (global) --------
    private function renderFilesMapTable(array $filesMap, int $totalRows, bool $missingOnly): string
    {
        $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $totalLinks = count($filesMap);
        $missingCnt = 0; foreach ($filesMap as $r) if (($r['status']??'')==='missing') $missingCnt++;

        $out  = '<div style="border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;background:#fff">';
        $out .= '<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 12px;border-bottom:1px solid #e5e7eb">';
        $out .= '<div><b>'.Text::_('COM_MAILMERGER_FILES_MAP_TITLE').'</b> ';
        $out .= '<span style="color:#6b7280">'.Text::sprintf('COM_MAILMERGER_FILES_MAP_SUMMARY', (int)$totalRows, (int)$totalLinks, (int)$missingCnt).'</span></div>';
        $out .= '<div>';
        $toggleText = $missingOnly ? Text::_('COM_MAILMERGER_SHOW_ALL') : Text::_('COM_MAILMERGER_SHOW_MISSING_ONLY');
        $out .= '<button type="button" id="mm-files-toggle" class="btn-sm">'.$h($toggleText).'</button>';
        $out .= '</div></div>';

        $out .= '<div style="max-height:50vh;overflow:auto">';
        $out .= '<table style="width:100%;border-collapse:collapse;font-size:14px">';
        $out .= '<thead><tr style="border-bottom:1px solid #e5e7eb;text-align:left;background:#f9fafb">';
        $out .= '<th style="padding:8px 6px">#</th>';
        $out .= '<th style="padding:8px 6px">'.Text::_('COM_MAILMERGER_FILES_COL_EMAIL').'</th>';
        $out .= '<th style="padding:8px 6px">'.Text::_('COM_MAILMERGER_FILES_COL_TOKEN').'</th>';
        $out .= '<th style="padding:8px 6px">'.Text::_('COM_MAILMERGER_FILES_COL_SOURCE').'</th>';
        $out .= '<th style="padding:8px 6px">'.Text::_('COM_MAILMERGER_FILES_COL_FILENAME').'</th>';
        $out .= '<th style="padding:8px 6px">'.Text::_('COM_MAILMERGER_FILES_COL_STATUS').'</th>';
        $out .= '</tr></thead><tbody>';

        if (empty($filesMap)) {
            $out .= '<tr><td colspan="6" style="padding:10px;color:#6b7280;text-align:center">—</td></tr>';
        } else {
            foreach ($filesMap as $r) {
                $st = ($r['status'] ?? '') === 'ok'
                    ? '<span style="color:#065F46">'.Text::_('COM_MAILMERGER_STATUS_OK').'</span>'
                    : '<span style="color:#b91c1c">'.Text::_('COM_MAILMERGER_STATUS_MISSING').'</span>';

                // badge στο Source
                $src = $r['source'] ?? '';
                $srcKey = match ($src) { 'column'=>'CSV', 'asset'=>'AUTO', 'fallback'=>'FALL', default=>'MISS' };
                $srcClass = match ($src) {
                    'column'   => 'mm-badge mm-badge--green',
                    'asset'    => 'mm-badge mm-badge--blue',
                    'fallback' => 'mm-badge mm-badge--gray',
                    default    => 'mm-badge mm-badge--red',
                };

                $out .= '<tr style="border-bottom:1px solid #f3f4f6">';
                $out .= '<td style="padding:6px 6px">'.$h((int)$r['row'] + 1).'</td>';
                $out .= '<td style="padding:6px 6px">'.$h($r['email'] ?? '').'</td>';
                $out .= '<td style="padding:6px 6px"><code>'.$h($r['field'] ?? '').'</code></td>';
                $out .= '<td style="padding:6px 6px"><span class="'.$srcClass.'">'.$h($srcKey).'</span></td>';

                $fname = (string)($r['filename'] ?? '');
                if ($fname !== '' && ($r['status']??'') === 'ok') {
                    $out .= '<td style="padding:6px 6px">'
                          . '<button type="button" class="mm-file-open btn-sm"'
                          . ' data-row="'.$h((int)$r['row']).'"'
                          . ' data-field="'.$h($r['field'] ?? '').'">'.$h($fname).'</button>'
                          . '</td>';
                } else {
                    $out .= '<td style="padding:6px 6px">'.$h($fname).'</td>';
                }

                $out .= '<td style="padding:6px 6px">'.$st.'</td>';
                $out .= '</tr>';
            }
        }

        $out .= '</tbody></table></div></div>';
        return $out;
    }
}