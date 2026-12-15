/**
 * 前台互動：提出想法的表單、點卡片彈出內容。
 *
 * 沒有 JavaScript 也能用：卡片是正常的連結，會開 ticket.php。
 */
(function () {
    'use strict';

    var ideaDialog = document.getElementById('idea-dialog');
    var cardDialog = document.getElementById('card-dialog');
    var ideaForm = document.getElementById('idea-form');

    /* ── 開關 ───────────────────────────────────────────── */

    function openDialog(dialog) {
        if (!dialog) { return; }
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', 'open');
        }
    }

    function closeDialog(dialog) {
        if (!dialog) { return; }
        if (typeof dialog.close === 'function') {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }

    document.querySelectorAll('[data-open-idea]').forEach(function (el) {
        el.addEventListener('click', function (ev) {
            ev.preventDefault();
            openDialog(ideaDialog);
            var input = ideaForm && ideaForm.querySelector('input[name="title"]');
            if (input) { window.setTimeout(function () { input.focus(); }, 60); }
        });
    });

    document.querySelectorAll('[data-close]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            closeDialog(btn.closest('dialog'));
        });
    });

    [ideaDialog, cardDialog].forEach(function (dialog) {
        if (!dialog) { return; }
        dialog.addEventListener('click', function (ev) {
            if (ev.target === dialog) { closeDialog(dialog); }
        });
    });

    /* ── 提出想法 ───────────────────────────────────────── */

    function showFormError(msg) {
        if (!ideaForm) { return; }
        var box = ideaForm.querySelector('[data-error]');
        if (!box) { return; }
        box.textContent = msg;
        box.hidden = false;
    }

    if (ideaForm) {
        ideaForm.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var btn = ideaForm.querySelector('button[type="submit"]');
            var box = ideaForm.querySelector('[data-error]');
            if (box) { box.hidden = true; }
            if (btn) { btn.disabled = true; }

            fetch('api.php', {
                method: 'POST',
                body: new FormData(ideaForm),
                headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' },
                credentials: 'same-origin'
            }).then(function (res) {
                return res.json().catch(function () { return { ok: false, error: '伺服器沒有回應，請再試一次。' }; });
            }).then(function (data) {
                if (!data || !data.ok) {
                    throw new Error((data && data.error) || '送出失敗，請再試一次。');
                }
                window.location.href = 'index.php?added=' + encodeURIComponent(data.id) + '#roadmap';
            }).catch(function (err) {
                showFormError(err.message || '送出失敗，請再試一次。');
                if (btn) { btn.disabled = false; }
            });
        });
    }

    /* ── 卡片內容 ───────────────────────────────────────── */

    function metaRow(label, value) {
        var wrap = document.createElement('div');
        var dt = document.createElement('dt');
        var dd = document.createElement('dd');
        dt.textContent = label;
        dd.textContent = value;
        wrap.appendChild(dt);
        wrap.appendChild(dd);
        return wrap;
    }

    function fillCard(t) {
        var set = function (sel, text) {
            var node = cardDialog.querySelector(sel);
            if (node) { node.textContent = text; }
        };

        set('[data-cs-id]', t.id);

        var status = cardDialog.querySelector('[data-cs-status]');
        if (status) {
            status.textContent = t.statusLabel;
            status.style.setProperty('--c', t.statusColor);
        }

        set('[data-cs-title]', t.title);

        var desc = cardDialog.querySelector('[data-cs-desc]');
        if (desc) {
            desc.textContent = t.desc || '（沒有補充描述）';
            desc.style.color = t.desc ? '' : 'var(--dim)';
        }

        var critHead = cardDialog.querySelector('[data-cs-crit-head]');
        var critList = cardDialog.querySelector('[data-cs-crit]');
        if (critList) {
            critList.innerHTML = '';
            var has = t.criteria && t.criteria.length > 0;
            (t.criteria || []).forEach(function (item) {
                // 舊資料是純字串，新資料是 { t, done }
                var text = typeof item === 'string' ? item : (item && item.t) || '';
                var done = typeof item === 'string' ? true : !!(item && item.done);
                var li = document.createElement('li');
                if (done) { li.setAttribute('data-done', ''); }
                var mark = document.createElement('span');
                mark.className = 'crit-mark';
                mark.setAttribute('aria-hidden', 'true');
                var label = document.createElement('span');
                label.className = 'crit-text';
                label.textContent = text;
                li.appendChild(mark);
                li.appendChild(label);
                critList.appendChild(li);
            });
            if (!has) {
                // 空的也講清楚，免得看起來像「壞掉、乜都唔顯示」
                var emptyLi = document.createElement('li');
                emptyLi.className = 'crit-empty';
                emptyLi.textContent = '尚未填寫完成標準';
                critList.appendChild(emptyLi);
            }
            critList.hidden = false;
            if (critHead) { critHead.hidden = false; }
        }

        /* 引用連結放在右邊表格裡（像圖裡的「GitHub #399」那一列），這裡不再重複一份 */

        var meta = cardDialog.querySelector('[data-cs-meta]');
        if (meta) {
            meta.innerHTML = '';
            var rows = [
                ['狀態', t.statusLabel],
                ['類型', t.typeLabel],
                ['優先級', t.priorityLabel],
                ['範圍', t.area],
                ['負責人', t.owner],
                ['來源', t.source]
            ];

            // 相關的人：同一種身分合成一列，後面排成 chips（如「Discord 用戶」＋ @a @b @c）
            var groups = [];
            (t.members || []).forEach(function (m) {
                var g = null;
                var rowLabel = m.kindRow || m.kindLabel;
                for (var i = 0; i < groups.length; i++) {
                    if (groups[i].label === rowLabel) { g = groups[i]; break; }
                }
                if (!g) {
                    g = { label: rowLabel, names: [] };
                    groups.push(g);
                }
                g.names.push(m.name);
            });

            rows.forEach(function (row) {
                meta.appendChild(metaRow(row[0], row[1]));
            });

            groups.forEach(function (g) {
                var wrap = document.createElement('div');
                var dt = document.createElement('dt');
                var dd = document.createElement('dd');
                dd.className = 'cs-chips';
                dt.textContent = g.label;
                g.names.forEach(function (name) {
                    var chip = document.createElement('span');
                    chip.className = 'chip chip-person';
                    chip.textContent = name;
                    dd.appendChild(chip);
                });
                wrap.appendChild(dt);
                wrap.appendChild(dd);
                meta.appendChild(wrap);
            });

            (t.links || []).forEach(function (l) {
                var wrap = document.createElement('div');
                var dt = document.createElement('dt');
                var dd = document.createElement('dd');
                var a = document.createElement('a');
                a.className = 'cs-link';
                a.href = l.url;
                a.target = '_blank';
                a.rel = 'noopener noreferrer nofollow';
                var ref = document.createElement('span');
                ref.className = 'lnk-ref';
                ref.textContent = l.ref || '開啟';
                a.appendChild(ref);
                dt.textContent = l.label || '連結';
                dd.appendChild(a);
                wrap.appendChild(dt);
                wrap.appendChild(dd);
                meta.appendChild(wrap);
            });

            if (!groups.length) {
                var noneWrap = document.createElement('div');
                var noneDt = document.createElement('dt');
                var noneDd = document.createElement('dd');
                noneDt.textContent = '相關的人';
                noneDd.className = 'cs-none';
                noneDd.textContent = '—';
                noneWrap.appendChild(noneDt);
                noneWrap.appendChild(noneDd);
                meta.appendChild(noneWrap);
            }

            meta.appendChild(metaRow('建立', t.created));
            meta.appendChild(metaRow('更新', t.updated));
        }
    }

    document.querySelectorAll('a.tcard[data-card]').forEach(function (link) {
        link.addEventListener('click', function (ev) {
            if (ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey || ev.button !== 0) { return; }
            ev.preventDefault();

            fetch('api.php?action=card&id=' + encodeURIComponent(link.dataset.card), {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            }).then(function (res) {
                return res.json();
            }).then(function (data) {
                if (!data || !data.ok) { throw new Error('missing'); }
                fillCard(data.ticket);
                openDialog(cardDialog);
            }).catch(function () {
                window.location.href = link.href;
            });
        });
    });

    /* ── 剛提出的卡片：閃一下並捲到它 ─────────────────────── */

    var params = new URLSearchParams(window.location.search);

    var added = params.get('added');
    if (added) {
        var card = document.querySelector('a.tcard[data-card="' + added.replace(/"/g, '') + '"]');
        if (card) {
            card.setAttribute('data-flash', '');
            card.scrollIntoView({ block: 'center', behavior: 'smooth' });
            window.setTimeout(function () { card.removeAttribute('data-flash'); }, 2200);
        }
    }

    if (params.has('idea')) {
        openDialog(ideaDialog);
    }

    var failure = params.get('error');
    if (failure) {
        openDialog(ideaDialog);
        showFormError(failure);
    }

    /* ── 直接開某一張：index.php?card=RD-5 ─────────────────── */

    var deep = params.get('card');
    if (deep) {
        fetch('api.php?action=card&id=' + encodeURIComponent(deep), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json();
        }).then(function (data) {
            if (data && data.ok) {
                fillCard(data.ticket);
                openDialog(cardDialog);
            }
        }).catch(function () { /* 忽略：只是深連結 */ });
    }
})();
