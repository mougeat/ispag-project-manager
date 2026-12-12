<?php
defined('ABSPATH') || exit;

/**
 * Dessin des pages de chapitre en blocs empilés (voir ISPAG_Price_List_Chapter_Pages), pour ISPAG_Price_List_Catalog_PDF.
 * Chaque bloc a une fonction de hauteur (estimée) et une fonction de dessin ; un bloc qui ne tient plus sur la page passe à la suivante.
 */
trait ISPAG_Price_List_Blocks_PDF {

    /** Pages de chapitre : chaque page commence sur une nouvelle page, sauf la première si $on_current (page déjà ouverte et vide). */
    public function render_chapter_pages(array $pages, $on_current = false) {
        foreach ($pages as $pi => $blocks) {
            if (!($on_current && $pi === 0)) $this->AddPage();
            $this->SetY(max($this->GetY(), 36));
            foreach ($blocks as $b) {
                $h = $this->block_height($b);
                if ($this->GetY() + $h > $this->PageBreakTrigger && $this->GetY() > 40) {
                    $this->AddPage();
                    $this->SetY(36);
                }
                $this->draw_block($b);
                $this->SetTextColor(0);
                $this->SetDrawColor(...self::LINE);
                $this->SetLineWidth(0.2);
            }
        }
    }

    public static function preview_chapter_pages(array $pages, $lang) {
        $pdf = new self('P', 'sales');
        $pdf->clean = true;
        $pdf->setup(isset(self::STRINGS[$lang]) ? $lang : 'fr', date('Y-m-d'));
        $pdf->use_logo(0);
        $pdf->render_chapter_pages($pages);
        return $pdf;
    }

    protected function block_height(array $b) {
        $w = $this->usable_width();
        $t = $b['t'];
        switch ($b['kind']) {
            case 'hero':
                $tw = $b['img'] ? $w - 78 : $w;
                return max($this->hero_text_height($t, $tw), $b['img'] ? 88 : 0) + 10;
            case 'text':
                $this->SetFont(self::FONT, '', self::FS_BODY);
                return ($t['title'] !== '' ? 9 : 0) + $this->wrapped_height($t['text'], $w, 5.2) + 6;
            case 'cards':
                return $this->cards_height($t, ($w - 12) / 3) + 8;
            case 'box':
                $this->SetFont(self::FONT, '', self::FS_BODY);
                return 8 + ($t['title'] !== '' ? 8 : 0) + $this->wrapped_height($t['text'], $w - 16, 5) + (($t['link'] !== '') ? 12 : 0) + 12;
            case 'steps':
                $this->SetFont(self::FONT, '', self::FS_BODY);
                return ($t['title'] !== '' ? 14 : 0) + ($t['intro'] !== '' ? $this->wrapped_height($t['intro'], $w * 0.6, 5.2) + 6 : 0) + 12 * count($this->lines_of($t['steps'])) + 6;
            case 'table':
                $top = ($t['title'] !== '' ? 8 : 0) + ($t['head'] !== '' ? 9 : 0) + 8;
                return $top + 5.6 * min(4, count($this->lines_of($t['rows'])));   // le tableau peut se couper : il démarre s'il reste la place de 4 lignes
            case 'photos':
                return 70;
            case 'qr':
                $this->SetFont(self::FONT, '', self::FS_BODY);
                return max(32, 10 + ($t['subtitle'] !== '' ? 7 : 0) + $this->wrapped_height($t['text'], $w - 40, 5)) + 8;
        }
        return 0;
    }

    protected function draw_block(array $b) {
        switch ($b['kind']) {
            case 'hero':   $this->block_hero($b); break;
            case 'text':   $this->block_text($b['t']); break;
            case 'cards':  $this->block_cards($b['t']); break;
            case 'box':    $this->block_box($b['t'], $b['url']); break;
            case 'steps':  $this->block_steps($b['t']); break;
            case 'table':  $this->block_table($b['t']); break;
            case 'photos': $this->block_photos($b); break;
            case 'qr':     $this->block_qr($b['t'], $b['url']); break;
        }
    }

