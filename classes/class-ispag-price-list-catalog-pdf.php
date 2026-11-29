<?php
defined('ABSPATH') || exit;

/**
 * Liste de prix de vente générée depuis les articles (types cochés « Include in price list »).
 * Données : ISPAG_Price_List_Check::build() (les mêmes que la page de contrôle). Ici on ne fait que dessiner.
 *
 * Contenu : couverture (titre, date de validité), sommaire avec numéros de page, puis un chapitre par type
 * (une nouvelle page, pastille du matériau, nom, description, tableau de prix). Un article sans prix valable affiche « - ».
 * Langues : FR et DE (textes de la liste ci-dessous, indépendants de la langue du site).
 */
class ISPAG_Price_List_Catalog_PDF extends ISPAG_Price_List_PDF {

    const STRINGS = [
        'fr' => [
            'title' => 'Liste de prix', 'valid' => 'Prix valables dès le %s', 'excl' => 'Prix en %s, hors TVA', 'toc' => 'Sommaire', 'page' => 'Page',
            'article' => 'Article', 'price' => 'Prix [%s]', 'volume' => 'Volume [l]', 'erp' => 'ErP', 'exchanger' => 'Surface [m²]', 'pressure' => 'Pression [bar]',
            'power' => 'Puissance [kW]', 'immersion' => 'Immersion [mm]', 'exchanger_note' => 'Surface d\'échange : serpentin haut / serpentin bas.',
            'material' => ['v4a' => 'Inox', 'enamel' => 'Émaillé', 's235jr' => 'Acier', '' => 'Autres'],
            'notes_title' => ['NOTES', 'TECHNIQUES'], 'notes_online' => 'CONFIGURATEUR EN LIGNE', 'notes_text' => 'Plans et fiches techniques sur',
            'tech_title' => 'Données techniques', 'tech_dim' => 'Dimensions', 'tech_conn' => 'Raccords',
            'tech' => ['volume' => 'Volume [l]', 'pressure' => 'Pression nominale [bar]', 'exchanger' => 'Surface d\'échange [m²]', 'erp' => 'Classe ErP',
                       'd_in' => 'Ød [mm]', 'd_out' => 'ØD [mm]', 'height' => 'Hauteur [mm]', 'tilt' => 'Côte de basculement [mm]', 'flange' => 'Bride de révision'],
            'conn' => ['cold_water_in_u_hot_out' => 'Eau froide / eau chaude', 'hp_exchanger' => 'Échangeur PAC', 'hp_and_solar_exchangers' => 'Échangeurs PAC et solaire',
                       'primary_exchanger' => 'Échangeur primaire', 'upper_exchanger' => 'Échangeur haut', 'lower_solar_exchanger' => 'Échangeur bas (solaire)', 'exchangers' => 'Échangeurs',
                       'recirculation' => 'Circulation', 'drain' => 'Vidange', 'anode' => 'Anode', 'sensor' => 'Sonde', 'electric_heater' => 'Corps de chauffe électrique',
                       'service' => 'Service', 'heating_and_service' => 'Chauffage et service', 'system_in_out' => 'Départ / retour installation', 'vent_safety' => 'Purge / sécurité',
                       'control_instruments' => 'Instruments de contrôle', 'service_electric_heater' => 'Service / corps de chauffe électrique'],
        ],
        'de' => [
            'title' => 'Preisliste', 'valid' => 'Preise gültig ab %s', 'excl' => 'Preise in %s, exkl. MwSt.', 'toc' => 'Inhalt', 'page' => 'Seite',
            'article' => 'Artikel', 'price' => 'Preis [%s]', 'volume' => 'Volumen [l]', 'erp' => 'ErP', 'exchanger' => 'Fläche [m²]', 'pressure' => 'Druck [bar]',
            'power' => 'Leistung [kW]', 'immersion' => 'Eintauchtiefe [mm]', 'exchanger_note' => 'Wärmetauscherfläche: oberer / unterer Register.',
            'material' => ['v4a' => 'Edelstahl', 'enamel' => 'Emailliert', 's235jr' => 'Stahl', '' => 'Andere'],
            'notes_title' => ['TECHNISCHE', 'NOTIZEN'], 'notes_online' => 'ONLINE-KONFIGURATOR', 'notes_text' => 'Pläne und technische Datenblätter auf',
            'tech_title' => 'Technische Daten', 'tech_dim' => 'Abmessungen', 'tech_conn' => 'Anschlüsse',
            'tech' => ['volume' => 'Volumen [l]', 'pressure' => 'Nenndruck [bar]', 'exchanger' => 'Wärmetauscherfläche [m²]', 'erp' => 'ErP-Klasse',
                       'd_in' => 'Ød [mm]', 'd_out' => 'ØD [mm]', 'height' => 'Höhe [mm]', 'tilt' => 'Kippmass [mm]', 'flange' => 'Revisionsflansch'],
            'conn' => ['cold_water_in_u_hot_out' => 'Kaltwasser / Warmwasser', 'hp_exchanger' => 'Wärmetauscher WP', 'hp_and_solar_exchangers' => 'Wärmetauscher WP und Solar',
                       'primary_exchanger' => 'Primärwärmetauscher', 'upper_exchanger' => 'Oberer Wärmetauscher', 'lower_solar_exchanger' => 'Unterer Wärmetauscher (Solar)', 'exchangers' => 'Wärmetauscher',
                       'recirculation' => 'Zirkulation', 'drain' => 'Entleerung', 'anode' => 'Anode', 'sensor' => 'Fühler', 'electric_heater' => 'Elektro-Heizeinsatz',
                       'service' => 'Service', 'heating_and_service' => 'Heizung und Service', 'system_in_out' => 'Vor- / Rücklauf Anlage', 'vent_safety' => 'Entlüftung / Sicherheit',
                       'control_instruments' => 'Kontrollinstrumente', 'service_electric_heater' => 'Service / Elektro-Heizeinsatz'],
        ],
    ];

