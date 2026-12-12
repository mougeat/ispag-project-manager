/**
 * Liste de prix en ligne : feuilletage du PDF publié (pdf.js).
 * Écran large : double page comme un livre (couverture seule à droite, puis 2-3, 4-5…, dernière page seule si le total est pair).
 * Écran étroit : une page à la fois. Changement de page : la page tourne (feuillet en 3D). Flèches du clavier, boutons, clic sur la moitié gauche / droite, balayage sur mobile.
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

    /** Pages d'une planche par emplacement : {left: n|null, right: n|null} (une page seule : à droite si impaire, à gauche si paire). */
    Flipbook.prototype.slots = function (list) {
        if (!this.double) return { left: null, right: list[0] };
        if (list.length === 2) return { left: list[0], right: list[1] };
        return list[0] % 2 === 1 ? { left: null, right: list[0] } : { left: list[0], right: null };
    };

    /** Livre vide aux dimensions d'une page (w × h px) : deux emplacements en double page, un seul sinon. */
    Flipbook.prototype.book = function (w, h) {
        var b = el('div', 'ispag-fb-book' + (this.double ? ' is-double' : ''));
        b.style.width = (this.double ? 2 * w : w) + 'px';
        b.style.height = h + 'px';
        return b;
    };

    Flipbook.prototype.place = function (parent, canvas, side, w, h, cls) {
        var s = el('div', 'ispag-fb-slot ' + (cls || ''));
        s.style.width = w + 'px';
        s.style.height = h + 'px';
        s.style.left = (this.double && side === 'right' ? w : 0) + 'px';
        if (canvas) s.appendChild(canvas);
        parent.appendChild(s);
        return s;
    };

    /** Feuillet qui tourne : recto / verso, pivot sur le dos du livre. */
    Flipbook.prototype.leaf = function (book, side, front, back, w, h) {
        var leaf = el('div', 'ispag-fb-leaf is-' + side);
        leaf.style.width = w + 'px';
        leaf.style.height = h + 'px';
        leaf.style.left = (this.double && side === 'right' ? w : 0) + 'px';
        var f = el('div', 'ispag-fb-face ispag-fb-front'), bk = el('div', 'ispag-fb-face ispag-fb-back');
        if (front) f.appendChild(front);
        if (back) bk.appendChild(back);
        f.appendChild(el('div', 'ispag-fb-shade'));
        bk.appendChild(el('div', 'ispag-fb-shade'));
        leaf.appendChild(f);
        leaf.appendChild(bk);
        book.appendChild(leaf);
        return leaf;
    };

    Flipbook.prototype.show = function (i, w, h) {
        var sl = this.slots(this.spreads[i]), b = this.book(w, h);
        if (this.double) {
            this.place(b, sl.left ? this.cache[sl.left] : null, 'left', w, h, sl.left ? '' : 'is-empty');
            this.place(b, sl.right ? this.cache[sl.right] : null, 'right', w, h, sl.right ? '' : 'is-empty');
        } else {
            this.place(b, this.cache[sl.right], 'right', w, h);
        }
        this.stage.innerHTML = '';
        this.stage.appendChild(b);
    };

    /**
     * Page qui tourne (Cyril, 12.12.2026). Double page, en avant : le feuillet de droite (recto = page de droite actuelle,
     * verso = nouvelle page de gauche) pivote sur le dos et découvre la nouvelle page de droite. En arrière : l'inverse, côté gauche.
     * Une page (mobile) : la page actuelle s'en va vers la gauche, ou la page précédente revient par-dessus.
     */
    Flipbook.prototype.turn = function (from, to, w, h, done) {
        var self = this, next = to > from, a = this.slots(this.spreads[from]), z = this.slots(this.spreads[to]);
        var c = function (n) { return n ? self.cache[n] : null; };
        var b = this.book(w, h), leaf;
        if (this.double) {
            if (next) {
                this.place(b, c(a.left), 'left', w, h, a.left ? '' : 'is-empty');
                this.place(b, c(z.right), 'right', w, h, z.right ? '' : 'is-empty');
                leaf = this.leaf(b, 'right', c(a.right), c(z.left), w, h);
            } else {
                this.place(b, c(z.left), 'left', w, h, z.left ? '' : 'is-empty');
                this.place(b, c(a.right), 'right', w, h, a.right ? '' : 'is-empty');
                leaf = this.leaf(b, 'left', c(a.left), c(z.right), w, h);
            }
        } else if (next) {
            this.place(b, c(z.right), 'right', w, h);
            leaf = this.leaf(b, 'right', c(a.right), null, w, h);
        } else {
            this.place(b, c(a.right), 'right', w, h);
            leaf = this.leaf(b, 'single-back', c(z.right), null, w, h);
        }
        this.stage.innerHTML = '';
        this.stage.appendChild(b);
        var finished = false, end = function () { if (!finished) { finished = true; done(); } };
        leaf.addEventListener('transitionend', end);
        setTimeout(end, 1200);                     // sécurité si l'événement ne vient pas
        leaf.getBoundingClientRect();              // position de départ appliquée avant la rotation
        requestAnimationFrame(function () { leaf.classList.add('is-turned'); });
    };

    Flipbook.prototype.go = function (i, instant) {
        var self = this;
        if (!this.doc || this.busy || i < 0 || i >= this.spreads.length) return;
        if (i === this.index && !instant && this.stage.querySelector('.ispag-fb-book')) return;
        var from = this.index;
        var full = !!document.fullscreenElement;
        var maxH = Math.max(full ? window.innerHeight - 126 : Math.min(window.innerHeight - 196, 1100), 320);
        var maxW = (this.root.clientWidth - 24) / (this.double ? 2 : 1);
        var still = !this.stage.querySelector('.ispag-fb-book') || instant
            || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
        var need = this.spreads[i].concat(still ? [] : this.spreads[from]);
        this.busy = true;
        Promise.all(need.map(function (n) { return self.render(n, maxW, maxH); })).then(function (canvases) {
            var w = parseFloat(canvases[0].style.width), h = parseFloat(canvases[0].style.height);
            var finish = function () {
                self.show(i, w, h);
                self.index = i;
                self.pageSel.value = String(self.spreads[i][0]);
                self.btnPrev.disabled = i === 0;
                self.btnNext.disabled = i === self.spreads.length - 1;
                self.busy = false;
                // Planches voisines préparées à l'avance (feuilletage sans attente)
                [i + 1, i - 1].forEach(function (j) {
                    if (j >= 0 && j < self.spreads.length) self.spreads[j].forEach(function (n) { self.render(n, maxW, maxH); });
                });
            };
            if (still || Math.abs(i - from) !== 1) finish();
            else self.turn(from, i, w, h, finish);
        }).catch(function () { self.busy = false; self.fail(); });
    };

    function start() {
        var nodes = document.querySelectorAll('.ispag-flipbook');
        for (var i = 0; i < nodes.length; i++) new Flipbook(nodes[i]);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
