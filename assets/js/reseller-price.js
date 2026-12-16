/**
 * Prix revendeur (voir ISPAG_Reseller_Pricing) :
 *  - bloc « Votre prix d'achat » de la fenêtre réservoir : calcul affiché à l'ouverture (sans rien enregistrer) ;
 *    le bouton « Calculer mon prix » recalcule et inscrit le prix dans l'article (en attente de validation ISPAG) ;
 *  - pastille « prix revendeur à valider » de la page projet (équipe ISPAG) : clic = valider.
 * Délégation d'événements et MutationObserver : la fenêtre article est injectée par innerHTML (scripts en ligne non exécutés).
 */
(function () {
    'use strict';
    var cfg = window.ispagResellerPrice;
    if (!cfg) return;
    var T = cfg.texts || {};

    function post(action, articleId) {
        return fetch(cfg.ajax_url, {
            method: 'POST',
            credentials: 'same-origin',
            body: new URLSearchParams({ action: action, nonce: cfg.nonce, article_id: articleId })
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

    function run(box, action) {
        var msg = box.querySelector('.ispag-rp-msg');
        var id = articleIdOf(box);
        msg.textContent = '';
        if (!id) { msg.textContent = T.save || ''; return; }
        var buttons = box.querySelectorAll('button');
        buttons.forEach(function (b) { b.disabled = true; });
        post(action, id).then(function (d) {
            box.querySelector('.ispag-rp-result').textContent = fmt(d.net, d.currency);
            box.querySelector('.ispag-rp-detail').textContent = d.discount > 0
                ? String(T.discount || '').replace('%1$s', fmt(d.gross, d.currency)).replace('%2$s', d.discount).replace('%%', '%')
                : '';
            if (d.warning) msg.textContent = d.warning;
            if (action === 'ispag_reseller_report_price') {
                var st = document.createElement('span');
                st.style.color = '#b45309';
                st.textContent = T.pending || '';
                box.querySelector('.ispag-rp-status').replaceChildren(st);
                // Le prix est inscrit dans l'article : carte « Tarification » de la fenêtre et liste des articles à jour
                var num = function (v) { return new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: false }).format(v) + ' ' + d.currency; };
                document.querySelectorAll('.ispag-rp-card-gross').forEach(function (el) { el.textContent = num(d.gross); });
                document.querySelectorAll('.ispag-rp-card-net').forEach(function (el) { el.textContent = num(d.net); });
                if (typeof window.reloadArticleList === 'function') window.reloadArticleList(true);
            }
        }).catch(function (e) {
            msg.textContent = e.message;
        }).finally(function () {
            buttons.forEach(function (b) { b.disabled = false; });
        });
    }

    function validate(el) {
        post('ispag_reseller_validate_price', el.dataset.articleId).then(function () {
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
        if (flag) { e.preventDefault(); e.stopPropagation(); validate(flag); return; }
        var box = t.closest('#ispag-reseller-price');
        if (!box) return;
        if (t.closest('.ispag-rp-calc')) run(box, 'ispag_reseller_price');
        else if (t.closest('.ispag-rp-report')) run(box, 'ispag_reseller_report_price');
    }, true);

    // Calcul automatique dès que le bloc apparaît (ouverture de la fenêtre article)
    function autoCalc() {
        var box = document.getElementById('ispag-reseller-price');
        if (box && !box.dataset.auto && articleIdOf(box)) {
            box.dataset.auto = '1';
            run(box, 'ispag_reseller_price');
        }
    }
    new MutationObserver(autoCalc).observe(document.documentElement, { childList: true, subtree: true });
    document.addEventListener('DOMContentLoaded', autoCalc);
})();