    /** Largeur (mm) des colonnes techniques ; la colonne « Article » prend le reste. */
    const COL_W = ['volume' => 22, 'erp' => 14, 'exchanger' => 26, 'pressure' => 22, 'power' => 24, 'immersion' => 26];
    const PRICE_W = 26;

    protected $lang = 'fr';
    protected $currency = 'CHF';
    protected $chapter_pages = [];
    protected $links = [];

    /**
     * Construit le document. Deux passes : la première relève la page de chaque chapitre, la seconde écrit le sommaire avec ces numéros.
     * @param array $data résultat de ISPAG_Price_List_Check::build()
     */
    public static function generate(array $data, $date, $lang) {
        $lang  = isset(self::STRINGS[$lang]) ? $lang : 'fr';
        $pages = [];
        $pdf   = null;
        for ($pass = 0; $pass < 2; $pass++) {
            $pdf = new self('P', 'sales');
            $pdf->setup($lang, $date);
            $pdf->cover($date);
            $pdf->toc($data, $pages);
            foreach ($data['groups'] as $gi => $g) {
                foreach ($g['chapters'] as $ch) $pdf->chapter($gi . '-' . $ch['id'], $g, $ch);
            }
            $pages = $pdf->chapter_pages;
        }
        return $pdf;
    }

    protected function setup($lang, $date) {
        $this->lang     = $lang;
        $this->currency = (string) (get_option('wpcb_currency') ?: 'CHF');
        $this->page_word = $this->t('page');
        $this->begin($this->t('title'), sprintf($this->t('valid'), date('d.m.Y', strtotime($date))));
    }

    protected function t($key) {
        return self::STRINGS[$this->lang][$key] ?? '';
    }

    protected function material_name($m) {
        $names = self::STRINGS[$this->lang]['material'];
        return $names[(string) $m] ?? $names[''];
    }

    // ------------------------------------------------------------------ Pages

