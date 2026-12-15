/**
 * 後台看板：把卡片拖到別的欄，放開就存檔。
 *
 * 手機上不方便拖曳也沒關係，卡片右下角的「編輯」可以直接改狀態。
 */
(function () {
    'use strict';

    var board = document.querySelector('[data-admin-board]');
    if (!board) { return; }

    var meta = document.querySelector('meta[name="csrf"]');
    var csrf = meta ? meta.getAttribute('content') : '';
    var dragEl = null;

    function bodies() {
        return Array.prototype.slice.call(board.querySelectorAll('[data-col-body]'));
    }

    function refreshCounts() {
        bodies().forEach(function (body) {
            var col = body.closest('.col');
            var cards = body.querySelectorAll('.tcard').length;

            var counter = col.querySelector('[data-count]');
            if (counter) { counter.textContent = String(cards); }

            var empty = body.querySelector('.col-empty');
            if (cards === 0 && !empty) {
                var p = document.createElement('p');
                p.className = 'col-empty';
                p.textContent = '把卡片拖到這裡。';
                body.appendChild(p);
            } else if (cards > 0 && empty) {
                empty.remove();
            }
        });
    }

    board.querySelectorAll('.tcard[draggable="true"]').forEach(function (card) {
        card.addEventListener('dragstart', function (ev) {
            dragEl = card;
            card.classList.add('is-dragging');
            if (ev.dataTransfer) {
                ev.dataTransfer.effectAllowed = 'move';
                ev.dataTransfer.setData('text/plain', card.dataset.card || '');
            }
        });

        card.addEventListener('dragend', function () {
            card.classList.remove('is-dragging');
            board.querySelectorAll('.col').forEach(function (col) {
                col.classList.remove('is-over');
            });
            dragEl = null;
        });
    });

    board.querySelectorAll('.col').forEach(function (col) {
        col.addEventListener('dragover', function (ev) {
            ev.preventDefault();
            if (ev.dataTransfer) { ev.dataTransfer.dropEffect = 'move'; }
            col.classList.add('is-over');
        });

        col.addEventListener('dragleave', function (ev) {
            if (!col.contains(ev.relatedTarget)) {
                col.classList.remove('is-over');
            }
        });

        col.addEventListener('drop', function (ev) {
            ev.preventDefault();
            col.classList.remove('is-over');
            if (!dragEl) { return; }

            var body = col.querySelector('[data-col-body]');
            var status = col.dataset.status;
            var id = dragEl.dataset.card;
            var card = dragEl;
            dragEl = null;

            var empty = body.querySelector('.col-empty');
            if (empty) { empty.remove(); }
            body.appendChild(card);
            refreshCounts();

            fetch('api.php?action=move', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'fetch',
                    'X-CSRF': csrf,
                    'Accept': 'application/json'
                },
                credentials: 'same-origin',
                body: JSON.stringify({ id: id, status: status })
            }).then(function (res) {
                return res.json();
            }).then(function (data) {
                if (!data || !data.ok) {
                    throw new Error((data && data.error) || '存檔失敗');
                }
                // 存檔成功：更新「更新於」那一行
                var stamp = document.querySelector('[data-updated]');
                if (stamp && data.updated) {
                    stamp.textContent = '更新於 ' + data.updated;
                }
            }).catch(function (err) {
                window.alert(err.message + '\n重新整理後再試一次。');
                window.location.reload();
            });
        });
    });
})();
