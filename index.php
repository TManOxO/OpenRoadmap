<?php
/**
 * 主頁：路線圖看板。
 *
 * 全部由 PHP 直接輸出（關掉 JavaScript 也看得到內容）：
 * 卡片是 <a href="ticket.php?id=…">，JS 有開的話改成彈出視窗。
 */
declare(strict_types=1);

require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/tickets.php';

start_session();

$groups = tickets_by_status();
$counts = ticket_counts();
$statuses = ticket_statuses();
$priorities = ticket_priorities();
$types = ticket_types();
$kinds = member_kinds();
$updated = roadmap_updated_at();
$total = array_sum($counts);
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(SITE_TITLE) ?> · <?= e(SITE_BRAND) ?></title>
<meta name="description" content="<?= e(HERO_LEAD) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/app.css')) ?>">
</head>
<body>

<header class="top">
    <div class="wrap-wide top-in">
        <a class="brand" href="index.php"><span class="brand-dot"></span><?= e(SITE_BRAND) ?></a>
        <nav class="top-nav">
            <a class="quiet" href="#roadmap">路線圖</a>
            <a class="quiet" href="admin.php">管理</a>
        </nav>
    </div>
</header>

<main>
    <section class="hero wrap-wide">
        <p class="kicker"><?= e(HERO_KICKER) ?></p>
        <h1><?= e(HERO_TITLE) ?></h1>
        <p class="lead"><?= e(HERO_LEAD) ?></p>
    </section>

    <section class="board-sec" id="roadmap">
        <div class="wrap-wide">
            <div class="sec-head">
                <div class="sec-title">
                    <h2>路線圖</h2>
                    <p class="muted">每一張工單都來自一句話。打開一張，看它在哪、從哪來、什麼時候算完成。</p>
                </div>
                <div class="sec-actions">
                    <button type="button" class="btn-idea" data-open-idea>
                        <span class="btn-idea-ico">✦</span>提出想法
                    </button>
                    <span class="muted small" data-updated>
                        <?= $updated > 0 ? '更新於 ' . e(fmt_date($updated)) : '還沒有任何工單' ?>
                        <?php if ($total > 0): ?>· 共 <?= $total ?> 張<?php endif; ?>
                    </span>
                </div>
            </div>

            <div class="board">
                <?php foreach ($statuses as $key => $meta): ?>
                    <div class="col" data-status="<?= e($key) ?>">
                        <div class="col-head">
                            <span class="col-dot" style="background: <?= e($meta['color']) ?>"></span>
                            <span class="col-name"><?= e($meta['label']) ?></span>
                            <span class="col-en"><?= e($meta['en']) ?></span>
                            <span class="col-count"><?= (int) $counts[$key] ?></span>
                        </div>
                        <div class="col-body" data-col-body="<?= e($key) ?>">
                            <?php if (!$groups[$key]): ?>
                                <p class="col-empty">這裡暫時沒有內容。</p>
                            <?php else: ?>
                                <?php foreach ($groups[$key] as $t): ?>
                                    <?php $pri = $priorities[$t['priority']]; ?>
                                    <a class="tcard" href="ticket.php?id=<?= e(rawurlencode($t['id'])) ?>"
                                       data-card="<?= e($t['id']) ?>">
                                        <div class="tcard-top">
                                            <span class="tid"><?= e($t['id']) ?></span>
                                            <span class="badge" style="--c: <?= e($pri['color']) ?>"><?= e($pri['label']) ?></span>
                                        </div>
                                        <h3 class="tcard-title"><?= e($t['title']) ?></h3>
                                        <?php if ($t['desc'] !== ''): ?>
                                            <p class="tcard-note"><?= e(mb_substr($t['desc'], 0, 60, 'UTF-8')) ?></p>
                                        <?php endif; ?>
                                        <div class="tcard-foot">
                                            <?php if ($t['owner'] !== ''): ?>
                                                <span class="chip">@<?= e($t['owner']) ?></span>
                                            <?php endif; ?>
                                            <?php
                                            // 成員：只顯示第一位，其餘收成 +N；跟負責人同名就不重複顯示
                                            $people = [];
                                            foreach ($t['members'] as $m) {
                                                $nm = ltrim((string) $m['name'], '@');
                                                if ($nm !== '' && $nm !== $t['owner']) {
                                                    $people[] = $nm;
                                                }
                                            }
                                            ?>
                                            <?php if ($people): ?>
                                                <span class="chip chip-person">@<?= e($people[0]) ?><?= count($people) > 1 ? ' +' . (count($people) - 1) : '' ?></span>
                                            <?php endif; ?>
                                            <span class="chip"><?= e($t['area'] !== '' ? $t['area'] : '全部系統') ?></span>
                                            <?php if ($t['links']): ?>
                                                <span class="chip chip-link" title="<?= e($t['links'][0]['label']) ?>">↗</span>
                                            <?php endif; ?>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($total === 0): ?>
                <p class="board-note muted">看板還是空的。按右上角「提出想法」，第一個想法就會出現在「待評估」。</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="wrap-wide how">
        <div class="how-item">
            <span class="how-n">1</span>
            <h3>提出一句話</h3>
            <p class="muted">不用註冊。想法會直接進入「待評估」，公開、純文字、匿名。</p>
        </div>
        <div class="how-item">
            <span class="how-n">2</span>
            <h3>站長整理</h3>
            <p class="muted">評估後決定做或不做，補上完成標準，卡片就開始沿著看板往右走。</p>
        </div>
        <div class="how-item">
            <span class="how-n">3</span>
            <h3>做完就標完成</h3>
            <p class="muted">每張卡片的最後更新時間都寫在裡面，點開就看得到。</p>
        </div>
    </section>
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
                <li><a href="#roadmap" data-open-idea>提出想法</a></li>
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