    protected function cover($date) {
        $this->AddPage();
        $this->SetY(90);
        $this->SetFont('Arial', 'B', 34);
        $this->SetTextColor(...$this->accent);
        $this->Cell(0, 16, $this->cleanStr($this->t('title')), 0, 1, 'C');
        $this->SetFont('Arial', '', 15);
        $this->SetTextColor(...self::DARK);
        $this->Cell(0, 9, $this->cleanStr(sprintf($this->t('valid'), date('d.m.Y', strtotime($date)))), 0, 1, 'C');
        $this->SetFont('Arial', '', 11);
        $this->SetTextColor(...self::MID);
        $this->Cell(0, 7, $this->cleanStr(sprintf($this->t('excl'), $this->currency)), 0, 1, 'C');
        $this->SetTextColor(0);
    }

    /** Sommaire : une ligne par chapitre, groupée par matériau ; $pages = clé de chapitre => numéro de page (vide à la 1re passe). */
    protected function toc(array $data, array $pages) {
        $this->AddPage();
        $this->SetFont('Arial', 'B', 14);
        $this->SetTextColor(...self::DARK);
        $this->Cell(0, 8, $this->cleanStr($this->t('toc')), 0, 1, 'L');
        $this->Ln(2);
        $w = $this->usable_width();
        foreach ($data['groups'] as $gi => $g) {
            if ($this->GetY() + 20 > $this->PageBreakTrigger) { $this->AddPage(); $this->SetY(33); }
            $this->SetFont('Arial', 'B', 10);
            $this->SetTextColor(...$this->accent);
            $this->Cell($w, 8, $this->cleanStr(mb_strtoupper($this->material_name($g['material']), 'UTF-8')), 0, 1, 'L');
            foreach ($g['chapters'] as $ch) {
                if ($this->GetY() + 7 > $this->PageBreakTrigger) { $this->AddPage(); $this->SetY(33); }
                $this->SetFont('Arial', '', 10);
                $this->SetTextColor(...self::DARK);
                $this->SetDrawColor(...self::LINE);
                $key = $gi . '-' . $ch['id'];
                $this->links[$key] = $this->AddLink();           // lien interne vers la page du chapitre (fixé dans chapter())
                $this->Cell($w - 16, 6.5, $this->cleanStr('  ' . $ch['name']), 'B', 0, 'L', false, $this->links[$key]);
                $this->Cell(16, 6.5, isset($pages[$key]) ? (string) $pages[$key] : '', 'B', 1, 'R', false, $this->links[$key]);
            }
            $this->Ln(3);
        }
        $this->SetTextColor(0);
    }

    protected function chapter($key, array $group, array $ch) {
        // Un chapitre commence toujours sur une page paire (recto-verso) : si la prochaine page est impaire, on insère une page de notes
        if (($this->PageNo() + 1) % 2 === 1) $this->notes_page();
        $this->AddPage();
        $this->chapter_pages[$key] = $this->PageNo();
        if (isset($this->links[$key])) $this->SetLink($this->links[$key], 0, $this->PageNo());
        // Pastille du matériau
        $this->SetFillColor(...$this->accent_dark);
        $this->SetTextColor(255);
        $this->SetFont('Arial', 'B', 8.5);
        $label = $this->cleanStr(mb_strtoupper($this->material_name($group['material']), 'UTF-8'));
        $this->Cell($this->GetStringWidth($label) + 8, 6, $label, 0, 1, 'C', true);
        $this->Ln(2);

        // Photo du type (image de la médiathèque), à droite du titre et de la description
        $photo = $this->photo_file($ch['image_id'] ?? 0);
        $top   = $this->GetY();
        $text_w = 0;                       // 0 = jusqu'à la marge droite
        $bottom = $top;
        if ($photo) {
            $box = 52;
            $dims = $this->fit_image($photo['file'], $box, $box);
            $x = $this->lMargin + $this->usable_width() - $dims[0];
            try {
                $this->Image($photo['file'], $x, $top, $dims[0], $dims[1], $photo['type']);   // le type est donné : un fichier temporaire n'a pas d'extension
                $bottom = $top + $dims[1] + 4;
                $text_w = $this->usable_width() - $box - 6;
            } catch (Exception $e) {
                // image illisible : le chapitre s'imprime sans photo
            }
        }
        $this->SetFont('Arial', 'B', 16);
        $this->SetTextColor(...self::DARK);
        $this->MultiCell($text_w, 9, $this->cleanStr($ch['name']), 0, 'L');
        if ($ch['description'] !== '') {
            $this->SetFont('Arial', '', 9.5);
            $this->SetTextColor(...self::MID);
            $this->MultiCell($text_w, 4.8, $this->cleanStr($ch['description']), 0, 'L');
            $this->Ln(2);
        }
        if ($this->GetY() < $bottom) $this->SetY($bottom);
        $this->SetX($this->lMargin);
        $this->SetTextColor(0);
        if ($ch['rows']) $this->article_table($ch['columns'], $ch['rows']);
        if (!empty($ch['tech'])) $this->tech_pages($ch['name'], $ch['tech']);
        if (isset($photo['tmp'])) @unlink($photo['tmp']);
    }

