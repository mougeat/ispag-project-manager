<?php
defined('ABSPATH') || exit;

/**
 * Dessin des pages de chapitre en blocs empilés (voir ISPAG_Price_List_Chapter_Pages), pour ISPAG_Price_List_Catalog_PDF.
 * Chaque bloc a une fonction de hauteur (estimée) et une fonction de dessin ; un bloc qui ne tient plus sur la page passe à la suivante.
 */
trait ISPAG_Price_List_Blocks_PDF {

    /** Hauteur (mm) des blocs qui suivent le bloc en cours sur la page. */
    protected $blocks_reserve = 0;
    protected $blocks_full = false;     // block_height : hauteur complète du tableau (calcul de mise en page), pas seulement 4 lignes
    protected $blocks_tight = false;    // page resserrée : écarts réduits de 4 mm, lignes de tableau 5.6 mm
    protected $hero_img_h = 88;         // hauteur de la photo du bandeau titre (réduite si la page déborde)
    protected $blk_x = null;            // zone d'un bloc mis côte à côte (null = pleine largeur)
    protected $blk_w = null;

    protected function bx() { return $this->blk_x ?? $this->lMargin; }
    protected function bw() { return $this->blk_w ?? $this->usable_width(); }

    /** Fraction de largeur d'un bloc : 1 (pleine), 1/2, 1/3 ou 1/4 ; seuls les blocs de PART_KINDS peuvent être partiels. */
    protected function block_frac(array $b) {
        $w = (int) ($b['w'] ?? 0) ?: (!empty($b['half']) ? 2 : 1);
        return in_array($b['kind'], self::PART_KINDS, true) && in_array($w, [2, 3, 4], true) ? 1 / $w : 1.0;
    }

    /** Largeurs (mm) des blocs d'une rangée, écart de 6 mm entre eux ; une rangée incomplète s'élargit à la pleine largeur. */
    protected function row_widths(array $row) {
        $W = $this->usable_width();
        $fr = array_map([$this, 'block_frac'], $row);
        $sum = array_sum($fr);
        $out = [];
        foreach ($fr as $f) $out[] = ($W - 6 * (count($row) - 1)) * $f / $sum;
        return $out;
    }

    /** Hauteur d'une rangée de blocs côte à côte : la plus haute (encadrés, cartes et contacts de la rangée prennent tous cette hauteur). */
    protected function row_height(array $row) {
        $h = 0;
        foreach ($this->row_widths($row) as $i => $w) {
            $this->blk_w = $w;
            $h = max($h, $this->block_height($row[$i]));
        }
        $this->blk_w = null;
        return $h;
    }

    /** Hauteur imposée pendant le dessin d'une rangée (null hors rangée). */
    protected $row_h = null;

    protected function draw_row(array $row) {
        $h = $this->row_height($row);
        $y = $this->GetY();
        $x = $this->lMargin;
        foreach ($this->row_widths($row) as $i => $w) {
            $this->SetY($y);
            $this->blk_x = $x;
            $this->blk_w = $w;
            $this->row_h = $h;
            $this->draw_block($row[$i]);
            $x += $w + 6;
        }
        $this->blk_x = $this->blk_w = $this->row_h = null;
        $this->SetY($y + $h);
    }

    /**
     * Une page de présentation tient toujours sur une seule page (décision de Cyril, 12.12.2026). Si le contenu déborde, dans l'ordre :
     * 1. encadrés pleine largeur consécutifs mis côte à côte (en partant du bas) ;
     * 2. photo du bandeau titre raccourcie (jusqu'à 55 mm) ;
     * 3. écarts entre blocs réduits et lignes de tableau resserrées.
     * Renvoie la liste des éléments [blocs, côte à côte ?]. Si le contenu déborde encore (texte vraiment trop long), la page se coupe
     * comme avant : $this->blocks_overflow le signale à l'aperçu.
     */
    protected function fit_page(array $blocks) {
        $this->blocks_tight = false;
        $this->hero_img_h = 88;
        // Rangées : blocs partiels consécutifs (1/2, 1/3, 1/4) côte à côte tant que leur total ne dépasse pas la pleine largeur
        $items = [];
        $row = [];
        $sum = 0;
        foreach ($blocks as $b) {
            $f = $this->block_frac($b);
            if ($f >= 1) {
                if ($row) { $items[] = $row; $row = []; $sum = 0; }
                $items[] = [$b];
                continue;
            }
            if ($row && $sum + $f > 1.001) { $items[] = $row; $row = []; $sum = 0; }
            $row[] = $b;
            $sum += $f;
        }
        if ($row) $items[] = $row;
        // Place réelle sous ce qui est déjà sur la page (bandeau numéroté d'ouverture de famille sur la 1re page : environ 26 mm,
        // oublié jusqu'ici, d'où une page qui tenait dans l'aperçu et se coupait dans la liste, Cyril 13.12.2026)
        $avail = $this->PageBreakTrigger - max(36, $this->GetY());
        if ($this->items_height($items) <= $avail) return $items;
        // 1. encadrés côte à côte
        for ($k = count($items) - 1; $k > 0 && $this->items_height($items) > $avail; $k--) {
            if (count($items[$k]) === 1 && count($items[$k - 1]) === 1 && in_array($items[$k][0]['kind'], self::HALF_KINDS, true) && in_array($items[$k - 1][0]['kind'], self::HALF_KINDS, true)
                && $this->block_frac($items[$k][0]) >= 1 && $this->block_frac($items[$k - 1][0]) >= 1
                && !$this->multi_col($items[$k][0]) && !$this->multi_col($items[$k - 1][0])) {
                array_splice($items, $k - 1, 2, [[['w' => 2] + $items[$k - 1][0], ['w' => 2] + $items[$k][0]]]);
                $k--;
            }
        }
        // 2. photo du bandeau plus basse
        $over = $this->items_height($items) - $avail;
        if ($over > 0) {
            $this->hero_img_h = max(55, 88 - ceil($over));
            $over = $this->items_height($items) - $avail;
        }
        // 3. page resserrée
        if ($over > 0) $this->blocks_tight = true;
        return $items;
    }

    /** Champs sur plusieurs colonnes : jamais mis côte à côte automatiquement (libellés coupés). */
    protected function multi_col(array $b) {
        return $b['kind'] === 'fields' && (int) ($b['n'] ?? 1) >= 2;
    }

    protected function items_height(array $items) {
        $this->blocks_full = true;
        $h = 0;
        foreach ($items as $it) $h += $this->item_height($it);
        $this->blocks_full = false;
        return $h;
    }

    /** Blocs mis côte à côte automatiquement quand la page déborde. */
    const HALF_KINDS = ['box', 'fields', 'checks', 'qr'];
    /** Blocs qui peuvent prendre 1/2, 1/3 ou 1/4 de la largeur (choix « Largeur »). */
    const PART_KINDS = ['box', 'fields', 'checks', 'qr', 'map', 'text', 'contact', 'figures'];

    protected function item_height(array $it) {
        $h = count($it) > 1 || $this->block_frac($it[0]) < 1 ? $this->row_height($it) : $this->block_height($it[0]);
        return $h - ($this->blocks_tight ? 4 : 0);
    }

    /** Pages de chapitre : chaque page commence sur une nouvelle page, sauf la première si $on_current (page déjà ouverte et vide). */
    public function render_chapter_pages(array $pages, $on_current = false) {
        foreach ($pages as $pi => $blocks) {
            if (!($on_current && $pi === 0)) $this->AddPage();
            $this->SetY(max($this->GetY(), 36));
            // Deux encadrés « demi-largeur » consécutifs : côte à côte, même hauteur ; la page est ajustée pour tenir sur une seule page
            $items = $this->fit_page(array_values($blocks));
            foreach ($items as $i => $it) {
                $h = $this->item_height($it);
                if ($this->GetY() + $h > $this->PageBreakTrigger + 0.5 && $this->GetY() > 40) {
                    $this->blocks_overflow = true;
                    $this->AddPage();
                    $this->SetY(36);
                }
                // Place gardée pour les blocs suivants (les étapes s'étirent dans le reste de la page)
                $this->blocks_reserve = 0;
                for ($j = $i + 1; $j < count($items); $j++) $this->blocks_reserve += $this->item_height($items[$j]);
                if (count($it) > 1 || $this->block_frac($it[0]) < 1) $this->draw_row($it);
                else $this->draw_block($it[0]);
                if ($this->blocks_tight) $this->SetY($this->GetY() - 4);
                $this->SetTextColor(0);
                $this->SetDrawColor(...self::LINE);
                $this->SetLineWidth(0.2);
            }
            $this->blocks_tight = false;
            $this->hero_img_h = 88;
        }
    }

    public $blocks_overflow = false;

    /**
     * Aperçu de pages de chapitre. $band = ['no' => n, 'name' => famille, 'title' => chapitre] : la 1re page est montrée comme dans la liste,
     * avec le bandeau numéroté d'ouverture de famille, le nom du chapitre dans l'en-tête et l'onglet ; la mise à l'échelle en tient compte.
     */
    public static function preview_chapter_pages(array $pages, $lang, array $links = [], array $band = []) {
        $pdf = new self('P', 'sales');
        $pdf->links_info = $links;
        $pdf->clean = true;
        $pdf->setup(isset(self::STRINGS[$lang]) ? $lang : 'fr', date('Y-m-d'));
        $pdf->use_logo(0);
        if (!empty($band['title'])) {
            $pdf->running_title = (string) $band['title'];
            $pdf->family_no = max(1, (int) ($band['no'] ?? 1));
            $pdf->family_total = max($pdf->family_no, (int) ($band['total'] ?? 0));
            $pdf->family_name = (string) ($band['name'] ?? $band['title']);
        }
        if (!empty($band['opens'])) {
            $pdf->AddPage();
            $pdf->family_band();
            $pdf->render_chapter_pages($pages, true);
        } else {
            $pdf->render_chapter_pages($pages);
        }
        return $pdf;
    }

