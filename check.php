<?php
/**
 * 一頁診斷：為什麼 data/passhash.txt 寫不進去。
 *
 * 用法：把這個檔案放在 index.php 同一層，瀏覽器打開 check.php。
 * 睇完就可以刪掉（它不會寫入任何永久檔案，測試檔跑完即刪）。
 */
declare(strict_types=1);

require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/tickets.php';   // 版本與資料自檢要用 load_tickets()、ticket_public()

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

/* ── 收集環境 ───────────────────────────────────────────── */

function whoami_name(): string
{
    if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
        $u = posix_getpwuid(posix_geteuid());
        if (is_array($u)) {
            return (string) ($u['name'] ?? '?');
        }
    }
    $u = get_current_user();
    return $u !== '' ? $u : '(未知)';
}

function owner_name(string $path): string
{
    if (!file_exists($path)) {
        return '—';
    }
    $uid = @fileowner($path);
    if ($uid === false) {
        return '—';
    }
    if (function_exists('posix_getpwuid')) {
        $u = posix_getpwuid($uid);
        if (is_array($u)) {
            return (string) ($u['name'] ?? (string) $uid);
        }
    }
    return (string) $uid;
}

function mode_of(string $path): string
{
    if (!file_exists($path)) {
        return '—';
    }
    $p = @fileperms($path);
    return $p === false ? '—' : substr(sprintf('%o', $p), -4);
}

/** 執行一個測試，回傳 [string $detail, bool $ok] */
function attempt(callable $fn): array
{
    try {
        $r = $fn();
        return $r === true ? ['成功', true] : [(string) ($r ?: '失敗（沒有錯誤訊息）'), false];
    } catch (Throwable $ex) {
        return [get_class($ex) . '：' . $ex->getMessage(), false];
    }
}

$dataDir = data_path();
$ticketDir = data_path('tickets');
$results = [];

$results[] = ['PHP 版本', PHP_VERSION, null];
$results[] = ['執行身分（PHP 進程）', whoami_name(), null];
$results[] = ['data/ 完整路徑', $dataDir, null];
$results[] = ['data/ 存在', is_dir($dataDir) ? '是' : '否', is_dir($dataDir)];
$results[] = ['data/ 權限 / 擁有者', mode_of($dataDir) . ' / ' . owner_name($dataDir), null];
$results[] = ['data/ is_writable()', is_dir($dataDir) ? (is_writable($dataDir) ? '是' : '否') : '目錄不存在',
    is_dir($dataDir) ? is_writable($dataDir) : false];
$results[] = ['data/tickets/ 存在／可寫', is_dir($ticketDir) ? (is_writable($ticketDir) ? '是／可寫' : '是／不可寫') : '不存在',
    is_dir($ticketDir) ? is_writable($ticketDir) : false];

$probe = $dataDir . '/_write-test.txt';
$probe2 = $dataDir . '/_write-test2.txt';

$results[] = ['建立並寫入 data/_write-test.txt', ...attempt(static function () use ($probe) {
    $n = @file_put_contents($probe, "probe\n");
    if ($n === false) {
        $e = error_get_last();
        return 'file_put_contents 回 false' . ($e ? '（' . $e['message'] . '）' : '');
    }
    return true;
})];

$results[] = ['改名（原子寫入用的 rename）', ...attempt(static function () use ($probe, $probe2) {
    if (!is_file($probe)) {
        return '上一步沒成功，跳過';
    }
    if (!@rename($probe, $probe2)) {
        $e = error_get_last();
        return 'rename 回 false' . ($e ? '（' . $e['message'] . '）' : '');
    }
    return true;
})];

$results[] = ['刪除測試檔 unlink()', ...attempt(static function () use ($probe2) {
    if (!is_file($probe2)) {
        return '沒有測試檔可刪，跳過';
    }
    if (!@unlink($probe2)) {
        $e = error_get_last();
        return 'unlink 回 false' . ($e ? '（' . $e['message'] . '）' : '');
    }
    return true;
})];