    /**
     * Fichier image utilisable par FPDF (JPEG / PNG / GIF) pour une pièce jointe de la médiathèque ; WebP converti en PNG temporaire (extension GD).
     * @return array|null ['file' => chemin, 'tmp' => chemin à supprimer (si converti)]
     */
    protected function photo_file($attachment_id) {
        $attachment_id = (int) $attachment_id;
        if ($attachment_id <= 0 || !function_exists('get_attached_file')) return null;
        $file = get_attached_file($attachment_id);
        if (!$file || !is_readable($file)) return null;
        $info = @getimagesize($file);
        if (!$info) return null;
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'];
        if (isset($types[$info[2]])) return ['file' => $file, 'type' => $types[$info[2]]];
        if ($info[2] === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp') && function_exists('imagepng')) {
            $im = @imagecreatefromwebp($file);
            if ($im) {
                $tmp = tempnam(sys_get_temp_dir(), 'ispagpl');
                imagesavealpha($im, true);
                if ($tmp && @imagepng($im, $tmp)) { imagedestroy($im); return ['file' => $tmp, 'tmp' => $tmp, 'type' => 'png']; }
                imagedestroy($im);
            }
        }
        return null;
    }

    /** Dimensions (mm) de l'image dans une boîte $w × $h, proportions conservées. */
    protected function fit_image($file, $w, $h) {
        $info = @getimagesize($file);
        if (!$info || $info[0] < 1 || $info[1] < 1) return [$w, $h];
        $ratio = min($w / $info[0], $h / $info[1]);
        return [$info[0] * $ratio, $info[1] * $ratio];
    }

    /** Page de notes (comme le V02) : titre, grille à carreaux, QR code et lien vers l'application. */
    protected function notes_page() {
        $this->AddPage();
        $w = $this->usable_width();
        $this->SetFont('Arial', 'B', 17);
        $this->SetTextColor(...self::DARK);
        $first = $this->cleanStr($this->t_notes(0) . ' ');
        $this->Cell($this->GetStringWidth($first), 9, $first, 0, 0, 'L');
        $this->SetTextColor(...$this->accent);
        $this->Cell(0, 9, $this->cleanStr($this->t_notes(1)), 0, 1, 'L');
        $this->Ln(2);

        // Grille à carreaux de 5 mm
        $x0 = $this->lMargin;
        $y0 = $this->GetY();
        $y1 = $this->PageBreakTrigger - 22;
        $step = 5;
        $cols = (int) floor($w / $step);
        $rows = (int) floor(($y1 - $y0) / $step);
        $gw = $cols * $step;
        $gh = $rows * $step;
        $this->SetDrawColor(225, 225, 225);
        $this->SetLineWidth(0.15);
        for ($i = 0; $i <= $cols; $i++) $this->Line($x0 + $i * $step, $y0, $x0 + $i * $step, $y0 + $gh);
        for ($j = 0; $j <= $rows; $j++) $this->Line($x0, $y0 + $j * $step, $x0 + $gw, $y0 + $j * $step);
        $this->SetLineWidth(0.2);

        // QR code + lien vers l'application (le site qui produit la liste)
        $url  = function_exists('home_url') ? home_url('/') : '';
        $host = $url ? preg_replace('#^https?://#', '', rtrim($url, '/')) : '';
        $qy   = $y0 + $gh + 5;
        if ($url) {
            $this->drawQr($url, $x0, $qy, 20);
            $this->Link($x0, $qy, 20, 20, $url);
        }
        $this->SetXY($x0 + 24, $qy + 4);
        $this->SetFont('Arial', 'B', 8.5);
        $this->SetTextColor(...self::DARK);
        $this->Cell(0, 4.5, $this->cleanStr($this->t('notes_online')), 0, 2, 'L');
        $this->SetFont('Arial', '', 8.5);
        $this->Cell(0, 4.5, $this->cleanStr($this->t('notes_text')), 0, 2, 'L');
        $this->SetFont('Arial', 'B', 8.5);
        $this->Cell(0, 4.5, $this->cleanStr($host), 0, 1, 'L', false, $url);
        $this->SetTextColor(0);
        $this->SetDrawColor(...self::LINE);
    }

