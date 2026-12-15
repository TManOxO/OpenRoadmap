<?php
/**
 * 核心：路徑、資料存放、登入驗證、共用小工具。
 *
 * 資料全部寫在 data/ 目錄，格式是純文字，沒有資料庫：
 *   data/passhash.txt   管理密碼的 bcrypt hash（由 make-hash.php 產生）
 *   data/secret.txt     表單權杖與頻率限制用的密鑰（第一次執行自動產生）
 *   data/seq.txt        工單編號計數器
 *   data/tickets/*.json 一張工單一個檔案
 *   data/rate.json      提出想法的頻率紀錄
 *   data/login.json     登入失敗次數
 */
declare(strict_types=1);

// 這個檔案只供其他 PHP include；被人直接用網址打開就回 403。
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

require __DIR__ . '/config.php';

date_default_timezone_set(APP_TZ);

define('APP_ROOT', dirname(__DIR__));

/* ── 基本工具 ───────────────────────────────────────────── */

/** 輸出用跳脫（所有顯示到畫面的文字都要經過這裡） */
function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** data/ 目錄下的絕對路徑 */
function data_path(string $name = ''): string
{
    return APP_ROOT . '/data' . ($name !== '' ? '/' . $name : '');
}

/**
 * 確保 data/ 存在，且一定有一份封鎖外網存取的 .htaccess。
 * 就算打包時漏了 data/，第一次執行也會自動補上。
 */
function ensure_data_dir(): void
{
    $dir = data_path();
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $htaccess = $dir . '/.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, deny_all_htaccess());
        @chmod($htaccess, 0644);
    }
}

/** Apache 2.2 與 2.4 都吃得下的「拒絕全部」規則 */
function deny_all_htaccess(): string
{
    return "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
         . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
}

/** 安全的寫檔：先寫暫存檔再 rename，避免寫到一半斷線留下半個檔案 */
function atomic_write(string $path, string $content): bool
{
    $tmp = $path . '.tmp' . bin2hex(random_bytes(3));
    if (@file_put_contents($tmp, $content) === false) {
        return false;
    }
    @chmod($tmp, 0664);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/** 以檔案鎖對某個 JSON 檔做「讀 → 改 → 寫」 */
function store_update(string $name, callable $mutator)
{
    ensure_data_dir();
    $file = data_path($name . '.json');
    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        return null;
    }
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
    if (!is_array($data)) {
        $data = [];
    }
    $result = $mutator($data);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    @chmod($file, 0664);
    return $result;
}

function store_read(string $name, array $fallback = []): array
{
    $file = data_path($name . '.json');
    if (!is_file($file)) {
        return $fallback;
    }
    $data = json_decode((string) @file_get_contents($file), true);
    return is_array($data) ? $data : $fallback;
}

/* ── 來源識別（不保存 IP） ───────────────────────────────── */

/** 讀取或建立本站的隨機密鑰 */
function site_secret(): string
{
    ensure_data_dir();
    $file = data_path('secret.txt');
    if (is_file($file)) {
        $s = trim((string) @file_get_contents($file));
        if ($s !== '') {
            return $s;
        }
    }
    $s = bin2hex(random_bytes(32));
    atomic_write($file, $s . "\n");
    return $s;
}

/** 客人真正的來源 IP（只在 TRUST_PROXY 開啟時才看代理標頭） */
function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (TRUST_PROXY) {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $h) {
            if (!empty($_SERVER[$h])) {
                $candidate = trim(explode(',', (string) $_SERVER[$h])[0]);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    $ip = $candidate;
                    break;
                }
            }
        }
    }
    return $ip !== '' ? $ip : '0.0.0.0';
}

/**
 * 來源指紋：IP 加上站台密鑰再雜湊，只留前 16 碼。
 * 原始 IP 不落地，無法從檔案反推是誰。
 */
function client_id(): string
{
    return substr(hash_hmac('sha256', client_ip(), site_secret()), 0, 16);
}

/* ── 文字清理 ───────────────────────────────────────────── */

