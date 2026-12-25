/**
 * Prix revendeur (voir ISPAG_Reseller_Pricing) :
 *  - cadre « Votre prix d'achat » de la fenêtre réservoir : affiche le prix inscrit dans l'article. Le serveur le recalcule et l'inscrit
 *    à chaque enregistrement ; le cadre est relu ensuite (assistant de création : la fenêtre reste ouverte) ;
 *  - pastille « prix revendeur à valider » de la page projet (équipe ISPAG) : clic = valider.
 * Délégation d'événements et MutationObserver : la fenêtre article est injectée par innerHTML (scripts en ligne non exécutés).
 */
(function () {
    'use strict';
    var cfg = window.ispagResellerPrice;
    if (!cfg) return;
    var T = cfg.texts || {};

    function post(action, articleId, extra) {
        return fetch(cfg.ajax_url, {
            method: 'POST',
            credentials: 'same-origin',
            body: new URLSearchParams(Object.assign({ action: action, nonce: cfg.nonce, article_id: articleId }, extra || {}))
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (!res.success) throw new Error((res.data && res.data.message) || 'Error');
            return res.data;
        });
    }

    function fmt(v, c) {
        return c + ' ' + new Intl.NumberFormat('de-CH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(v);
    }

    function articleIdOf(box) {
        var id = box.dataset.articleId;
        if (!id || id === '0') {
            var f = document.getElementById('current-editing-article-id');
            id = f ? f.value : '';
        }
        return id && id !== '0' ? id : '';
    }

    function setStatus(box, status) {
        var st = document.createElement('span');
        st.style.color = status === 2 ? '#16a34a' : '#b45309';
        st.textContent = status === 2 ? (T.by_ispag || '') : (status === 1 ? (T.pending || '') : '');
        box.querySelector('.ispag-rp-status').replaceChildren(st);
    }

    var requests = 0;
    function refresh(box) {
        var msg = box.querySelector('.ispag-rp-msg');
        var id = articleIdOf(box);
        if (!id) { msg.textContent = T.save || ''; return; }
        var n = ++requests;   // deux enregistrements qui se suivent : seule la dernière réponse compte
        post('ispag_reseller_price', id).then(function (d) {
            if (n !== requests) return;
            box.querySelector('.ispag-rp-result').textContent = fmt(d.net, d.currency);
            box.querySelector('.ispag-rp-detail').textContent = d.discount > 0
                ? String(T.discount || '').replace('%1$s', fmt(d.gross, d.currency)).replace('%2$s', d.discount).replace('%%', '%')
                : '';
            msg.textContent = d.warning || '';
            setStatus(box, Number(d.status));
            // Carte « Tarification » de la fenêtre
            var num = function (v) { return new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: false }).format(v) + ' ' + d.currency; };
            document.querySelectorAll('.ispag-rp-card-gross').forEach(function (el) { el.textContent = num(d.gross); });
            document.querySelectorAll('.ispag-rp-card-net').forEach(function (el) { el.textContent = num(d.net); });
        }).catch(function (e) {
            if (n !== requests) return;
            // Pas de prix : rien de l'ancien prix ne reste affiché
            box.querySelector('.ispag-rp-result').textContent = '---';
            box.querySelector('.ispag-rp-detail').textContent = '';
            setStatus(box, 0);
            document.querySelectorAll('.ispag-rp-card-gross, .ispag-rp-card-net').forEach(function (el) { el.textContent = '---'; });
            msg.textContent = e.message;
        });
    }

    function validate(el) {
        post('ispag_reseller_validate_price', el.dataset.articleId, { price: el.dataset.price || '' }).then(function () {
            el.classList.remove('fa-user-tag', 'ispag-reseller-validate');
            el.classList.add('fa-user-check');
            el.style.color = '#16a34a';
            el.style.cursor = '';
            el.title = T.validated || '';
        }).catch(function (e) {
            if (window.ispagAlert) window.ispagAlert(e.message); else console.error(e);
        });
    }

    document.addEventListener('click', function (e) {
        var t = e.target;
        if (!t || !t.closest) return;
        var flag = t.closest('.ispag-reseller-validate');
        if (flag) { e.preventDefault(); e.stopPropagation(); validate(flag); }
    }, true);

    // À l'ouverture de la fenêtre article
    function autoLoad() {
        var box = document.getElementById('ispag-reseller-price');
        if (!box || box.dataset.auto === articleIdOf(box)) return;
        box.dataset.auto = articleIdOf(box);
        refresh(box);
    }
    new MutationObserver(autoLoad).observe(document.documentElement, { childList: true, subtree: true });
    document.addEventListener('DOMContentLoaded', autoLoad);

    // Après un enregistrement, quand la fenêtre reste ouverte (assistant de création, piquages, échangeurs)
    function reload() {
        var box = document.getElementById('ispag-reseller-price');
        if (box && articleIdOf(box)) refresh(box);
    }
    document.addEventListener('articles_loaded', reload);
    if (window.jQuery) {
        window.jQuery(document).on('ajaxSuccess', function (e, xhr, settings) {
            var data = settings && typeof settings.data === 'string' ? settings.data : '';
            if (/(?:^|&)action=ispag_(?:save|delete|apply)_[a-z_]*(?:tank|fitting|exchanger)/.test(data)) reload();
        });
    }
})();
