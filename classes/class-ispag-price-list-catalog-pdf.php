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
        ],
        'de' => [
            'title' => 'Preisliste', 'valid' => 'Preise gültig ab %s', 'excl' => 'Preise in %s, exkl. MwSt.', 'toc' => 'Inhalt', 'page' => 'Seite',
            'article' => 'Artikel', 'price' => 'Preis [%s]', 'volume' => 'Volumen [l]', 'erp' => 'ErP', 'exchanger' => 'Fläche [m²]', 'pressure' => 'Druck [bar]',
            'power' => 'Leistung [kW]', 'immersion' => 'Eintauchtiefe [mm]', 'exchanger_note' => 'Wärmetauscherfläche: oberer / unterer Register.',
            'material' => ['v4a' => 'Edelstahl', 'enamel' => 'Emailliert', 's235jr' => 'Stahl', '' => 'Andere'],
        ],
    ];

    /** Largeur (mm) des colonnes techniques ; la colonne « Article » prend le reste. */
    const COL_W = ['volume' => 22, 'erp' => 14, 'exchanger' => 26, 'pressure' => 22, 'power' => 24, 'immersion' => 26];
    const PRICE_W = 26;

    protected $lang = 'fr';
    protected $currency = 'CHF';
    protected $chapter_pages = [];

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
                $this->Cell($w - 16, 6.5, $this->cleanStr('  ' . $ch['name']), 'B', 0, 'L');
                $this->Cell(16, 6.5, isset($pages[$gi . '-' . $ch['id']]) ? (string) $pages[$gi . '-' . $ch['id']] : '', 'B', 1, 'R');
            }
            $this->Ln(3);
        }
        $this->SetTextColor(0);
    }

    protected function chapter($key, array $group, array $ch) {
        $this->AddPage();
        $this->chapter_pages[$key] = $this->PageNo();
        // Pastille du matériau
        $this->SetFillColor(...$this->accent_dark);
        $this->SetTextColor(255);
        $this->SetFont('Arial', 'B', 8.5);
        $label = $this->cleanStr(mb_strtoupper($this->material_name($group['material']), 'UTF-8'));
        $this->Cell($this->GetStringWidth($label) + 8, 6, $label, 0, 1, 'C', true);
        $this->Ln(2);
        $this->SetFont('Arial', 'B', 16);
        $this->SetTextColor(...self::DARK);
        $this->Cell(0, 9, $this->cleanStr($ch['name']), 0, 1, 'L');
        if ($ch['description'] !== '') {
            $this->SetFont('Arial', '', 9.5);
            $this->SetTextColor(...self::MID);
            $this->MultiCell(0, 4.8, $this->cleanStr($ch['description']), 0, 'L');
            $this->Ln(2);
        }
        $this->SetTextColor(0);
        if ($ch['rows']) $this->article_table($ch['columns'], $ch['rows']);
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
            $this->Cell(self::PRICE_W, $rh, $ok ? $this->cleanStr(ISPAG_Price_List_Check::price($r['price'])) . ' ' : '-', 'B', 1, 'R', $fill);
        }
        $this->SetTextColor(...self::MID);
        $this->SetFont('Arial', '', 8);
        if ($has_both) $this->Cell(0, 5, $this->cleanStr($this->t('exchanger_note')), 0, 1, 'L');
        $this->SetTextColor(0);
        $this->Ln(3);
    }
}