/** 去掉控制字元、收斂空白、限制長度 */
function clean_text(string $raw, int $max, bool $multiline = false): string
{
    $raw = str_replace(["\r\n", "\r"], "\n", $raw);
    $raw = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $raw) ?? '';
    if ($multiline) {
        $raw = preg_replace('/\n{3,}/u', "\n\n", $raw) ?? '';
        $raw = trim($raw);
    } else {
        $raw = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
    }
    if (function_exists('mb_substr')) {
        return mb_substr($raw, 0, $max, 'UTF-8');
    }
    return substr($raw, 0, $max);
}

/* ── 無狀態表單權杖（不用 cookie 也擋得住跨站張貼） ───────── */

function form_token(): string
{
    $ts = (string) time();
    $sig = substr(hash_hmac('sha256', $ts . '|' . client_id(), site_secret()), 0, 32);
    return $ts . '.' . $sig;
}

function form_token_ok(?string $token): bool
{
    if (!is_string($token) || strpos($token, '.') === false) {
        return false;
    }
    [$ts, $sig] = explode('.', $token, 2);
    if (!ctype_digit($ts) || strlen($sig) !== 32) {
        return false;
    }
    if (abs(time() - (int) $ts) > 7200) {   // 兩小時後失效
        return false;
    }
    $expect = substr(hash_hmac('sha256', $ts . '|' . client_id(), site_secret()), 0, 32);
    return hash_equals($expect, $sig);
}

/* ── 頻率限制 ───────────────────────────────────────────── */

/**
 * 檢查這個來源現在能不能提出想法。
 * 回傳 ['ok' => bool, 'wait' => 還要等幾秒, 'reason' => 文字]
 */
function post_allowed(): array
{
    $cid = client_id();
    $now = time();
    $rec = store_read('rate', [])[$cid] ?? null;
    if (!is_array($rec)) {
        return ['ok' => true, 'wait' => 0, 'reason' => ''];
    }
    $last = (int) ($rec['t'] ?? 0);
    if ($last > 0 && $now - $last < POST_COOLDOWN) {
        $wait = POST_COOLDOWN - ($now - $last);
        return ['ok' => false, 'wait' => $wait, 'reason' => '剛剛才提過一張，等 ' . $wait . ' 秒再試。'];
    }
    $day = (string) ($rec['day'] ?? '');
    $count = (int) ($rec['n'] ?? 0);
    if ($day === date('Y-m-d') && $count >= DAILY_LIMIT) {
        return ['ok' => false, 'wait' => 0, 'reason' => '今天已經提了 ' . DAILY_LIMIT . ' 張，明天再來。'];
    }
    return ['ok' => true, 'wait' => 0, 'reason' => ''];
}

/** 記一次「已提出」 */
function post_record(): void
{
    $cid = client_id();
    $now = time();
    $day = date('Y-m-d');
    store_update('rate', function (array &$d) use ($cid, $now, $day) {
        $rec = $d[$cid] ?? ['t' => 0, 'day' => $day, 'n' => 0];
        if ((string) ($rec['day'] ?? '') !== $day) {
            $rec['day'] = $day;
            $rec['n'] = 0;
        }
        $rec['t'] = $now;
        $rec['n'] = (int) $rec['n'] + 1;
        $d[$cid] = $rec;
        // 清掉兩天前的紀錄，檔案不會一直長大
        foreach ($d as $k => $v) {
            if (!is_array($v) || (int) ($v['t'] ?? 0) < $now - 172800) {
                if ($k !== $cid) {
                    unset($d[$k]);
                }
            }
        }
    });
}

/* ── 登入 ───────────────────────────────────────────────── */

/** 讀取 passhash.txt 的內容；不存在或空白就回傳 null */
function passhash(): ?string
{
    $file = data_path('passhash.txt');
    if (!is_file($file)) {
        return null;
    }
    $hash = trim((string) @file_get_contents($file));
    return $hash !== '' ? $hash : null;
}