    protected function block_height(array $b) {
        $w = $this->bw();
        $t = $b['t'];
        switch ($b['kind']) {
            case 'hero':
                $tw = $b['img'] ? $w - $this->hero_pw($b) - 8 : $w;
                return max($this->hero_text_height($t, $tw), $b['img'] ? $this->hero_img_h : 0) + 10;
            case 'text':
                $this->SetFont(self::FONT, '', self::FS_BODY);
                return ($t['title'] !== '' ? 9 : 0) + $this->wrapped_height($t['text'], $w, 5.2) + 6;
            case 'cards':
                return $this->cards_height($t, ($w - 12) / 3) + 8;
            case 'box':
                return $this->box_height($t, $w, (int) ($b['n'] ?? 0) > 0 || (int) ($b['img'] ?? 0) > 0, (string) ($b['url'] ?? '')) + 8;
            case 'steps':
                $this->SetFont(self::FONT, '', self::FS_BODY);
                return ($t['title'] !== '' ? 14 : 0) + ($t['intro'] !== '' ? $this->wrapped_height($t['intro'], $w * 0.6, 5.2) + 6 : 0) + 12 * count($this->lines_of($t['steps'])) + 6;
            case 'table':
                $L = $this->table_layout($t, $w);
                $top = ($t['title'] !== '' ? 8 : 0) + $L['hh'] + 10 + $L['note_h'];
                if ($this->blocks_full) return $top + array_sum($L['rh']);
                return $top + array_sum(array_slice($L['rh'], 0, 4));   // le tableau peut se couper : il démarre s'il reste la place de 4 lignes
            case 'photos':
                return $this->photos_size($b)[1] + 8;
            case 'heading':
                $this->SetFont(self::FONT, '', 20);
                return 4 + 9 * count($this->wrap_plain($this->cleanStr(mb_strtoupper($this->built_vars($t['title']), 'UTF-8')), $this->bw() - 40)) + ($t['text'] !== '' ? 7 : 0) + 8;
            case 'fields':
                $cols = max(1, min(3, (int) ($b['n'] ?? 1) ?: 1));
                return $this->section_h() + (int) ceil(count($this->lines_of($t['lines'])) / $cols) * ($this->blocks_tight ? 8 : 9) + 6;
            case 'checks':
                return $this->section_h() + count($this->lines_of($t['lines'])) * 6.5 + 6;
            case 'grid':
                $n = count($this->lines_of($t['rows'])) + max(0, (int) ($b['n'] ?? 0));
                return ($t['title'] !== '' ? $this->section_h() : 0) + 9 + $n * ($this->blocks_tight ? 7.5 : 9) + 8;
            case 'map':
                return $this->map_height($t, $w) + 8;
            case 'contact':
                return $this->contact_height($t, $w) + 8;
            case 'figures':
                return $this->figures_height($t, $w) + 8;
            case 'qr':
                $this->SetFont(self::FONT, '', self::FS_BODY);
                return max(32, 10 + ($t['subtitle'] !== '' ? 7 : 0) + $this->wrapped_height($t['text'], $this->bw() - 40, 5)) + 8;
        }
        return 0;
    }

    protected function draw_block(array $b) {
        switch ($b['kind']) {
            case 'hero':   $this->block_hero($b); break;
            case 'text':   $this->block_text($b['t']); break;
            case 'cards':  $this->block_cards($b['t'], (int) ($b['n'] ?? 0), isset($b['ic']) && $b['ic'] ? (array) $b['ic'] : null); break;
            case 'box':    $this->block_box($b['t'], $b['url'], null, null, null, (int) ($b['n'] ?? 0), (int) ($b['img'] ?? 0)); break;
            case 'steps':  $this->block_steps($b['t']); break;
            case 'table':  $this->block_table($b['t']); break;
            case 'photos': $this->block_photos($b); break;
            case 'qr':     $this->block_qr($b['t'], $b['url'] !== '' ? $b['url'] : trim((string) ($this->links_info['quote'] ?? ''))); break;
            case 'heading': $this->block_heading($b['t']); break;
            case 'fields': $this->block_fields($b['t'], (int) ($b['n'] ?? 1)); break;
            case 'checks': $this->block_checks($b['t']); break;
            case 'grid':   $this->block_grid($b['t'], (int) ($b['n'] ?? 0)); break;
            case 'map':    $this->block_map($b); break;
            case 'contact': $this->block_contact($b['t'], $b['url']); break;
            case 'figures': $this->block_figures($b['t']); break;
        }
    }

    /**
     * Contour de la Suisse (longitude, latitude), Natural Earth 1:50m (domaine public), 186 points : assez fin pour une carte de 100 mm.
     */
    const SWISS_OUTLINE = '9.524,47.524,9.554,47.511,9.626,47.467,9.609,47.392,9.528,47.271,9.484,47.173,9.479,47.098,9.488,47.062,9.502,47.063,9.580,47.057,9.620,47.057,9.745,47.037,9.845,47.007,9.865,46.976,9.878,46.938,9.997,46.885,10.133,46.852,10.180,46.862,10.349,46.985,10.415,46.964,10.455,46.899,10.453,46.865,10.406,46.735,10.398,46.665,10.438,46.619,10.442,46.583,10.431,46.550,10.363,46.547,10.272,46.565,10.196,46.621,10.137,46.614,10.087,46.600,10.061,46.547,10.038,46.483,10.046,46.448,10.082,46.421,10.110,46.363,10.130,46.288,10.145,46.254,10.128,46.238,10.081,46.228,10.041,46.238,9.972,46.328,9.939,46.362,9.884,46.368,9.788,46.346,9.639,46.296,9.580,46.296,9.529,46.306,9.481,46.349,9.441,46.431,9.428,46.482,9.399,46.481,9.304,46.496,9.260,46.475,9.260,46.391,9.251,46.287,9.203,46.219,9.071,46.102,9.022,46.051,9.003,46.015,8.999,45.983,9.019,45.928,9.047,45.876,9.024,45.846,8.954,45.830,8.904,45.862,8.885,45.919,8.778,45.996,8.827,46.061,8.819,46.077,8.642,46.111,8.565,46.160,8.458,46.246,8.438,46.283,8.443,46.403,8.437,46.432,8.423,46.446,8.371,46.445,8.299,46.403,8.232,46.341,8.096,46.271,8.082,46.256,8.127,46.188,8.125,46.161,8.014,46.052,7.993,46.016,7.852,45.947,7.788,45.922,7.593,45.972,7.539,45.978,7.452,45.944,7.328,45.912,7.129,45.880,7.056,45.904,7.021,45.926,7.004,45.959,6.954,46.017,6.897,46.052,6.858,46.089,6.806,46.131,6.772,46.165,6.817,46.275,6.784,46.314,6.767,46.369,6.776,46.407,6.758,46.416,6.578,46.437,6.429,46.431,6.322,46.394,6.235,46.333,6.224,46.319,6.230,46.308,6.273,46.252,6.199,46.193,6.087,46.147,6.007,46.142,5.971,46.151,5.970,46.215,6.036,46.238,6.096,46.279,6.116,46.338,6.123,46.379,6.060,46.428,6.068,46.459,6.107,46.516,6.130,46.567,6.161,46.611,6.285,46.683,6.410,46.755,6.429,46.832,6.439,46.926,6.456,46.948,6.625,47.004,6.667,47.027,6.688,47.058,6.821,47.163,6.952,47.267,6.979,47.302,7.001,47.323,7.001,47.339,6.984,47.353,6.921,47.361,6.900,47.394,6.968,47.453,7.053,47.489,7.136,47.490,7.169,47.473,7.167,47.454,7.203,47.433,7.266,47.426,7.343,47.433,7.420,47.455,7.467,47.508,7.495,47.547,7.616,47.593,7.698,47.570,7.927,47.564,8.094,47.576,8.198,47.607,8.328,47.607,8.415,47.590,8.430,47.592,8.454,47.596,8.478,47.613,8.559,47.624,8.571,47.638,8.567,47.652,8.552,47.659,8.452,47.652,8.413,47.663,8.403,47.688,8.436,47.731,8.510,47.767,8.573,47.776,8.618,47.766,8.728,47.700,8.755,47.698,8.770,47.710,8.793,47.717,8.831,47.704,8.874,47.663,8.881,47.656,9.128,47.671,9.183,47.671,9.350,47.599';
    const SWISS_BOX = [5.970, 10.455, 45.830, 47.776];      // lon min, lon max, lat min, lat max
    const SWISS_KX  = 0.6845;                                // cos(46.8°) : une minute de longitude est plus courte qu'une minute de latitude

    /** Sites saisis « nom|latitude|longitude » (lignes illisibles ou hors de la Suisse ignorées) : [[nom, lat, lon], …]. */
    protected function map_sites($text) {
        $out = [];
        foreach ($this->lines_of($text) as $l) {
            $c = array_map('trim', explode('|', $l));
            if (count($c) < 3) continue;
            $lat = (float) str_replace(',', '.', $c[1]);
            $lon = (float) str_replace(',', '.', $c[2]);
            [$x0, $x1, $y0, $y1] = self::SWISS_BOX;
            if ($c[0] === '' || $lon < $x0 - 0.2 || $lon > $x1 + 0.2 || $lat < $y0 - 0.2 || $lat > $y1 + 0.2) continue;
            $out[] = [$c[0], $lat, $lon];
        }
        return $out;
    }

    /** Carte : largeur de la carte dans un bloc de largeur $w, et largeur de la colonne de texte à droite. */
    protected function map_dims($w) {
        $mw = round(($w - 16) * 0.6, 1);
        return [$mw, $this->map_h($mw), $w - 16 - $mw - 10];
    }

    /** Hauteur de la carte pour une largeur $mw. */
    protected function map_h($mw) {
        return $mw * (self::SWISS_BOX[3] - self::SWISS_BOX[2]) / ((self::SWISS_BOX[1] - self::SWISS_BOX[0]) * self::SWISS_KX);
    }

    /** Noms des sites en capitales, séparés par des points, découpés à la largeur $w. */
    protected function map_site_lines(array $sites, $w) {
        $this->SetFont(self::FONT, 'B', self::FS_SMALL);
        $names = array_map(function ($s) { return $this->cleanStr(mb_strtoupper($s[0], 'UTF-8')); }, $sites);
        $lines = [];
        $cur = '';
        foreach ($names as $n) {
            $try = $cur === '' ? $n : $cur . ' ' . chr(149) . ' ' . $n;
            if ($cur !== '' && $this->GetStringWidth($try) > $w) { $lines[] = $cur; $cur = $n; } else $cur = $try;
        }
        if ($cur !== '') $lines[] = $cur;
        return $lines;
    }