    protected function t_notes($i) {
        return self::STRINGS[$this->lang]['notes_title'][$i] ?? '';
    }

    /** QR code vectoriel (rectangles), fond blanc et marge. Même rendu que le bon de livraison. */
    protected function drawQr($text, $x, $y, $size) {
        try {
            $m = ISPAG_QR_Code::matrix((string) $text);
        } catch (Throwable $e) {
            return;
        }
        $n     = count($m);
        $quiet = 2;
        $cell  = $size / ($n + 2 * $quiet);
        $this->SetFillColor(255, 255, 255);
        $this->Rect($x, $y, $size, $size, 'F');
        $this->SetFillColor(0, 0, 0);
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($m[$r][$c]) $this->Rect($x + ($c + $quiet) * $cell, $y + ($r + $quiet) * $cell, $cell + 0.02, $cell + 0.02, 'F');
            }
        }
    }

    // ------------------------------------------------------------------ Tableau

    /** Texte tenant dans $w mm : police réduite jusqu'à 6,5 pt, puis coupé avec « ... ». La police est laissée réglée. */
    protected function fit($text, $w, $fs = 8.5, $style = '') {
        $txt = $this->cleanStr($text);
        while ($fs > 6.5) {
            $this->SetFont('Arial', $style, $fs);
            if ($this->GetStringWidth($txt) <= $w - 2) return $txt;
            $fs -= 0.5;
        }
        $this->SetFont('Arial', $style, 6.5);
        if ($this->GetStringWidth($txt) <= $w - 2) return $txt;
        while ($txt !== '' && $this->GetStringWidth($txt . '...') > $w - 2) $txt = substr($txt, 0, -1);
        return $txt . '...';
    }

    protected function article_table(array $columns, array $rows) {
        $widths = [];
        foreach ($columns as $c) $widths[$c] = self::COL_W[$c];
        $title_w = $this->usable_width() - array_sum($widths) - self::PRICE_W;
        $x0 = $this->lMargin;
        $rh = 6.4;

        $head = function () use ($columns, $widths, $title_w, $x0) {
            $this->SetFillColor(...$this->accent);
            $this->SetTextColor(255);
            $this->SetDrawColor(255);
            $this->SetFont('Arial', 'B', 8.5);
            $this->SetX($x0);
            $this->Cell($title_w, 7, $this->cleanStr($this->t('article')), 1, 0, 'L', true);
            foreach ($columns as $c) $this->Cell($widths[$c], 7, $this->cleanStr($this->t($c)), 1, 0, 'C', true);
            $this->Cell(self::PRICE_W, 7, $this->cleanStr(sprintf($this->t('price'), $this->currency)), 1, 1, 'R', true);
            $this->SetTextColor(0);
            $this->SetDrawColor(...self::LINE);
        };

        $head();
        $i = 0;
        $has_both = false;
        foreach ($rows as $r) {
            if ($this->GetY() + $rh > $this->PageBreakTrigger) {
                $this->AddPage();
                $this->SetY(33);
                $head();
            }
            $fill = ($i++ % 2) === 1;
            $this->SetFillColor(...$this->tint);
            $this->SetTextColor(...self::DARK);
            $this->SetX($x0);
            $txt = $this->fit($r['title'], $title_w, 8.5);
            $this->Cell($title_w, $rh, '  ' . $txt, 'B', 0, 'L', $fill);
            $this->SetFont('Arial', '', 8.5);
            foreach ($columns as $c) {
                $v = (string) ($r['cells'][$c] ?? '');
                if ($c === 'exchanger' && strpos($v, ' / ') !== false) $has_both = true;
                $this->Cell($widths[$c], $rh, $this->cleanStr($v !== '' ? $v : '-'), 'B', 0, 'C', $fill);
            }
            $ok = $r['price'] !== null && (float) $r['price'] > 0;
            $this->SetFont('Arial', 'B', 9);
            $this->Cell(self::PRICE_W, $rh, $ok ? $this->cleanStr(ISPAG_Price_List_Check::price_ch($r['price'])) . ' ' : '-', 'B', 1, 'R', $fill);
        }
        $this->SetTextColor(...self::MID);
        $this->SetFont('Arial', '', 8);
        if ($has_both) $this->Cell(0, 5, $this->cleanStr($this->t('exchanger_note')), 0, 1, 'L');
        $this->SetTextColor(0);
        $this->Ln(3);
    }

    // ------------------------------------------------------------------ Données techniques

    const TECH_PER_BLOCK = 9;   // colonnes (articles) par tableau
    const TECH_LABEL_W   = 56;

    /** Nouvelle page « Données techniques » du chapitre : titre + nom du chapitre. */
    protected function tech_heading($name) {
        $this->AddPage();
        $this->SetFont('Arial', 'B', 13);
        $this->SetTextColor(...self::DARK);
        $this->Cell(0, 8, $this->cleanStr(mb_strtoupper($this->t('tech_title'), 'UTF-8')), 0, 1, 'L');
        $this->SetDrawColor(...$this->accent);
        $this->SetLineWidth(0.6);
        $this->Line($this->lMargin, $this->GetY(), $this->lMargin + 30, $this->GetY());
        $this->SetLineWidth(0.2);
        $this->SetFont('Arial', '', 9.5);
        $this->SetTextColor(...self::MID);
        $this->Ln(2);
        $this->Cell(0, 6, $this->cleanStr($name), 0, 1, 'L');
        $this->Ln(3);
        $this->SetTextColor(0);
    }

    /**
     * Lignes d'un bloc d'articles : [['type' => 'section', 'label'], ['type' => 'row', 'label', 'vals' => []], …]. Une ligne sans aucune valeur dans le bloc est omise.
     * @param array $cols colonnes de ISPAG_Price_List_Check::tech()
     */
    protected function tech_lines(array $cols) {
        $labels = self::STRINGS[$this->lang]['tech'];
        $conn   = self::STRINGS[$this->lang]['conn'];
        $get    = function ($c, $key) { return (string) ($c['v'][$key] ?? ''); };
        $row = function ($label, $getter) use ($cols) {
            $vals = array_map($getter, $cols);
            return array_filter($vals, function ($v) { return $v !== ''; }) ? ['type' => 'row', 'label' => $label, 'vals' => $vals] : null;
        };
        $out = [];
        foreach (['volume', 'pressure', 'exchanger', 'erp'] as $k) {
            if ($r = $row($labels[$k], function ($c) use ($get, $k) { return $get($c, $k); })) $out[] = $r;
        }
        $sec = [];
        foreach (['d_in', 'd_out', 'height', 'tilt'] as $k) {
            if ($r = $row($labels[$k], function ($c) use ($get, $k) { return $get($c, $k); })) $sec[] = $r;
        }
        if ($sec) $out = array_merge($out, [['type' => 'section', 'label' => $this->t('tech_dim')]], $sec);
        $sec = [];
        foreach (ISPAG_Price_List_Check::CONNECTION_KEYS as $k) {
            if ($r = $row($conn[$k] ?? $k, function ($c) use ($k) { return (string) ($c['v']['conn'][$k] ?? ''); })) $sec[] = $r;
        }
        if ($r = $row($labels['flange'], function ($c) use ($get) { return $get($c, 'flange'); })) $sec[] = $r;
        if ($sec) $out = array_merge($out, [['type' => 'section', 'label' => $this->t('tech_conn')]], $sec);
        return $out;
    }

    protected function tech_pages($name, array $cols) {
        $this->tech_heading($name);
        $nb_blocks = (int) ceil(count($cols) / self::TECH_PER_BLOCK);            // blocs de même taille (11 articles : 6 + 5, pas 9 + 2)
        foreach (array_chunk($cols, (int) ceil(count($cols) / max(1, $nb_blocks))) as $block) {
            $lines = $this->tech_lines($block);
            if (!$lines) continue;
            $rh = 5.6;
            $need = 11 + count($lines) * $rh + 6;
            if ($this->GetY() + $need > $this->PageBreakTrigger) $this->tech_heading($name);
            $n  = count($block);
            $cw = ($this->usable_width() - self::TECH_LABEL_W) / $n;
            $x0 = $this->lMargin;

            // En-tête : série (1re ligne) et volume nominal (2e ligne), comme « RET 200 » du V02
            $y = $this->GetY();
            $this->SetFillColor(...$this->accent);
            $this->SetTextColor(255);
            $this->SetDrawColor(255);
            $this->SetFont('Arial', 'B', 8);
            $this->SetXY($x0, $y);
            $this->Cell(self::TECH_LABEL_W, 11, $this->cleanStr($this->t('article')), 1, 0, 'L', true);
            foreach ($block as $i => $c) {
                $this->SetXY($x0 + self::TECH_LABEL_W + $i * $cw, $y);
                $this->Cell($cw, 5.5, $this->fit($c['series'], $cw, 8, 'B'), 'LTR', 0, 'C', true);
            }
            foreach ($block as $i => $c) {
                $this->SetXY($x0 + self::TECH_LABEL_W + $i * $cw, $y + 5.5);
                $this->Cell($cw, 5.5, $this->fit($c['vol'], $cw, 8, 'B'), 'LBR', 0, 'C', true);
            }
            $this->SetXY($x0, $y + 11);
            $this->SetTextColor(...self::DARK);
            $this->SetDrawColor(...self::LINE);

            $i = 0;
            foreach ($lines as $l) {
                if ($this->GetY() + $rh > $this->PageBreakTrigger) $this->tech_heading($name);
                $this->SetX($x0);
                if ($l['type'] === 'section') {
                    $this->SetFillColor(...$this->tint);
                    $this->SetTextColor(...$this->accent);
                    $this->SetFont('Arial', 'B', 8.5);
                    $this->Cell($this->usable_width(), $rh, $this->cleanStr('  ' . $l['label']), 'B', 1, 'L', true);
                    $this->SetTextColor(...self::DARK);
                    $i = 0;
                    continue;
                }
                $fill = ($i++ % 2) === 1;
                $this->SetFillColor(247, 247, 247);
                $this->SetFont('Arial', '', 8);
                $this->Cell(self::TECH_LABEL_W, $rh, $this->fit('  ' . $l['label'], self::TECH_LABEL_W, 8), 'B', 0, 'L', $fill);
                $this->SetFont('Arial', '', 8);
                foreach ($l['vals'] as $v) $this->Cell($cw, $rh, $this->fit($v !== '' ? $v : '-', $cw, 8), 'B', 0, 'C', $fill);
                $this->Ln($rh);
            }
            $this->Ln(6);
        }
        $this->SetTextColor(0);
    }
}