$atomic = $dataDir . '/_atomic-test.txt';
$results[] = ['atomic_write() 實際寫一次', ...attempt(static function () use ($atomic) {
    $ok = atomic_write($atomic, "atomic\n");
    @unlink($atomic);
    return $ok ? true : 'atomic_write 回 false（暫存檔寫入或 rename 失敗）';
})];

$results[] = ['passhash.txt 狀態', passhash() === null ? '不存在或空白（可以設定密碼）' : '已存在（會拒絕覆寫，正常）', null];
$results[] = ['disk_free_space(data)', (function () use ($dataDir) {
    $f = @disk_free_space($dataDir);
    return $f === false ? '讀不到' : round($f / 1048576) . ' MB';
})(), null];
$results[] = ['open_basedir', ini_get('open_basedir') ?: '（未設定）', null];
$results[] = ['停用的函式', ini_get('disable_functions') ?: '（無）', null];

/* ── 版本與資料自檢 ─────────────────────────────────────── */

$watch = [
    'index.php', 'ticket.php', 'api.php', 'admin.php',
    'assets/app.js', 'assets/app.css',
    'lib/core.php', 'lib/tickets.php', 'lib/options.php',
];
$sources = [];
$fileRows = [];
foreach ($watch as $rel) {
    $abs = __DIR__ . '/' . $rel;
    $body = is_file($abs) ? (string) @file_get_contents($abs) : '';
    $sources[$rel] = $body;
    $fileRows[] = [
        'rel' => $rel,
        'exists' => is_file($abs),
        'mtime' => is_file($abs) ? date('Y-m-d H:i', (int) filemtime($abs)) : '—',
        'size' => is_file($abs) ? number_format((int) filesize($abs)) . ' B' : '—',
    ];
}

/** 檔案裡有沒有這段字（用來判斷是不是新版） */
$has = static function (string $rel, string $needle) use ($sources): bool {
    return ($sources[$rel] ?? '') !== '' && strpos($sources[$rel], $needle) !== false;
};

$probes = [
    '工單欄位支援「成員」' => $has('lib/tickets.php', 'normalise_members'),
    '工單欄位支援「引用連結」' => $has('lib/tickets.php', 'normalise_links'),
    '完成標準可以打勾（done）' => $has('lib/tickets.php', "'done' => !empty"),
    '彈出視窗會畫成員／連結列' => $has('assets/app.js', 'kindLabel') && $has('assets/app.js', 'cs-chips'),
    '彈出視窗支援空心／實心圓' => $has('assets/app.js', 'data-done'),
    '後台有「來源與身分」頁' => $has('admin.php', 'opt_add'),
    '資源網址帶版本號（防舊快取）' => $has('index.php', 'asset('),
];
$oldUpload = false;
foreach (['工單欄位支援「成員」', '彈出視窗會畫成員／連結列', '完成標準可以打勾（done）'] as $k) {
    if (empty($probes[$k])) {
        $oldUpload = true;
    }
}

$allTickets = function_exists('load_tickets') ? load_tickets() : [];
$cntMembers = 0;
$cntLinks = 0;
$cntDone = 0;
$cntCriteria = 0;
foreach ($allTickets as $t) {
    if (!empty($t['members'])) {
        $cntMembers++;
    }
    if (!empty($t['links'])) {
        $cntLinks++;
    }
    if (!empty($t['criteria'])) {
        $cntCriteria++;
    }
    foreach ($t['criteria'] as $c) {
        if (!empty($c['done'])) {
            $cntDone++;
            break;
        }
    }
}

$newest = null;
foreach ($allTickets as $t) {
    if ($newest === null || (int) $t['updated'] > (int) $newest['updated']) {
        $newest = $t;
    }
}