    /** Hauteur du panneau carte en colonne (titre, carte, sites dessous) de largeur $pw. */
    protected function map_panel_height(array $t, $pw) {
        $h = 7 + ($t['title'] !== '' ? 8 : 0) + $this->map_h($pw - 12) + 5;
        $this->SetFont(self::FONT, '', self::FS_TABLE);
        if ($t['text'] !== '') $h += $this->wrapped_height($t['text'], $pw - 12, 4.4) + 2;
        return $h + 4.4 * count($this->map_site_lines($this->map_sites($t['sites']), $pw - 16)) + 6;
    }

    protected function map_height(array $t, $w) {
        if ($w < 120) return $this->map_panel_height($t, $w);           // bloc partiel : titre, carte et sites l'un sous l'autre
        [$mw, $mh, $cw] = $this->map_dims($w);
        $h = ($t['title'] !== '' ? 9 : 0);
        $this->SetFont(self::FONT, '', self::FS_BODY);
        if ($t['text'] !== '') $h += $this->wrapped_height($t['text'], $cw, 5) + 4;
        $h += 4.4 * count($this->map_site_lines($this->map_sites($t['sites']), $cw));
        return 16 + max($mh, $h);
    }

    /** Contour de la Suisse (blanc, filet clair) et points des sites (rouge ; le premier, le siège, plus gros et cerclé de blanc). */
    protected function draw_swiss_map(array $sites, $mx, $my, $mw) {
        [$lo0, $lo1, $la0, $la1] = self::SWISS_BOX;
        $sc = $mw / (($lo1 - $lo0) * self::SWISS_KX);
        $proj = function ($lon, $lat) use ($mx, $my, $sc, $lo0, $la1) { return [$mx + ($lon - $lo0) * self::SWISS_KX * $sc, $my + ($la1 - $lat) * $sc]; };
        $k = $this->k;
        $path = '';
        foreach (array_chunk(array_map('floatval', explode(',', self::SWISS_OUTLINE)), 2) as $i => [$lon, $lat]) {
            [$px, $py] = $proj($lon, $lat);
            $path .= sprintf('%.2F %.2F %s ', $px * $k, ($this->h - $py) * $k, $i ? 'l' : 'm');
        }
        $this->SetFillColor(255, 255, 255);
        $this->SetDrawColor(...self::FRAME);
        $this->SetLineWidth(0.5);
        $this->_out($path . 'h B');
        $this->SetLineWidth(0.2);
        $big = max(1.4, $mw / 55);
        foreach (array_reverse($sites, true) as $i => [$name, $lat, $lon]) {       // le siège dessiné en dernier, au-dessus
            [$px, $py] = $proj($lon, $lat);
            $r = $i === 0 ? $big : $big * 0.63;
            if ($i === 0) { $this->SetFillColor(255, 255, 255); $this->rrect($px - $r - 0.6, $py - $r - 0.6, 2 * $r + 1.2, 2 * $r + 1.2, $r + 0.6, 'F'); }
            $this->SetFillColor(...$this->accent);
            $this->rrect($px - $r, $py - $r, 2 * $r, 2 * $r, $r, 'F');
        }
    }

    /** Combiné téléphonique (icône « call » de Material Icons, licence Apache 2.0), dans une grille de 24 unités. */
    const PHONE_PATH = [['m', 6.62, 10.79], ['c', 8.06, 13.62, 10.38, 15.93, 13.21, 17.38], ['l', 15.41, 15.18], ['c', 15.68, 14.91, 16.08, 14.82, 16.43, 14.94], ['c', 17.55, 15.31, 18.76, 15.51, 20.00, 15.51], ['c', 20.55, 15.51, 21.00, 15.96, 21.00, 16.51], ['l', 21.00, 20.00], ['c', 21.00, 20.55, 20.55, 21.00, 20.00, 21.00], ['c', 10.61, 21.00, 3.00, 13.39, 3.00, 4.00], ['c', 3.00, 3.45, 3.45, 3.00, 4.00, 3.00], ['l', 7.50, 3.00], ['c', 8.05, 3.00, 8.50, 3.45, 8.50, 4.00], ['c', 8.50, 5.25, 8.70, 6.45, 9.07, 7.57], ['c', 9.18, 7.92, 9.10, 8.31, 8.82, 8.59], ['l', 6.62, 10.79]];

    /** Dessine le combiné plein, de côté $size mm, coin haut gauche ($x, $y), dans la couleur de remplissage en cours. */
    protected function draw_phone($x, $y, $size) {
        $k = $this->k;
        $u = $size / 24;
        $P = function ($px, $py) use ($x, $y, $u, $k) { return sprintf('%.2F %.2F', ($x + $px * $u) * $k, ($this->h - ($y + $py * $u)) * $k); };
        $op = '';
        foreach (self::PHONE_PATH as $sg) {
            if ($sg[0] === 'c') $op .= $P($sg[1], $sg[2]) . ' ' . $P($sg[3], $sg[4]) . ' ' . $P($sg[5], $sg[6]) . ' c ';
            else $op .= $P($sg[1], $sg[2]) . ' ' . $sg[0] . ' ';
        }
        $this->_out($op . 'h f');
    }

    /** Noms des sites, filet foncé à gauche ; renvoie le y après. */
    protected function draw_site_names(array $sites, $x, $y, $w) {
        if (!$sites) return $y;
        $lines = $this->map_site_lines($sites, $w - 4);
        $this->SetDrawColor(...self::DARK);
        $this->SetLineWidth(0.5);
        $this->Line($x, $y, $x, $y + 4.4 * count($lines) - 1);
        $this->SetLineWidth(0.2);
        $this->SetFont(self::FONT, 'B', self::FS_SMALL);
        $this->SetTextColor(...self::DARK);
        foreach ($lines as $l) { $this->Text($x + 3, $y + 3, $l); $y += 4.4; }
        return $y;
    }

    /** Icône rouge (sur un carré gris-bleu de 11 mm) : 'people' (personnes), 'pin' (lieu) ou 'phone' (téléphone) ; une image saisie la remplace. */
    protected function draw_icon($kind, $x, $y, $img = 0) {
        $this->SetFillColor(232, 236, 244);
        $this->Rect($x, $y, 11, 11, 'F');
        $photo = $img ? $this->photo_file($img, 11) : null;
        if ($photo) {
            try {
                $d = $this->fit_image($photo['file'], 8, 8);
                $this->Image($photo['file'], $x + (11 - $d[0]) / 2, $y + (11 - $d[1]) / 2, $d[0], $d[1], $photo['type']);
            } catch (\Throwable $e) { /* image illisible */ }
            if (isset($photo['tmp'])) @unlink($photo['tmp']);
            return;
        }
        $k = $this->k;
        $P = function ($px, $py) use ($x, $y, $k) { return sprintf('%.2F %.2F', ($x + $px) * $k, ($this->h - ($y + $py)) * $k); };
        $this->SetDrawColor(...$this->accent);
        $this->SetLineWidth(0.45);
        if (is_int($kind)) {                                               // autre icône de la bibliothèque
            $this->lib_icon($kind, $x, $y);
        } elseif ($kind === 'phone') {
            $this->SetFillColor(...$this->accent);
            $this->draw_phone($x + 1.5, $y + 1.5, 8);
        } elseif ($kind === 'pin') {
            $this->_out($P(5.5, 9.3) . ' m ' . $P(3.8, 7.4) . ' ' . $P(3, 6.1) . ' ' . $P(3, 4.6) . ' c ' . $P(3, 3.1) . ' ' . $P(4.1, 2) . ' ' . $P(5.5, 2) . ' c '
                . $P(6.9, 2) . ' ' . $P(8, 3.1) . ' ' . $P(8, 4.6) . ' c ' . $P(8, 6.1) . ' ' . $P(7.2, 7.4) . ' ' . $P(5.5, 9.3) . ' c h S');
            $this->rrect($x + 4.5, $y + 3.6, 2, 2, 1, 'D');
        } else {
            foreach ([[3.7, 0], [7.3, 0], [5.5, 1]] as [$cx, $front]) {
                $hy = $front ? 4.6 : 3.4;
                $this->rrect($x + $cx - 1.1, $y + $hy - 1.1, 2.2, 2.2, 1.1, $front ? 'FD' : 'D');
                $this->SetFillColor(232, 236, 244);
                $by = $front ? 9.2 : 8;
                $this->_out($P($cx - 1.9, $by) . ' m ' . $P($cx - 1.9, $hy + 1.6) . ' ' . $P($cx + 1.9, $hy + 1.6) . ' ' . $P($cx + 1.9, $by) . ' c ' . ($front ? 'h B' : 'S'));
            }
        }
        $this->SetLineWidth(0.2);
    }

    /**
     * Carte de la Suisse (sobre, angles droits). Pleine largeur : carte à gauche, titre, texte et sites à droite. Bloc partiel (1/2, 1/3) :
     * titre, carte, texte et sites l'un sous l'autre. Les positions des points viennent des coordonnées saisies.
     */
    protected function block_map(array $b) {
        $t = $b['t'];
        $x = $this->bx();
        $w = $this->bw();
        $y = $this->GetY();
        $h = $this->row_h !== null ? $this->row_h - 8 : $this->map_height($t, $w);
        $sites = $this->map_sites($t['sites']);
        if ($w < 120) {
            $px = $x;
            $pw = $w;
            $this->SetFillColor(...self::HEAD);
            $this->SetDrawColor(...self::FRAME);
            $this->SetLineWidth(0.4);
            $this->rrect($px, $y, $pw, $h, 3, 'FD');
            $this->SetLineWidth(0.2);
            $ty = $y + 7;
            if ($t['title'] !== '') {
                $this->SetFont(self::FONT, 'B', self::FS_TABLE);
                $this->SetTextColor(...$this->accent);
                $this->Text($px + 6, $ty + 3, $this->one_line($this->cleanStr(mb_strtoupper($this->built_vars($t['title']), 'UTF-8')), $pw - 12));
                $ty += 8;
            }
            $this->draw_swiss_map($sites, $px + 6, $ty, $pw - 12);
            $ty += $this->map_h($pw - 12) + 5;
            if ($t['text'] !== '') {
                $this->SetFont(self::FONT, '', self::FS_TABLE);
                $ty = $this->draw_wrapped($t['text'], $px + 6, $ty, $pw - 12, 4.4, $y + $h, self::DARK) + 2;
            }
            $this->draw_site_names($sites, $px + 6, $ty, $pw - 12);
        } else {
            [$mw, $mh, $cw] = $this->map_dims($w);
            $this->SetFillColor(...self::HEAD);
            $this->SetDrawColor(...self::FRAME);
            $this->SetLineWidth(0.4);
            $this->rrect($x, $y, $w, $h, 3, 'FD');
            $this->draw_swiss_map($sites, $x + 8, $y + ($h - $mh) / 2, $mw);
            $tx = $x + 8 + $mw + 10;
            $ty = $y + 8;
            if ($t['title'] !== '') {
                $this->SetFont(self::FONT, 'B', self::FS_BODY);
                $this->SetTextColor(...$this->accent);
                $this->Text($tx, $ty + 3.6, $this->one_line($this->cleanStr(mb_strtoupper($this->built_vars($t['title']), 'UTF-8')), $x + $w - 8 - $tx));
                $ty += 9;
            }
            if ($t['text'] !== '') {
                $this->SetFont(self::FONT, '', self::FS_BODY);
                $ty = $this->draw_wrapped($t['text'], $tx, $ty, $cw, 5, $y + $h, self::DARK) + 4;
            }
            $this->draw_site_names($sites, $tx, $ty, $cw);
        }
        $this->SetTextColor(0);
        $this->SetDrawColor(...self::LINE);
        $this->SetY($y + $h + 8);
    }