<!-- 提出想法 -->
<dialog class="sheet" id="idea-dialog">
    <form method="post" action="api.php" id="idea-form" novalidate>
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="token" value="<?= e(form_token()) ?>">
        <div class="sheet-head">
            <span class="sheet-icon">✦</span>
            <h2>提出想法</h2>
            <button type="button" class="icon-btn" data-close aria-label="關閉"><svg width="11" height="11" viewBox="0 0 11 11" aria-hidden="true"><path d="M1.2 1.2l8.6 8.6M9.8 1.2L1.2 9.8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></button>
        </div>
        <p class="sheet-lead muted">告訴我們接下來該做什麼。你的想法會進入「待評估」，其他人也看得到。</p>

        <label class="field">
            <span>用一句話說出你的想法</span>
            <input type="text" name="title" maxlength="<?= (int) MAX_TITLE ?>" required
                   placeholder="例如：一個能同時暫停所有下載的按鈕">
        </label>

        <label class="field">
            <span>詳細說明（可選）</span>
            <textarea name="desc" rows="4" maxlength="<?= (int) MAX_DESC ?>"
                      placeholder="為什麼重要、你會怎麼用、你用什麼系統。"></textarea>
        </label>

        <label class="field">
            <span>用在哪個系統（可選）</span>
            <input type="text" name="area" maxlength="40" list="area-list" placeholder="全部系統">
            <datalist id="area-list">
                <?php foreach (AREA_SUGGESTIONS as $a): ?>
                    <option value="<?= e($a) ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </label>

        <!-- 身分：先選你是哪種人，再填自己的名字（截圖裡「Discord 用戶」那一行） -->
        <div class="field-row">
            <label class="field">
                <span>你是誰（可選）</span>
                <select name="kind">
                    <option value="">不想說</option>
                    <?php foreach ($kinds as $kk => $kmeta): ?>
                        <option value="<?= e($kk) ?>"><?= e($kmeta['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field grow">
                <span>你的名稱（可選）</span>
                <input type="text" name="member" maxlength="60" placeholder="@你的名稱">
            </label>
        </div>

        <label class="field">
            <span>引用連結（可選，一行一個，最多 <?= (int) MAX_LINKS ?> 個）</span>
            <textarea name="links" rows="2" placeholder="https://github.com/…/issues/399&#10;https://www.reddit.com/r/…/comments/…"></textarea>
        </label>

        <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">

        <div class="sheet-foot">
            <span class="muted small">公開、純文字、匿名。站長會在「待評估」看到它。</span>
            <button type="submit" class="btn-idea">發送想法</button>
        </div>
        <p class="form-error" data-error hidden></p>
    </form>
</dialog>

<!-- 工單內容（內容由 JS 從 api.php 取回後填入） -->
<dialog class="sheet card-sheet" id="card-dialog">
    <div class="cs-head">
        <span class="badge tid" data-cs-id></span>
        <span class="badge" data-cs-status></span>
        <button type="button" class="icon-btn" data-close aria-label="關閉"><svg width="11" height="11" viewBox="0 0 11 11" aria-hidden="true"><path d="M1.2 1.2l8.6 8.6M9.8 1.2L1.2 9.8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></button>
    </div>
    <h2 class="cs-title" data-cs-title></h2>
    <div class="cs-body">
        <div class="cs-main">
            <h4>描述</h4>
            <p class="cs-desc" data-cs-desc></p>
            <h4 data-cs-crit-head hidden>完成標準</h4>
            <ul class="cs-crit" data-cs-crit hidden></ul>
        </div>
        <dl class="cs-meta" data-cs-meta></dl>
    </div>
    <p class="cs-foot muted small">唯讀：只有站長能修改這張工單。</p>
</dialog>

<script src="<?= e(asset('assets/app.js')) ?>" defer></script>
</body>
</html>