    /** Lignes non vides d'un texte. */
    protected function lines_of($text) {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text)), 'strlen'));
    }

    /** Lignes d'un titre en gros caractères (largeur $w) ; renvoie les lignes [texte, couleur]. */
    protected function hero_title_lines(array $t, $w) {
        $this->SetFont(self::FONT, 'B', 22);
        $out = [];
        foreach ([['title', self::DARK], ['accent', $this->accent]] as [$k, $color]) {
            if ($t[$k] === '') continue;
            foreach ($this->wrap_plain($this->cleanStr(mb_strtoupper($this->built_vars($t[$k]), 'UTF-8')), $w) as $l) $out[] = [$l, $color];
        }
        return $out;
    }

    protected function hero_text_height(array $t, $tw) {
        $h = 8 + count($this->hero_title_lines($t, $tw)) * 9.5;
        $this->SetFont(self::FONT, '', self::FS_BODY);
        return $h + ($t['text'] !== '' ? 5 + $this->wrapped_height($t['text'], $tw, 5.4) : 0);
    }

    /** Titre en capitales (fin du titre en rouge), court filet rouge au-dessus, texte gris ; photo recadrée à droite. */
    protected function block_hero(array $b) {
        $t = $b['t'];
        $x = $this->lMargin;
        $w = $this->usable_width();
        $y0 = $this->GetY();
        $photo = $b['img'] ? $this->photo_file($b['img'], 70) : null;
        $tw = $photo ? $w - 78 : $w;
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
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $y = $this->draw_wrapped($t['text'], $x, $y + 5, $tw, 5.4, $this->PageBreakTrigger, self::MID);
        }
        $bottom = $y;
        if ($photo) {
            try {
                $this->image_cover($photo, $x + $w - 70, $y0, 70, 88);
                $bottom = max($bottom, $y0 + 88);
            } catch (\Throwable $e) { /* photo illisible */ }
            if (isset($photo['tmp'])) @unlink($photo['tmp']);
        }
        $this->SetY($bottom + 10);
    }

    protected function block_text(array $t) {
        $x = $this->lMargin;
        $w = $this->usable_width();
        $y = $this->GetY();
        if ($t['title'] !== '') {
            $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
            $this->SetTextColor(...self::DARK);
            $this->Text($x, $y + 5, $this->cleanStr($this->built_vars($t['title'])));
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

    /** Trois cartes : pastille 01 / 02 / 03 (rouge, foncée, grise), titre en capitales, texte. Une carte vide garde sa place. */
    protected function block_cards(array $t) {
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
            $this->SetFillColor(...$badges[$i - 1]);
            $this->rrect($cx + 6, $y + 6, 11, 7, 1.6, 'F');
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetTextColor(255);
            $num = sprintf('%02d', $i);
            $this->Text($cx + 6 + (11 - $this->GetStringWidth($num)) / 2, $y + 11, $num);
            $ty = $y + 20;
            $this->SetFont(self::FONT, 'B', self::FS_BODY);
            $this->SetTextColor(...self::DARK);
            foreach ($this->wrap_plain($this->cleanStr(mb_strtoupper($this->built_vars($title), 'UTF-8')), $cw - 12) as $l) { $this->Text($cx + 6, $ty + 3.6, $l); $ty += 5; }
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $this->draw_wrapped($text, $cx + 6, $ty + 3, $cw - 12, 4.8, $y + $h - 3, self::DARK);
        }
        $this->SetY($y + $h + 8);
    }

    /** Encadré gris clair : titre rouge, texte (puces possibles), lien encadré cliquable si une adresse est saisie. */
    protected function block_box(array $t, $url) {
        $x = $this->lMargin;
        $w = $this->usable_width();
        $y = $this->GetY();
        $h = $this->block_height(['kind' => 'box', 't' => $t]) - 8;
        $this->SetFillColor(...self::HEAD);
        $this->SetDrawColor(...self::FRAME);
        $this->SetLineWidth(0.4);
        $this->rrect($x, $y, $w, $h, 3, 'FD');
        $this->SetLineWidth(0.2);
        $ty = $y + 8;
        if ($t['title'] !== '') {
            $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
            $this->SetTextColor(...$this->accent);
            $this->Text($x + 8, $ty + 2, $this->cleanStr($this->built_vars($t['title'])));
            $ty += 8;
        }
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $ty = $this->draw_wrapped($t['text'], $x + 8, $ty, $w - 16, 5, $y + $h, self::DARK);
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
        $this->SetY($y + $h + 8);
    }

    /** Étapes : titre blanc sur fond rouge, introduction, puis une ligne verticale rouge reliant des pastilles numérotées. */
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
            $y = $this->draw_wrapped($t['intro'], $x, $y, $w * 0.6, 5.2, $this->PageBreakTrigger, self::DARK) + 6;
        }
        $steps = $this->lines_of($t['steps']);
        if ($steps) {
            $cx = $x + 8;
            $this->SetDrawColor(...$this->accent);
            $this->SetLineWidth(1.2);
            $this->Line($cx, $y + 5, $cx, $y + 5 + 12 * (count($steps) - 1));
            $this->SetLineWidth(0.2);
            foreach ($steps as $i => $s) {
                $cy = $y + 5 + 12 * $i;
                $last = $i === count($steps) - 1;
                $this->SetFillColor(...($last ? $this->accent : [255, 255, 255]));
                $this->SetDrawColor(...$this->accent);
                $this->SetLineWidth(0.8);
                $this->rrect($cx - 4, $cy - 4, 8, 8, 4, 'FD');
                $this->SetLineWidth(0.2);
                $this->SetFont(self::FONT, 'B', self::FS_TABLE);
                $this->SetTextColor(...($last ? [255, 255, 255] : $this->accent));
                $n = (string) ($i + 1);
                $this->Text($cx - $this->GetStringWidth($n) / 2, $cy + 1.1, $n);
                $this->SetFont(self::FONT, $last ? 'B' : '', $last ? self::FS_SUBTITLE : self::FS_BODY);
                $this->SetTextColor(...self::DARK);
                $this->Text($cx + 9, $cy + 1.4, $this->fit($this->built_vars($s), $w - 20, $last ? self::FS_SUBTITLE : self::FS_BODY, $last ? 'B' : ''));
            }
            $y += 12 * count($steps);
        }
        $this->SetY($y + 6);
    }

    /** Tableau simple : titre en petites capitales, en-têtes sur fond gris, 1re colonne en gras ; cellules séparées par « | ». */
    protected function block_table(array $t) {
        $x = $this->lMargin;
        $w = $this->usable_width();
        $y = $this->GetY();
        $split = function ($l) { return array_map('trim', explode('|', $l)); };
        $head = $t['head'] !== '' ? $split($t['head']) : [];
        $rows = array_map($split, $this->lines_of($t['rows']));
        $n = max(count($head), $rows ? max(array_map('count', $rows)) : 0);
        if (!$n) { $this->SetY($y + 4); return; }
        $first = min(55, $w / $n * 1.3);
        $cw = $n > 1 ? ($w - $first) / ($n - 1) : $w;
        $wid = function ($j) use ($first, $cw, $n) { return $n > 1 ? ($j === 0 ? $first : $cw) : $first; };
        if ($t['title'] !== '') {
            $this->SetFont(self::FONT, 'B', self::FS_SMALL);
            $this->SetTextColor(...self::MID);
            $this->Text($x, $y + 4, $this->cleanStr(mb_strtoupper($this->built_vars($t['title']), 'UTF-8')));
            $y += 8;
        }
        if ($head) {
            $this->SetFillColor(238, 238, 238);
            $this->Rect($x, $y, $w, 9, 'F');
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetTextColor(...self::DARK);
            $cx = $x;
            for ($j = 0; $j < $n; $j++) {
                $this->SetXY($cx, $y);
                $this->Cell($wid($j), 9, $this->fit($head[$j] ?? '', $wid($j) - 2, self::FS_TABLE, 'B'), 0, 0, $j === 0 ? 'L' : 'C');
                $cx += $wid($j);
            }
            $y += 9;
            $this->SetDrawColor(...self::DARK);
            $this->SetLineWidth(0.35);
            $this->Line($x, $y, $x + $w, $y);
            $this->SetLineWidth(0.2);
        }
        foreach ($rows as $k => $r) {
            if ($y + 5.6 > $this->PageBreakTrigger) { $this->AddPage(); $y = 36; }
            $cx = $x;
            for ($j = 0; $j < $n; $j++) {
                $this->SetXY($cx, $y);
                $this->SetFont(self::FONT, $j === 0 ? 'B' : '', self::FS_TABLE);
                $this->SetTextColor(...self::DARK);
                $this->Cell($wid($j), 5.6, $this->fit($r[$j] ?? '', $wid($j) - 2, self::FS_TABLE, $j === 0 ? 'B' : ''), 0, 0, $j === 0 ? 'L' : 'C');
                $cx += $wid($j);
            }
            $y += 5.6;
            $this->SetDrawColor(...($k === count($rows) - 1 ? self::MID : [226, 228, 232]));
            $this->Line($x, $y, $x + $w, $y);
        }
        $this->SetDrawColor(...self::LINE);
        $this->SetY($y + 8);
    }

    /** Une photo pleine largeur ou deux côte à côte, recadrées à 62 mm de haut. */
    protected function block_photos(array $b) {
        $x = $this->lMargin;
        $w = $this->usable_width();
        $y = $this->GetY();
        $ids = array_values(array_filter([(int) $b['img'], (int) $b['img2']]));
        $gap = 6;
        $pw = count($ids) === 2 ? ($w - $gap) / 2 : $w;
        foreach ($ids as $i => $id) {
            $img = $this->photo_file($id, count($ids) === 2 ? 90 : 180);
            if (!$img) continue;
            try { $this->image_cover($img, $x + $i * ($pw + $gap), $y, $pw, 62); } catch (\Throwable $e) { /* photo illisible */ }
            if (isset($img['tmp'])) @unlink($img['tmp']);
        }
        $this->SetY($y + 70);
    }

    /** QR code à droite (lien saisi, cliquable), titre en capitales, sous-titre rouge et texte à gauche. Sans adresse : pas de QR code. */
    protected function block_qr(array $t, $url) {
        $x = $this->lMargin;
        $w = $this->usable_width();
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
}