    /** Contact : icône de téléphone (cercle gris) à gauche, encadré à droite avec son titre et deux cartes (support, configurateur). */
    protected function contact_height(array $t, $w) {
        $cw = ($w - 40 - 16 - 6) / 2;
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $inner = 0;
        foreach ([['s_title', 's_text', ''], ['c_title', 'c_text', 'link']] as [$kt, $kx, $kl]) {
            $hh = 6 + ($t[$kt] !== '' ? 7 : 0) + $this->wrapped_height($t[$kx], $cw - 10, 5) + ($kl !== '' && $t[$kl] !== '' ? 7 : 0) + 4;
            $inner = max($inner, $hh);
        }
        return max(34, 8 + ($t['title'] !== '' ? 10 : 0) + $inner + 8);
    }

    protected function block_contact(array $t, $url) {
        $x = $this->bx();
        $w = $this->bw();
        $y = $this->GetY();
        $h = $this->row_h !== null ? $this->row_h - 8 : $this->contact_height($t, $w);
        // Icône : cercle gris et combiné téléphonique
        $r = 14;
        $cx = $x + 16;
        $cy = $y + $h / 2;
        $this->SetDrawColor(...self::MID);
        $this->SetLineWidth(0.9);
        $this->rrect($cx - $r, $cy - $r, 2 * $r, 2 * $r, $r, 'D');
        $this->SetLineWidth(0.2);
        $this->SetFillColor(...self::MID);
        $this->draw_phone($cx - 8, $cy - 8, 16);
        // Encadré
        $bx = $x + 40;
        $bw = $w - 40;
        $this->SetFillColor(...self::HEAD);
        $this->SetDrawColor(...self::FRAME);
        $this->SetLineWidth(0.4);
        $this->rrect($bx, $y, $bw, $h, 3, 'FD');
        $ty = $y + 8;
        if ($t['title'] !== '') {
            $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
            $this->SetTextColor(...self::DARK);
            $this->Text($bx + 8, $ty + 3, $this->one_line($this->cleanStr(mb_strtoupper($this->built_vars($t['title']), 'UTF-8')), $bw - 16));
            $ty += 10;
        }
        $cw = ($bw - 16 - 6) / 2;
        $ch = $y + $h - 8 - $ty;
        foreach ([['s_title', 's_text', '', $bx + 8], ['c_title', 'c_text', 'link', $bx + 8 + $cw + 6]] as [$kt, $kx, $kl, $cx0]) {
            $this->SetFillColor(255, 255, 255);
            $this->SetDrawColor(...self::FRAME);
            $this->SetLineWidth(0.3);
            $this->rrect($cx0, $ty, $cw, $ch, 2, 'FD');
            $yy = $ty + 6;
            if ($t[$kt] !== '') {
                $this->SetFont(self::FONT, 'B', self::FS_SMALL);
                $this->SetTextColor(...self::MID);
                $this->Text($cx0 + 5, $yy + 2, $this->one_line($this->cleanStr(mb_strtoupper($this->built_vars($t[$kt]), 'UTF-8')), $cw - 10));
                $yy += 7;
            }
            $this->SetFont(self::FONT, 'B', self::FS_BODY);
            $yy = $this->draw_wrapped($t[$kx], $cx0 + 5, $yy, $cw - 10, 5, $ty + $ch, self::DARK);
            if ($kl !== '' && $t[$kl] !== '') {
                $this->SetFont(self::FONT, 'B', self::FS_BODY);
                $this->SetTextColor(...self::DARK);
                $label = $this->cleanStr($this->built_vars($t[$kl]));
                $this->Text($cx0 + 5, $yy + 4, $label);
                if ($url !== '') $this->Link($cx0 + 5, $yy, $this->GetStringWidth($label), 5, $url);
            }
        }
        $this->SetLineWidth(0.2);
        $this->SetTextColor(0);
        $this->SetDrawColor(...self::LINE);
        $this->SetY($y + $h + 8);
    }

    /** Chiffres clés saisis « chiffre|texte » (4 au plus) : [[chiffre, texte], …]. */
    protected function figures_of($text) {
        $out = [];
        foreach ($this->lines_of($text) as $l) {
            $p = array_map('trim', explode('|', $l, 2));
            if ($p[0] !== '') $out[] = [$p[0], $p[1] ?? ''];
        }
        return array_slice($out, 0, 4);
    }

    protected function figures_height(array $t, $w) {
        $f = $this->figures_of($t['lines']);
        if (!$f) return $t['title'] !== '' ? 9 : 0;
        $cw = ($w - 4 * (count($f) - 1)) / count($f);
        $this->SetFont(self::FONT, '', self::FS_TABLE);
        $n = 1;
        foreach ($f as [, $label]) $n = max($n, count($this->wrap_plain($this->cleanStr($this->built_vars($label)), $cw - 6)));
        return ($t['title'] !== '' ? 9 : 0) + 17 + 4 * $n + 3;
    }

    /**
     * Chiffres clés (page de présentation, Cyril 13.12.2026) : une case par chiffre, côte à côte, fond gris clair, filet rouge en haut,
     * chiffre en gros et en rouge, texte court centré dessous. Tailles fixes de la liste (titre 18 pt, texte 8.5 pt).
     */
    protected function block_figures(array $t) {
        $x = $this->bx();
        $w = $this->bw();
        $y = $this->GetY();
        $h = $this->row_h !== null ? $this->row_h - 8 : $this->figures_height($t, $w);
        if ($t['title'] !== '') {
            $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
            $this->SetTextColor(...self::DARK);
            $this->Text($x, $y + 5, $this->one_line($this->cleanStr($this->built_vars($t['title'])), $w));
            $y += 9;
            $h -= 9;
        }
        $f = $this->figures_of($t['lines']);
        $n = count($f);
        if ($n) {
            $cw = ($w - 4 * ($n - 1)) / $n;
            foreach ($f as $i => [$value, $label]) {
                $cx = $x + $i * ($cw + 4);
                $this->SetFillColor(...self::HEAD);
                $this->Rect($cx, $y, $cw, $h, 'F');
                $this->SetFillColor(...$this->accent);
                $this->Rect($cx, $y, $cw, 1.2, 'F');
                $this->SetFont(self::FONT, 'B', self::FS_TITLE);
                $this->SetTextColor(...$this->accent);
                $v = $this->one_line($this->cleanStr($this->built_vars($value)), $cw - 4);
                $this->Text($cx + ($cw - $this->GetStringWidth($v)) / 2, $y + 12, $v);
                $this->SetFont(self::FONT, '', self::FS_TABLE);
                $this->SetTextColor(...self::MID);
                $ly = $y + 17.5;
                foreach ($this->wrap_plain($this->cleanStr($this->built_vars($label)), $cw - 6) as $l) {
                    $this->Text($cx + ($cw - $this->GetStringWidth($l)) / 2, $ly + 2.5, $l);
                    $ly += 4;
                }
            }
        }
        $this->SetTextColor(...self::DARK);
        $this->SetY($y + $h + 8);
    }

