<?php
/**
 * 產生（或第一次設定）管理密碼。
 *
 * 三種用法，效果相同：
 *   1. 瀏覽器：make-hash.php?pwd=你的密碼
 *   2. 瀏覽器：打開 make-hash.php，用表單輸入（密碼不會出現在網址與主機紀錄裡，推薦）
 *   3. 終端機：php make-hash.php '你的密碼'
 *
 * 規則：
 *   data/passhash.txt 不存在或空白 → 產生 bcrypt hash 並寫入
 *   data/passhash.txt 已有內容     → 拒絕覆寫（避免外人亂改密碼）
 * 要換密碼：先用檔案管理員刪掉 data/passhash.txt，再跑一次本檔。
 */
declare(strict_types=1);

require __DIR__ . '/lib/core.php';

$isCli = PHP_SAPI === 'cli';

/* ── 取得密碼 ───────────────────────────────────────────── */

$pwd = '';
$source = '';

if ($isCli) {
    $pwd = (string) ($argv[1] ?? '');
    $source = 'cli';
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $pwd = (string) ($_POST['pwd'] ?? '');
    $source = 'form';
} elseif (isset($_GET['pwd'])) {
    $pwd = (string) $_GET['pwd'];
    $source = 'query';
}

/* ── 執行 ───────────────────────────────────────────────── */

$done = false;
$message = '';
$isError = false;
$skipped = false;
$shown = '';      // 只顯示、不寫入時，把 hash 放在這裡
$showOnly = isset($_GET['show']) || isset($_POST['show']);

if ($pwd === '' && $source !== '') {
    $isError = true;
    $message = '密碼不能空白。';
}

if ($pwd !== '' && !$isError) {
    if (strlen($pwd) < 8) {
        $isError = true;
        $message = '密碼至少 8 個字元。';
    }
}

if ($pwd !== '' && !$isError && $showOnly) {
    // 主機不讓 PHP 寫檔時的替代做法：只把 hash 印出來，由你自己貼進檔案
    $hash = password_hash($pwd, PASSWORD_BCRYPT, ['cost' => 12]);
    if (!is_string($hash) || $hash === '') {
        $isError = true;
        $message = '產生 hash 失敗，請確認 PHP 版本（需 5.5 以上）。';
    } else {
        $shown = $hash;
        $message = '這是你的 bcrypt hash：把它整行貼進 data/passhash.txt（覆蓋原內容），存檔後就能登入。';
    }
}

if ($pwd !== '' && !$isError && !$showOnly && passhash() !== null) {
    // 已存在：拒絕覆寫
    $isError = true;
    $skipped = true;
    $message = 'data/passhash.txt 已經存在，為了安全起見拒絕覆寫。要換密碼，請先用檔案管理員刪掉 data/passhash.txt，再重新執行本檔。';
}

if ($pwd !== '' && !$isError && !$showOnly) {
    ensure_data_dir();
    $hash = password_hash($pwd, PASSWORD_BCRYPT, ['cost' => 12]);
    if (!is_string($hash) || $hash === '') {
        $isError = true;
        $message = '產生 hash 失敗，請確認 PHP 版本（需 5.5 以上）。';
    } elseif (!atomic_write(data_path('passhash.txt'), $hash . "\n")) {
        $isError = true;
        $message = '寫入 data/passhash.txt 失敗，請確認 data/ 目錄可寫（權限建議 755／檔案 644）。可以打開 check.php 看是哪一步被擋住，或用下面「只顯示 hash」的方式自己貼檔。';
    } else {
        @chmod(data_path('passhash.txt'), 0640);
        $done = true;
        $message = '已寫入 data/passhash.txt。現在可以到 admin.php 登入。';
    }
}

/* ── 輸出 ───────────────────────────────────────────────── */

if ($isCli) {
    if ($source === 'cli' && $pwd !== '') {
        fwrite(STDOUT, ($isError ? '✗ ' : '✓ ') . $message . "\n");
        exit($isError ? 1 : 0);
    }
    fwrite(STDOUT, "用法：php make-hash.php '你的密碼'\n");
    exit(1);
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>設定管理密碼 · <?= e(SITE_TITLE) ?></title>
    <meta name="robots" content="noindex">
    <link rel="stylesheet" href="assets/admin.css">
</head>
<body class="login-body">
<main class="login-card">
    <a class="brand" href="index.php"><span class="brand-dot"></span><?= e(SITE_BRAND) ?></a>
    <h1>設定管理密碼</h1>

    <?php if ($source !== ''): ?>
        <?php if ($shown !== ''): ?>
            <p class="notice"><?= e($message) ?></p>
            <pre class="hashbox"><?= e($shown) ?></pre>
            <p class="muted small">存到 <code>data/passhash.txt</code>（只有這一行），然後開 <code>admin.php</code> 登入。這個模式不會寫入伺服器任何檔案。</p>
            <p><a class="btn" href="admin.php">前往登入</a></p>
        <?php elseif ($done): ?>
            <p class="notice"><?= e($message) ?></p>
            <p><a class="btn" href="admin.php">前往登入</a></p>
        <?php elseif ($skipped): ?>
            <p class="alert"><?= e($message) ?></p>
            <p class="muted small">目前的密碼沒有被改動。</p>
            <p><a class="btn" href="admin.php">回到登入頁</a></p>
        <?php else: ?>
            <p class="alert"><?= e($message) ?></p>
            <p><a class="btn" href="make-hash.php">重新輸入</a></p>
        <?php endif; ?>

    <?php else: ?>
        <p class="muted small">第一次使用時在這裡設定密碼。設定之後，這個頁面只會拒絕再改，不會成為別人改密碼的後門。</p>

        <form method="post" autocomplete="off">
            <label class="field">
                <span>新的管理密碼（至少 8 個字元）</span>
                <input type="password" name="pwd" required minlength="8" autofocus autocomplete="new-password">
            </label>
            <label class="checkline">
                <input type="checkbox" name="show" value="1">
                <span>只顯示 hash，不寫檔（主機不讓 PHP 寫入時用）</span>
            </label>
            <button class="btn" type="submit">產生並寫入 passhash.txt</button>
        </form>

        <p class="muted small" style="margin-top:18px">
            成功只會寫入 bcrypt hash，密碼本身不會存進伺服器任何地方。
            也可以在終端機執行 <code>php make-hash.php '你的密碼'</code>。
        </p>
    <?php endif; ?>

    <p class="muted small"><a href="index.php">← 回看板</a>　<a href="check.php">寫入診斷</a></p>
</main>
</body>
</html>
