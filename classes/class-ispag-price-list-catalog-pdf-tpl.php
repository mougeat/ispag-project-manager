<?php
defined('ABSPATH') || exit;

/**
 * Étape 1 de la chaîne d'import de PDF (pages fixes de la liste de prix) : gabarits FPDI.
 * Chargée seulement quand des PDF de pages fixes sont réglés ; sans eux, la liste de prix n'utilise pas FPDI.
 * Chaîne : ISPAG_Price_List_Catalog_PDF -> _Tpl (FpdfTplTrait) -> _Fpdi (FpdiTrait + FpdfTrait), comme FPDF -> FpdfTpl -> Fpdi de la bibliothèque.
 */
require_once dirname(__DIR__) . '/libs/fpdi/autoload.php';

class ISPAG_Price_List_Catalog_PDF_Tpl extends ISPAG_Price_List_Catalog_PDF {
    use \setasign\Fpdi\FpdfTplTrait;
}