    /** Lignes non vides d'un texte. */
    protected function lines_of($text) {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text)), 'strlen'));
    }

    /** Lignes d'un titre en gros caractères (largeur $w) ; renvoie les lignes [texte, couleur]. */
    protected function hero_title_lines(array $t, $w) {
        $this->SetFont(self::FONT, 'B', 22);
        $parts = [];
        foreach ([['title', self::DARK], ['accent', $this->accent]] as [$k, $color]) {
            if ($t[$k] !== '') $parts[] = [$this->cleanStr(mb_strtoupper($this->built_vars($t[$k]), 'UTF-8')), $color];
        }
        $out = [];
        foreach ($parts as [$txt, $color]) foreach ($this->wrap_words($txt, $w) as $l) $out[] = [$l, $color];
        return $out;
    }


    protected function hero_text_height(array $t, $tw) {
        $h = 8 + count($this->hero_title_lines($t, $tw)) * 9.5;
        $this->SetFont(self::FONT, '', 10.5);
        return $h + ($t['text'] !== '' ? 5 + $this->wrapped_height($t['text'], $tw, 5.8) : 0);
    }

    /** Titre en capitales (fin du titre en rouge), court filet rouge au-dessus, texte gris ; photo recadrée à droite. */
    protected function block_hero(array $b) {
        $t = $b['t'];
        $x = $this->lMargin;
        $w = $this->usable_width();
        $y0 = $this->GetY();
        $pw = $this->hero_pw($b);                                  // largeur du cadre photo (mm), réglable dans l'éditeur
        $photo = $b['img'] ? $this->photo_file($b['img'], $pw) : null;
        $tw = $photo ? $w - $pw - 8 : $w;
        $this->SetFillColor(...$this->accent);
        $this->Rect($x, $y0, 30, 1.2, 'F');
        $y = $y0 + 8;
        foreach ($this->hero_title_lines($t, $tw) as [$l, $color]) {
            $this->SetFont(self::FONT, 'B', 22);
            $this->SetTextColor(...$color);
            $this->Text($x, $y + 7, $l);
            $y += 9.5;
        }
        if ($t['text'] !== '') {
            $this->SetFont(self::FONT, '', 10.5);                    // texte d'accroche un peu plus grand que le texte courant
            $y = $this->draw_wrapped($t['text'], $x, $y + 5, $tw, 5.8, $this->PageBreakTrigger, self::MID);
        }
        $bottom = $y;
        if ($photo) {
            try {
                if ((int) ($b['n'] ?? 0) === 1) {         // photo entière, non recadrée (demande de Cyril, 14.12.2026)
                    $bottom = max($bottom, $y0 + $this->image_contain($photo, $x + $w - $pw, $y0, $pw, $this->hero_img_h, 'R'));
                } else {
                    $this->image_cover($photo, $x + $w - $pw, $y0, $pw, $this->hero_img_h, $b['crop']['img'] ?? []);
                    $bottom = max($bottom, $y0 + $this->hero_img_h);
                }
            } catch (\Throwable $e) { /* photo illisible */ }
            if (isset($photo['tmp'])) @unlink($photo['tmp']);
        }
        $this->SetY($bottom + 10);
    }

    /**
     * Cadre de chaque photo du bloc « Une ou deux photos » [largeur, hauteur] en mm : largeur réglable (vide = pleine largeur, ou la moitié
     * pour deux photos), hauteur réglable (62 par défaut, 30 à 200) ; demande de Cyril 14.12.2026 (schéma trop petit en « photo entière »).
     */
    protected function photos_size(array $b) {
        $w = $this->usable_width();
        $two = (int) ($b['img'] ?? 0) && (int) ($b['img2'] ?? 0);
        $max = $two ? ($w - 6) / 2 : $w;
        $pw = (int) ($b['pw'] ?? 0);
        $ph = (int) ($b['ph'] ?? 0);
        return [$pw ? max(40, min($max, $pw)) : $max, $ph ? max(30, min(200, $ph)) : 62];
    }

    /** Largeur (mm) du cadre photo du bloc titre : 70 par défaut, 40 à 110. */
    protected function hero_pw(array $b) {
        $pw = (int) ($b['pw'] ?? 0);
        return $pw ? max(40, min(110, $pw)) : 70;
    }

    protected function block_text(array $t) {
        $x = $this->bx();                                    // bloc texte en 1/2, 1/3, 1/4 : sa colonne
        $w = $this->bw();
        $y = $this->GetY();
        if ($t['title'] !== '') {
            $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
            $this->SetTextColor(...self::DARK);
            $this->Text($x, $y + 5, $this->one_line($this->cleanStr($this->built_vars($t['title'])), $w));
            $y += 9;
        }
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $y = $this->draw_wrapped($t['text'], $x, $y, $w, 5.2, $this->PageBreakTrigger, self::DARK);
        $this->SetY($y + 6);
    }

    protected function cards_height(array $t, $cw) {
        $h = 0;
        for ($i = 1; $i <= 3; $i++) {
            $this->SetFont(self::FONT, 'B', self::FS_BODY);
            $th = count($this->wrap_plain($this->cleanStr(mb_strtoupper($this->built_vars($t['c' . $i . '_title']), 'UTF-8')), $cw - 12)) * 5;
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $h = max($h, 20 + $th + 3 + $this->wrapped_height($t['c' . $i . '_text'], $cw - 12, 4.8) + 7);
        }
        return $h;
    }

    /** Trois cartes : pastille 01 / 02 / 03 (rouge, foncée, grise) ou icône choisie, titre en capitales, texte. Une carte vide garde sa place. */
    protected function block_cards(array $t, $icons = 0, $icon_list = null) {
        $x = $this->lMargin;
        $w = $this->usable_width();
        $gap = 6;
        $cw = ($w - 2 * $gap) / 3;
        $y = $this->GetY();
        $h = min($this->cards_height($t, $cw), $this->PageBreakTrigger - $y);
        $badges = [$this->accent, [28, 32, 48], [128, 130, 136]];
        for ($i = 1; $i <= 3; $i++) {
            $title = $t['c' . $i . '_title'];
            $text  = $t['c' . $i . '_text'];
            if ($title === '' && $text === '') continue;
            $cx = $x + ($i - 1) * ($cw + $gap);
            $this->SetFillColor(...self::HEAD);
            $this->SetDrawColor(...self::FRAME);
            $this->SetLineWidth(0.4);
            $this->rrect($cx, $y, $cw, $h, 3, 'FD');
            $this->SetLineWidth(0.2);
            // Icône choisie pour la carte (bibliothèque, 0 = numéro) ; l'ancien réglage « icônes » vaut deux personnes, règle et compas, coche
            $ic = isset($icon_list[$i - 1]) ? (int) $icon_list[$i - 1] : ($icons === 1 ? [1 => 1, 2 => 4, 3 => 5][$i] : 0);
            if ($ic > 0) {
                $this->lib_icon($ic, $cx + 6, $y + 4.5);
            } else {
                $this->SetFillColor(...$badges[$i - 1]);
                $this->rrect($cx + 6, $y + 6, 11, 7, 1.6, 'F');
                $this->SetFont(self::FONT, 'B', self::FS_TABLE);
                $this->SetTextColor(255);
                $num = sprintf('%02d', $i);
                $this->Text($cx + 6 + (11 - $this->GetStringWidth($num)) / 2, $y + 11, $num);
            }
            $ty = $y + 20;
            $this->SetFont(self::FONT, 'B', self::FS_BODY);
            $this->SetTextColor(...self::DARK);
            foreach ($this->wrap_plain($this->cleanStr(mb_strtoupper($this->built_vars($title), 'UTF-8')), $cw - 12) as $l) { $this->Text($cx + 6, $ty + 3.6, $l); $ty += 5; }
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $this->draw_wrapped($text, $cx + 6, $ty + 3, $cw - 12, 4.8, $y + $h - 3, self::DARK);
        }
        $this->SetY($y + $h + 8);
    }

    /**
     * Bibliothèque d'icônes, 11 × 11 mm, au trait rouge (vectoriel). Numéros fixes, enregistrés dans les blocs : voir
     * ISPAG_Price_List_Chapter_Pages::icon_library() (Cyril, 14.12.2026 : une icône au choix par carte).
     */
    protected function lib_icon($id, $x, $y) {
        $k = $this->k;
        $P = function ($px, $py) use ($x, $y, $k) { return sprintf('%.2F %.2F', ($x + $px) * $k, ($this->h - ($y + $py)) * $k); };
        $L = function (array $pts, $close = false) use ($P) {             // ligne brisée
            $o = '';
            foreach ($pts as $j => [$px, $py]) $o .= $P($px, $py) . ($j ? ' l ' : ' m ');
            $this->_out($o . ($close ? 'h S' : 'S'));
        };
        $C = function ($cx, $cy, $r) use ($x, $y) { $this->rrect($x + $cx - $r, $y + $cy - $r, 2 * $r, 2 * $r, $r, 'D'); };
        $this->SetDrawColor(...$this->accent);
        $this->SetLineWidth(0.5);
        $this->_out('1 J 1 j');                                            // bouts et angles arrondis
        switch ((int) $id) {
            case 1:   // deux personnes
                foreach ([3.4, 7.6] as $cx) {
                    $C($cx, 2.8, 1.6);
                    $this->_out($P($cx - 2.9, 10.3) . ' m ' . $P($cx - 2.9, 5.6) . ' ' . $P($cx + 2.9, 5.6) . ' ' . $P($cx + 2.9, 10.3) . ' c S');
                }
                break;
            case 2:   // lieu
                $this->_out($P(5.5, 10.2) . ' m ' . $P(3.4, 7.9) . ' ' . $P(2.4, 6.3) . ' ' . $P(2.4, 4.4) . ' c ' . $P(2.4, 2.5) . ' ' . $P(3.8, 1) . ' ' . $P(5.5, 1) . ' c '
                    . $P(7.2, 1) . ' ' . $P(8.6, 2.5) . ' ' . $P(8.6, 4.4) . ' c ' . $P(8.6, 6.3) . ' ' . $P(7.6, 7.9) . ' ' . $P(5.5, 10.2) . ' c h S');
                $C(5.5, 4.4, 1.3);
                break;
            case 3:   // téléphone
                $this->SetFillColor(...$this->accent);
                $this->draw_phone($x + 1.5, $y + 1.5, 8);
                break;
            case 4:   // règle et compas
                $L([[5.5, 0.8], [5.5, 1.8]]);
                $C(5.5, 2.7, 0.9);
                $L([[5.0, 3.5], [2.6, 8.0]]);
                $L([[6.0, 3.5], [8.4, 8.0]]);
                $this->Rect($x + 0.5, $y + 8.3, 10, 2.2, 'D');
                foreach ([2.5, 4.5, 6.5, 8.5] as $tx) $L([[$tx, 8.3], [$tx, 9.3]]);
                break;
            case 5:   // coche dans un cercle
                $C(5.5, 5.5, 5);
                $L([[3.2, 5.7], [4.9, 7.4], [8.0, 3.9]]);
                break;
            case 6:   // camion
                $this->Rect($x + 0.6, $y + 2.6, 6.4, 5.4, 'D');
                $L([[7.0, 4.2], [9.0, 4.2], [10.5, 6.0], [10.5, 8.0], [7.0, 8.0]]);
                $C(2.8, 8.9, 1.1);
                $C(8.4, 8.9, 1.1);
                break;
            case 7:   // clé (service, entretien)
                $arc = [];                                                 // tête ouverte vers le haut à droite
                for ($d = -5; $d <= 275; $d += 14) $arc[] = [7.6 + 2.5 * cos(deg2rad($d)), 3.4 + 2.5 * sin(deg2rad($d))];
                $L($arc);
                $L([[7.6 + 2.5 * cos(deg2rad(-5)), 3.4 + 2.5 * sin(deg2rad(-5))], [7.9, 3.7], [7.3, 3.1], [7.6 + 2.5 * cos(deg2rad(275)), 3.4 + 2.5 * sin(deg2rad(275))]]);
                $this->SetLineWidth(0.9);
                $L([[5.8, 5.2], [1.6, 9.4]]);
                $this->SetLineWidth(0.5);
                break;
            case 8:   // flamme (chauffage)
                $this->_out($P(5.8, 0.6) . ' m ' . $P(6.4, 3.2) . ' ' . $P(9.3, 4.8) . ' ' . $P(9.3, 7.4) . ' c ' . $P(9.3, 9.3) . ' ' . $P(7.6, 10.6) . ' ' . $P(5.5, 10.6) . ' c '
                    . $P(3.4, 10.6) . ' ' . $P(1.7, 9.3) . ' ' . $P(1.7, 7.4) . ' c ' . $P(1.7, 5.6) . ' ' . $P(2.6, 4.4) . ' ' . $P(3.6, 3.6) . ' c ' . $P(3.7, 4.8) . ' ' . $P(4.2, 5.4) . ' ' . $P(4.7, 5.6) . ' c '
                    . $P(4.4, 3.8) . ' ' . $P(4.9, 2.0) . ' ' . $P(5.8, 0.6) . ' c h S');
                $this->_out($P(5.5, 6.4) . ' m ' . $P(6.6, 7.6) . ' ' . $P(7.0, 8.3) . ' ' . $P(7.0, 8.9) . ' c ' . $P(7.0, 9.7) . ' ' . $P(6.3, 10.2) . ' ' . $P(5.5, 10.2) . ' c '
                    . $P(4.7, 10.2) . ' ' . $P(4.0, 9.7) . ' ' . $P(4.0, 8.9) . ' c ' . $P(4.0, 8.3) . ' ' . $P(4.4, 7.6) . ' ' . $P(5.5, 6.4) . ' c h S');
                break;
            case 9:   // flocon (eau glacée, froid)
                foreach ([90, 30, 150] as $deg) {
                    $dx = 4.8 * cos(deg2rad($deg)); $dy = 4.8 * sin(deg2rad($deg));
                    $L([[5.5 - $dx, 5.5 - $dy], [5.5 + $dx, 5.5 + $dy]]);
                    foreach ([1, -1] as $sg) {
                        $ex = 5.5 + $sg * 3.2 * cos(deg2rad($deg)); $ey = 5.5 + $sg * 3.2 * sin(deg2rad($deg));
                        foreach ([40, -40] as $off) {
                            $ang = deg2rad($deg + ($sg > 0 ? 0 : 180) + $off);    // branches vers l'extérieur
                            $L([[$ex, $ey], [$ex + 1.5 * cos($ang), $ey + 1.5 * sin($ang)]]);
                        }
                    }
                }
                break;
            case 10:  // goutte (eau)
                $this->_out($P(5.5, 0.8) . ' m ' . $P(7.5, 3.6) . ' ' . $P(9.0, 5.6) . ' ' . $P(9.0, 7.3) . ' c ' . $P(9.0, 9.2) . ' ' . $P(7.4, 10.5) . ' ' . $P(5.5, 10.5) . ' c '
                    . $P(3.6, 10.5) . ' ' . $P(2.0, 9.2) . ' ' . $P(2.0, 7.3) . ' c ' . $P(2.0, 5.6) . ' ' . $P(3.5, 3.6) . ' ' . $P(5.5, 0.8) . ' c h S');
                $this->_out($P(3.8, 7.2) . ' m ' . $P(3.8, 8.3) . ' ' . $P(4.5, 9.0) . ' ' . $P(5.4, 9.1) . ' c S');
                break;
            case 11:  // horloge (délais)
                $C(5.5, 5.5, 5);
                $L([[5.5, 2.4], [5.5, 5.5], [7.8, 6.9]]);
                break;
            case 12:  // bouclier (garantie)
                $this->_out($P(5.5, 0.7) . ' m ' . $P(9.8, 2.3) . ' l ' . $P(9.8, 5.4) . ' l ' . $P(9.8, 8.0) . ' ' . $P(7.9, 9.6) . ' ' . $P(5.5, 10.6) . ' c '
                    . $P(3.1, 9.6) . ' ' . $P(1.2, 8.0) . ' ' . $P(1.2, 5.4) . ' c ' . $P(1.2, 2.3) . ' l h S');
                $L([[3.6, 5.6], [5.0, 7.0], [7.6, 4.2]]);
                break;
            case 13:  // roue dentée (technique)
                $this->SetLineWidth(1.4);
                $this->_out('0 J');                                        // dents carrées
                for ($j = 0; $j < 8; $j++) {
                    $ang = deg2rad(22.5 + 45 * $j);
                    $L([[5.5 + 3.4 * cos($ang), 5.5 + 3.4 * sin($ang)], [5.5 + 4.9 * cos($ang), 5.5 + 4.9 * sin($ang)]]);
                }
                $this->_out('1 J');
                $this->SetLineWidth(0.5);
                $C(5.5, 5.5, 3.4);
                $C(5.5, 5.5, 1.3);
                break;
            case 14:  // écran (suivi en ligne)
                $this->Rect($x + 0.8, $y + 1.2, 9.4, 6.6, 'D');
                $L([[2.6, 6.0], [4.4, 4.2], [6.0, 5.4], [8.4, 3.0]]);
                $L([[5.5, 7.8], [5.5, 9.6]]);
                $L([[3.2, 9.8], [7.8, 9.8]]);
                break;
            case 15:  // réservoir
                $this->_out($P(3.0, 2.8) . ' m ' . $P(3.0, 1.3) . ' ' . $P(4.1, 0.8) . ' ' . $P(5.5, 0.8) . ' c ' . $P(6.9, 0.8) . ' ' . $P(8.0, 1.3) . ' ' . $P(8.0, 2.8) . ' c '
                    . $P(8.0, 7.6) . ' l ' . $P(8.0, 9.1) . ' ' . $P(6.9, 9.6) . ' ' . $P(5.5, 9.6) . ' c ' . $P(4.1, 9.6) . ' ' . $P(3.0, 9.1) . ' ' . $P(3.0, 7.6) . ' c h S');
                $L([[8.0, 6.4], [9.8, 6.4]]);
                $L([[4.0, 9.4], [3.6, 10.6]]);
                $L([[7.0, 9.4], [7.4, 10.6]]);
                break;
            case 16:  // feuille (environnement)
                $this->_out($P(1.6, 9.6) . ' m ' . $P(1.6, 4.0) . ' ' . $P(5.2, 1.4) . ' ' . $P(9.8, 1.2) . ' c ' . $P(9.8, 6.0) . ' ' . $P(7.0, 9.6) . ' ' . $P(1.6, 9.6) . ' c h S');
                $L([[1.6, 9.6], [7.0, 4.2]]);
                break;
            case 17:  // usine (fabrication)
                $L([[0.8, 10.2], [0.8, 5.2], [3.8, 3.4], [3.8, 5.2], [6.8, 3.4], [6.8, 1.0], [9.8, 1.0], [9.8, 10.2]], true);
                $this->Rect($x + 2.4, $y + 7.2, 1.6, 1.6, 'D');
                $this->Rect($x + 5.6, $y + 7.2, 1.6, 1.6, 'D');
                break;
            case 18:  // document (offre, plans)
                $L([[2.0, 0.8], [7.0, 0.8], [9.4, 3.2], [9.4, 10.4], [2.0, 10.4]], true);
                $L([[7.0, 0.8], [7.0, 3.2], [9.4, 3.2]]);
                foreach ([5.0, 6.8, 8.6] as $ly) $L([[3.6, $ly], [7.8, $ly]]);
                break;
        }
        $this->_out('0 J 0 j');
        $this->SetLineWidth(0.2);
    }

    /** Hauteur d'un encadré de largeur $w. */
    protected function box_height(array $t, $w, $icon = false, $url = '') {
        $qr = $this->box_qr_size($t, $w, $url);
        $tw = $w - 16 - ($qr > 0 ? $qr + 6 : 0);
        $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
        $th = $t['title'] !== '' ? 3 + 5.6 * count($this->wrap_plain($this->cleanStr($this->built_vars($t['title'])), $tw)) : 0;
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $h = 8 + ($icon ? 15 : 0) + $th + $this->wrapped_height($t['text'], $tw, 5) + (($t['link'] !== '') ? 12 : 0) + 6;
        return $qr > 0 ? max($h, $qr + 12) : $h;
    }

    /** Taille du QR code d'un encadré (0 = pas de QR) : seulement avec un lien et une adresse, et s'il reste au moins 80 mm de texte à sa gauche (Cyril, 14.12.2026). */
    const BOX_QR = 22;
    protected function box_qr_size(array $t, $w, $url) {
        if ($url === '' || $t['link'] === '') return 0;
        return ($w - 16 - self::BOX_QR - 6 >= 80) ? self::BOX_QR : 0;
    }

    /** Encadré gris clair : titre rouge, texte (puces possibles), lien encadré cliquable si une adresse est saisie. */
    protected function block_box(array $t, $url, $x = null, $w = null, $h = null, $icon = 0, $img = 0) {
        $x = $x ?? $this->bx();
        $w = $w ?? $this->bw();
        $y = $this->GetY();
        $h = $h ?? ($this->row_h !== null ? $this->row_h - 8 : $this->box_height($t, $w, $icon > 0 || $img > 0, $url));
        $qr = $this->box_qr_size($t, $w, $url);
        $tw = $w - 16 - ($qr > 0 ? $qr + 6 : 0);
        $this->SetFillColor(...self::HEAD);
        $this->SetDrawColor(...self::FRAME);
        $this->SetLineWidth(0.4);
        $this->rrect($x, $y, $w, $h, 3, 'FD');
        $this->SetLineWidth(0.2);
        $ty = $y + 8;
        if ($icon > 0 || $img > 0) {                                       // icône (personnes, lieu, téléphone) ou image saisie
            $this->draw_icon([1 => 'people', 2 => 'pin', 3 => 'phone'][$icon] ?? (int) $icon, $x + 8, $y + 6, $img);
            $ty += 15;
        }
        if ($t['title'] !== '') {
            $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
            $this->SetTextColor(...$this->accent);
            foreach ($this->wrap_plain($this->cleanStr($this->built_vars($t['title'])), $tw) as $l) { $this->Text($x + 8, $ty + 2, $l); $ty += 5.6; }
            $ty += 3;
        }
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $ty = $this->draw_wrapped($t['text'], $x + 8, $ty, $tw, 5, $y + $h, self::DARK);
        if ($t['link'] !== '') {
            $label = $this->cleanStr($this->built_vars($t['link']));
            $this->SetFont(self::FONT, 'B', self::FS_BODY);
            $lw = $this->GetStringWidth($label) + 10;
            $this->SetDrawColor(...self::DARK);
            $this->SetLineWidth(0.6);
            $this->rrect($x + 8, $ty + 2, $lw, 8, 2, 'D');
            $this->SetLineWidth(0.2);
            $this->SetTextColor(...self::DARK);
            $this->Text($x + 13, $ty + 7.4, $label);
            if ($url !== '') $this->Link($x + 8, $ty + 2, $lw, 8, $url);
        }
        if ($qr > 0) {                                                     // QR code du lien, à droite, centré en hauteur
            $qx = $x + $w - 8 - $qr;
            $qy = $y + ($h - $qr) / 2;
            $this->drawQr($url, $qx, $qy, $qr);
            $this->Link($qx, $qy, $qr, $qr, $url);
        }
        $this->SetY($y + $h + 8);
    }

    /**
     * Étapes : titre blanc sur fond rouge, introduction, puis un parcours vertical : ligne rouge épaisse au centre, pastilles numérotées,
     * libellés alternés à gauche et à droite (rappel du chemin du V02). L'écart entre étapes s'étire pour occuper la page (12 à 30 mm),
     * en gardant la place des blocs suivants. Dernière étape (aboutissement) : pastille pleine et libellé en gras.
     */
    protected function block_steps(array $t) {
        $x = $this->lMargin;
        $w = $this->usable_width();
        $y = $this->GetY();
        if ($t['title'] !== '') {
            $label = $this->cleanStr(mb_strtoupper($this->built_vars($t['title']), 'UTF-8'));
            $this->SetFont(self::FONT, 'B', 14);
            $this->SetFillColor(...$this->accent);
            $this->Rect($x, $y, $this->GetStringWidth($label) + 8, 9, 'F');
            $this->SetTextColor(255);
            $this->Text($x + 4, $y + 6.4, $label);
            $y += 14;
        }
        if ($t['intro'] !== '') {
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $y = $this->draw_wrapped($t['intro'], $x, $y, $w * 0.6, 5.2, $this->PageBreakTrigger, self::DARK) + 8;
        }
        $steps = $this->lines_of($t['steps']);
        $n = count($steps);
        if ($n) {
            $room = $this->PageBreakTrigger - $y - $this->blocks_reserve - 10;
            $gap = $n > 1 ? max(12, min(30, $room / $n)) : 12;
            $cx = $x + $w / 2;
            $y0 = $y + 6;
            $y1 = $y0 + $gap * ($n - 1);
            $this->SetDrawColor(...$this->accent);
            $this->SetLineWidth(1.6);
            $this->Line($cx, $y0, $cx, $y1);
            $this->SetLineWidth(0.2);
            $lw = $w / 2 - 12;                                   // largeur d'un libellé, de chaque côté
            foreach ($steps as $i => $s) {
                $cy = $y0 + $gap * $i;
                $last = $i === $n - 1;
                $r = $last ? 5.5 : 4.5;
                $this->SetFillColor(...($last ? $this->accent : [255, 255, 255]));
                $this->SetDrawColor(...$this->accent);
                $this->SetLineWidth(0.9);
                $this->rrect($cx - $r, $cy - $r, 2 * $r, 2 * $r, $r, 'FD');
                $this->SetLineWidth(0.2);
                $this->SetFont(self::FONT, 'B', $last ? self::FS_BODY : self::FS_TABLE);
                $this->SetTextColor(...($last ? [255, 255, 255] : $this->accent));
                $num = (string) ($i + 1);
                $this->Text($cx - $this->GetStringWidth($num) / 2, $cy + 1.2, $num);
                // petit trait vers le libellé
                $left = $i % 2 === 0;
                $this->SetDrawColor(...$this->accent);
                $this->Line($left ? $cx - $r - 1 : $cx + $r + 1, $cy, $left ? $cx - $r - 5 : $cx + $r + 5, $cy);
                $font = $last ? 13 : 10.5;
                $this->SetFont(self::FONT, $last ? 'B' : '', $font);
                $this->SetTextColor(...self::DARK);
                $lines = $this->wrap_plain($this->cleanStr($this->built_vars($s)), $lw);
                $lh = $last ? 6 : 5.2;
                $ly = $cy + 1.4 - ($lh * (count($lines) - 1)) / 2;
                foreach ($lines as $l) {
                    $lx = $left ? $cx - $r - 7 - $this->GetStringWidth($l) : $cx + $r + 7;
                    $this->Text($lx, $ly, $l);
                    $ly += $lh;
                }
            }
            $y = $y1 + 8;
        }
        $this->SetY($y + 6);
    }

    /**
     * Tableau simple dans un cadre arrondi : titre en petites capitales au-dessus, bandeau d'en-têtes gris, 1re colonne en gras,
     * autres colonnes centrées ; cellules séparées par « | ». Lignes plus hautes quand le tableau est court. Coupé sur plusieurs pages si besoin
     * (en-têtes répétés).
     */
    /**
     * Mise en page d'un tableau simple : largeurs de colonnes, cellules coupées sur plusieurs lignes (plus de « ... », modèle du tableau des
     * isolations CIPAG demandé par Cyril le 14.12.2026), hauteur de l'en-tête et de chaque ligne, hauteur de la note sous le tableau.
     * La taille de police ne change jamais (tailles fixes) : c'est la ligne qui s'agrandit.
     */
    protected function table_layout(array $t, $w) {
        $split = function ($l) { return array_map('trim', explode('|', $l)); };
        $head = ($t['head'] ?? '') !== '' ? $split($t['head']) : [];
        $rows = array_map($split, $this->lines_of($t['rows'] ?? ''));
        $n = max(count($head), $rows ? max(array_map('count', $rows)) : 0);
        $first = $n ? min(55, $w / $n * 1.3) : $w;
        $cw = $n > 1 ? ($w - $first) / ($n - 1) : $w;
        $widths = [];
        for ($j = 0; $j < $n; $j++) $widths[$j] = $n > 1 ? ($j === 0 ? $first - 4 : $cw) : $first - 4;   // 4 mm de marge à gauche, pris sur la 1re colonne
        $lh = $this->blocks_tight ? 3.6 : 3.9;
        $wrap = function ($txt, $j, $style) use ($widths) {
            $this->SetFont(self::FONT, $style, self::FS_TABLE);
            $txt = $this->cleanStr((string) $txt);
            return $txt === '' ? [] : $this->wrap_words($txt, $widths[$j] - 3);
        };
        $hcells = [];
        $hlines = 1;
        foreach ($head as $j => $c) { $hcells[$j] = $wrap($c, $j, 'B'); $hlines = max($hlines, count($hcells[$j])); }
        $hh = $head ? max(10, $hlines * $lh + 4) : 0;
        $base = count($rows) <= 8 && !$this->blocks_tight ? 8 : 5.6;
        $cells = [];
        $rh = [];
        foreach ($rows as $k => $r) {
            $nl = 1;
            for ($j = 0; $j < $n; $j++) { $cells[$k][$j] = $wrap($r[$j] ?? '', $j, $j === 0 ? 'B' : ''); $nl = max($nl, count($cells[$k][$j])); }
            $rh[$k] = $nl > 1 ? max($base, $nl * $lh + ($this->blocks_tight ? 2.4 : 3.6)) : $base;
        }
        $note = trim((string) ($t['note'] ?? ''));
        $note_h = 0;
        if ($note !== '') {
            $this->SetFont(self::FONT, '', self::FS_SMALL);
            $note_h = $this->wrapped_height($note, $w, 3.8) + 1;
        }
        return ['n' => $n, 'widths' => $widths, 'lh' => $lh, 'hcells' => $hcells, 'hh' => $hh, 'cells' => $cells, 'rh' => $rh, 'note' => $note, 'note_h' => $note_h];
    }

    protected function block_table(array $t) {
        $x = $this->lMargin;
        $w = $this->usable_width();
        $y = $this->GetY();
        $L = $this->table_layout($t, $w);
        $n = $L['n'];
        if (!$n) { $this->SetY($y + 4); return; }
        $lh = $L['lh'];
        if ($t['title'] !== '') {
            $this->SetFont(self::FONT, 'B', self::FS_SMALL);
            $this->SetTextColor(...self::MID);
            $this->Text($x, $y + 4, $this->one_line($this->cleanStr(mb_strtoupper($this->built_vars($t['title']), 'UTF-8')), $w));
            $y += 8;
        }
        $frame = function ($top, $bottom) use ($x, $w) {
            $this->SetDrawColor(...self::FRAME);
            $this->SetLineWidth(0.5);
            $this->rrect($x, $top, $w, $bottom - $top, 2.5, 'D');
            $this->SetLineWidth(0.2);
        };
        // Lignes d'une cellule centrées verticalement dans la hauteur $h ; 1re colonne à gauche, les autres centrées
        $cell = function (array $lines, $j, $cx, $y, $h) use ($L, $lh) {
            $cw = $L['widths'][$j];
            $y0 = $y + ($h - count($lines) * $lh) / 2;
            foreach ($lines as $i => $l) {
                $lw = $this->GetStringWidth($l);
                $tx = $j === 0 ? $cx : $cx + ($cw - $lw) / 2;
                $this->Text($tx, $y0 + $i * $lh + $lh * 0.74, $l);
            }
        };
        $draw_head = function ($y) use ($L, $n, $x, $w, $cell) {
            if (!$L['hh']) return $y;
            $hh = $L['hh'];
            $this->SetFillColor(...self::HEAD);
            $this->Rect($x + 0.3, $y + 0.3, $w - 0.6, $hh - 0.3, 'F');
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetTextColor(...self::DARK);
            $cx = $x + 4;
            for ($j = 0; $j < $n; $j++) {
                $cell($L['hcells'][$j] ?? [], $j, $cx, $y, $hh);
                $cx += $L['widths'][$j];
            }
            $this->SetDrawColor(...self::FRAME);
            $this->Line($x, $y + $hh, $x + $w, $y + $hh);
            return $y + $hh;
        };
        $top = $y;
        $y = $draw_head($y);
        $nr = count($L['rh']);
        foreach ($L['rh'] as $k => $rh) {
            if ($y + $rh > $this->PageBreakTrigger) {
                $frame($top, $y);
                $this->AddPage();
                $y = $top = 36;
                $y = $draw_head($y);
            }
            $cx = $x + 4;
            $this->SetTextColor(...self::DARK);
            for ($j = 0; $j < $n; $j++) {
                $this->SetFont(self::FONT, $j === 0 ? 'B' : '', self::FS_TABLE);
                $cell($L['cells'][$k][$j], $j, $cx, $y, $rh);
                $cx += $L['widths'][$j];
            }
            $y += $rh;
            if ($k < $nr - 1) {
                $this->SetDrawColor(232, 235, 241);
                $this->Line($x + 3, $y, $x + $w - 3, $y);
            }
        }
        $frame($top, $y + 1);
        $this->SetDrawColor(...self::LINE);
        $y += 1;
        if ($L['note'] !== '') {
            $this->SetFont(self::FONT, '', self::FS_SMALL);
            $y = $this->draw_wrapped($L['note'], $x, $y + 2, $w, 3.8, $this->PageBreakTrigger, self::MID) - 1;
            $this->SetTextColor(...self::DARK);
        }
        $this->SetY($y + 8);
    }

    /** Une photo pleine largeur ou deux côte à côte, recadrées à 62 mm de haut. */
    protected function block_photos(array $b) {
        $x = $this->lMargin;
        $w = $this->usable_width();
        $y = $this->GetY();
        $ids = array_values(array_filter([(int) $b['img'], (int) $b['img2']]));
        $gap = 6;
        [$pw, $ph] = $this->photos_size($b);
        $x += ($w - (count($ids) === 2 ? 2 * $pw + $gap : $pw)) / 2;      // plus étroit que la page : centré
        foreach ($ids as $i => $id) {
            $img = $this->photo_file($id, $pw);
            if (!$img) continue;
            try {
                if ((int) ($b['n'] ?? 0) === 1) $this->image_contain($img, $x + $i * ($pw + $gap), $y, $pw, $ph);   // photo entière
                else $this->image_cover($img, $x + $i * ($pw + $gap), $y, $pw, $ph, $b['crop'][$i === 0 && (int) $b['img'] ? 'img' : 'img2'] ?? []);
            } catch (\Throwable $e) { /* photo illisible */ }
            if (isset($img['tmp'])) @unlink($img['tmp']);
        }
        $this->SetY($y + $ph + 8);
    }

    /** QR code à droite (lien saisi, cliquable), titre en capitales, sous-titre rouge et texte à gauche. Sans adresse : pas de QR code. */
    protected function block_qr(array $t, $url) {
        $x = $this->bx();
        $w = $this->bw();
        $y = $this->GetY();
        $size = 28;
        $tw = $url !== '' ? $w - $size - 8 : $w;
        $ty = $y;
        if ($t['title'] !== '') {
            $this->SetFont(self::FONT, 'B', 16);
            $this->SetTextColor(...self::DARK);
            foreach ($this->wrap_plain($this->cleanStr(mb_strtoupper($this->built_vars($t['title']), 'UTF-8')), $tw) as $l) { $this->Text($x, $ty + 6, $l); $ty += 8; }
            $ty += 2;
        }
        if ($t['subtitle'] !== '') {
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $this->SetTextColor(...$this->accent);
            $this->Text($x, $ty + 4, $this->cleanStr($this->built_vars($t['subtitle'])));
            $ty += 7;
        }
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $ty = $this->draw_wrapped($t['text'], $x, $ty, $tw, 5, $this->PageBreakTrigger, self::MID);
        if ($url !== '') {
            $this->drawQr($url, $x + $w - $size, $y, $size);
            $this->Link($x + $w - $size, $y, $size, $size, $url);
        }
        $this->SetY(max($ty, $y + $size) + 8);
    }

    // ------------------------------------------------------------------ Formulaire (demande d'offre)

    /** Hauteur d'un bandeau de rubrique (fond gris, filet rouge à gauche) et de l'espace qui le suit. */
    protected function section_h() { return 10 + ($this->blocks_tight ? 3 : 5); }

    /** Bandeau de rubrique : fond gris clair, filet rouge à gauche, titre en capitales. Renvoie le y sous le bandeau. */
    protected function section_band($title, $x, $y, $w) {
        $this->SetFillColor(226, 231, 239);
        $this->Rect($x, $y, $w, 8, 'F');
        $this->SetFillColor(...$this->accent);
        $this->Rect($x, $y, 1.2, 8, 'F');
        $this->SetFont(self::FONT, '', self::FS_SUBTITLE - 1.5);
        $this->SetTextColor(...self::DARK);
        $this->Text($x + 4, $y + 5.6, $this->fit(mb_strtoupper($this->built_vars($title), 'UTF-8'), $w - 6, self::FS_SUBTITLE - 1.5, ''));
        return $y + $this->section_h();
    }

    /** Titre du formulaire (gros caractères, capitales) et ligne de contact ({mail}, {phone} remplacés). */
    protected function block_heading(array $t) {
        $x = $this->bx();
        $y = $this->GetY();
        $this->SetFont(self::FONT, '', 20);
        $this->SetTextColor(...self::DARK);
        foreach ($this->wrap_plain($this->cleanStr(mb_strtoupper($this->built_vars($t['title']), 'UTF-8')), $this->bw() - 40) as $l) { $this->Text($x, $y + 8, $l); $y += 9; }
        if ($t['text'] !== '') {
            $this->SetFont(self::FONT, '', self::FS_BODY + 1);
            $this->Text($x, $y + 7, $this->cleanStr(trim($this->built_vars($t['text']), " |")));   // {mail} ou {phone} vides : pas de « | » isolé
            $y += 7;
        }
        $this->SetY($y + 4 + 8 - ($this->blocks_tight ? 0 : 0));
    }

    /** Champs à remplir : « Libellé|unité » par ligne, libellé gris, pointillés, unité à droite ; $cols colonnes (1 à 3). */
    protected function block_fields(array $t, $cols) {
        $x = $this->bx();
        $w = $this->bw();
        $cols = max(1, min(3, $cols ?: 1));
        $y = $t['title'] !== '' ? $this->section_band($t['title'], $x, $this->GetY(), $w) : $this->GetY();
        $rh = $this->blocks_tight ? 8 : 9;
        $gap = 8;
        $cw = ($w - $gap * ($cols - 1)) / $cols;
        foreach ($this->lines_of($t['lines']) as $k => $line) {
            [$label, $unit] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            $cx = $x + ($k % $cols) * ($cw + $gap);
            $cy = $y + intdiv($k, $cols) * $rh;
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $this->SetTextColor(...self::MID);
            $this->Text($cx, $cy + 5, $this->fit($this->built_vars($label), $cw - 10, self::FS_BODY, ''));
            if ($unit !== '') {
                $uw = $this->GetStringWidth($this->cleanStr($unit));
                $this->Text($cx + $cw - $uw, $cy + 5, $this->cleanStr($unit));
            }
            $this->dots($cx, $cx + $cw, $cy + 7.2);
        }
        $this->SetY($y + (int) ceil(count($this->lines_of($t['lines'])) / $cols) * $rh + 6);
    }

    /** Cases à cocher : une par ligne ; « Libellé|unité » ajoute des pointillés à remplir et l'unité au bout. */
    protected function block_checks(array $t) {
        $x = $this->bx();
        $w = $this->bw();
        $y = $t['title'] !== '' ? $this->section_band($t['title'], $x, $this->GetY(), $w) : $this->GetY();
        foreach ($this->lines_of($t['lines']) as $line) {
            [$label, $unit] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            $this->SetDrawColor(...self::DARK);
            $this->SetLineWidth(0.25);
            $this->Rect($x + 0.5, $y + 1.2, 3.2, 3.2);
            $this->SetLineWidth(0.2);
            $this->SetFont(self::FONT, '', self::FS_BODY + 0.5);
            $this->SetTextColor(...self::DARK);
            $label = $this->fit($this->built_vars($label), $w - 7, self::FS_BODY + 0.5, '');
            $this->Text($x + 6, $y + 4.3, $label);
            if ($unit !== '') {
                $uw = $this->GetStringWidth($this->cleanStr($unit));
                $x1 = $x + 6 + $this->GetStringWidth($label) + 3;
                $x2 = min($x + $w, $x1 + 70) - $uw - 2;
                if ($x2 > $x1 + 10) {
                    $this->dots($x1, $x2, $y + 4.6);
                    $this->Text($x2 + 2, $y + 4.3, $this->cleanStr($unit));
                }
            }
            $y += 6.5;
        }
        $this->SetDrawColor(...self::LINE);
        $this->SetY($y + 6);
    }

    /** Tableau à remplir : en-tête (|), une ligne par libellé (1re colonne grisée) puis $blank lignes vides. */
    protected function block_grid(array $t, $blank) {
        $x = $this->bx();
        $w = $this->bw();
        $y = $t['title'] !== '' ? $this->section_band($t['title'], $x, $this->GetY(), $w) : $this->GetY();
        $split = function ($l) { return array_map('trim', explode('|', $l)); };
        $head = $t['head'] !== '' ? $split($t['head']) : [''];
        $labels = $this->lines_of($t['rows']);
        for ($i = 0; $i < max(0, $blank); $i++) $labels[] = '';
        $n = max(1, count($head));
        // 1re colonne : libellés ; dernière colonne (remarques) plus large ; les autres égales
        $first = $w * ($n > 2 ? 0.27 : 0.4);
        $last  = $n > 2 ? $w * 0.38 : $w - $first;
        $mid   = $n > 2 ? ($w - $first - $last) / ($n - 2) : 0;
        $wid = function ($j) use ($n, $first, $last, $mid) { return $j === 0 ? $first : ($j === $n - 1 ? $last : $mid); };
        $hh = 9;
        $rh = $this->blocks_tight ? 7.5 : 9;
        $this->SetDrawColor(...self::FRAME);
        $this->SetLineWidth(0.3);
        $cx = $x;
        for ($j = 0; $j < $n; $j++) {
            $cw = $wid($j);
            $this->SetFillColor(226, 231, 239);
            $this->Rect($cx, $y, $cw, $hh, 'DF');
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetTextColor(...self::DARK);
            $this->SetXY($cx, $y);
            $this->Cell($cw, $hh, $this->fit(mb_strtoupper($this->built_vars($head[$j] ?? ''), 'UTF-8'), $cw - 2, self::FS_TABLE, 'B'), 0, 0, 'C');
            $cx += $cw;
        }
        $y += $hh;
        foreach ($labels as $label) {
            $cx = $x;
            for ($j = 0; $j < $n; $j++) {
                $cw = $wid($j);
                if ($j === 0) $this->SetFillColor(236, 240, 245); else $this->SetFillColor(255, 255, 255);
                $this->Rect($cx, $y, $cw, $rh, 'DF');
                if ($j === 0 && $label !== '') {
                    $this->SetFont(self::FONT, '', self::FS_TABLE);
                    $this->SetTextColor(...self::DARK);
                    $this->SetXY($cx + 3, $y);
                    $this->Cell($cw - 4, $rh, $this->fit(mb_strtoupper($this->built_vars($label), 'UTF-8'), $cw - 6, self::FS_TABLE, ''), 0, 0, 'L');
                }
                $cx += $cw;
            }
            $y += $rh;
        }
        $this->SetLineWidth(0.2);
        $this->SetDrawColor(...self::LINE);
        $this->SetY($y + 8);
    }
}
