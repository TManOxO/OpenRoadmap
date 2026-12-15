<?php
/**
 * 管理後台：登入、拖曳看板、新增／編輯／刪除工單。
 *
 * 密碼是 data/passhash.txt 裡的 bcrypt hash，程式碼裡沒有明文；
 * 換掉那個檔案，這裡的舊登入下一個請求就失效。
 */
declare(strict_types=1);

require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/tickets.php';

start_session();

$isLogin = admin_check();
$hasPassword = passhash() !== null;
$notice = '';
$error = '';

/* ── 登入 ───────────────────────────────────────────────── */

if (!$isLogin && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $throttle = login_throttle();
    if ((int) ($throttle['until'] ?? 0) > time()) {
        $mins = (int) ceil(((int) $throttle['until'] - time()) / 60);
        $error = '連續打錯太多次，請等 ' . $mins . ' 分鐘再試。';
    } elseif (!$hasPassword) {
        $error = '這個站還沒有設定密碼。';
    } elseif (password_verify((string) ($_POST['password'] ?? ''), (string) passhash())) {
        login_clear();
        admin_login((string) passhash());
        header('Location: admin.php', true, 303);
        exit;
    } else {
        login_fail();
        $error = '密碼不對。';
    }
}

/* ── 已登入後的操作 ─────────────────────────────────────── */

if ($isLogin && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'logout') {
        admin_logout();
        header('Location: admin.php', true, 303);
        exit;
    }

    if (!csrf_ok((string) ($_POST['csrf'] ?? ''))) {
        $error = '表單驗證失敗，請重新整理再試一次。';
    } elseif ($action === 'save') {
        $id = normalise_ticket_id((string) ($_POST['id'] ?? ''));
        $isNew = $id === '';
        if ($isNew) {
            $id = next_ticket_id();
        }
        $existing = $isNew ? null : find_ticket($id);

        $title = clean_text((string) ($_POST['title'] ?? ''), MAX_TITLE);
        if (mb_strlen($title, 'UTF-8') < 2) {
            $error = '標題不能空白（至少兩個字）。';
        } else {
            // 完成標準：一行一條，[x]／✅ 開頭＝已完成
            $criteria = criteria_from_lines((string) ($_POST['criteria'] ?? ''));

            // 相關的人：一行一筆「類型: 名稱」，可一次貼多個
            $members = members_from_lines((string) ($_POST['members'] ?? ''));

            // 引用連結：一行一筆「標籤|網址」或只有網址
            $links = normalise_links(links_from_lines((string) ($_POST['links'] ?? '')));

            // 來源：後台可以改，而且清單本身也能在「選項」頁增刪
            $source = clean_text((string) ($_POST['source'] ?? ''), 24);
            if (!option_exists('sources', $source)) {
                $source = (string) ($existing['source'] ?? 'admin');
            }

            $ticket = [
                'id' => $id,
                'status' => (string) ($_POST['status'] ?? 'triage'),
                'priority' => (string) ($_POST['priority'] ?? 'normal'),
                'type' => (string) ($_POST['type'] ?? 'other'),
                'area' => clean_text((string) ($_POST['area'] ?? ''), 40),
                'owner' => clean_text((string) ($_POST['owner'] ?? ''), 40),
                'source' => $source,
                'title' => $title,
                'desc' => clean_text((string) ($_POST['desc'] ?? ''), MAX_DESC, true),
                'criteria' => $criteria,
                'members' => $members,
                'links' => $links,
                'order' => (int) ($_POST['order'] ?? 100),
                'created' => $existing['created'] ?? time(),
            ];
            if (save_ticket($ticket)) {
                header('Location: admin.php?msg=' . rawurlencode($isNew ? '已新增 ' . $id : '已儲存 ' . $id), true, 303);
                exit;
            }
            $error = '寫入失敗，請確認 data/tickets 可以寫入。';
        }
    } elseif ($action === 'opt_add') {
        // 新增一個「來源」或「身分類型」
        $group = (string) ($_POST['group'] ?? '');
        $label = clean_text((string) ($_POST['label'] ?? ''), 40);
        $key = strtolower(trim((string) ($_POST['key'] ?? '')));
        if ($label === '') {
            $error = '名稱不能空白。';
        } elseif ($key !== '' && preg_match('/^[a-z][a-z0-9_-]{1,23}$/', $key) !== 1) {
            $error = '代號只能用小寫英文字母、數字、- 與 _，而且要以字母開頭（2–24 個字元）。';
        } else {
            [$ok, $msg] = option_add($group, $label, $key);
            if ($ok) {
                header('Location: admin.php?options=1&msg=' . rawurlencode('已新增「' . $label . '」'), true, 303);
                exit;
            }
            $error = $msg;
        }
    } elseif ($action === 'opt_del') {
        [$ok, $msg] = option_delete((string) ($_POST['group'] ?? ''), (string) ($_POST['key'] ?? ''));
        if ($ok) {
            header('Location: admin.php?options=1&msg=' . rawurlencode('已刪除'), true, 303);
            exit;
        }
        $error = $msg;
    } elseif ($action === 'delete') {
        $id = normalise_ticket_id((string) ($_POST['id'] ?? ''));
        if (delete_ticket($id)) {
            header('Location: admin.php?msg=' . rawurlencode('已刪除 ' . $id), true, 303);
            exit;
        }
        $error = '找不到這張工單。';
    }
}

