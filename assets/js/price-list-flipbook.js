/**
 * Liste de prix en ligne : feuilletage du PDF publié (pdf.js).
 * Écran large : double page comme un livre (couverture seule à droite, puis 2-3, 4-5…, dernière page seule si le total est pair).
 * Écran étroit : une page à la fois. Flèches du clavier, boutons, clic sur la moitié gauche / droite, balayage sur mobile.
 */
(function () {
    'use strict';

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text) e.textContent = text;
        return e;
    }

    function Flipbook(root) {
        this.root = root;
        this.t = {};
        try { this.t = JSON.parse(root.getAttribute('data-i18n') || '{}'); } catch (e) { /* textes par défaut */ }
        this.doc = null;
        this.pages = 0;
        this.index = 0;          // indice de la planche (double page ou page seule)
        this.spreads = [];
        this.double = false;
        this.cache = {};         // numéro de page -> canvas rendu
        this.cacheWidth = 0;
        this.busy = false;
        this.build();
        this.load();
    }

    Flipbook.prototype.txt = function (k, d) { return this.t[k] || d; };

    Flipbook.prototype.build = function () {
        var self = this, r = this.root;
        r.innerHTML = '';
        this.stage = el('div', 'ispag-fb-stage');
        this.status = el('div', 'ispag-fb-status', this.txt('loading', 'Loading…'));
        this.stage.appendChild(this.status);
        var bar = el('div', 'ispag-fb-bar');
        this.btnPrev = el('button', 'ispag-fb-btn', '‹');
        this.btnPrev.type = 'button';
        this.btnPrev.title = this.btnPrev.ariaLabel = this.txt('prev', 'Previous page');
        this.btnNext = el('button', 'ispag-fb-btn', '›');
        this.btnNext.type = 'button';
        this.btnNext.title = this.btnNext.ariaLabel = this.txt('next', 'Next page');
        this.pageSel = el('select', 'ispag-fb-select');
        this.pageSel.ariaLabel = this.txt('page', 'Page');
        this.counter = el('span', 'ispag-fb-count');
        var full = el('button', 'ispag-fb-btn ispag-fb-full', '⛶');
        full.type = 'button';
        full.title = full.ariaLabel = this.txt('fullscreen', 'Full screen');
        var dl = el('a', 'ispag-fb-btn ispag-fb-dl', this.txt('download', 'Download PDF'));
        dl.href = r.getAttribute('data-download') || r.getAttribute('data-src');
        bar.appendChild(this.btnPrev);
        bar.appendChild(this.pageSel);
        bar.appendChild(this.counter);
        bar.appendChild(this.btnNext);
        bar.appendChild(full);
        bar.appendChild(dl);
        r.appendChild(this.stage);
        r.appendChild(bar);

        this.btnPrev.addEventListener('click', function () { self.go(self.index - 1); });
        this.btnNext.addEventListener('click', function () { self.go(self.index + 1); });
        this.pageSel.addEventListener('change', function () { self.goPage(parseInt(self.pageSel.value, 10)); });
        this.stage.addEventListener('click', function (e) {
            var box = self.stage.getBoundingClientRect();
            self.go(self.index + (e.clientX - box.left < box.width / 2 ? -1 : 1));
        });
        full.addEventListener('click', function () {
            if (document.fullscreenElement) { document.exitFullscreen(); return; }
            if (r.requestFullscreen) r.requestFullscreen();
        });
        document.addEventListener('fullscreenchange', function () { self.layout(true); });
        r.tabIndex = 0;
        r.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft' || e.key === 'PageUp') { self.go(self.index - 1); e.preventDefault(); }
            if (e.key === 'ArrowRight' || e.key === 'PageDown') { self.go(self.index + 1); e.preventDefault(); }
            if (e.key === 'Home') { self.go(0); e.preventDefault(); }
            if (e.key === 'End') { self.go(self.spreads.length - 1); e.preventDefault(); }
        });
        var x0 = null;
        this.stage.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
        this.stage.addEventListener('touchend', function (e) {
            if (x0 === null) return;
            var dx = e.changedTouches[0].clientX - x0;
            x0 = null;
            if (Math.abs(dx) > 40) self.go(self.index + (dx < 0 ? 1 : -1));
        });
        var timer = null;
        window.addEventListener('resize', function () {
            clearTimeout(timer);
            timer = setTimeout(function () { self.layout(false); }, 200);
        });
    };

    Flipbook.prototype.fail = function () {
        this.status.textContent = this.txt('error', 'The document could not be displayed.');
        this.status.classList.add('is-error');
    };

    Flipbook.prototype.load = function () {
        var self = this, lib = window.pdfjsLib;
        if (!lib) { this.fail(); return; }
        lib.GlobalWorkerOptions.workerSrc = this.root.getAttribute('data-worker');
        lib.getDocument({ url: this.root.getAttribute('data-src'), withCredentials: true }).promise.then(function (doc) {
            self.doc = doc;
            self.pages = doc.numPages;
            for (var i = 1; i <= self.pages; i++) {
                var o = el('option', '', String(i));
                o.value = i;
                self.pageSel.appendChild(o);
            }
            self.counter.textContent = self.txt('of', 'of') + ' ' + self.pages;
            self.layout(true);
        }).catch(function () { self.fail(); });
    };

    /** Découpe en planches selon la largeur, en gardant la page affichée. */
    Flipbook.prototype.layout = function (force) {
        if (!this.doc) return;
        var dbl = this.root.clientWidth >= 820;
        var first = this.spreads.length ? this.spreads[this.index][0] : 1;
        if (!force && dbl === this.double && Math.abs(this.root.clientWidth - this.cacheWidth) < 40) return;
        this.double = dbl;
        this.spreads = [];
        if (dbl) {
            this.spreads.push([1]);
            for (var p = 2; p <= this.pages; p += 2) this.spreads.push(p + 1 <= this.pages ? [p, p + 1] : [p]);
        } else {
            for (var q = 1; q <= this.pages; q++) this.spreads.push([q]);
        }
        this.cache = {};
        this.cacheWidth = this.root.clientWidth;
        this.index = 0;
        this.goPage(first, true);
    };

    Flipbook.prototype.goPage = function (n, instant) {
        for (var i = 0; i < this.spreads.length; i++) {
            if (this.spreads[i].indexOf(n) !== -1) { this.go(i, instant); return; }
        }
    };

    /** Rend une page à la hauteur disponible (net sur écran haute densité). */
    Flipbook.prototype.render = function (n, maxW, maxH) {
        var self = this;
        if (this.cache[n]) return Promise.resolve(this.cache[n]);
        return this.doc.getPage(n).then(function (page) {
            var v1 = page.getViewport({ scale: 1 });
            var scale = Math.min(maxW / v1.width, maxH / v1.height);
            var ratio = Math.min(window.devicePixelRatio || 1, 2);
            var vp = page.getViewport({ scale: scale * ratio });
            var c = document.createElement('canvas');
            c.width = Math.floor(vp.width);
            c.height = Math.floor(vp.height);
            c.style.width = Math.floor(vp.width / ratio) + 'px';
            c.style.height = Math.floor(vp.height / ratio) + 'px';
            c.className = 'ispag-fb-page';
            return page.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise.then(function () {
                self.cache[n] = c;
                return c;
            });
        });
    };

    Flipbook.prototype.go = function (i, instant) {
        var self = this;
        if (!this.doc || this.busy || i < 0 || i >= this.spreads.length) return;
        var dir = i > this.index ? 'next' : 'prev';
        var list = this.spreads[i];
        var full = !!document.fullscreenElement;
        var maxH = full ? window.innerHeight - 70 : Math.min(window.innerHeight - 140, 1100);
        var maxW = (this.root.clientWidth - 24) / (this.double ? 2 : 1);
        this.busy = true;
        Promise.all(list.map(function (n) { return self.render(n, maxW, Math.max(maxH, 320)); })).then(function (canvases) {
            var spread = el('div', 'ispag-fb-spread' + (self.double && list.length === 1 ? (list[0] === 1 ? ' is-right' : ' is-left') : ''));
            canvases.forEach(function (c) { spread.appendChild(c); });
            self.stage.innerHTML = '';
            if (!instant) spread.classList.add('ispag-fb-turn-' + dir);
            self.stage.appendChild(spread);
            self.index = i;
            self.pageSel.value = String(list[0]);
            self.btnPrev.disabled = i === 0;
            self.btnNext.disabled = i === self.spreads.length - 1;
            self.busy = false;
            // Planches voisines préparées à l'avance (feuilletage sans attente)
            [i + 1, i - 1].forEach(function (j) {
                if (j >= 0 && j < self.spreads.length) self.spreads[j].forEach(function (n) { self.render(n, maxW, Math.max(maxH, 320)); });
            });
        }).catch(function () { self.busy = false; self.fail(); });
    };

    function start() {
        var nodes = document.querySelectorAll('.ispag-flipbook');
        for (var i = 0; i < nodes.length; i++) new Flipbook(nodes[i]);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