/* 結論 */
$writeOk = false;
foreach ($results as $r) {
    if ($r[0] === '建立並寫入 data/_write-test.txt') {
        $writeOk = $r[2] === true;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>寫入診斷 · <?= e(SITE_TITLE) ?></title>
<link rel="stylesheet" href="assets/admin.css">
<style>
    .diag { width: min(900px, calc(100vw - 32px)); margin: 40px auto 64px; padding: 0 20px; }
    .diag h1 { margin: 0 0 6px; font-size: 1.5rem; }
    .diag table { width: 100%; border-collapse: collapse; margin: 18px 0 24px; font-size: .8125rem; }
    .diag th, .diag td { padding: 9px 10px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
    .diag th { color: var(--dim); font-weight: 600; width: 38%; }
    .diag td code { word-break: break-all; }
    .ok { color: var(--ok); font-weight: 700; }
    .bad { color: var(--danger); font-weight: 700; }
    .diag ul { padding-left: 20px; font-size: .875rem; line-height: 1.7; }
    .diag li { margin: 6px 0; }
</style>
</head>
<body>
<main class="diag">
    <p class="kicker">診斷</p>
    <h1>站台自檢</h1>
    <p class="muted small">上半部看伺服器上的檔案與工單資料（彈出視窗不顯示新欄位時先看這裡）；
    下半部測 <code>data/</code> 寫入權限，跑完會把測試檔刪掉。看完可以直接刪除 check.php。</p>

    <table>
        <tbody>
        <?php foreach ($results as [$label, $value, $state]): ?>
            <tr>
                <th><?= e((string) $label) ?></th>
                <td>
                    <?php if ($state === true): ?><span class="ok">✅</span> <?php endif; ?>
                    <?php if ($state === false): ?><span class="bad">❌</span> <?php endif; ?>
                    <code><?= e((string) $value) ?></code>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <h2 style="font-size:1.0625rem;margin:32px 0 8px">伺服器上的檔案是不是新版</h2>
    <p class="muted small">換版上傳後如果彈出視窗還是舊樣子，先看這一節：它直接讀你伺服器上的檔案，不是讀瀏覽器快取。</p>

    <table>
        <tbody>
        <?php foreach ($probes as $label => $okFlag): ?>
            <tr>
                <th><?= e((string) $label) ?></th>
                <td><?= $okFlag ? '<span class="ok">✅ 有</span>' : '<span class="bad">❌ 沒有</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ($oldUpload): ?>
        <p class="bad">伺服器上的檔案還是舊版：把整包 ZIP 重新解壓覆蓋（index.php、api.php、admin.php、ticket.php、
        assets/、lib/ 全部要換），再重新整理這一頁。</p>
    <?php else: ?>
        <p class="ok">檔案是新版。</p>
        <p class="muted small">如果瀏覽器還是看到舊樣子，按一次 <code>Ctrl+F5</code>（Mac：<code>Cmd+Shift+R</code>）強制重新下載；
        新版的 CSS／JS 網址本身帶了版本號（<code>app.js?v=…</code>），正常情況下不會再卡舊檔。
        如果還是舊的，就是伺服器的 PHP opcache 記住了舊程式：重啟 PHP（或 Web Station 裡重存一次 PHP 設定）即可。</p>
    <?php endif; ?>

    <table>
        <tbody>
        <?php foreach ($fileRows as $f): ?>
            <tr>
                <th><?= e($f['rel']) ?></th>
                <td>
                    <?= $f['exists'] ? '<span class="ok">✅</span>' : '<span class="bad">❌ 不存在</span>' ?>
                    <code><?= e($f['mtime']) ?>　<?= e($f['size']) ?></code>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <h2 style="font-size:1.0625rem;margin:32px 0 8px">工單資料裡到底有沒有這些欄位</h2>
    <p class="muted small">這一節是讀 <code>data/tickets/*.json</code>，跟畫面無關。如果這裡是 0，就是資料根本沒存進去，不是顯示問題。</p>

    <table>
        <tbody>
            <tr><th>工單總數</th><td><code><?= count($allTickets) ?> 張</code></td></tr>
            <tr><th>有填「完成標準」</th><td><code><?= $cntCriteria ?> 張</code><?= $cntDone > 0 ? '（其中 ' . $cntDone . ' 張有打勾）' : '' ?></td></tr>
            <tr><th>有填「相關的人」</th><td><code><?= $cntMembers ?> 張</code></td></tr>
            <tr><th>有填「引用連結」</th><td><code><?= $cntLinks ?> 張</code></td></tr>
        </tbody>
    </table>

    <?php if ($newest !== null): ?>
        <?php $pub = ticket_public($newest); ?>
        <p class="muted small">最近更新的一張：<strong><?= e($pub['id']) ?> <?= e($pub['title']) ?></strong>（<?= e($pub['updated']) ?>）</p>
        <table>
            <tbody>
                <tr><th>狀態 / 來源</th><td><code><?= e($pub['statusLabel']) ?> / <?= e($pub['source']) ?></code></td></tr>
                <tr><th>完成標準</th><td><code><?= $pub['criteria'] ? count($pub['criteria']) . ' 條：' . e(implode('；', array_map(static function (array $c): string {
                    return (!empty($c['done']) ? '[x] ' : '[ ] ') . $c['t'];
                }, $pub['criteria']))) : '（空）' ?></code></td></tr>
                <tr><th>相關的人</th><td><code><?= $pub['members'] ? e(implode('、', array_map(static function (array $m): string {
                    return $m['kindLabel'] . ':' . $m['name'];
                }, $pub['members']))) : '（空）' ?></code></td></tr>
                <tr><th>引用連結</th><td><code><?= $pub['links'] ? e(implode('、', array_map(static function (array $l): string {
                    return $l['label'] . ' ' . $l['ref'];
                }, $pub['links']))) : '（空）' ?></code></td></tr>
            </tbody>
        </table>
    <?php endif; ?>

    <h2 style="font-size:1.0625rem;margin:0 0 8px">怎麼看</h2>
    <?php if ($writeOk): ?>
        <p><strong>寫入是通的。</strong>如果 make-hash.php 還是說失敗，多半是 <code>data/passhash.txt</code> 已經存在（那是「拒絕覆寫」，不是寫入失敗），或者你剛剛改完權限還沒生效 —— 重新整理再試一次。</p>
    <?php else: ?>
        <p><strong>寫入真的被擋住了。</strong>看上面邊一項 ❌，對應下面的做法：</p>
        <ul>
            <li><strong>執行身分不是 <code>http</code></strong>（例如 <code>nobody</code>、<code>nginx</code>）：權限要開給「實際跑 PHP 的那個身分」，不是開給 http。群暉 Web Station → 指令碼語言設定 → PHP → 編輯，確認是「以 http 使用者身分執行」；不確定的話，直接把 ACL 也加給畫面上顯示的那個身分。</li>
            <li><strong>「data/ 存在＝否」</strong>：先在 File Station 手動建一個 <code>data</code> 資料夾，裡面再建 <code>tickets</code>，然後對 <code>data</code> 設權限。</li>
            <li><strong>is_writable 是「否」／權限 755、擁有者不是 http</strong>：File Station 右鍵 <code>data</code> → 屬性 → 權限 → 新增 → 使用者 <code>http</code> → 勾「讀取」全部 ＋「寫入」的建立檔案、建立資料夾、刪除 → <strong>套用到：此資料夾、子資料夾及檔案</strong>，並勾「套用到現有檔案及子資料夾」。</li>
            <li><strong>建立成功但 rename 失敗</strong>：資料夾少了「刪除」權限。原子寫入是「先寫暫存檔再改名」，改名要能覆蓋舊檔。</li>
            <li><strong>open_basedir 有值</strong>：主機把 PHP 限制在某個目錄，<code>data/</code> 不在清單內。要找主機商改，或把站搬進清單內的目錄。</li>
        </ul>
        <p class="muted small">臨時驗證用（測完記得改回 755／ACL）：SSH 執行 <code>chown -R http:http data &amp;&amp; chmod -R 775 data</code>，或 File Station 暫時給 777。777 不建議長期開著。</p>
    <?php endif; ?>

    <p class="muted small"><a href="admin.php">→ 去後台</a>　<a href="make-hash.php">→ 設定密碼</a></p>
</main>
</body>
</html>