if (!empty($_GET['msg'])) {
    $notice = (string) $_GET['msg'];
}

/* ── 未登入：登入畫面 ───────────────────────────────────── */

if (!$isLogin) {
    ?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>管理 · <?= e(SITE_TITLE) ?></title>
<link rel="stylesheet" href="<?= e(asset('assets/admin.css')) ?>">
</head>
<body class="login-body">
<main class="login-card">
    <a class="brand" href="index.php"><span class="brand-dot"></span><?= e(SITE_BRAND) ?></a>
    <h1>管理後台</h1>
    <?php if (!$hasPassword): ?>
        <p class="muted">這個站還沒有設定密碼。</p>
        <p class="muted small">先在瀏覽器打開
            <code>make-hash.php?pwd=你的密碼</code>，把密碼寫進
            <code>data/passhash.txt</code>，再回來這裡登入。</p>
    <?php else: ?>
        <p class="muted small">只有站長能改工單；其他人看得到內容但不能修改。</p>
        <?php if ($error !== ''): ?>
            <p class="alert"><?= e($error) ?></p>
        <?php endif; ?>
        <form method="post" autocomplete="off">
            <input type="hidden" name="action" value="login">
            <label class="field">
                <span>密碼</span>
                <input type="password" name="password" required autofocus>
            </label>
            <button class="btn" type="submit">登入</button>
        </form>
    <?php endif; ?>
    <p class="muted small"><a href="index.php">← 回看板</a></p>
</main>
</body>
</html>
    <?php
    exit;
}

/* ── 已登入：工單編輯畫面 ───────────────────────────────── */

$statuses = ticket_statuses();
$priorities = ticket_priorities();
$types = ticket_types();
$sources = ticket_sources();

$editId = normalise_ticket_id((string) ($_GET['edit'] ?? ''));
$isNewTicket = isset($_GET['new']);
$editing = null;

if ($editId !== '') {
    $editing = find_ticket($editId);
    if ($editing === null) {
        $error = '找不到這張工單。';
    }
}

