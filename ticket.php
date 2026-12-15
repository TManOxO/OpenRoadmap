<?php
/**
 * 單張工單的獨立頁面。
 *
 * 平常點卡片會用彈出視窗（JS）；這個頁面是給「沒有 JavaScript」或
 * 直接分享連結的情況用的，內容與視窗完全一樣。
 */
declare(strict_types=1);

require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/tickets.php';

$id = normalise_ticket_id((string) ($_GET['id'] ?? ''));
$ticket = $id !== '' ? find_ticket($id) : null;
$isAdmin = admin_check();

if ($ticket === null) {
    http_response_code(404);
}

$statuses = ticket_statuses();
$priorities = ticket_priorities();
$types = ticket_types();
$sources = ticket_sources();

$status = $ticket ? $statuses[$ticket['status']] : $statuses['triage'];
$pri = $ticket ? $priorities[$ticket['priority']] : $priorities['normal'];
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $ticket ? e($ticket['id'] . ' · ' . $ticket['title']) : '找不到工單' ?> · <?= e(SITE_TITLE) ?></title>
<link rel="stylesheet" href="<?= e(asset('assets/app.css')) ?>">
</head>
<body>

<header class="top">
    <div class="wrap-wide top-in">
        <a class="brand" href="index.php"><span class="brand-dot"></span><?= e(SITE_BRAND) ?></a>
        <nav class="top-nav">
            <a class="quiet" href="index.php">← 回看板</a>
        </nav>
    </div>
</header>

<main class="wrap ticket-page">
<?php if (!$ticket): ?>
    <p class="kicker">路線圖</p>
    <h1>找不到這張工單</h1>
    <p class="lead">它可能已經被刪除，或編號打錯了。<a href="index.php">回看板</a>找找看。</p>
<?php else: ?>
    <p class="crumb muted small"><a href="index.php">路線圖</a> <span>/</span> <?= e($ticket['id']) ?></p>

    <div class="ticket-badges">
        <span class="badge" style="--c: <?= e($status['color']) ?>"><span class="badge-dot"></span><?= e($status['label']) ?></span>
        <span class="badge" style="--c: <?= e($pri['color']) ?>"><?= e($pri['label']) ?></span>
        <span class="chip"><?= e($ticket['area'] !== '' ? $ticket['area'] : '全部系統') ?></span>
        <?php if ($isAdmin): ?>
            <a class="mini-btn" href="admin.php?edit=<?= e(rawurlencode($ticket['id'])) ?>">編輯</a>
        <?php endif; ?>
    </div>

    <h1 class="ticket-h1"><?= e($ticket['title']) ?></h1>

    <?php if ($ticket['desc'] !== ''): ?>
        <div class="ticket-desc"><?= nl2br(e($ticket['desc'])) ?></div>
    <?php endif; ?>

    <?php if ($ticket['criteria']): ?>
        <h2 class="ticket-h2">完成標準</h2>
        <ul class="cs-crit">
            <?php foreach ($ticket['criteria'] as $c): ?>
                <?php // 已做到的標綠實心圓，未做到的留空心圓 ?>
                <li<?= !empty($c['done']) ? ' data-done' : '' ?>><?= e((string) $c['t']) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($ticket['links']): ?>
        <h2 class="ticket-h2">引用</h2>
        <ul class="cs-links">
            <?php foreach ($ticket['links'] as $l): ?>
                <li>
                    <a href="<?= e($l['url']) ?>" target="_blank" rel="noopener noreferrer nofollow">
                        <span class="lnk-label"><?= e($l['label']) ?></span>
                        <?php if ($l['ref'] !== ''): ?><span class="lnk-ref"><?= e($l['ref']) ?></span><?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <dl class="ticket-meta">
        <div><dt>狀態</dt><dd><?= e($status['label']) ?>（<?= e($status['en']) ?>）</dd></div>
        <div><dt>類型</dt><dd><?= e($types[$ticket['type']]['label']) ?></dd></div>
        <div><dt>優先級</dt><dd><?= e($pri['label']) ?></dd></div>
        <div><dt>範圍</dt><dd><?= e($ticket['area'] !== '' ? $ticket['area'] : '全部系統') ?></dd></div>
        <div><dt>負責人</dt><dd><?= e($ticket['owner'] !== '' ? $ticket['owner'] : '未分配') ?></dd></div>
        <div><dt>來源</dt><dd><?= e($sources[$ticket['source']]['label']) ?></dd></div>
        <?php // 相關的人：同一種身分合成一列，像圖裡的「Discord 用戶 @a @b @c」 ?>
        <?php
        $memberGroups = [];
        foreach ($ticket['members'] as $m) {
            $label = member_row_label((string) $m['kind']);
            $memberGroups[$label][] = $m['name'];
        }
        foreach ($memberGroups as $label => $names):
            ?>
            <div><dt><?= e($label) ?></dt>
                <dd class="cs-chips"><?php foreach ($names as $n): ?><span class="chip chip-person"><?= e($n) ?></span><?php endforeach; ?></dd>
            </div>
        <?php endforeach; ?>
        <div><dt>建立</dt><dd><?= e(fmt_date($ticket['created'])) ?></dd></div>
        <div><dt>更新</dt><dd><?= e(fmt_date($ticket['updated'])) ?></dd></div>
    </dl>

    <p class="muted small ticket-src">工單內容來自 data/tickets/<?= e($ticket['id']) ?>.json</p>
<?php endif; ?>
</main>

<footer class="foot">
    <div class="wrap-wide foot-grid">
        <div>
            <a class="brand" href="index.php"><span class="brand-dot"></span><?= e(SITE_BRAND) ?></a>
            <p class="muted small">一個公開的路線圖。不需要註冊，也沒有資料庫 —— 全部是純文字檔。</p>
        </div>
        <div>
            <h4>頁面</h4>
            <ul class="foot-links">
                <li><a href="index.php">路線圖</a></li>
                <li><a href="index.php#roadmap">提出想法</a></li>
                <li><a href="admin.php">管理</a></li>
            </ul>
        </div>
        <div>
            <h4>關於</h4>
            <ul class="foot-links">
                <li>不保存 IP</li>
                <li>不要求帳號</li>
                <li>工單公開顯示</li>
            </ul>
        </div>
    </div>
</footer>

</body>
</html>
