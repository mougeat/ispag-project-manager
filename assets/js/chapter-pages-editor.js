/**
 * Éditeur des pages de chapitre de la liste de prix (ISPAG_Price_List_Chapter_Pages) :
 * blocs repliables, glisser-déposer, une langue à la fois (français à côté en option), ajout / duplication / suppression
 * sans recharger, langues manquantes signalées, aperçu PDF dans la langue affichée, alerte « modifications non enregistrées ».
 */
(function ($) {
    'use strict';
    var T = window.ispagCpe || {};
    var LANGS = ['fr', 'de', 'it', 'en'];
    var LABELS = { fr: 'FR', de: 'DE', it: 'IT', en: 'EN' };

    function ask(msg) {                                   // boîte ISPAG si présente, sinon confirm()
        if (window.ispagConfirm) return window.ispagConfirm(msg, { danger: true, text: true });
        return Promise.resolve(window.confirm(msg));
    }

    // ---------- Liste : confirmation de suppression
    $(document).on('click', 'a.cpe-del[data-confirm]', function (e) {
        e.preventDefault();
        var href = this.href;
        ask(T.confirmPage).then(function (ok) { if (ok) { dirty = false; window.location = href; } });
    });

    var $form = $('#cpe-form');
    if (!$form.length) return;
    var $blocks = $('#cpe-blocks');
    var pageKey = 'ispagCpeOpen-' + $form.data('page');
    var dirty = false;
    var counter = $blocks.children('.cpe-block').length;

    // ---------- Modifications non enregistrées
    function setDirty() {
        if (dirty) return;
        dirty = true;
        $('.cpe-state').removeClass('is-saved').addClass('is-dirty').text(T.unsaved);
    }
    $form.on('input change', 'input[name], textarea[name], select[name]', setDirty);
    $(window).on('beforeunload', function () { if (dirty) return T.unsaved; });

    // ---------- Langue affichée
    function lang() { return $form.attr('data-lang'); }
    function setLang(l) {
        $form.attr('data-lang', l);
        $('#cpe-lang').val(l);
        $('.cpe-tab').removeClass('is-active').filter('[data-lang=' + l + ']').addClass('is-active');
        var urls = $('#cpe-pv').data('urls') || {};
        if (urls[l]) { $('#cpe-pv').attr('src', urls[l]); $('.cpe-pv-open').attr('href', urls[l]); }
        $('.cpe-pv-lang').text(LABELS[l]);
        $blocks.children('.cpe-block').each(function () { refresh($(this)); });
        $form.find('textarea').each(grow);
    }
    $form.attr('data-lang', $('#cpe-lang').val() || 'fr');
    $(document).on('click', '.cpe-tab', function () { setLang($(this).data('lang')); });

    var refKey = 'ispagCpeRef';
    $('#cpe-showref').prop('checked', localStorage.getItem(refKey) === '1').on('change', function () {
        $form.toggleClass('show-ref', this.checked);
        localStorage.setItem(refKey, this.checked ? '1' : '0');
        $form.find('textarea').each(grow);
    }).trigger('change');

    // ---------- Résumé du bloc et langues manquantes
    var SUMKEYS = ['title', 'c1_title', 's_title', 'text', 'lines', 'steps', 'rows'];
    function val($b, l, k) {
        var $f = $b.find('.cpe-field[data-key=' + k + '] .cpe-l[data-lang=' + l + ']').find('input, textarea');
        return $.trim($f.val() || '');
    }
    function refresh($b) {
        var cur = lang(), sum = '';
        var order = [cur, 'fr', 'de', 'en', 'it'];
        for (var i = 0; i < order.length && !sum; i++) {
            for (var j = 0; j < SUMKEYS.length && !sum; j++) sum = val($b, order[i], SUMKEYS[j]);
            if (sum && SUMKEYS[j - 1] === 'title' && val($b, order[i], 'accent')) sum += ' ' + val($b, order[i], 'accent');   // titre en deux parties (noir + rouge)
        }
        sum = sum.replace(/\s+/g, ' ');
        if (sum.length > 70) sum = sum.substr(0, 69) + '…';
        $b.find('.cpe-sum').text(sum || T.untitled).toggleClass('is-empty', !sum);

        var miss = {};
        $b.find('.cpe-field').each(function () {
            var $fd = $(this), has = {}, any = false;
            LANGS.forEach(function (l) {
                has[l] = $.trim($fd.find('.cpe-l[data-lang=' + l + ']').find('input, textarea').val() || '') !== '';
                any = any || has[l];
            });
            LANGS.forEach(function (l) {
                var m = any && !has[l];
                $fd.find('.cpe-l[data-lang=' + l + ']').toggleClass('is-missing', m);
                if (m) miss[l] = true;
            });
        });
        var $m = $b.find('.cpe-miss').empty().attr('title', '');
        var list = LANGS.filter(function (l) { return miss[l]; });
        list.forEach(function (l) { $m.append($('<span class="cpe-lb cpe-lb-part">').text(LABELS[l])); });
        if (list.length) $m.attr('title', T.missing + ' ' + list.map(function (l) { return LABELS[l]; }).join(', '));
        $b.data('miss', miss);
        tabs();
    }
    function tabs() {
        LANGS.forEach(function (l) {
            var n = 0;
            $blocks.children('.cpe-block').each(function () { if (($(this).data('miss') || {})[l]) n++; });
            $('.cpe-tab[data-lang=' + l + ']').toggleClass('has-miss', n > 0).attr('title', n ? T.missing + ' ' + LABELS[l] + ' : ' + n : '');
        });
    }
    $form.on('input', '.cpe-block input, .cpe-block textarea', function () { refresh($(this).closest('.cpe-block')); });

    // ---------- Zones de texte à hauteur du contenu
    function grow() {
        if (!this.offsetParent) return;
        this.style.height = 'auto';
        this.style.height = (this.scrollHeight + 2) + 'px';
    }
    $form.on('input', 'textarea', grow);

    // ---------- Ouvrir / fermer
    function open($b, on) {
        $b.toggleClass('is-open', on).find('.cpe-toggle').attr('aria-expanded', on ? 'true' : 'false');
        if (on) $b.find('textarea').each(grow);
    }
    $form.on('click', '.cpe-toggle', function () { var $b = $(this).closest('.cpe-block'); open($b, !$b.hasClass('is-open')); });
    $('#cpe-open-all').on('click', function () { $blocks.children('.cpe-block').each(function () { open($(this), true); }); });
    $('#cpe-close-all').on('click', function () { $blocks.children('.cpe-block').each(function () { open($(this), false); }); });

    // ---------- Déplacer
    $blocks.sortable({ handle: '.cpe-handle', items: '> .cpe-block', placeholder: 'cpe-placeholder', axis: 'y', tolerance: 'pointer', update: setDirty });
    $form.on('click', '.cpe-up', function () { var $b = $(this).closest('.cpe-block'); if ($b.prev('.cpe-block').length) { $b.insertBefore($b.prev()); setDirty(); } });
    $form.on('click', '.cpe-down', function () { var $b = $(this).closest('.cpe-block'); if ($b.next('.cpe-block').length) { $b.insertAfter($b.next()); setDirty(); } });

    // ---------- Ajouter, dupliquer, supprimer
    function rename($b, n) {
        $b.find('[name^="cp[blocks]["]').each(function () {
            this.name = this.name.replace(/^cp\[blocks\]\[[^\]]+\]/, 'cp[blocks][' + n + ']');
        });
    }
    function added($b) {
        refresh($b);
        open($b, true);
        $b.addClass('is-new');
        $('.cpe-empty').prop('hidden', true);
        setDirty();
        $('html, body').animate({ scrollTop: $b.offset().top - 90 }, 200);
        $b.find('.cpe-l[data-lang=' + lang() + ']').find('input, textarea').first().trigger('focus');
    }
    $(document).on('click', '.cpe-add', function () {
        var tpl = document.getElementById('cpe-tpl-' + $(this).data('kind'));
        if (!tpl) return;
        var $b = $($.trim(tpl.innerHTML.replace(/__I__/g, String(counter++))));
        $blocks.append($b);
        added($b);
    });
    $form.on('click', '.cpe-dup', function () {
        var $src = $(this).closest('.cpe-block');
        var $b = $src.clone();
        $b.find('textarea').each(function (i) { $(this).val($src.find('textarea').eq(i).val()); });   // clone() ne recopie pas les zones de texte
        $b.find('select').each(function (i) { $(this).val($src.find('select').eq(i).val()); });
        rename($b, counter++);
        $b.insertAfter($src);
        added($b);
    });
    $form.on('click', '.cpe-rm', function () {
        var $b = $(this).closest('.cpe-block');
        ask(T.confirmBlock).then(function (ok) {
            if (!ok) return;
            $b.remove();
            setDirty();
            tabs();
            $('.cpe-empty').prop('hidden', $blocks.children('.cpe-block').length > 0);
        });
    });

    // ---------- Images (médiathèque WordPress)
    $form.on('click', '.ispag-cp-pick', function (e) {
        e.preventDefault();
        var $c = $(this).closest('.ispag-cp-img');
        var f = wp.media({ title: T.chooseImage, multiple: false, library: { type: 'image' } });
        f.on('select', function () {
            var a = f.state().get('selection').first().toJSON();
            var u = (a.sizes && a.sizes.thumbnail) ? a.sizes.thumbnail.url : a.url;
            $c.find('input[type=hidden]').val(a.id);
            $c.find('.ispag-cp-prev').html($('<img alt="">').attr('src', u));
            setDirty();
            cropImage($c, (a.sizes && a.sizes.large) ? a.sizes.large.url : a.url);
        });
        f.open();
    });
    $form.on('click', '.ispag-cp-clear', function (e) {
        e.preventDefault();
        var $c = $(this).closest('.ispag-cp-img');
        $c.find('input[type=hidden]').val('0');
        $c.find('.ispag-cp-prev').html($('<em>').text(T.noImage));
        setDirty();
        cropImage($c, '');
    });

    // ---------- Recadrage des photos : cadre aux proportions de l'impression, photo déplacée à la souris, zoom au curseur
    // Valeurs : x / y en % (point de la photo aligné sur le même point du cadre, comme background-position), zoom 1 à 4.
    var USABLE = 186, GAP = 6;                                   // largeur utile de la page (mm) et écart entre deux photos
    function cropSize($w) {
        var $b = $w.closest('.cpe-block');
        if ($w.data('kind') === 'hero') return [parseFloat($b.find('.cpe-pw').val()) || 70, 88];
        var two = (parseInt($b.find('input[name$="[img]"]').val(), 10) || 0) > 0 && (parseInt($b.find('input[name$="[img2]"]').val(), 10) || 0) > 0;
        var max = two ? (USABLE - GAP) / 2 : USABLE, pw = parseFloat($b.find('.cpe-pw').val()) || 0, ph = parseFloat($b.find('.cpe-ph').val()) || 62;
        return [pw ? Math.max(40, Math.min(max, pw)) : max, Math.max(30, Math.min(200, ph))];
    }
    function cropDraw($w) {
        var $f = $w.find('.cpe-crop-frame'), img = $w.data('img');
        var mm = cropSize($w), fw = Math.min(260, Math.max(140, mm[0] * 2.4)), fh = fw * mm[1] / mm[0];
        $f.css({ width: fw + 'px', height: fh + 'px' });
        if (!img || !img.naturalWidth) return;
        var z = parseFloat($w.find('.cpe-czv').val()) || 1;
        var r = Math.max(fw / img.naturalWidth, fh / img.naturalHeight) * z;
        $w.data('dw', img.naturalWidth * r).data('dh', img.naturalHeight * r).data('fw', fw).data('fh', fh);
        $f.css({ backgroundSize: (img.naturalWidth * r) + 'px ' + (img.naturalHeight * r) + 'px',
                 backgroundPosition: $w.find('.cpe-cx').val() + '% ' + $w.find('.cpe-cy').val() + '%' });
    }
    function cropLoad($w, url) {
        if (!url) { $w.prop('hidden', true); return; }
        $w.prop('hidden', false).find('.cpe-crop-frame').css('background-image', 'url("' + url + '")');
        var img = new Image();
        img.onload = function () { $w.data('img', img); cropDraw($w); };
        img.src = url;
    }
    function cropImage($c, url) {                                // photo choisie ou retirée dans un bloc
        var ik = /\[img2\]$/.test($c.find('input[type=hidden]').attr('name') || '') ? 'img2' : 'img';
        var $b = $c.closest('.cpe-block'), $w = $b.find('.cpe-crop[data-ik="' + ik + '"]');
        if ($w.length) { $w.find('.cpe-cx, .cpe-cy').val(50); $w.find('.cpe-czv, .cpe-cz').val(1); cropLoad($w, url); }
        $b.find('.cpe-crop').each(function () { cropDraw($(this)); });   // une ou deux photos : proportions du cadre
    }
    $('.cpe-crop').each(function () {
        var m = /url\(["']?([^"')]+)["']?\)/.exec(this.querySelector('.cpe-crop-frame').style.backgroundImage || '');
        cropLoad($(this), m ? m[1] : '');
    });
    $form.on('mousedown touchstart', '.cpe-crop-frame', function (e) {
        var $w = $(this).closest('.cpe-crop');
        if (!$w.data('img')) return;
        e.preventDefault();
        var p0 = e.originalEvent.touches ? e.originalEvent.touches[0] : e;
        var sx = p0.clientX, sy = p0.clientY;
        var x0 = parseFloat($w.find('.cpe-cx').val()), y0 = parseFloat($w.find('.cpe-cy').val());
        var ox = $w.data('fw') - $w.data('dw'), oy = $w.data('fh') - $w.data('dh');   // débord (négatif) de la photo
        $(document).on('mousemove.cpecrop touchmove.cpecrop', function (ev) {
            var p = ev.originalEvent.touches ? ev.originalEvent.touches[0] : ev;
            var nx = ox < -0.5 ? x0 + (p.clientX - sx) / ox * 100 : 50;
            var ny = oy < -0.5 ? y0 + (p.clientY - sy) / oy * 100 : 50;
            $w.find('.cpe-cx').val(Math.max(0, Math.min(100, nx)).toFixed(1));
            $w.find('.cpe-cy').val(Math.max(0, Math.min(100, ny)).toFixed(1));
            cropDraw($w);
        }).on('mouseup.cpecrop touchend.cpecrop', function () {
            $(document).off('.cpecrop');
            setDirty();
        });
    });
    $form.on('input change', '.cpe-cz', function () {
        var $w = $(this).closest('.cpe-crop');
        $w.find('.cpe-czv').val(this.value);
        cropDraw($w);
        setDirty();
    });
    $form.on('click', '.cpe-crop-reset', function () {
        var $w = $(this).closest('.cpe-crop');
        $w.find('.cpe-cx, .cpe-cy').val(50);
        $w.find('.cpe-czv, .cpe-cz').val(1);
        cropDraw($w);
        setDirty();
    });
    $form.on('input change', '.cpe-pw, .cpe-ph', function () { $(this).closest('.cpe-block').find('.cpe-crop').each(function () { cropDraw($(this)); }); });
    // un bloc ouvert après coup : redessiner (cadre masqué = tailles nulles au chargement)
    $form.on('click', '.cpe-toggle', function () { var $b = $(this).closest('.cpe-block'); setTimeout(function () { $b.find('.cpe-crop').each(function () { cropDraw($(this)); }); }, 0); });

    // ---------- Aperçu
    var pvKey = 'ispagCpePreview';
    function preview(on) {
        $('.cpe-cols').toggleClass('no-preview', !on);
        $('#cpe-pv-show').prop('hidden', on);
        localStorage.setItem(pvKey, on ? '1' : '0');
    }
    $('#cpe-pv-hide').on('click', function () { preview(false); });
    $('#cpe-pv-show').on('click', function () { preview(true); });
    preview(localStorage.getItem(pvKey) !== '0');

    // ---------- Enregistrer : blocs ouverts gardés ouverts après le rechargement
    $form.on('submit', function () {
        dirty = false;
        var openIdx = [];
        $blocks.children('.cpe-block').each(function (i) { if ($(this).hasClass('is-open')) openIdx.push(i); });
        try { sessionStorage.setItem(pageKey, JSON.stringify(openIdx)); } catch (err) {}
    });
    var saved = [];
    try { saved = JSON.parse(sessionStorage.getItem(pageKey) || '[]'); } catch (err) {}
    $blocks.children('.cpe-block').each(function (i) {
        refresh($(this));
        if (saved.indexOf(i) !== -1) open($(this), true);
    });
    if ($blocks.children('.cpe-block').length === 1) open($blocks.children('.cpe-block').first(), true);
    // Ctrl/Cmd + S enregistre
    $(document).on('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) { e.preventDefault(); $('#cpe-save').trigger('click'); }
    });
})(jQuery);