if ($isNewTicket || $editing !== null) {
    $form = $editing ?? [
        'id' => '',
        'status' => 'triage',
        'priority' => 'normal',
        'type' => 'feature',
        'area' => '',
        'owner' => '',
        'title' => (string) ($_POST['title'] ?? ''),
        'desc' => (string) ($_POST['desc'] ?? ''),
        'criteria' => [],
        'members' => [],
        'links' => [],
        'source' => 'admin',
        'order' => 100,
    ];
    $fileId = $form['id'] !== '' ? $form['id'] : '（存檔時自動編號）';
    ?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $isNewTicket ? '新增工單' : '編輯 ' . e($editing['id']) ?> · <?= e(SITE_TITLE) ?></title>
<link rel="stylesheet" href="<?= e(asset('assets/admin.css')) ?>">
</head>
<body>
<header class="top">
    <div class="wrap top-in">
        <a class="brand" href="index.php"><span class="brand-dot"></span><?= e(SITE_BRAND) ?></a>
        <nav class="top-nav">
            <a class="quiet" href="admin.php">← 回看板</a>
        </nav>
    </div>
</header>

<main class="wrap edit-page">
    <p class="crumb muted small"><a href="admin.php">後台</a> <span>/</span> <?= $isNewTicket ? '新增工單' : e($editing['id']) ?></p>
    <h1><?= $isNewTicket ? '新增工單' : '編輯工單' ?></h1>
    <p class="muted small">一張工單就是一個檔案：<code>data/tickets/<?= e($fileId) ?>.json</code></p>

    <?php if ($error !== ''): ?>
        <p class="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <form method="post" class="edit-form">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <?php if (!$isNewTicket): ?>
            <input type="hidden" name="id" value="<?= e($form['id']) ?>">
        <?php endif; ?>

        <div class="row">
            <label class="field">
                <span>狀態</span>
                <select name="status">
                    <?php foreach ($statuses as $key => $meta): ?>
                        <option value="<?= e($key) ?>" <?= $form['status'] === $key ? 'selected' : '' ?>><?= e($meta['label']) ?>（<?= e($meta['en']) ?>）</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span>優先級</span>
                <select name="priority">
                    <?php foreach ($priorities as $key => $meta): ?>
                        <option value="<?= e($key) ?>" <?= $form['priority'] === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span>類型</span>
                <select name="type">
                    <?php foreach ($types as $key => $meta): ?>
                        <option value="<?= e($key) ?>" <?= $form['type'] === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span>來源</span>
                <select name="source">
                    <?php foreach ($sources as $key => $meta): ?>
                        <option value="<?= e($key) ?>" <?= ($form['source'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <label class="field">
            <span>標題</span>
            <input type="text" name="title" maxlength="<?= (int) MAX_TITLE ?>" required value="<?= e($form['title']) ?>">
        </label>

        <label class="field">
            <span>描述</span>
            <textarea name="desc" rows="6" maxlength="<?= (int) MAX_DESC ?>" placeholder="這是什麼、為什麼要做、決定是什麼。"><?= e($form['desc']) ?></textarea>
        </label>

        <label class="field">
            <span>完成標準（一行一條，最多 <?= (int) MAX_CRITERIA ?> 條；已做到的用 <code>[x]</code> 開頭）</span>
            <textarea name="criteria" rows="4" placeholder="[x] 書面決定，並說明理由&#10;[ ] 上架 Flathub，並在 Linux 頁面放上連結"><?= e(criteria_lines((array) $form['criteria'])) ?></textarea>
        </label>

        <label class="field">
            <span>相關的人（一行可 tag 多人，最多 <?= (int) MAX_MEMBERS ?> 人）</span>
            <textarea name="members" rows="4" placeholder="discord: @0xcynj4x @acoe08 @apl_bls_06404&#10;player: @某玩家、@另一個&#10;github: @shivamsourav"><?= e(members_lines((array) ($form['members'] ?? []))) ?></textarea>
            <span class="hint muted small">
                格式「類型: 名稱」，同一行用空白、逗號或頓號分隔就可以一次 tag 多人；存檔後這裡會自動按類型收成一行。
                類型可用：<?php foreach (member_kinds() as $kk => $km): ?><code><?= e($kk) ?></code> <?= e($km['label']) ?>　<?php endforeach; ?>（沒寫類型的當成「討論成員」）
            </span>
        </label>

        <label class="field">
            <span>引用連結（一行一筆，格式「標籤|網址」或只有網址，最多 <?= (int) MAX_LINKS ?> 筆）</span>
            <textarea name="links" rows="2" placeholder="GitHub|https://github.com/owner/repo/issues/399&#10;https://www.reddit.com/r/…/comments/…"><?= e(links_lines((array) ($form['links'] ?? []))) ?></textarea>
            <span class="hint muted small">標籤與 #編號會自動從網址推出來，也可以自己覆寫。</span>
        </label>

        <div class="row">
            <label class="field grow">
                <span>範圍</span>
                <input type="text" name="area" maxlength="40" list="area-list" value="<?= e($form['area']) ?>" placeholder="全部系統 / Windows / macOS / 網站">
                <datalist id="area-list">
                    <?php foreach (AREA_SUGGESTIONS as $a): ?>
                        <option value="<?= e($a) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </label>
            <label class="field">
                <span>負責人</span>
                <input type="text" name="owner" maxlength="40" value="<?= e($form['owner']) ?>" placeholder="留空＝未分配">
            </label>
            <label class="field">
                <span>排序</span>
                <input type="number" name="order" min="0" max="9999" step="10" value="<?= (int) $form['order'] ?>">
            </label>
        </div>

        <div class="edit-actions">
            <button class="btn" type="submit">儲存工單</button>
            <a class="mini-btn" href="admin.php">取消</a>
        </div>
    </form>

    <?php if (!$isNewTicket): ?>
        <form method="post" class="danger-zone" onsubmit="return confirm('刪除這張工單？檔案會被直接移除，不能復原。');">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= e($form['id']) ?>">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <button class="link-btn" type="submit">刪除這張工單</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
    <?php
    exit;
}

/* ── 已登入：選項管理（來源／身分類型 自行增刪） ─────────── */

if (isset($_GET['options'])) {
    $allOptions = options_all();
    // 統計「有幾張工單在用」，同一張工單只算一次
    $useCount = ['sources' => [], 'kinds' => []];
    foreach (load_tickets() as $t) {
        $sk = (string) $t['source'];
        $useCount['sources'][$sk] = ($useCount['sources'][$sk] ?? 0) + 1;
        $seen = [];
        foreach ($t['members'] as $m) {
            $mk = (string) $m['kind'];
            if (isset($seen[$mk])) {
                continue;
            }
            $seen[$mk] = true;
            $useCount['kinds'][$mk] = ($useCount['kinds'][$mk] ?? 0) + 1;
        }
    }
    $groups = [
        'sources' => ['title' => '來源', 'hint' => '工單右上角「來源」那一欄用得到，例如「來自 Discord」。'],
        'kinds' => ['title' => '身分類型', 'hint' => '提出想法時可以選的身分，也是工單裡「Discord 用戶」那幾列的分組方式。'],
    ];
    ?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>來源與身分 · <?= e(SITE_TITLE) ?></title>
<link rel="stylesheet" href="<?= e(asset('assets/admin.css')) ?>">
</head>
<body>
<header class="top">
    <div class="wrap top-in">
        <a class="brand" href="index.php"><span class="brand-dot"></span><?= e(SITE_BRAND) ?></a>
        <nav class="top-nav">
            <a class="quiet" href="admin.php">看板</a>
            <form method="post" class="inline-form">
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <button class="quiet link-btn" type="submit">登出</button>
            </form>
        </nav>
    </div>
</header>

<main class="wrap edit-page">
    <p class="crumb muted small"><a href="admin.php">後台</a> <span>/</span> 來源與身分</p>
    <h1>來源與身分類型</h1>
    <p class="muted small">這兩份清單存在 <code>data/options.json</code>，你在這裡加的名字，首頁的選單和工單的彈窗馬上就會跟著變。</p>

    <?php if ($notice !== ''): ?>
        <p class="notice"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <?php foreach ($groups as $gkey => $gmeta): ?>
        <section class="opt-block">
            <h2><?= e($gmeta['title']) ?></h2>
            <p class="muted small"><?= e($gmeta['hint']) ?></p>
            <ul class="opt-list">
                <?php foreach ($allOptions[$gkey] as $item): ?>
                    <?php $used = (int) ($useCount[$gkey][(string) $item['k']] ?? 0); ?>
                    <li>
                        <span class="opt-label"><?= e((string) $item['label']) ?></span>
                        <code class="opt-key"><?= e((string) $item['k']) ?></code>
                        <?php if ($used > 0): ?>
                            <span class="opt-used"><?= $used ?> 張工單在用</span>
                        <?php endif; ?>
                        <form method="post" class="inline-form" onsubmit="return confirm('刪除「<?= e((string) $item['label']) ?>」？');">
                            <input type="hidden" name="action" value="opt_del">
                            <input type="hidden" name="group" value="<?= e($gkey) ?>">
                            <input type="hidden" name="key" value="<?= e((string) $item['k']) ?>">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <button class="mini-btn" type="submit" <?= $used > 0 ? 'disabled title="還有工單在用"' : '' ?>>刪除</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>

            <form method="post" class="opt-add">
                <input type="hidden" name="action" value="opt_add">
                <input type="hidden" name="group" value="<?= e($gkey) ?>">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <label class="field grow">
                    <span>新增<?= e($gmeta['title']) ?></span>
                    <input type="text" name="label" maxlength="40" required placeholder="<?= $gkey === 'sources' ? '例如：來自 Steam 討論區' : '例如：Steam 玩家' ?>">
                </label>
                <label class="field">
                    <span>代號（可留空）</span>
                    <input type="text" name="key" maxlength="24" placeholder="steam" pattern="[a-z][a-z0-9_-]{1,23}">
                </label>
                <button class="btn" type="submit">新增</button>
            </form>
        </section>
    <?php endforeach; ?>

    <p class="muted small">刪除時會檢查：還有工單在用的選項不能刪，免得舊卡片顯示一個不存在的來源。</p>
</main>
</body>
</html>
    <?php
    exit;
}

/* ── 已登入：看板（可拖曳） ─────────────────────────────── */

$groups = tickets_by_status();
$counts = ticket_counts();
$updated = roadmap_updated_at();
$total = array_sum($counts);
$todayStart = strtotime('today');
$newToday = 0;
foreach (load_tickets() as $t) {
    if ((int) $t['created'] >= $todayStart) {
        $newToday++;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<title>管理 · <?= e(SITE_TITLE) ?></title>
<link rel="stylesheet" href="<?= e(asset('assets/admin.css')) ?>">
</head>
<body>

<header class="top">
    <div class="wrap-wide top-in">
        <a class="brand" href="index.php"><span class="brand-dot"></span><?= e(SITE_BRAND) ?></a>
        <nav class="top-nav">
            <a class="quiet" href="index.php">看板</a>
            <a class="quiet" href="admin.php?options=1">來源與身分</a>
            <form method="post" class="inline-form">
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <button class="quiet link-btn" type="submit">登出</button>
            </form>
        </nav>
    </div>
</header>

<main class="wrap-wide admin-main">
    <div class="admin-head">
        <div>
            <h1>路線圖管理</h1>
            <p class="muted small">
                共 <?= $total ?> 張；今天新增 <?= $newToday ?> 張<span data-updated><?= $updated > 0 ? '；更新於 ' . e(fmt_date($updated)) : '' ?></span>。
                <strong>按住卡片拖到其他欄</strong>就會馬上存檔。
            </p>
        </div>
        <a class="btn" href="admin.php?new=1">＋ 新增工單</a>
    </div>

    <?php if ($notice !== ''): ?>
        <p class="notice"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <div class="board" data-admin-board>
        <?php foreach ($statuses as $key => $meta): ?>
            <div class="col" data-status="<?= e($key) ?>">
                <div class="col-head">
                    <span class="col-dot" style="background: <?= e($meta['color']) ?>"></span>
                    <span class="col-name"><?= e($meta['label']) ?></span>
                    <span class="col-en"><?= e($meta['en']) ?></span>
                    <span class="col-count" data-count="<?= e($key) ?>"><?= (int) $counts[$key] ?></span>
                </div>
                <div class="col-body" data-col-body="<?= e($key) ?>">
                    <?php if (!$groups[$key]): ?>
                        <p class="col-empty">把卡片拖到這裡。</p>
                    <?php else: ?>
                        <?php foreach ($groups[$key] as $t): ?>
                            <?php $pri = $priorities[$t['priority']]; ?>
                            <article class="tcard" draggable="true" data-card="<?= e($t['id']) ?>">
                                <div class="tcard-top">
                                    <span class="tid"><?= e($t['id']) ?></span>
                                    <span class="badge" style="--c: <?= e($pri['color']) ?>"><?= e($pri['label']) ?></span>
                                </div>
                                <h3 class="tcard-title"><?= e($t['title']) ?></h3>
                                <?php if ($t['desc'] !== ''): ?>
                                    <p class="tcard-note"><?= e(mb_substr($t['desc'], 0, 50, 'UTF-8')) ?></p>
                                <?php endif; ?>
                                <div class="tcard-foot">
                                    <span class="chip"><?= e($t['owner'] !== '' ? '@' . $t['owner'] : '未分配') ?></span>
                                    <span class="chip"><?= e($t['area'] !== '' ? $t['area'] : '全部系統') ?></span>
                                    <a class="card-edit" href="admin.php?edit=<?= e(rawurlencode($t['id'])) ?>">編輯</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <p class="muted small admin-tip">
        手機上拖不動的話，直接點卡片的「編輯」改狀態就好。拖曳只是省時間。
    </p>
</main>

<script src="<?= e(asset('assets/admin.js')) ?>" defer></script>
</body>
</html>