/** 由 hash 推出的指紋：passhash.txt 一被換掉，指紋就對不上 */
function hash_fingerprint(string $hash): string
{
    return hash('sha256', 'fingerprint:' . $hash);
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || (int) ($_SERVER['SERVER_PORT'] ?? 80) === 443;

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $https,      // 只有在 HTTPS 下才加 Secure
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function admin_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(SESSION_NAME, '', [
            'expires' => time() - 42000,
            'path' => $p['path'],
            'domain' => $p['domain'],
            'secure' => (bool) $p['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_destroy();
}

/**
 * 是否已登入，且仍然有效。
 * 三個條件同時成立才算：session 有登入旗標、hash 指紋相符、未超過閒置時間。
 */
function admin_check(): bool
{
    start_session();
    if (empty($_SESSION['admin']) || empty($_SESSION['fp'])) {
        return false;
    }
    $hash = passhash();
    if ($hash === null) {
        return false;
    }
    if (!hash_equals(hash_fingerprint($hash), (string) $_SESSION['fp'])) {
        // passhash.txt 被換掉了 → 舊 session 立刻作廢
        admin_logout();
        return false;
    }
    if (time() - (int) ($_SESSION['last'] ?? 0) > IDLE_TIMEOUT) {
        admin_logout();
        return false;
    }
    $_SESSION['last'] = time();
    return true;
}

/** 登入後寫入 session；同時換一個新的 session id，避免固定攻擊 */
function admin_login(string $hash): void
{
    start_session();
    session_regenerate_id(true);
    $_SESSION['admin'] = 1;
    $_SESSION['fp'] = hash_fingerprint($hash);
    $_SESSION['last'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

/** 管理操作的 CSRF 權杖（存在 session，隨表單或標頭送出） */
function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return (string) $_SESSION['csrf'];
}

function csrf_ok(?string $token): bool
{
    start_session();
    return is_string($token) && $token !== '' && hash_equals((string) ($_SESSION['csrf'] ?? ''), $token);
}

/** 登入嘗試失敗紀錄，避免有人慢慢猜密碼 */
function login_throttle(): array
{
    $cid = client_id();
    $now = time();
    $state = store_update('login', function (array &$d) use ($cid, $now) {
        foreach ($d as $k => $v) {
            if (!is_array($v) || ($v['t'] ?? 0) < $now - 3600) {
                unset($d[$k]);
            }
        }
        return $d[$cid] ?? ['n' => 0, 't' => $now, 'until' => 0];
    });
    return is_array($state) ? $state : ['n' => 0, 't' => $now, 'until' => 0];
}

function login_fail(): void
{
    $cid = client_id();
    $now = time();
    store_update('login', function (array &$d) use ($cid, $now) {
        $rec = $d[$cid] ?? ['n' => 0, 't' => $now, 'until' => 0];
        $rec['n'] = (int) $rec['n'] + 1;
        $rec['t'] = $now;
        if ($rec['n'] >= 5) {          // 連續錯 5 次，鎖 15 分鐘
            $rec['until'] = $now + 900;
            $rec['n'] = 0;
        }
        $d[$cid] = $rec;
    });
}

function login_clear(): void
{
    $cid = client_id();
    store_update('login', function (array &$d) use ($cid) {
        unset($d[$cid]);
    });
}

/* ── 顯示輔助 ───────────────────────────────────────────── */

/** 時間顯示：12月14日 21:56 */
function fmt_time(int $ts): string
{
    return (int) date('n', $ts) . '月' . (int) date('j', $ts) . '日 ' . date('H:i', $ts);
}

/** 日期顯示：2026 年 11 月 5 日 */
function fmt_date(int $ts): string
{
    return date('Y', $ts) . ' 年 ' . (int) date('n', $ts) . ' 月 ' . (int) date('j', $ts) . ' 日';
}

/** 把純文字裡面的網址變成可點的連結，其餘一律跳脫 */
function linkify(string $text): string
{
    $safe = e($text);
    $safe = preg_replace(
        '~((?:https?://|www\.)[^\s<]+)~iu',
        '<a href="$1" target="_blank" rel="nofollow noopener noreferrer">$1</a>',
        $safe
    ) ?? $safe;
    return str_replace('href="www.', 'href="https://www.', $safe);
}

/**
 * 資源網址：自動帶上檔案的修改時間當版本號（assets/app.js?v=1797332...）。
 *
 * 為什麼要這樣：換版上傳之後，瀏覽器還抱著舊的 app.js／app.css，
 * 就會出現「後台明明有新欄位，彈出視窗卻還是舊樣子」這種鬼故事。
 * 檔案一改，網址就變，瀏覽器非重新下載不可。
 */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = __DIR__ . '/../' . $path;
    $ver = is_file($file) ? (string) filemtime($file) : '1';
    return $path . '?v=' . $ver;
}
