/**
 * Articles standard : liste, fiche (ventes / achats), historiques de prix.
 * Données : ispagStd { ajax_url, nonce, saved, error, confirm_delete_article, confirm_delete_purchase }
 */
(function () {
    'use strict';
    if (typeof ispagStd === 'undefined') return;

    function post(action, data) {
        var body = new URLSearchParams();
        body.append('action', 'ispag_std_' + action);
        body.append('nonce', ispagStd.nonce);
        Object.keys(data).forEach(function (k) {
            if (Array.isArray(data[k])) data[k].forEach(function (v) { body.append(k + '[]', v); });
            else body.append(k, data[k]);
        });
        return fetch(ispagStd.ajax_url, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) throw new Error((res.data && res.data.message) || ispagStd.error);
                return res.data || {};
            });
    }

    function say(el, text, isError) {
        var box = el && el.closest('.ispag-std-wrap') ? el.closest('.ispag-std-inline-form, .ispag-std-head, label, .ispag-std-supplier') : null;
        var msg = (box && box.querySelector('.ispag-std-msg')) || document.querySelector('.ispag-std-head .ispag-std-msg');
        if (!msg) return;
        msg.textContent = text;
        msg.classList.toggle('is-error', !!isError);
        clearTimeout(msg._t);
        msg._t = setTimeout(function () { msg.textContent = ''; }, isError ? 6000 : 2000);
    }

    // Liste : clic sur une ligne
    document.addEventListener('click', function (e) {
        var row = e.target.closest('.ispag-std-row');
        if (row && !e.target.closest('a, button, input, select')) window.location.href = row.dataset.href;
    });

    // Modification en masse : la barre n'apparaît que si au moins une case est cochée
    var selAll = document.getElementById('ispag-std-sel-all');
    var bulkBar = document.getElementById('ispag-std-bulk');
    var refreshBulk = function () {
        var boxes = document.querySelectorAll('.ispag-std-sel'), n = document.querySelectorAll('.ispag-std-sel:checked').length;
        if (selAll) { selAll.checked = n > 0 && n === boxes.length; selAll.indeterminate = n > 0 && n < boxes.length; }
        if (!bulkBar) return;
        bulkBar.style.display = n > 0 ? 'flex' : 'none';
        bulkBar.querySelector('.ispag-std-bulk-count').textContent = ispagStd.bulk_count.replace('%d', n);
    };
    if (selAll) {
        selAll.addEventListener('change', function () {
            document.querySelectorAll('.ispag-std-sel').forEach(function (c) { c.checked = selAll.checked; });
            refreshBulk();
        });
    }
    document.addEventListener('change', function (e) { if (e.target.closest('.ispag-std-sel')) refreshBulk(); });
    var bulkClose = document.getElementById('ispag-std-bulk-close');
    if (bulkClose) bulkClose.addEventListener('click', function () {
        document.querySelectorAll('.ispag-std-sel').forEach(function (c) { c.checked = false; });
        refreshBulk();
    });
    var bulkBtn = document.getElementById('ispag-std-bulk-apply');
    if (bulkBtn) {
        var bulkMsg = bulkBar.querySelector('.ispag-std-bulk-msg');
        var bulkSay = function (text, isError) { bulkMsg.textContent = text; bulkMsg.classList.toggle('is-error', !!isError); };
        bulkBtn.addEventListener('click', function () {
            var ids = Array.prototype.map.call(document.querySelectorAll('.ispag-std-sel:checked'), function (c) { return c.value; });
            if (!ids.length) { bulkSay(ispagStd.bulk_none, true); return; }
            var data = { ids: ids };
            bulkBar.querySelectorAll('[data-bulk]').forEach(function (f) { data[f.dataset.bulk] = f.value; });
            bulkBtn.disabled = true;
            bulkSay('…', false);
            post('bulk', data).then(function (d) {
                bulkSay(ispagStd.bulk_done.replace('%1$d', d.done).replace('%2$d', d.failed), d.failed > 0);
                setTimeout(function () { window.location.reload(); }, d.failed > 0 ? 2500 : 800);
            }).catch(function (err) { bulkBtn.disabled = false; bulkSay(err.message, true); });
        });
    }

    // Liens accessoire → article : les articles cochés sont les accessoires ; on cherche les articles auxquels ils se rapportent
    var linkToggle = document.getElementById('ispag-std-link-toggle');
    if (linkToggle && bulkBar) {
        var linkPanel = document.getElementById('ispag-std-link-panel'), linkQ = document.getElementById('ispag-std-link-q');
        var linkRes = document.getElementById('ispag-std-link-results'), linkPicked = document.getElementById('ispag-std-link-picked');
        var picked = {}, linkTimer = null, linkItems = [];
        var bulkMsgLink = function (text, isError) {
            // Message dans le panneau (visible même si la barre est hors écran) et dans la barre
            [document.getElementById('ispag-std-link-msg'), bulkBar.querySelector('.ispag-std-bulk-msg')].forEach(function (m) { if (!m) return; m.textContent = text; m.classList.toggle('is-error', !!isError); });
        };
        var renderPicked = function () {
            linkPicked.innerHTML = '';
            Object.keys(picked).forEach(function (id) {
                var chip = document.createElement('span'); chip.className = 'ispag-std-link-chip'; chip.textContent = picked[id] + ' ';
                var x = document.createElement('button'); x.type = 'button'; x.textContent = '\u00d7'; x.dataset.id = id; chip.appendChild(x); linkPicked.appendChild(chip);
            });
        };
        // Résultats de la dernière recherche, sans les articles déjà choisis (ils sont dans la liste du bas : on libère la place)
        var renderResults = function () {
            linkRes.innerHTML = '';
            linkItems.forEach(function (it) {
                if (picked[it.Id]) return;
                var li = document.createElement('li'); li.dataset.id = it.Id; li.dataset.label = (it.ref ? it.ref + ' \u2014 ' : '') + it.title; li.textContent = li.dataset.label; linkRes.appendChild(li);
            });
        };
        linkToggle.addEventListener('click', function () { linkPanel.hidden = !linkPanel.hidden; if (!linkPanel.hidden) linkQ.focus(); });
        linkQ.addEventListener('input', function () {
            clearTimeout(linkTimer);
            linkTimer = setTimeout(function () {
                if (linkQ.value.trim().length < 2) { linkItems = []; linkRes.innerHTML = ''; return; }
                post('link_search', { q: linkQ.value.trim() }).then(function (d) {
                    linkItems = d.items;
                    if (!linkItems.length) { linkRes.innerHTML = ''; var li = document.createElement('li'); li.className = 'is-empty'; li.textContent = ispagStd.link_none; linkRes.appendChild(li); return; }
                    renderResults();
                }).catch(function (err) { bulkMsgLink(err.message, true); });
            }, 250);
        });
        linkRes.addEventListener('click', function (e) { var li = e.target.closest('li[data-id]'); if (!li) return; picked[li.dataset.id] = li.dataset.label; renderPicked(); renderResults(); });
        linkPicked.addEventListener('click', function (e) { var b = e.target.closest('button[data-id]'); if (!b) return; delete picked[b.dataset.id]; renderPicked(); renderResults(); });
        linkPanel.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-link-mode]'); if (!btn) return;
            var ids = Array.prototype.map.call(document.querySelectorAll('.ispag-std-sel:checked'), function (c) { return c.value; });
            if (!ids.length) { bulkMsgLink(ispagStd.bulk_none, true); return; }
            if (!Object.keys(picked).length) { bulkMsgLink(ispagStd.link_pick, true); return; }
            btn.disabled = true; bulkMsgLink('\u2026', false);
            post('link', { ids: ids, targets: Object.keys(picked), mode: btn.dataset.linkMode }).then(function (d) {
                btn.disabled = false;
                // Vider la sélection des articles cibles (chips), la recherche et ses résultats : prêt pour un nouveau lien
                picked = {}; linkItems = []; linkQ.value = ''; linkRes.innerHTML = ''; renderPicked();
                bulkMsgLink(ispagStd.link_done.replace('%1$d', d.changed).replace('%2$d', d.requested), false);
            }).catch(function (err) { btn.disabled = false; bulkMsgLink(err.message, true); });
        });
    }

    // Fiche article : retirer un lien d'accessoire
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.ispag-std-unlink');
        if (!b) return;
        e.preventDefault();
        if (!window.confirm(ispagStd.confirm_unlink)) return;
        post('link', { ids: [b.dataset.accessory], targets: [b.dataset.article], mode: 'unlink' }).then(function () {
            var li = b.closest('li'); if (li) li.remove();
        }).catch(function (err) { window.alert(err.message); });
    });

    // Stock : seuil minimum et quantité à commander, modifiables dans la liste (enregistrés dès que la case perd le focus)
    document.addEventListener('change', function (e) {
        var inp = e.target.closest('.ispag-std-th');
        if (!inp) return;
        var id = inp.dataset.id, row = inp.closest('tr');
        var min = row.querySelector('.ispag-std-th[data-field="min"]'), reorder = row.querySelector('.ispag-std-th[data-field="reorder"]');
        inp.classList.remove('is-saved', 'is-error');
        post('save_threshold', { id: id, min: min.value || 0, reorder: reorder.value || 0 }).then(function (d) {
            inp.classList.add('is-saved'); setTimeout(function () { inp.classList.remove('is-saved'); }, 1500);
            var badge = row.querySelector('.ispag-std-stock-cell [data-role="free"]');
            if (badge) badge.classList.toggle('is-warn', !!d.low);
        }).catch(function () { inp.classList.add('is-error'); });
    });

    // Fiche article : réglage du réapprovisionnement
    var thForm = document.getElementById('ispag-std-th-form');
    if (thForm) {
        thForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var data = { id: thForm.dataset.id, min: thForm.min.value || 0, reorder: thForm.reorder.value || 0 };
            if (thForm.supplier) data.supplier = thForm.supplier.value;
            post('save_threshold', data).then(function () { say(thForm, ispagStd.saved, false); })
                .catch(function (err) { say(thForm, err.message, true); });
        });
    }

    // Onglet Stock : libérer une réservation (confirmation avec avertissements) / réserver pour un projet en attente
    function reloadOnStockTab() { location.hash = 'stock'; location.reload(); }
    document.addEventListener('click', function (e) {
        var open = e.target.closest('.ispag-std-release-open');
        if (open) {
            var panel = open.closest('tr').nextElementSibling;
            if (panel) panel.hidden = !panel.hidden;
            return;
        }
        var panel2 = e.target.closest('.ispag-std-release-panel');
        if (panel2) {
            if (e.target.closest('.ispag-std-release-cancel')) {
                panel2.hidden = true;
                panel2.querySelector('.ispag-std-release-ok').checked = false;
                panel2.querySelector('.ispag-std-release-confirm').disabled = true;
            } else if (e.target.closest('.ispag-std-release-confirm')) {
                var btn = e.target.closest('.ispag-std-release-confirm');
                var msg = panel2.querySelector('.ispag-std-msg');
                btn.disabled = true;
                post('release_reservation', {
                    id: panel2.closest('table').dataset.id, line_id: panel2.dataset.line,
                    confirm: panel2.querySelector('.ispag-std-release-ok').checked ? 1 : 0
                }).then(reloadOnStockTab).catch(function (err) {
                    btn.disabled = false; msg.textContent = err.message; msg.classList.add('is-error');
                });
            }
            return;
        }
        var res = e.target.closest('.ispag-std-reserve');
        if (res) {
            var tr = res.closest('tr'), m = tr.querySelector('.ispag-std-msg');
            res.disabled = true;
            post('reserve_line', { id: tr.closest('table').dataset.id, line_id: tr.dataset.line })
                .then(function (d) {
                    if (d.message) { m.textContent = d.message; m.classList.remove('is-error'); setTimeout(reloadOnStockTab, 7000); }
                    else reloadOnStockTab();
                }).catch(function (err) {
                    res.disabled = false; m.textContent = err.message; m.classList.add('is-error');
                });
        }
    });
    document.addEventListener('change', function (e) {
        var cb = e.target.closest('.ispag-std-release-ok');
        if (cb) cb.closest('.ispag-std-release-panel').querySelector('.ispag-std-release-confirm').disabled = !cb.checked;
    });

    // Nouvel article
    var toggle = document.getElementById('ispag-std-new-toggle');
    var newForm = document.getElementById('ispag-std-new-form');
    if (toggle && newForm) {
        toggle.addEventListener('click', function () { newForm.style.display = newForm.style.display === 'none' ? 'flex' : 'none'; });
        newForm.addEventListener('submit', function (e) {
            e.preventDefault();
            post('create', { title: newForm.title.value, type: newForm.type.value })
                .then(function (d) { window.location.href = d.url; })
                .catch(function (err) { say(newForm, err.message, true); });
        });
    }

    // Onglets de la fiche
    document.addEventListener('click', function (e) {
        var tab = e.target.closest('.ispag-std-tab');
        if (!tab) return;
        var wrap = tab.closest('.ispag-std-sheet');
        wrap.querySelectorAll('.ispag-std-tab').forEach(function (t) { t.classList.toggle('is-active', t === tab); t.classList.toggle('active', t === tab); });   // « active » : style des onglets des projets (thème)
        wrap.querySelectorAll('.ispag-std-pane').forEach(function (p) {
            var on = p.dataset.pane === tab.dataset.tab;
            p.classList.toggle('is-active', on);
            p.hidden = !on;
        });
        try { history.replaceState(null, '', '#' + tab.dataset.tab); } catch (err) {}
    });
    var hash = (location.hash || '').replace('#', '');
    if (hash) { var t = document.querySelector('.ispag-std-tab[data-tab="' + hash + '"]'); if (t) t.click(); }

    // Champs enregistrés automatiquement au changement
    document.addEventListener('change', function (e) {
        var f = e.target.closest('.ispag-std-field');
        if (!f || f.disabled || f.readOnly) return;
        var scope = f.dataset.scope;
        var action = scope === 'purchase' ? 'save_purchase_field' : 'save_sales_field';
        f.classList.remove('is-saved', 'is-error');
        post(action, { id: f.dataset.id, field: f.dataset.field, value: f.type === 'checkbox' ? (f.checked ? 1 : 0) : f.value })
            .then(function (d) {
                if (typeof d.value !== 'undefined' && f.tagName !== 'SELECT' && f.type !== 'checkbox') f.value = d.value;
                f.classList.add('is-saved');
                say(f, ispagStd.saved);
                if (f.dataset.field === 'image' || f.dataset.field === 'TypeArticle') location.reload();
            })
            .catch(function (err) { f.classList.add('is-error'); say(f, err.message, true); });
    });

    // Formulaire des piquages : complète la clé « ports » du JSON de la configuration technique
    (function () {
        var ed = document.querySelector('.ispag-std-ports');
        var ta = document.querySelector('.ispag-std-json');
        if (!ed || !ta) return;
        var body = ed.querySelector('tbody');
        var tpl = ed.querySelector('template');
        function parse() {
            try { var o = JSON.parse(ta.value || '{}'); return o && typeof o === 'object' && !Array.isArray(o) ? o : null; } catch (e) { return null; }
        }
        function kindOf(tr) {
            var sel = tr.querySelector('[data-k="function"]');
            var o = sel.options[sel.selectedIndex];
            return o ? o.getAttribute('data-kind') || 'port' : 'port';
        }
        function refreshRow(tr) {                      // « Autre » : champ libre ; accessoire : ni diamètre, ni quantité, ni hauteur
            var sel = tr.querySelector('[data-k="function"]');
            tr.querySelector('[data-k="custom"]').hidden = sel.value !== '__other';
            tr.classList.toggle('is-accessory', kindOf(tr) === 'accessory');
        }
        function addRow(p) {
            var tr = tpl.content.firstElementChild.cloneNode(true);
            var sel = tr.querySelector('[data-k="function"]');
            var fn = p.function || '';
            var known = fn !== '' && !!sel.querySelector('option[value="' + fn.replace(/["\\]/g, '') + '"]');
            if (fn && !known) { sel.value = '__other'; tr.querySelector('[data-k="custom"]').value = fn; }   // désignation saisie à la main
            else sel.value = fn;
            tr.querySelector('[data-k="size"]').value = p.size || '';
            tr.querySelector('[data-k="qty"]').value = p.qty || '';
            tr.querySelector('[data-k="height_mm"]').value = p.height_mm || '';
            refreshRow(tr);
            body.appendChild(tr);
        }
        function render() {
            body.innerHTML = '';
            var o = parse();
            ((o && Array.isArray(o.ports)) ? o.ports : []).forEach(function (p) { if (p && typeof p === 'object') addRow(p); });
        }
        function sync() {
            var o = parse();
            if (!o) { say(ta, ispagStd.error, true); return; }
            var ports = [];
            body.querySelectorAll('tr').forEach(function (tr) {
                var fn = tr.querySelector('[data-k="function"]').value;
                if (fn === '__other') fn = tr.querySelector('[data-k="custom"]').value.trim();
                if (!fn) return;
                var p = { function: fn };
                if (kindOf(tr) !== 'accessory') {
                    var size = tr.querySelector('[data-k="size"]').value.trim();
                    var qty = parseInt(tr.querySelector('[data-k="qty"]').value, 10);
                    var h = parseFloat(tr.querySelector('[data-k="height_mm"]').value);
                    if (size) p.size = size;
                    if (qty > 0) p.qty = qty;
                    if (!isNaN(h)) p.height_mm = h;
                }
                ports.push(p);
            });
            if (ports.length) o.ports = ports; else delete o.ports;
            ta.value = JSON.stringify(o, null, 2);
            ta.dispatchEvent(new Event('change', { bubbles: true }));   // enregistrement par le gestionnaire commun
        }
        ed.addEventListener('change', function (e) {
            var tr = e.target.closest('tr');
            if (tr) refreshRow(tr);
            sync();
        });
        ed.addEventListener('click', function (e) {
            if (e.target.closest('.ispag-std-port-add')) { addRow({}); return; }
            var del = e.target.closest('.ispag-std-port-del');
            if (del) { del.closest('tr').remove(); sync(); }
        });
        ta.addEventListener('change', function (e) { if (e.isTrusted) render(); });   // saisie directe dans le JSON : le formulaire suit
        render();
    })();

    // Changement de prix (vente / achat) : recharge la fiche pour afficher le nouveau prix et l'historique
    document.addEventListener('submit', function (e) {
        var form = e.target.closest('.ispag-std-price-form');
        if (!form) return;
        e.preventDefault();
        var data = { id: form.dataset.id };
        new FormData(form).forEach(function (v, k) { data[k] = v; });
        post(form.dataset.kind === 'purchase' ? 'save_purchase_price' : 'save_sales_price', data)
            .then(function () { location.reload(); })
            .catch(function (err) { say(form, err.message, true); });
    });

    // Ajout d'un fournisseur
    var add = document.getElementById('ispag-std-add-purchase');
    if (add) {
        add.addEventListener('submit', function (e) {
            e.preventDefault();
            var data = { article_id: add.dataset.articleId };
            new FormData(add).forEach(function (v, k) { data[k] = v; });
            post('add_purchase', data)
                .then(function () { location.reload(); })
                .catch(function (err) { say(add, err.message, true); });
        });
    }

    document.addEventListener('click', async function (e) {
        // Retirer un fournisseur
        var del = e.target.closest('.ispag-std-del-purchase');
        if (del) {
            if (!(await ispagConfirm(ispagStd.confirm_delete_purchase, { text: true, danger: true }))) return;
            post('delete_purchase', { id: del.dataset.id }).then(function () { location.reload(); })
                .catch(function (err) { say(del, err.message, true); });
            return;
        }
        // Supprimer l'article
        var delA = e.target.closest('#ispag-std-delete');
        if (delA && !delA.disabled) {
            if (!(await ispagConfirm(ispagStd.confirm_delete_article, { text: true, danger: true }))) return;
            post('delete', { id: delA.dataset.id }).then(function (d) { window.location.href = d.url; })
                .catch(function (err) { say(delA, err.message, true); });
            return;
        }
        // Historique des prix (afficher / masquer)
        var h = e.target.closest('.ispag-std-history-btn');
        if (h) {
            var box = h.parentElement.querySelector('.ispag-std-history-box') || h.closest('.ispag-std-supplier, .ispag-card').querySelector('.ispag-std-history-box');
            if (!box.hidden) { box.hidden = true; return; }
            post('history', { kind: h.dataset.kind, id: h.dataset.id })
                .then(function (d) { box.innerHTML = d.html; box.hidden = false; })
                .catch(function (err) { say(h, err.message, true); });
        }
    });

    // ---- Médiathèque WordPress : image de l'article et documents -----------------------------------
    var frames = {};
    function openMedia(key, options, onSelect) {
        if (!ispagStd.can_media || !window.wp || !wp.media) { ispagAlert(ispagStd.error); return; }
        if (!frames[key]) {
            frames[key] = wp.media({ title: options.title, button: { text: ispagStd.media_select }, multiple: !!options.multiple, library: options.library || {} });
            frames[key].on('select', function () {
                var sel = frames[key].state().get('selection');
                onSelect(sel.map(function (a) { return a.toJSON(); }));
            });
        }
        frames[key].open();
    }

    document.addEventListener('click', async function (e) {
        var pick = e.target.closest('.ispag-std-pick-image');
        if (pick) {
            openMedia('image', { title: ispagStd.media_image_title, library: { type: 'image' } }, function (items) {
                if (!items.length) return;
                post('save_sales_field', { id: pick.dataset.id, field: 'image', value: items[0].id })
                    .then(function () { location.reload(); })
                    .catch(function (err) { say(pick, err.message, true); });
            });
            return;
        }
        var clear = e.target.closest('.ispag-std-clear-image');
        if (clear) {
            post('save_sales_field', { id: clear.dataset.id, field: 'image', value: 0 })
                .then(function () { location.reload(); })
                .catch(function (err) { say(clear, err.message, true); });
            return;
        }
        var addDocs = e.target.closest('.ispag-std-add-docs');
        if (addDocs && !addDocs.disabled) {
            openMedia('docs', { title: ispagStd.media_docs_title, multiple: true }, function (items) {
                if (!items.length) return;
                var body = new URLSearchParams();
                body.append('action', 'ispag_std_add_documents');
                body.append('nonce', ispagStd.nonce);
                body.append('id', addDocs.dataset.id);
                items.forEach(function (it) { body.append('attachment_ids[]', it.id); });
                fetch(ispagStd.ajax_url, { method: 'POST', credentials: 'same-origin', body: body })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (!res.success) throw new Error((res.data && res.data.message) || ispagStd.error);
                        location.hash = 'documents'; location.reload();
                    })
                    .catch(function (err) { say(addDocs, err.message, true); });
            });
            return;
        }
        var rm = e.target.closest('.ispag-std-remove-doc');
        if (rm) {
            if (!(await ispagConfirm(ispagStd.confirm_remove_document, { text: true, danger: true }))) return;
            post('remove_document', { id: rm.dataset.id, attachment_id: rm.dataset.attachment })
                .then(function () { location.hash = 'documents'; location.reload(); })
                .catch(function (err) { say(rm, err.message, true); });
        }
    });
})();
