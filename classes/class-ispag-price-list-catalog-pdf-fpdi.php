<?php
defined('ABSPATH') || exit;

/**
 * Liste de prix avec pages fixes importées d'un PDF (réglages de la page « Price list check »).
 * Chaque page importée est posée en plein format A4 (2e et 3e de couverture : sans en-tête ni pied de page), puis l'en-tête (logo, titre, validité) est dessiné PAR-DESSUS et le pied de page
 * s'ajoute à la fermeture de la page : les PDF fournis doivent donc laisser vides le haut (environ 30 mm) et le bas (environ 20 mm).
 * Un PDF illisible est ignoré (la liste se génère sans ces pages).
 */
class ISPAG_Price_List_Catalog_PDF_Fpdi extends ISPAG_Price_List_Catalog_PDF_Tpl {
    use \setasign\Fpdi\FpdiTrait;
    use \setasign\Fpdi\FpdfTrait;

    /** Vrai pendant AddPage() d'une page importée : l'en-tête est dessiné après le gabarit, pas avant. */
    protected $defer_header = false;

    function Header() {
        if ($this->defer_header) return;
        parent::Header();
    }

    protected function fixed_page_count($file) {
        if (!$file || !is_readable($file)) return 0;
        try {
            return (int) $this->setSourceFile($file);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** @param bool $plain vrai pour les 2e et 3e de couverture : ni en-tête ni pied de page */
    protected function import_fixed($file, $plain = false) {
        if (!$file || !is_readable($file)) return 0;
        try {
            $n = $this->setSourceFile($file);
        } catch (\Throwable $e) {
            return 0;
        }
        $done = 0;
        for ($i = 1; $i <= $n; $i++) {
            try {
                $tpl = $this->importPage($i);
            } catch (\Throwable $e) {
                continue;
            }
            $this->defer_header = true;
            $this->AddPage();
            $this->defer_header = false;
            if ($plain) $this->plain_pages[$this->page] = true;
            $s = $this->getTemplateSize($tpl, 210, 297);          // A4 portrait, proportions conservées
            $this->useTemplate($tpl, (210 - $s['width']) / 2, 0, $s['width'], $s['height']);
            if (!$plain) $this->Header();
            $this->SetTextColor(0);
            $done++;
        }
        return $done;
    }
}
