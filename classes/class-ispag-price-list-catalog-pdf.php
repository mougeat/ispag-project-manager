<?php
defined('ABSPATH') || exit;

/**
 * Liste de prix de vente générée depuis les articles (types cochés « Include in price list »).
 * Données : ISPAG_Price_List_Check::build() (les mêmes que la page de contrôle). Ici on ne fait que dessiner.
 *
 * Contenu : couverture (titre, date de validité), sommaire avec numéros de page, puis un chapitre par type
 * (une nouvelle page, pastille du matériau, nom, description, tableau de prix). Un article sans prix valable affiche « - ».
 * Langues : FR et DE (textes de la liste ci-dessous, indépendants de la langue du site).
 * Livret : nombre de pages multiple de 4 (pages de notes ajoutées à la fin) ; chaque chapitre commence sur une page paire.
 */
class ISPAG_Price_List_Catalog_PDF extends ISPAG_Price_List_PDF {

    use ISPAG_Price_List_Blocks_PDF;     // pages de chapitre en blocs empilés (réservoirs sur mesure…)

    const STRINGS = [
        'fr' => [
            'footer' => 'Modifications réservées, prix hors TVA, valables dès le %s', 'quick_offer' => 'Demande d\'offre rapide', 'support' => 'SUPPORT', 'configurator' => 'CONFIGURATEUR APP',
            'cover_1' => 'Données techniques', 'index' => 'Index des références',
            'guide' => [
                'eyebrow' => 'Guide de choix', 'title' => 'Volume d\'eau chaude',
                'intro' => 'Besoins journaliers en eau chaude à 60 °C, par personne, selon la norme SIA 385/3 (sans pertes de circulation).',
                'steps' => [['Nombre de personnes', 'Occupants prévus du logement.'], ['Standard du logement', 'Repérez la ligne dans le tableau, colonne « Élevé ».'], ['Besoin journalier', 'Personnes × valeur = litres à 60 °C par jour.']],
                'head'  => ['l / personne / jour', 'Minimum', 'Moyen', 'Élevé'],
                'groups' => [['Maison individuelle, PPE', ['Standard simple', 'Standard moyen', 'Standard élevé']], ['Immeuble locatif', ['Standard général', 'Haut de gamme']]],
                'example_label' => 'Exemple', 'example' => '4 personnes, maison individuelle de standard moyen', 'example_calc' => '4 × 50 l = 200 l par jour à 60 °C',
                'notes' => ['Minimum : valeur à atteindre dans tous les cas. Moyen : base du calcul des besoins annuels en eau et en énergie. Élevé : base du dimensionnement du volume et de la puissance.',
                            'Installations avec circulation d\'eau chaude : ajouter les pertes de circulation.',
                            'Extrait de la norme SIA 385/3 ; son application suppose la connaissance de l\'ensemble de la norme. Le dimensionnement définitif relève du planificateur.'],
            ],
            'range' => '%s à %s litres', 'range_one' => '%s litres',
            'cap_title' => 'Capacités : diamètre (Ø) et hauteur de virole (Hv)', 'cap_legend' => 'Ø : diamètre sans isolation · Hv : hauteur de virole · V : volume · Ht : hauteur totale',
            'cap_other' => 'Ce tableau donne les combinaisons les plus économiques. D\'autres dimensions et configurations sont disponibles sur demande.',
            'title' => 'Liste de prix', 'valid' => 'Prix valables dès le %s', 'excl' => 'Prix en %s, hors TVA', 'toc' => 'Sommaire', 'page' => 'Page',
            'article' => 'Article', 'short' => 'Réf.', 'price' => 'Prix [%s]', 'volume' => 'Volume [l]', 'erp' => 'ErP', 'exchanger' => 'Surface [m²]', 'pressure' => 'Pression [bar]',
            'power' => 'Puissance [kW]', 'immersion' => 'Immersion [mm]', 'exchanger_note' => 'Surface d\'échange : serpentin haut / serpentin bas.', 'erp_note' => 'ERP : classe d\'efficacité énergétique (directive ErP 2009/125/CE) ; « - » : au-delà de 2000 litres, pas de classe.', 'accessories' => 'Accessoires', 'for' => 'Pour',
            'material' => ['v4a' => 'Inox', 'v2a' => 'Inox 304', 'enamel' => 'Émaillé', 's235jr' => 'Acier', '' => 'Autres'],
            // Ligne « Matériau » des données techniques (désignation complète, d'après le badge matière du type)
            'material_full' => ['v4a' => 'Inox AISI 316L (1.4404)', 'v2a' => 'Inox AISI 304 (1.4301)', 'enamel' => 'Acier émaillé', 's235jr' => 'Acier S235JR'],
            'notes_title' => ['NOTES', 'TECHNIQUES'], 'notes_online' => 'CONFIGURATEUR EN LIGNE', 'notes_text' => 'Plans et fiches techniques sur',
            'tech_title' => 'Données techniques', 'tech_dim' => 'Dimensions', 'tech_conn' => 'Raccords',
            'tech' => ['material' => 'Matériau', 'volume' => 'Volume [l]', 'pressure' => 'Pression nominale [bar]', 'exchanger' => 'Surface d\'échange [m²]', 'ex_upper' => 'Surface d\'échange haut [m²]', 'ex_lower' => 'Surface d\'échange bas [m²]', 'erp' => 'Classe ErP',
                       'd_in' => 'Ød [mm]', 'd_out' => 'ØD [mm]', 'height' => 'Hauteur [mm]', 'tilt' => 'Cote de basculement [mm]', 'weight' => 'Poids à vide [kg]', 'flange' => 'Bride de révision'],
            'conn' => ['cold_water_in_u_hot_out' => 'Eau froide / eau chaude', 'cold_water_in' => 'Eau froide', 'hot_water_out' => 'Eau chaude', 'hp_exchanger' => 'Échangeur PAC', 'hp_and_solar_exchangers' => 'Échangeurs PAC et solaire',
                       'primary_exchanger' => 'Échangeur primaire', 'upper_exchanger' => 'Échangeur haut', 'lower_solar_exchanger' => 'Échangeur bas (solaire)', 'exchangers' => 'Échangeurs',
                       'recirculation' => 'Circulation', 'drain' => 'Vidange', 'anode' => 'Anode', 'sensor' => 'Sonde', 'thermometer' => 'Thermomètre', 'electric_heater' => 'Corps de chauffe électrique',
                       'service' => 'Service', 'heating_and_service' => 'Chauffage et service', 'system_in_out' => 'Départ / retour installation', 'vent_safety' => 'Purge / sécurité',
                       'control_instruments' => 'Instruments de contrôle', 'service_electric_heater' => 'Service / corps de chauffe électrique'],
        ],
        'de' => [
            'footer' => 'Änderungen vorbehalten, Preise ohne MwSt., gültig ab %s', 'quick_offer' => 'Schnelle Offertanfrage', 'support' => 'SUPPORT', 'configurator' => 'KONFIGURATOR APP',
            'cover_1' => 'Technische Daten', 'index' => 'Referenzverzeichnis',
            'guide' => [
                'eyebrow' => 'Auswahlhilfe', 'title' => 'Warmwasservolumen',
                'intro' => 'Täglicher Warmwasserbedarf bei 60 °C pro Person nach Norm SIA 385/3 (ohne Zirkulationsverluste).',
                'steps' => [['Anzahl Personen', 'Vorgesehene Bewohner der Wohnung.'], ['Wohnungsstandard', 'Zeile in der Tabelle suchen, Spalte «Hoch».'], ['Tagesbedarf', 'Personen × Wert = Liter bei 60 °C pro Tag.']],
                'head'  => ['l / Person / Tag', 'Minimum', 'Mittel', 'Hoch'],
                'groups' => [['Einfamilienhaus, Stockwerkeigentum', ['Einfacher Standard', 'Mittlerer Standard', 'Gehobener Standard']], ['Mietwohnungsbau', ['Allgemeiner Standard', 'Gehobener Standard']]],
                'example_label' => 'Beispiel', 'example' => '4 Personen, Einfamilienhaus mit mittlerem Standard', 'example_calc' => '4 × 50 l = 200 l pro Tag bei 60 °C',
                'notes' => ['Minimum: in jedem Fall einzuhaltender Wert. Mittel: Grundlage für den jährlichen Wasser- und Energiebedarf. Hoch: Grundlage für die Bemessung von Volumen und Leistung.',
                            'Anlagen mit Warmwasserzirkulation: Zirkulationsverluste hinzurechnen.',
                            'Auszug aus der Norm SIA 385/3; ihre Anwendung setzt die Kenntnis der gesamten Norm voraus. Die definitive Bemessung ist Sache des Planers.'],
            ],
            'range' => '%s bis %s Liter', 'range_one' => '%s Liter',
            'cap_title' => 'Inhalte: Durchmesser (Ø) und Mantelhöhe (Hv)', 'cap_legend' => 'Ø: Durchmesser ohne Isolation · Hv: Mantelhöhe · V: Volumen · Ht: Gesamthöhe',
            'cap_other' => 'Diese Tabelle zeigt die wirtschaftlichsten Kombinationen. Weitere Abmessungen und Ausführungen sind auf Anfrage erhältlich.',
            'title' => 'Preisliste', 'valid' => 'Preise gültig ab %s', 'excl' => 'Preise in %s, exkl. MwSt.', 'toc' => 'Inhalt', 'page' => 'Seite',
            'article' => 'Artikel', 'short' => 'Ref.', 'price' => 'Preis [%s]', 'volume' => 'Volumen [l]', 'erp' => 'ErP', 'exchanger' => 'Fläche [m²]', 'pressure' => 'Druck [bar]',
            'power' => 'Leistung [kW]', 'immersion' => 'Eintauchtiefe [mm]', 'exchanger_note' => 'Wärmetauscherfläche: oberer / unterer Register.', 'erp_note' => 'ERP: Energieeffizienzklasse (ErP-Richtlinie 2009/125/EG); « - »: über 2000 Liter keine Klasse.', 'accessories' => 'Zubehör', 'for' => 'Für',
            'material' => ['v4a' => 'Edelstahl', 'v2a' => 'Edelstahl 304', 'enamel' => 'Emailliert', 's235jr' => 'Stahl', '' => 'Andere'],
            'material_full' => ['v4a' => 'Edelstahl AISI 316L (1.4404)', 'v2a' => 'Edelstahl AISI 304 (1.4301)', 'enamel' => 'Stahl emailliert', 's235jr' => 'Stahl S235JR'],
            'notes_title' => ['TECHNISCHE', 'NOTIZEN'], 'notes_online' => 'ONLINE-KONFIGURATOR', 'notes_text' => 'Pläne und technische Datenblätter auf',
            'tech_title' => 'Technische Daten', 'tech_dim' => 'Abmessungen', 'tech_conn' => 'Anschlüsse',
            'tech' => ['material' => 'Werkstoff', 'volume' => 'Volumen [l]', 'pressure' => 'Nenndruck [bar]', 'exchanger' => 'Wärmetauscherfläche [m²]', 'ex_upper' => 'Wärmetauscherfläche oben [m²]', 'ex_lower' => 'Wärmetauscherfläche unten [m²]', 'erp' => 'ErP-Klasse',
                       'd_in' => 'Ød [mm]', 'd_out' => 'ØD [mm]', 'height' => 'Höhe [mm]', 'tilt' => 'Kippmass [mm]', 'weight' => 'Leergewicht [kg]', 'flange' => 'Revisionsflansch'],
            'conn' => ['cold_water_in_u_hot_out' => 'Kaltwasser / Warmwasser', 'cold_water_in' => 'Kaltwasser', 'hot_water_out' => 'Warmwasser', 'hp_exchanger' => 'Wärmetauscher WP', 'hp_and_solar_exchangers' => 'Wärmetauscher WP und Solar',
                       'primary_exchanger' => 'Primärwärmetauscher', 'upper_exchanger' => 'Oberer Wärmetauscher', 'lower_solar_exchanger' => 'Unterer Wärmetauscher (Solar)', 'exchangers' => 'Wärmetauscher',
                       'recirculation' => 'Zirkulation', 'drain' => 'Entleerung', 'anode' => 'Anode', 'sensor' => 'Fühler', 'thermometer' => 'Thermometer', 'electric_heater' => 'Elektro-Heizeinsatz',
                       'service' => 'Service', 'heating_and_service' => 'Heizung und Service', 'system_in_out' => 'Vor- / Rücklauf Anlage', 'vent_safety' => 'Entlüftung / Sicherheit',
                       'control_instruments' => 'Kontrollinstrumente', 'service_electric_heater' => 'Service / Elektro-Heizeinsatz'],
        ],
    ];

    /**
     * Version sans prix (publication sur internet, demande de Cyril, 12.12.2026) : ces textes remplacent ceux de STRINGS,
     * la colonne prix disparaît des tableaux. Les pages fixes (PDF fournis) et construites restent telles quelles.
     */
    const STRINGS_NO_PRICES = [
        // Date : même mention que la version avec prix (« Prix valables dès le … », demande de Cyril, 12.12.2026), pas « État au … ».
        'fr' => ['title' => 'Catalogue', 'excl' => '', 'footer' => 'Modifications réservées, prix valables dès le %s'],
        'de' => ['title' => 'Katalog', 'excl' => '', 'footer' => 'Änderungen vorbehalten, Preise gültig ab %s'],
    ];

    /** Largeur (mm) des colonnes techniques ; la colonne « Article » prend le reste. */
    const COL_W = ['volume' => 22, 'erp' => 14, 'exchanger' => 26, 'pressure' => 22, 'power' => 24, 'immersion' => 26, 'for' => 44];
    const PRICE_W = 26;
    const REF_W   = 26;   // colonne « Réf. » (série + volume) du tableau de prix

    /** Habillage : cadre bleu clair des tableaux, onglet latéral gris, ombre des photos. */
    const FRAME = [205, 216, 238];
    const TAB   = [118, 118, 124];
    const HEAD  = [246, 248, 252];
    const SECTION_GREY = [238, 238, 238];   // présentation sobre : fond des lignes de section (Dimensions, Raccords) du tableau technique

    protected $lang = 'fr';
    protected $currency = 'CHF';
    protected $chapter_pages = [];
    public $square = true;              // sobre : rectangles à angles droits (false = coins arrondis, ancienne présentation)
    public $end_pages = [];             // pages en blocs imprimées juste avant les CGV (formulaire de demande d'offre)
    protected $links = [];

    /**
     * Construit le document. Deux passes : la première relève la page de chaque chapitre, la seconde écrit le sommaire avec ces numéros.
     * @param array $data résultat de ISPAG_Price_List_Check::build()
     * @param array $fixed fichiers PDF de pages fixes (vide = aucun) : « inside_front » = 2e de couverture (juste après la couverture, avant le sommaire),
     *                     « front » après le sommaire, « back » après le dernier chapitre, « inside_back » = 3e de couverture (juste avant la page de fin).
     *                     Les 2e et 3e de couverture n'ont ni en-tête ni pied de page. Sans la bibliothèque FPDI utilisable, la liste se génère sans pages fixes.
     * @param array $photos photos de la médiathèque : ['cover' => id, 'end' => id] (les mêmes pour FR et DE) ; absentes : couverture et page de fin sans photo
     * @param array $built pages construites de la langue, par position (voir ISPAG_Price_List_Check::built_pages())
     * @param string $layout 'classic' (actuelle) ou 'clean' (présentation sobre)
     * @param int $dpi 0 = images d'origine ; sinon résolution visée (ex. 170 écran, 350 imprimeur)
     * @param int $logo_id logo de la médiathèque pour cette langue ; 0 ou illisible = logo du site (comportement de ISPAG_PDF_Generator)
     */
    public static function generate(array $data, $date, $lang, array $fixed = [], $logo_id = 0, array $photos = [], array $links = [], $dpi = 0, $layout = 'classic', array $built = [], $with_prices = true, $print = false, $even_chapters = true) {
        $lang  = isset(self::STRINGS[$lang]) ? $lang : 'fr';
        $fixed = array_filter([
            'inside_front' => (string) ($fixed['inside_front'] ?? ''), 'front' => (string) ($fixed['front'] ?? ''),
            'back' => (string) ($fixed['back'] ?? ''), 'inside_back' => (string) ($fixed['inside_back'] ?? ''),
        ]);
        $class = self::class;
        if ($fixed) {
            try {
                if (class_exists('ISPAG_Price_List_Catalog_PDF_Fpdi')) $class = 'ISPAG_Price_List_Catalog_PDF_Fpdi';
            } catch (\Throwable $e) {
                $fixed = [];                      // FPDI inutilisable : pas de pages fixes, la liste reste générée
            }
        }
        $pages = [];
        $pdf   = null;
        $fam_total = 0;
        for ($pass = 0; $pass < 2; $pass++) {
            $pdf = new $class('P', 'sales');
            $pdf->print_marks  = (bool) $print;
            $pdf->family_total = $fam_total;
            $pdf->image_dpi = max(0, (int) $dpi);
            $pdf->clean = $layout === 'clean';
            $pdf->built = $built;
            $pdf->no_prices = !$with_prices;
            $pdf->even_chapters = (bool) $even_chapters;
            $pdf->has_offer_form = !empty($data['end_pages']);
            $pdf->has_cgv = (!empty($fixed['inside_back']) && $class !== self::class) || !empty($built['inside_back']);   // CGV : PDF fixe (lu par FPDI) ou page construite
            $pdf->setup($lang, $date);
            $pdf->use_logo($logo_id);
            $pdf->links_info = $links;
            $pdf->cover($date, (int) ($photos['cover'] ?? 0));
            if (!empty($data['intro_pages'])) {
                // Page 2 en blocs (présentation d'ISPAG, en face du sommaire, Cyril 13.12.2026) : remplace la 2e de couverture (PDF fixe ou page construite)
                $pdf->render_chapter_pages((array) $data['intro_pages']);
            } else {
                if (!empty($fixed['inside_front'])) $pdf->import_fixed($fixed['inside_front'], true);
                $pdf->render_built('inside_front');
            }
            $pdf->toc($data, $pages);
            if (!empty($data['start_pages'])) $pdf->render_chapter_pages((array) $data['start_pages']);   // pages en blocs « début de liste » (ex. « À vos côtés »)
            if (!empty($fixed['front'])) $pdf->import_fixed($fixed['front']);
            $pdf->render_built('front');
            foreach ($data['groups'] as $gi => $g) {
                foreach ($g['chapters'] as $ch) $pdf->chapter($gi . '-' . $ch['id'], $g, $ch);
                $pdf->end_run();                  // données techniques en attente, et fin de l'enchaînement à la fin du matériau
            }
            $pdf->running_title = '';             // pages après les chapitres : en-tête habituel
            $pdf->guide_page();
            // Index des références : retiré le 12.12.2026, remis le 14.12.2026 « à la place d'une page de notes » (Cyril) ; les pages de
            // notes de fin ne servent qu'à compléter le livret à un multiple de 4, l'index en prend donc la place
            $pdf->ref_index();
            if (!empty($fixed['back'])) $pdf->import_fixed($fixed['back']);
            $pdf->render_built('back');
            $pdf->end_pages = (array) ($data['end_pages'] ?? []);
            $pdf->pad_booklet((int) ($photos['end'] ?? 0), (string) ($fixed['inside_back'] ?? ''));
            $pages = $pdf->chapter_pages;
            $fam_total = $pdf->family_no;
        }
        return $pdf;
    }

    protected $pl_logo = null;
    protected $valid_date = '';
    protected $prev_continuous = false;   // le chapitre précédent était « à la suite »
    protected $prev_family = -1;          // type parent du chapitre précédent (0 = sans parent) : une suite « même page » ne change pas de parent
    protected $pending_tech = [];         // données techniques des chapitres « à la suite », imprimées après leurs tableaux de prix
    /** Sobre : nom du chapitre en cours, écrit dans l'en-tête (titre courant) ; '' = en-tête « Liste de prix / Prix valables dès… ». */
    protected $running_title = '';
    /** Sobre : famille en cours (id du type parent, sinon du chapitre), son numéro (1, 2, …) et son nom, pour le bandeau d'ouverture et l'onglet. */
    protected $family_key = -1;
    protected $family_no = 0;
    protected $family_name = '';
    /** Nombre de familles (compté à la 1re passe) : règle l'espacement des onglets pour qu'ils tiennent tous sur la tranche. */
    public $family_total = 0;

    /**
     * Version imprimeur : fond perdu de 3 mm et traits de coupe. La page reste dessinée en A4 (mêmes coordonnées) ; chaque page du PDF
     * est agrandie de PRINT_SLUG mm de chaque côté (MediaBox), le dessin est décalé d'autant et rogné au fond perdu ; TrimBox (A4) et
     * BleedBox sont écrites pour l'imprimeur. Les éléments qui touchent le bord (photo de couverture, onglets, aplats, filet de la page
     * de fin) débordent de PRINT_BLEED mm. Les liens restent cliquables (décalés). Version écran : inchangée.
     */
    public $print_marks = false;
    const PRINT_BLEED = 3;
    const PRINT_SLUG  = 10;

    /** Débordement à ajouter aux éléments qui touchent le bord : 3 mm en version imprimeur, 0 sinon. */
    protected function bleed() {
        return $this->print_marks ? self::PRINT_BLEED : 0;
    }

    protected function _beginpage($orientation, $size, $rotation) {
        parent::_beginpage($orientation, $size, $rotation);
        if (!$this->print_marks) return;
        $k = $this->k;
        $s = self::PRINT_SLUG;
        $b = self::PRINT_BLEED;
        $this->PageInfo[$this->page]['size'] = [($this->w + 2 * $s) * $k, ($this->h + 2 * $s) * $k];
        $this->_out(sprintf('q 1 0 0 1 %.2F %.2F cm', $s * $k, $s * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F re W n', -$b * $k, -$b * $k, ($this->w + 2 * $b) * $k, ($this->h + 2 * $b) * $k));
    }

    protected function _endpage() {
        if ($this->print_marks && $this->state == 2) {
            $this->_out('Q');
            $k = $this->k;
            $s = self::PRINT_SLUG;
            $b = self::PRINT_BLEED;
            // Liens : même décalage que le dessin
            foreach ($this->PageLinks[$this->page] as &$pl) { $pl[0] += $s * $k; $pl[1] += $s * $k; }
            unset($pl);
            // Traits de coupe aux 4 coins, dans le prolongement des bords A4, de la fin du fond perdu jusqu'au bord de la feuille
            $x0 = $s; $x1 = $s + $this->w; $y0 = $s; $y1 = $s + $this->h;
            $W = $this->w + 2 * $s; $H = $this->h + 2 * $s;
            $out = '0 G 0.25 w';
            foreach ([$x0, $x1] as $x) {
                foreach ([[0, $y0 - $b], [$y1 + $b, $H]] as [$ya, $yb]) $out .= sprintf(' %.2F %.2F m %.2F %.2F l S', $x * $k, $ya * $k, $x * $k, $yb * $k);
            }
            foreach ([$y0, $y1] as $y) {
                foreach ([[0, $x0 - $b], [$x1 + $b, $W]] as [$xa, $xb]) $out .= sprintf(' %.2F %.2F m %.2F %.2F l S', $xa * $k, $y * $k, $xb * $k, $y * $k);
            }
            $this->_out($out);
        }
        parent::_endpage();
    }

    /** Imprimeur : ajoute TrimBox (A4) et BleedBox au dictionnaire de la page écrit par FPDF (les décalages des objets suivants sont corrigés). */
    protected function _putpage($n) {
        $start = strlen($this->buffer);
        parent::_putpage($n);
        if (!$this->print_marks) return;
        $pos = strpos($this->buffer, '/Parent 1 0 R', $start);
        if ($pos === false) return;
        $pos += strlen('/Parent 1 0 R');
        $k  = $this->k;
        $sl = self::PRINT_SLUG;
        $b  = self::PRINT_BLEED;
        $ins = sprintf("\n/TrimBox [%.2F %.2F %.2F %.2F]", $sl * $k, $sl * $k, ($sl + $this->w) * $k, ($sl + $this->h) * $k)
             . sprintf("\n/BleedBox [%.2F %.2F %.2F %.2F]", ($sl - $b) * $k, ($sl - $b) * $k, ($sl + $b + $this->w) * $k, ($sl + $b + $this->h) * $k);
        $this->buffer = substr($this->buffer, 0, $pos) . $ins . substr($this->buffer, $pos);
        foreach ($this->offsets as $i => $o) if ($o > $pos) $this->offsets[$i] = $o + strlen($ins);
    }

    /** Sobre : réf. du tableau de prix => [page => true], pour l'index des références en fin de livret. */
    protected $ref_pages = [];

    /** Imprime les données techniques mises en attente (fin d'une suite de chapitres). */
    protected function flush_tech() {
        $list = $this->pending_tech;
        $this->pending_tech = [];
        // Accessoires de la suite d'abord (après tous les tableaux de prix, ex. 4 bar puis 6 bar), puis les données techniques (Cyril, 12.12.2026)
        // En-tête des pages qui suivent : nom du bloc (parent pour une suite 4 / 6 bar fusionnée, « ACCUMULATEUR D'ÉNERGIE » et non
        // « … - 6 BAR ») au lieu du dernier chapitre imprimé (relecture 14.12.2026, G11)
        $keep_running = $this->running_title;
        foreach ($this->merge_pending_accessories($list) as $a) {
            if ($this->running_title !== '' && (string) $a[0] !== '') $this->running_title = (string) $a[0];
            $flow  = false;
            $first = true;
            foreach ($a[1] as $g) {
                if (!$g['rows']) continue;
                $flow  = !$this->accessory_pages($a[0], $g, $flow, $first);
                $first = false;
            }
        }
        foreach ($this->merge_same_tech($list) as $t) {
            if ($this->running_title !== '' && (string) $t[0] !== '') $this->running_title = (string) $t[0];
            $this->tech_pages($t[0], $t[1], $t[2]);
        }
        if ($this->running_title !== '') $this->running_title = $keep_running;
    }

    /**
     * Accessoires des chapitres en attente : les sous-familles d'un même type parent qui se suivent (PF 4 bar et 6 bar) n'ont qu'un seul bloc
     * d'accessoires, sous le nom du parent. Une famille d'accessoires présente dans plusieurs sous-familles est fusionnée : un accessoire
     * n'apparaît qu'une fois, sa colonne « Pour » réunit les pressions (« PF 300–1500 L, 4 / 6 bar »).
     * @return array [[nom du chapitre, familles d'accessoires], …]
     */
    protected function merge_pending_accessories(array $list) {
        $out = [];
        $last_parent = 0;
        foreach ($list as $t) {
            $acc    = (array) ($t[4] ?? []);
            $parent = (int) ($t[3] ?? 0);
            $k = count($out) - 1;
            if ($k >= 0 && $parent > 0 && $parent === $last_parent) {
                $out[$k][0] = $this->chapter_names[$parent] ?? $out[$k][0];
                foreach ($acc as $g) {
                    $found = false;
                    foreach ($out[$k][1] as $gi => $og) {
                        if ($og['name'] !== $g['name'] || $og['columns'] !== $g['columns']) continue;
                        $out[$k][1][$gi] = $this->merge_accessory_group($og, $g);
                        $found = true;
                        break;
                    }
                    if (!$found) $out[$k][1][] = $g;
                }
            } else {
                $out[] = [$t[0], $acc];
            }
            $last_parent = $parent;
        }
        return array_values(array_filter($out, function ($a) { return (bool) $a[1]; }));
    }

    /** Fusion de deux familles d'accessoires identiques : lignes uniques (même titre et même prix), colonne « Pour » réunie. */
    protected function merge_accessory_group(array $a, array $b) {
        $key = function ($r) { return (string) $r['title'] . '|' . (string) $r['price']; };
        $idx = [];
        foreach ($a['rows'] as $i => $r) $idx[$key($r)] = $i;
        foreach ($b['rows'] as $i => $r) {
            $k = $key($r);
            if (!isset($idx[$k])) {
                $a['rows'][] = $r;
                if (!empty($a['tech']) && isset($b['tech'][$i])) $a['tech'][] = $b['tech'][$i];
                $idx[$k] = count($a['rows']) - 1;
                continue;
            }
            $j = $idx[$k];
            $a['rows'][$j]['cells']['for'] = self::merge_for((string) ($a['rows'][$j]['cells']['for'] ?? ''), (string) ($r['cells']['for'] ?? ''));
        }
        return $a;
    }

    /** « PF 300–1500 L, 4 bar » + « PF 300–1500 L, 6 bar » = « PF 300–1500 L, 4 / 6 bar » ; sinon les deux textes, sans doublon. */
    public static function merge_for($x, $y) {
        if ($x === $y || $y === '') return $x;
        if ($x === '') return $y;
        $re = '/^(.*), ([0-9.]+(?: \/ [0-9.]+)*) bar$/u';
        if (preg_match($re, $x, $mx) && preg_match($re, $y, $my) && $mx[1] === $my[1]) {
            $p = array_unique(array_merge(explode(' / ', $mx[2]), explode(' / ', $my[2])));
            sort($p, SORT_NUMERIC);
            return $mx[1] . ', ' . implode(' / ', $p) . ' bar';
        }
        return $x . ' / ' . $y;
    }

    protected $chapter_names = [];        // id du type => nom du chapitre (titre des données techniques fusionnées)

    /**
     * Données techniques en attente : des sous-familles qui se suivent, d'un même type parent, avec les mêmes articles et les mêmes valeurs
     * hormis la pression (ex. accumulateur PF 4 bar et 6 bar), sont imprimées une seule fois, sous le nom du type parent, pression « 4 / 6 »
     * (décision de Cyril, 11.12.2026).
     * @param array $list [[nom, colonnes tech, croquis, id du parent], …]
     */
    protected function merge_same_tech(array $list) {
        $same = function (array $a, array $b) {
            if (count($a) !== count($b)) return false;
            foreach ($a as $i => $c) {
                $d = $b[$i];
                if ((string) $c['series'] !== (string) $d['series'] || (string) $c['vol'] !== (string) $d['vol']) return false;
                $va = (array) $c['v'];
                $vb = (array) $d['v'];
                unset($va['pressure'], $vb['pressure']);
                if ($va != $vb) return false;
            }
            return true;
        };
        $out = [];
        foreach ($list as $t) {
            $parent = (int) ($t[3] ?? 0);
            $k = count($out) - 1;
            if ($k >= 0 && $parent > 0 && $out[$k][3] === $parent && $same($out[$k][1], $t[1])) {
                foreach ($out[$k][1] as $i => $c) {
                    $p = (string) ($t[1][$i]['v']['pressure'] ?? '');
                    $list_p = $c['v']['pressure'] === '' ? [] : explode(' / ', (string) $c['v']['pressure']);
                    if ($p !== '' && !in_array($p, $list_p, true)) $list_p[] = $p;
                    $out[$k][1][$i]['v']['pressure'] = implode(' / ', $list_p);
                }
                $out[$k][0] = $this->chapter_names[$parent] ?? $out[$k][0];
                if (!$out[$k][2]) $out[$k][2] = $t[2];
                continue;
            }
            foreach ($t[1] as $i => $c) $t[1][$i]['v']['pressure'] = (string) ($c['v']['pressure'] ?? '');
            $t[3] = $parent;
            $out[] = $t;
        }
        return $out;
    }

    public function end_run() {
        $this->flush_tech();
        $this->resolve_pending();
        $this->prev_continuous = false;
        $this->prev_family = -1;
    }

    /** Résolution visée des images (dpi) : 0 = images d'origine ; 350 = version imprimeur (HD) ; ≈170 = version écran, légère. */
    public $image_dpi = 0;
    /** Présentation sobre et aérée (3e export) : pas de cadres, onglet ni pastille ; un seul tableau prix + dimensions par type. */
    public $clean = false;
    /** Pages construites (formulaire) par position : ['front' => [['tpl' => …, 'title' => …], …], …] */
    public $built = [];
    /** true = version sans prix (voir STRINGS_NO_PRICES). */
    public $no_prices = false;
    /** Chapitres principaux sur une page paire (page de notes insérée sinon) ; false = à la suite, sans page de notes (case de Cyril, 13.12.2026) */
    public $even_chapters = true;
    protected static $photo_cache = [];

    /** Liens du bloc de contact du sommaire : ['quote' => URL du QR code, 'configurator' => adresse affichée]. */
    public $links_info = [];

    /** Logo propre à la liste (choisi par langue dans la médiathèque). Sans logo valide, le logo du site reste utilisé. */
    protected function use_logo($attachment_id) {
        $this->pl_logo = null;
        $img = $this->photo_file($attachment_id, 40);
        if (!$img) return;
        if (isset($img['tmp'])) {
            $tmp = $img['tmp'];
            register_shutdown_function(function () use ($tmp) { @unlink($tmp); });      // le fichier converti sert jusqu'à l'envoi du PDF
        }
        $this->pl_logo = $img;
    }

    /** Dessine le logo de la liste s'il est choisi, sinon celui du site. */
    protected function drawLogo($x, $y, $max_w, $max_h = 0) {
        if ($this->pl_logo) {
            try {
                $d = $this->fit_image($this->pl_logo['file'], $max_w, $max_h ?: $max_w);
                $this->Image($this->pl_logo['file'], $x, $y, $d[0], $d[1], $this->pl_logo['type']);
                return true;
            } catch (\Throwable $e) {
                // logo illisible : on retombe sur celui du site
            }
        }
        return parent::drawLogo($x, $y, $max_w, $max_h);
    }

    /** Largeur (mm) que drawLogo() donnerait au logo dans la boîte $max_w × $max_h ; 0 si aucun logo lisible. */
    protected function logo_width($max_w, $max_h) {
        if ($this->pl_logo) {
            try {
                return $this->fit_image($this->pl_logo['file'], $max_w, $max_h)[0];
            } catch (\Throwable $e) {
                // logo illisible : drawLogo retombe sur celui du site
            }
        }
        if (!empty($this->logo_url) && class_exists('ISPAG_Site_Logo')) return ISPAG_Site_Logo::fit($this->logo_url, $max_w, $max_h)[0];
        return 0;
    }

    /** Import des pages d'un PDF fourni (pages fixes) : seule la sous-classe FPDI le fait ; ici rien. @return int pages importées */
    protected function import_fixed($file, $plain = false) {
        return 0;
    }

    /** Nombre de pages d'un PDF de pages fixes (0 si illisible ou sans FPDI). */
    protected function fixed_page_count($file) {
        return 0;
    }

    /** Livret : le nombre total de pages doit être un multiple de 4 : pages de notes à la fin, puis la 3e de couverture, puis la page de fin (dernière page). Le sommaire n'est pas décalé. */
    protected function pad_booklet($end_photo_id = 0, $inside_back = '') {
        $n = $inside_back !== '' ? $this->fixed_page_count($inside_back) : 0;       // pages de la 3e de couverture, comptées avant de compléter
        $n += count($this->built['inside_back'] ?? []);
        $n += count($this->end_pages);                                                // pages « fin de liste » (formulaire), juste avant les CGV
        while (($this->PageNo() + $n + 1) % 4 !== 0) $this->notes_page();
        if ($this->end_pages) {
            $this->running_title = '';
            $this->mark_annex('x-offer', $this->PageNo() + 1);
            $this->render_chapter_pages($this->end_pages);
        }
        $this->mark_annex('x-cgv', $this->PageNo() + 1);
        if ($inside_back !== '' && $this->fixed_page_count($inside_back)) $this->import_fixed($inside_back, true);
        $this->render_built('inside_back');
        $this->end_page($end_photo_id);
    }

    protected function setup($lang, $date) {
        $this->lang     = $lang;
        $this->currency = (string) (get_option('wpcb_currency') ?: 'CHF');
        $this->page_word = $this->t('page');
        $this->valid_date = date('d.m.Y', strtotime($date));
        $this->begin($this->t('title'), sprintf($this->t('valid'), date('d.m.Y', strtotime($date))));
    }

    protected function t($key) {
        if ($this->no_prices && isset(self::STRINGS_NO_PRICES[$this->lang][$key])) return self::STRINGS_NO_PRICES[$this->lang][$key];
        return self::STRINGS[$this->lang][$key] ?? '';
    }

    protected function material_name($m) {
        $names = self::STRINGS[$this->lang]['material'];
        return $names[(string) $m] ?? $names[''];
    }

    // ------------------------------------------------------------------ Pages

    /** Pages sans en-tête ni pied de page (couverture, page de fin) : numéro de page => true. */
    protected $plain_pages = [];
    protected $next_plain  = false;

    function Header() {
        if ($this->next_plain) {                 // la page qui vient d'être ajoutée est une page « plein cadre »
            $this->plain_pages[$this->page] = true;
            $this->next_plain = false;
            return;
        }
        if ($this->clean) {
            // En-tête sobre : logo côté extérieur du livret (page paire à gauche, page impaire à droite), titre en petites capitales grises
            // de l'autre côté, filet gris clair (sans segment rouge)
            $w   = $this->usable_width();
            $odd = $this->PageNo() % 2 === 1;
            $lx  = $odd ? $this->lMargin + $w - $this->logo_width(34, 13) : $this->lMargin;
            $this->drawLogo($lx, 9, 34, 13);
            $align = $odd ? 'L' : 'R';
            $this->SetXY($this->lMargin, 10);
            // Pages d'un chapitre : nom du chapitre (titre courant) au-dessus de « Liste de prix » ; la date de validité reste au pied de page
            // (décision de Cyril, 11.12.2026). Autres pages (sommaire, notes, pages fixes) : « Liste de prix / Prix valables dès… ».
            $running = $this->running_title !== '';
            $this->SetFont(self::FONT, 'B', self::FS_SMALL);
            $this->SetTextColor(...self::DARK);
            $this->Cell($w, 5, $this->cleanStr(mb_strtoupper($running ? $this->running_title : $this->doc_title, 'UTF-8')), 0, 2, $align);
            $this->SetFont(self::FONT, '', self::FS_SMALL);
            $this->SetTextColor(...self::MID);
            $this->Cell($w, 4.5, $this->cleanStr($running ? $this->doc_title : $this->doc_subtitle), 0, 0, $align);
            $this->SetDrawColor(225, 227, 231);
            $this->SetLineWidth(0.3);
            $this->Line($this->lMargin, 27, $this->lMargin + $w, 27);
            $this->SetLineWidth(0.2);
            $this->SetDrawColor(...self::LINE);
            $this->SetTextColor(0);
            $this->SetY(33);
            if ($this->running_title !== '' && $this->family_no > 0) $this->family_tab();
            return;
        }
        parent::Header();
    }

    /** Pied de page : mention de validité et numéro de page (à droite ; sobre : côté extérieur du livret). Les pages sans habillage n'en ont pas. */
    function Footer() {
        if (!empty($this->plain_pages[$this->page])) return;
        $w = $this->usable_width();
        $this->SetY(-17);
        $this->SetDrawColor(...self::LINE);
        $this->Line($this->lMargin, $this->GetY(), $this->lMargin + $w, $this->GetY());
        $this->Ln(2.5);
        $note = $this->cleanStr(sprintf($this->t('footer'), $this->valid_date));
        if ($this->clean && $this->PageNo() % 2 === 0) {
            // Sobre, page paire (gauche du livret) : numéro côté extérieur à gauche, mention à droite (comme le logo de l'en-tête)
            $this->SetFont(self::FONT, 'B', self::FS_SMALL);
            $this->SetTextColor(...self::DARK);
            $this->Cell(20, 5, (string) $this->PageNo(), 0, 0, 'L');
            $this->SetFont(self::FONT, '', self::FS_SMALL);
            $this->SetTextColor(...self::MID);
            $this->Cell($w - 20, 5, $note, 0, 0, 'R');
        } else {
            $this->SetFont(self::FONT, '', self::FS_SMALL);
            $this->SetTextColor(...self::MID);
            $this->Cell($w - 20, 5, $note, 0, 0, 'L');
            $this->SetFont(self::FONT, 'B', self::FS_SMALL);
            $this->SetTextColor(...self::DARK);
            $this->Cell(20, 5, (string) $this->PageNo(), 0, 0, 'R');
        }
        $this->SetTextColor(0);
    }

    /** Photo en « cover » : remplit la boîte $w × $h (proportions conservées), l'excédent est rogné. */
    /** Photo entière (non recadrée) dans le cadre $w × $h, centrée horizontalement ($align 'C') ou à droite ('R'), en haut. Renvoie la hauteur dessinée. */
    protected function image_contain(array $img, $x, $y, $w, $h, $align = 'C') {
        $info = @getimagesize($img['file']);
        if (!$info || $info[0] < 1 || $info[1] < 1) return 0;
        $ratio = min($w / $info[0], $h / $info[1]);
        $dw = $info[0] * $ratio;
        $dh = $info[1] * $ratio;
        $this->Image($img['file'], $align === 'R' ? $x + $w - $dw : $x + ($w - $dw) / 2, $y, $dw, $dh, $img['type']);
        return $dh;
    }

    /**
     * Photo recadrée pour remplir le cadre. $crop = [x %, y %, zoom] choisi dans l'éditeur (cadre visible, photo déplacée dedans,
     * demande de Cyril 14.12.2026) : x / y = point de la photo aligné sur le même point du cadre (comme background-position en CSS),
     * zoom ≥ 1 agrandit au-delà du simple remplissage. Par défaut : centré, sans zoom.
     */
    protected function image_cover(array $img, $x, $y, $w, $h, array $crop = []) {
        $info = @getimagesize($img['file']);
        if (!$info || $info[0] < 1 || $info[1] < 1) return;
        $fx = max(0, min(100, (float) ($crop[0] ?? 50))) / 100;
        $fy = max(0, min(100, (float) ($crop[1] ?? 50))) / 100;
        $z  = max(1, min(4, (float) ($crop[2] ?? 1)));
        $ratio = max($w / $info[0], $h / $info[1]) * $z;
        $dw = $info[0] * $ratio;
        $dh = $info[1] * $ratio;
        $k  = $this->k;
        $this->_out(sprintf('q %.2F %.2F %.2F %.2F re W n', $x * $k, ($this->h - ($y + $h)) * $k, $w * $k, $h * $k));
        $this->Image($img['file'], $x + ($w - $dw) * $fx, $y + ($h - $dh) * $fy, $dw, $dh, $img['type']);
        $this->_out('Q');
    }

    /** Couverture : photo pleine page (si choisie), logo dans un cadre blanc, deux blocs rouges et cadre de validité, comme le V02. */
    protected function cover($date, $photo_id = 0) {
        $square = $this->square;
        $this->square = false;            // couverture : cadres blancs à coins arrondis (exception à « angles droits partout », Cyril 12.12.2026)
        $this->next_plain = true;
        $this->AddPage();
        // Largeur réellement affichée (photo zoomée pour remplir 216 × 163 mm) : une photo très large dépasse 216 mm, sa copie réduite suit
        $mm = 216;
        $orig = function_exists('get_attached_file') ? get_attached_file((int) $photo_id) : '';
        $info = $orig ? @getimagesize($orig) : false;
        if ($info && $info[1] > 0) $mm = (int) ceil(max(216, 163 * $info[0] / $info[1]));
        $img = $this->photo_file($photo_id, $mm);
        if ($img) {
            try { $e0 = $this->bleed(); $this->image_cover($img, -$e0, -$e0, 210 + 2 * $e0, 297 + 2 * $e0); } catch (\Throwable $e) { /* photo illisible : page sans photo */ }
            if (isset($img['tmp'])) @unlink($img['tmp']);
        }
        // Logo dans un cadre blanc arrondi (lisible sur n'importe quelle photo)
        $this->SetFillColor(255, 255, 255);
        $this->rrect(14, 14, 74, 30, 3.5, 'F');
        $this->drawLogo(18, 18, 66, 22);
        // Blocs rouges à texte blanc
        $this->SetFillColor(...$this->accent);
        $this->SetTextColor(255);
        $y = 176;
        if ($this->clean) {
            // Sobre : « Liste de prix » domine (grand bloc, gras), « Données techniques » dessous en bloc plus petit (décision de Cyril, 11.12.2026)
            foreach ([[$this->t('title'), self::FS_COVER, 'B', 17, 12], [$this->t('cover_1'), self::FS_TITLE, '', 11, 7.8]] as [$line, $fs, $st, $bh, $by]) {
                $txt = $this->cleanStr(mb_strtoupper($line, 'UTF-8'));
                $this->SetFont(self::FONT, $st, $fs);
                $this->Rect(14, $y, $this->GetStringWidth($txt) + 14, $bh, 'F');
                $this->Text(21, $y + $by, $txt);
                $y += $bh + 4;
            }
            $y += 4;
        }
        foreach ($this->clean ? [] : [mb_strtoupper($this->t('cover_1'), 'UTF-8'), mb_strtoupper($this->t('title'), 'UTF-8')] as $line) {
            $txt = $this->cleanStr($line);
            $this->SetFont(self::FONT, '', self::FS_COVER);
            $w = $this->GetStringWidth($txt) + 14;
            $this->Rect(14, $y, $w, 17, 'F');
            $this->Text(21, $y + 12, $txt);
            $y += 21;
        }
        // Cadre blanc : validité des prix
        $v1 = $this->cleanStr(sprintf($this->t('valid'), date('d.m.Y', strtotime($date))));
        $v2 = $this->cleanStr(sprintf($this->t('excl'), $this->currency));
        $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
        $bw = max($this->GetStringWidth($v1), 0) + 12;
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $bw = max($bw, $this->GetStringWidth($v2) + 12);
        $this->SetFillColor(255, 255, 255);
        $this->rrect(14, $y + 4, $bw, $v2 === '' ? 13 : 20, 2.5, 'F');   // sans prix : une seule ligne (« Prix valables dès le … »)
        $this->SetTextColor(...self::DARK);
        $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
        $this->Text(20, $y + 12.5, $v1);
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $this->SetTextColor(...self::MID);
        if ($v2 !== '') $this->Text(20, $y + 19, $v2);
        $this->SetTextColor(0);
        $this->square = $square;
    }

    /** Page de fin : photo (si choisie) en haut, puis logo et coordonnées de l'entreprise (réglages de l'entreprise) sur fond blanc. */
    protected function end_page($photo_id = 0) {
        if ($this->clean) { $this->end_page_clean($photo_id); return; }
        $this->next_plain = true;
        $this->AddPage();
        // Largeur réellement affichée (photo zoomée pour remplir 216 × 163 mm) : une photo très large dépasse 216 mm, sa copie réduite suit
        $mm = 216;
        $orig = function_exists('get_attached_file') ? get_attached_file((int) $photo_id) : '';
        $info = $orig ? @getimagesize($orig) : false;
        if ($info && $info[1] > 0) $mm = (int) ceil(max(216, 163 * $info[0] / $info[1]));
        $img = $this->photo_file($photo_id, $mm);
        if ($img) {
            // Photo entière (proportions conservées, pas de rognage), centrée dans la zone du haut (210 × 190 mm)
            try {
                $d = $this->fit_image($img['file'], 210, 190);
                $this->Image($img['file'], (210 - $d[0]) / 2, (190 - $d[1]) / 2, $d[0], $d[1], $img['type']);
            } catch (\Throwable $e) { /* photo illisible */ }
            if (isset($img['tmp'])) @unlink($img['tmp']);
        }
        $this->SetDrawColor(...$this->accent);
        $this->SetLineWidth(1.2);
        $this->Line(-$this->bleed(), 190, 210 + $this->bleed(), 190);
        $this->SetLineWidth(0.2);
        $this->drawLogo(14, 204, 70, 26);
        $lines = array_filter([
            get_option('wpcb_companyName'),
            get_option('wpcb_companyAdress'),
            trim(get_option('wpcb_companyNIP') . ' ' . get_option('wpcb_companyCity')),
            get_option('wpcb_companyCountry'),
            '',
            get_option('wpcb_companyMail'),
            get_option('wpcb_companyPhone'),
            get_option('wpcb_companyWebsite'),
        ], function ($l) { return $l !== false && $l !== null; });
        $y = 242;
        foreach ($lines as $l) {
            if ($l === '') { $y += 3; continue; }
            $this->SetFont(self::FONT, $y === 242 ? 'B' : '', self::FS_BODY);
            $this->SetTextColor(...self::DARK);
            $this->Text(14, $y, $this->cleanStr((string) $l));
            $y += 5.6;
        }
        $this->SetTextColor(0);
    }

    /** Page de fin sobre : photo entière en haut, filet rouge, logo à gauche, adresse et contacts en deux colonnes. */
    protected function end_page_clean($photo_id = 0) {
        $this->next_plain = true;
        $this->AddPage();
        // Largeur réellement affichée (photo zoomée pour remplir 216 × 163 mm) : une photo très large dépasse 216 mm, sa copie réduite suit
        $mm = 216;
        $orig = function_exists('get_attached_file') ? get_attached_file((int) $photo_id) : '';
        $info = $orig ? @getimagesize($orig) : false;
        if ($info && $info[1] > 0) $mm = (int) ceil(max(216, 163 * $info[0] / $info[1]));
        $img = $this->photo_file($photo_id, $mm);
        if ($img) {
            try {
                // Photo en « cover » : elle remplit toute la zone au-dessus du filet rouge, bord à bord, proportions gardées, l'excédent
                // est rogné (plus de bandes blanches, Cyril 13.12.2026). Imprimeur : elle déborde dans le fond perdu (haut et côtés).
                $e0 = $this->bleed();
                $this->image_cover($img, -$e0, -$e0, 210 + 2 * $e0, 160 + $e0);
            } catch (\Throwable $e) { /* photo illisible */ }
            if (isset($img['tmp'])) @unlink($img['tmp']);
        }
        $this->SetDrawColor(...$this->accent);
        $this->SetLineWidth(1.4);
        $this->Line(-$this->bleed(), 160, 210 + $this->bleed(), 160);
        $this->SetLineWidth(0.2);
        $this->drawLogo(18, 176, 64, 22);
        $this->SetDrawColor(...self::LINE);
        $this->Line(18, 212, 192, 212);
        $name = (string) get_option('wpcb_companyName');
        $addr = array_values(array_filter([
            (string) get_option('wpcb_companyAdress'),
            trim(get_option('wpcb_companyNIP') . ' ' . get_option('wpcb_companyCity')),
            (string) get_option('wpcb_companyCountry'),
        ], function ($l) { return trim((string) $l) !== ''; }));
        $contact = array_values(array_filter([(string) get_option('wpcb_companyMail'), (string) get_option('wpcb_companyPhone'), (string) get_option('wpcb_companyWebsite')], function ($l) { return trim($l) !== ''; }));
        $y = 224;
        $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
        $this->SetTextColor(...self::DARK);
        if ($name !== '') { $this->Text(18, $y, $this->cleanStr($name)); $y += 6.5; }
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $this->SetTextColor(...self::MID);
        foreach ($addr as $l) { $this->Text(18, $y, $this->cleanStr($l)); $y += 5.6; }
        $y = 224;
        $this->SetTextColor(...self::DARK);
        foreach ($contact as $l) { $this->Text(112, $y, $this->cleanStr($l)); $y += 5.6; }
        $this->SetTextColor(0);
    }

    /** Sur-titre sobre d'une section : petites capitales grises + court filet rouge dessous. */
    protected function section_eyebrow($text) {
        $this->SetFont(self::FONT, 'B', self::FS_SMALL);
        $this->SetTextColor(...self::MID);
        $this->Cell(0, 5, $this->cleanStr(mb_strtoupper($text, 'UTF-8')), 0, 1, 'L');
        $this->SetDrawColor(...$this->accent);
        $this->SetLineWidth(0.7);
        $this->Line($this->lMargin, $this->GetY() + 0.5, $this->lMargin + 12, $this->GetY() + 0.5);
        $this->SetLineWidth(0.2);
        $this->SetDrawColor(...self::LINE);
        $this->Ln(4);
    }

    // ------------------------------------------------------------------ Pages construites (gabarits à remplir)

    /** Aperçu : un PDF ne contenant que ces pages construites (avec en-tête et pied de page), langue et présentation au choix. */
    public static function preview_built(array $pages, $lang, $layout = 'classic') {
        $lang = isset(self::STRINGS[$lang]) ? $lang : 'fr';
        $pdf = new self('P', 'sales');
        $pdf->clean = $layout === 'clean';
        $pdf->built = ['front' => $pages];
        $pdf->setup($lang, date('Y-m-d'));
        $pdf->use_logo(0);
        $pdf->render_built('front');
        return $pdf;
    }

    /** Pages construites d'une position (2e / 3e de couverture : sans en-tête ni pied de page). */
    public function render_built($pos) {
        foreach ($this->built[$pos] ?? [] as $p) {
            $plain = in_array($pos, ['inside_front', 'inside_back'], true) || ($p['tpl'] ?? '') === 'banner';
            if ($plain) $this->next_plain = true;
            $this->AddPage();
            $tpl = (string) ($p['tpl'] ?? '');
            if ($tpl === 'banner') $this->built_banner($p);
            elseif ($tpl === 'tiles') $this->built_tiles($p, $plain);
            else $this->built_text_image($p, $plain);
            $this->SetTextColor(0);
            $this->SetDrawColor(...self::LINE);
        }
    }

    /** Variables des textes : {date}, {company}, {mail}, {phone}, {web}, {currency}. */
    protected function built_vars($s) {
        return strtr((string) $s, [
            '{date}' => $this->valid_date, '{company}' => (string) get_option('wpcb_companyName'), '{mail}' => (string) get_option('wpcb_companyMail'),
            '{phone}' => (string) get_option('wpcb_companyPhone'), '{web}' => (string) get_option('wpcb_companyWebsite'), '{currency}' => $this->currency,
        ]);
    }

    /**
     * Dessine un texte multiligne à partir de ($x, $y) ; s'arrête au bas de la zone ($ymax). Retourne le y après le texte.
     * Une puce n'est dessinée que sur la 1re ligne de son élément ; les lignes suivantes sont décalées.
     */
    protected function draw_wrapped($text, $x, $y, $w, $lh, $ymax, array $color) {
        $lines = [];
        $in_bullet = false;
        foreach (preg_split('/\r\n|\r|\n/', trim($this->built_vars($text))) as $raw) {
            $raw = trim($raw);
            if ($raw === '') { $lines[] = ['gap' => true]; continue; }
            $bullet = strpos($raw, '- ') === 0;
            if ($bullet) $raw = substr($raw, 2);
            $avail = $bullet ? $w - 5 : $w;
            foreach ($this->wrap_words($this->cleanStr($raw), $avail) as $k => $l) $lines[] = ['t' => $l, 'b' => $bullet, 'dot' => $bullet && $k === 0];
        }
        $this->SetTextColor(...$color);
        foreach ($lines as $l) {
            if (!empty($l['gap'])) { $y += $lh * 0.6; continue; }
            if ($y + $lh > $ymax) break;                       // le texte qui ne tient pas est coupé
            if ($l['b']) {
                if ($l['dot']) { $this->SetFillColor(...($color === [255, 255, 255] ? $color : $this->accent));   // puce blanche sur le bandeau rouge
                $this->Rect($x + 0.4, $y + $lh / 2 - 0.9, 1.6, 1.6, 'F'); }
                $this->Text($x + 5, $y + $lh * 0.72, $l['t']);
            } else {
                $this->Text($x, $y + $lh * 0.72, $l['t']);
            }
            $y += $lh;
        }
        return $y;
    }

    /** Hauteur (mm) qu'un texte occuperait (mêmes règles que draw_wrapped), pour dimensionner les tuiles. */
    protected function wrapped_height($text, $w, $lh) {
        $h = 0;
        foreach (preg_split('/\r\n|\r|\n/', trim($this->built_vars($text))) as $raw) {
            $raw = trim($raw);
            if ($raw === '') { $h += $lh * 0.6; continue; }
            $bullet = strpos($raw, '- ') === 0;
            if ($bullet) $raw = substr($raw, 2);
            $avail = $bullet ? $w - 5 : $w;
            $h += count($this->wrap_words($this->cleanStr($raw), $avail)) * $lh;
        }
        return $h;
    }

    /** Titre de page construite : petit filet rouge puis titre en gras ; retourne le y après. */
    protected function built_title($title, $x, $y, $w, $size = self::FS_TITLE) {
        $title = $this->cleanStr($this->built_vars($title));
        if ($title === '') return $y;
        $this->SetDrawColor(...$this->accent);
        $this->SetLineWidth(0.9);
        $this->Line($x, $y, $x + 12, $y);
        $this->SetLineWidth(0.2);
        $this->SetFont(self::FONT, 'B', $size);
        $this->SetTextColor(...self::DARK);
        $y += 4;
        foreach ($this->wrap_plain($title, $w) as $l) {
            $this->Text($x, $y + $size * 0.3528 * 0.85, $l);
            $y += $size * 0.3528 * 1.2;
        }
        return $y + 3;
    }

    /**
     * Coupe un titre simple (sans puces) à la largeur $w pour la police courante. Un mot plus large que $w (mots composés allemands,
     * « SPEICHERDIMENSIONIERUNG ») est coupé à la syllabe avec un trait d'union ; la taille de police ne change jamais (tailles fixes,
     * décision de Cyril : pas de réduction, 13.12.2026).
     */
    protected function wrap_plain($text, $w) {
        return $this->wrap_words($text, $w);
    }

    /** Une seule ligne (titre de cadre) : taille fixe ; un texte plus large que $w est raccourci pour ne pas sortir du cadre. */
    protected function one_line($text, $w) {
        $text = (string) $text;
        while ($text !== '' && $this->GetStringWidth($text) > $w) $text = substr($text, 0, -1);
        return $text;
    }

    /** Lignes d'un paragraphe à la largeur $avail ; un mot trop large est coupé (split_word), la suite passe à la ligne. */
    protected function wrap_words($text, $avail) {
        $lines = [];
        $cur = '';
        foreach (explode(' ', (string) $text) as $word) {
            $pieces = $this->split_word($word, $avail);
            $last = count($pieces) - 1;
            foreach ($pieces as $k => $piece) {
                $try = $cur === '' ? $piece : $cur . ' ' . $piece;
                if ($cur !== '' && $this->GetStringWidth($try) > $avail) { $lines[] = $cur; $cur = $piece; } else $cur = $try;
                if ($k < $last) { $lines[] = $cur; $cur = ''; }
            }
        }
        if ($cur !== '') $lines[] = $cur;
        return $lines;
    }

    /**
     * Positions de coupe possibles d'un mot (windows-1252), de la plus à droite à la plus à gauche, au moins 3 lettres de chaque côté et une
     * voyelle de chaque côté. Règle simple de l'allemand : la coupe passe avant la consonne qui précède une voyelle ; les groupes « ch », « ck »,
     * « ph », « th », « sch » et les attaques « pl, pr, bl, br, kl, kr, gl, gr, fl, fr, dr, tr, st, sp » passent ensemble à la ligne.
     */
    public static function syllable_breaks($word) {
        $v = "aeiouyAEIOUY\xE4\xF6\xFC\xC4\xD6\xDC\xE9\xE8\xEA\xC9\xC8\xCA\xE0\xC0\xEE\xCE\xF4\xD4\xFB\xDB";
        $is_v = function ($c) use ($v) { return $c !== '' && strpos($v, $c) !== false; };
        $is_l = function ($c) { return $c !== '' && (ctype_alpha($c) || ord($c) >= 0xC0); };
        $groups = ['ch', 'ck', 'ph', 'th', 'pl', 'pr', 'bl', 'br', 'kl', 'kr', 'gl', 'gr', 'fl', 'fr', 'dr', 'tr', 'st', 'sp'];
        $len = strlen($word);
        $out = [];
        for ($i = $len - 2; $i >= 1; $i--) {
            $c = $word[$i];
            if (!$is_l($c) || $is_v($c) || !$is_v($word[$i + 1] ?? '')) continue;      // consonne suivie d'une voyelle
            $start = $i;
            if ($start >= 1 && $is_l($word[$start - 1]) && !$is_v($word[$start - 1]) && in_array(strtolower($word[$start - 1] . $word[$start]), $groups, true)) $start--;
            if ($start >= 1 && strtolower(substr($word, $start - 1, 3)) === 'sch') $start--;
            if ($start < 3 || $len - $start < 3) continue;
            $left = substr($word, 0, $start);
            if (!preg_match('/[' . preg_quote($v, '/') . ']/', $left) || !$is_l($word[$start - 1])) continue;
            $out[] = $start;
        }
        $out = array_values(array_unique($out));
        rsort($out);
        return $out;
    }

    /** Mots coupés faute de place (contrôle des pages, tests) : [mot, …]. */
    public static $split_words = [];

    /**
     * Mot plus large que $avail : coupé en morceaux qui tiennent, d'abord sur un trait d'union existant, sinon avec un « - » ajouté
     * (au moins 3 lettres de chaque côté quand c'est possible). Texte déjà en windows-1252 (un octet par lettre).
     */
    protected function split_word($word, $avail) {
        if ($word === '' || $avail <= 0 || $this->GetStringWidth($word) <= $avail) return [$word];
        self::$split_words[] = $word;
        $out = [];
        while ($word !== '' && $this->GetStringWidth($word) > $avail) {
            $len = strlen($word);
            $cut = 0;
            for ($i = $len - 2; $i > 0; $i--) {
                if ($word[$i] === '-' && $this->GetStringWidth(substr($word, 0, $i + 1)) <= $avail) { $cut = $i + 1; break; }
            }
            if ($cut) { $out[] = substr($word, 0, $cut); $word = substr($word, $cut); continue; }
            // Coupe « à la syllabe » la plus à droite qui tient (règle simple de l'allemand : avant la consonne qui précède une voyelle,
            // « ch », « ck », « sch », « ph » restent ensemble) : SPEICHERDIMENSIO-NIERUNG plutôt que SPEICHERDIMENSIONIER-UNG
            $n = 0;
            foreach (self::syllable_breaks($word) as $i) {
                if ($this->GetStringWidth(substr($word, 0, $i) . '-') <= $avail) { $n = $i; break; }
            }
            if ($n) { $out[] = substr($word, 0, $n) . '-'; $word = substr($word, $n); continue; }
            $n = $len - 3;
            while ($n > 3 && $this->GetStringWidth(substr($word, 0, $n) . '-') > $avail) $n--;
            if ($this->GetStringWidth(substr($word, 0, $n) . '-') > $avail) {   // place minuscule : lettre par lettre
                $n = 1;
                while ($n < $len - 1 && $this->GetStringWidth(substr($word, 0, $n + 1) . '-') <= $avail) $n++;
            }
            $out[] = substr($word, 0, $n) . '-';
            $word = substr($word, $n);
        }
        if ($word !== '') $out[] = $word;
        return $out;
    }

    protected function built_text_image(array $p, $plain) {
        $x = $this->lMargin;
        $top = $plain ? 28 : 36;
        $w = $this->usable_width();
        $bottom = $plain ? 282 : $this->PageBreakTrigger;
        $img = $this->photo_file($p['img'] ?? 0, 70);
        $img_w = 0;
        if ($img) {
            try {
                $d = $this->fit_image($img['file'], 72, 110);
                $ix = $x + $w - $d[0];
                $this->Image($img['file'], $ix, $top, $d[0], $d[1], $img['type']);
                $img_w = $d[0] + 8;
            } catch (\Throwable $e) { /* image illisible : page sans image */ }
        }
        $tw = $w - $img_w;
        $y = $this->built_title($p['title'] ?? '', $x, $top, $tw);
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $this->draw_wrapped($p['text'] ?? '', $x, $y + 1, $tw, 5.6, $bottom, self::DARK);
    }

    protected function built_tiles(array $p, $plain) {
        $x = $this->lMargin;
        $top = $plain ? 28 : 36;
        $w = $this->usable_width();
        $bottom = $plain ? 282 : $this->PageBreakTrigger;
        $y = $this->built_title($p['title'] ?? '', $x, $top, $w);
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $y = $this->draw_wrapped($p['text'] ?? '', $x, $y + 1, $w, 5.6, $bottom, self::MID) + 8;
        $gap = 6;
        $tw = ($w - 2 * $gap) / 3;
        $tiles = [];
        for ($i = 1; $i <= 3; $i++) {
            $t = (string) ($p['t' . $i . '_title'] ?? '');
            $b = (string) ($p['t' . $i . '_text'] ?? '');
            if ($t !== '' || $b !== '') $tiles[] = [$t, $b];
        }
        if (!$tiles) return;
        // Hauteur commune : la plus grande tuile
        $h = 0;
        foreach ($tiles as [$t, $b]) {
            $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
            $th = count($this->wrap_plain($this->cleanStr($this->built_vars($t)), $tw - 12)) * 5.6;
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $h = max($h, 18 + $th + 3 + $this->wrapped_height($b, $tw - 12, 5) + 8);
        }
        $h = min($h, $bottom - $y);
        foreach ($tiles as $i => [$t, $b]) {
            $tx = $x + $i * ($tw + $gap);
            $this->SetFillColor(...self::HEAD);
            $this->SetDrawColor(...self::FRAME);
            $this->SetLineWidth(0.5);
            $this->rrect($tx, $y, $tw, $h, 3, 'FD');
            $this->SetLineWidth(0.2);
            $this->SetFillColor(...$this->accent);
            $this->rrect($tx + 6, $y + 6, 10, 7, 1.6, 'F');
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetTextColor(255);
            $this->Text($tx + 6 + (10 - $this->GetStringWidth(sprintf('%02d', $i + 1))) / 2, $y + 11, sprintf('%02d', $i + 1));
            $ty = $y + 20;
            $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
            $this->SetTextColor(...self::DARK);
            foreach ($this->wrap_plain($this->cleanStr($this->built_vars($t)), $tw - 12) as $l) { $this->Text($tx + 6, $ty + 4, $l); $ty += 5.6; }
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $this->draw_wrapped($b, $tx + 6, $ty + 3, $tw - 12, 5, $y + $h - 4, self::MID);
        }
        $this->SetDrawColor(...self::LINE);
    }

    protected function built_banner(array $p) {
        $this->SetFillColor(...$this->accent);
        $e0 = $this->bleed();
        $this->Rect(-$e0, -$e0, 210 + 2 * $e0, 297 + 2 * $e0, 'F');
        $x = 22;
        $w = 166;
        $title = $this->cleanStr($this->built_vars($p['title'] ?? ''));
        $y = 92;
        $this->SetFont(self::FONT, 'B', self::FS_COVER);
        $this->SetTextColor(255);
        foreach ($this->wrap_plain($title, $w) as $l) { $this->Text($x, $y, $l); $y += 15; }
        $this->SetDrawColor(255, 255, 255);
        $this->SetLineWidth(1.2);
        $this->Line($x, $y - 5, $x + 18, $y - 5);
        $this->SetLineWidth(0.2);
        $this->SetFont(self::FONT, '', self::FS_SUBTITLE);
        $this->draw_wrapped($p['text'] ?? '', $x, $y + 4, $w, 7, 270, [255, 255, 255]);
    }

    /** Points de conduite (rectangles gris) entre $x1 et $x2 à la hauteur $y. */
    protected function dots($x1, $x2, $y) {
        $this->SetFillColor(175, 178, 186);
        for ($x = $x1; $x < $x2 - 0.4; $x += 1.25) $this->Rect($x, $y, 0.3, 0.3, 'F');
    }

    /** Sommaire : rubriques (matériaux) en gris (pointillés en classique, filet en sobre), chapitres avec pointillés et numéro de page ; $pages = clé de chapitre => numéro de page (vide à la 1re passe). */
    protected function toc(array $data, array $pages) {
        $this->AddPage();
        $this->SetFont(self::FONT, 'B', self::FS_TITLE);
        $this->SetTextColor(...self::DARK);
        $this->Cell(0, 11, $this->cleanStr($this->t('toc')), 0, 1, 'L');
        if ($this->clean) {
            $this->SetDrawColor(...$this->accent);
            $this->SetLineWidth(0.8);
            $this->Line($this->lMargin, $this->GetY() + 1.5, $this->lMargin + 14, $this->GetY() + 1.5);
            $this->SetLineWidth(0.2);
            $this->SetDrawColor(...self::LINE);
            $this->Ln(4);
        }
        $this->Ln(5);
        $w  = $this->usable_width();
        $x0 = $this->lMargin;
        $pw = 12;                                                    // largeur réservée au numéro de page
        foreach ($data['groups'] as $gi => $g) {
            $visible = array_filter($g['chapters'], function ($c) { return !isset($c['in_toc']) || $c['in_toc']; });   // chapitres décochés « sommaire » : pas de ligne
            if (!$visible) continue;
            if ($this->GetY() + 24 > $this->PageBreakTrigger) { $this->AddPage(); $this->SetY(33); }
            if ($g['material'] !== 'family' && $this->clean) {
                // Sobre : rubrique en petites capitales grises, filet fin jusqu'à la marge, pas de pointillés
                $this->SetFont(self::FONT, 'B', self::FS_SMALL);
                $this->SetTextColor(...self::MID);
                $label = $this->cleanStr(mb_strtoupper($this->material_name($g['material']), 'UTF-8'));
                $y = $this->GetY();
                $this->Cell($this->GetStringWidth($label) + 1, 6, $label, 0, 0, 'L');
                $this->SetDrawColor(225, 227, 231);
                $this->Line($x0 + $this->GetStringWidth($label) + 4, $y + 3, $x0 + $w, $y + 3);
                $this->SetDrawColor(...self::LINE);
                $this->SetY($y + 9);
            } elseif ($g['material'] !== 'family') {                // les familles n'ont pas de titre de matériau
                $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
                $this->SetTextColor(175, 178, 186);
                $label = $this->cleanStr(mb_strtoupper($this->material_name($g['material']), 'UTF-8'));
                $y = $this->GetY();
                $this->Cell($this->GetStringWidth($label) + 1, 8, $label, 0, 0, 'L');
                $this->dots($x0 + $this->GetStringWidth($label) + 3, $x0 + $w, $y + 6);
                $this->SetY($y + 10);
            }
            $visible = array_values($visible);
            // Interlignes serrés pour que le sommaire tienne sur une page (Cyril, 11.12.2026) : chapitre 6.4 mm précédé de 2.2 mm d'air, sous-chapitre 5.2 mm.
            // Police inchangée.
            $rh_main = 6.4;
            $rh_sub  = 5.2;
            $gap     = 2.2;
            foreach ($visible as $vi => $ch) {
                $sub = !empty($ch['parent']);                     // sous-famille : décalée et plus petite sous son type parent
                if (!$sub && $vi > 0) $this->SetY($this->GetY() + $gap);
                // Un type parent et ses sous-familles restent ensemble : s'ils ne tiennent pas sur la page, tout le bloc passe à la suivante (Cyril, 11.12.2026)
                $need = $sub ? $rh_sub : $rh_main;
                if (!$sub) {
                    for ($j = $vi + 1; isset($visible[$j]) && (int) ($visible[$j]['parent'] ?? 0) === (int) $ch['id']; $j++) $need += $rh_sub;
                }
                if ($this->GetY() + $need > $this->PageBreakTrigger && ($this->GetY() > 34 || $this->GetY() + $rh_main > $this->PageBreakTrigger)) { $this->AddPage(); $this->SetY(33); }   // bloc plus haut qu'une page : pas de page vide
                $rh = $sub ? $rh_sub : $rh_main;
                $ind = $sub ? 7 : 0;
                $this->SetFont(self::FONT, $this->clean ? ($sub ? '' : 'B') : 'B', self::FS_BODY);
                $this->SetTextColor($sub ? 90 : 0);
                $key = $gi . '-' . $ch['id'];
                $this->links[$key] = $this->AddLink();           // lien interne vers la page du chapitre (fixé dans chapter())
                $name = $this->cleanStr($ch['name']);
                $nw   = $this->GetStringWidth($name);
                $y    = $this->GetY();
                $this->SetX($x0 + $ind);
                $this->Cell($nw + 1, $rh, $name, 0, 0, 'L', false, $this->links[$key]);
                $num = isset($pages[$key]) ? (string) $pages[$key] : '';
                // Pointillés entre le nom et le numéro (sobre : ils s'arrêtent juste avant le numéro, aligné à droite)
                $dots_end = $this->clean ? $x0 + $w - max(4, $this->GetStringWidth($num)) - 2 : $x0 + $w - $pw - 1;
                $this->dots($x0 + $ind + $nw + 3, $dots_end, $y + $rh / 2 + 1.7);   // sur la ligne de base du texte centré
                $this->SetXY($x0 + $w - $pw, $y);
                $this->Cell($pw, $rh, $num, 0, 1, 'R', false, $this->links[$key]);
                $this->SetY($y + $rh);
            }
            $this->Ln(4);
        }
        $this->toc_annexes($pages);
        $this->toc_contact_block();
        $this->SetTextColor(0);
    }

    /** Annexes en fin de livret présentes dans cette liste (fixé avant la 1re passe, pour que les deux passes aient le même sommaire). */
    public $has_offer_form = false;
    public $has_cgv = false;

    /** Page d'une annexe (« x-guide », « x-offer », « x-cgv ») pour le sommaire, avec son lien. */
    protected function mark_annex($key, $page) {
        $this->chapter_pages[$key] = $page;
        if (isset($this->links[$key])) $this->SetLink($this->links[$key], 0, $page);
    }

    /**
     * Sommaire, après les chapitres (relecture 14.12.2026, C10) : guide de choix, formulaire de demande d'offre et conditions générales,
     * sous une rubrique « Annexes », avec leur numéro de page et un lien. Sobre seulement.
     */
    protected function toc_annexes(array $pages) {
        if (!$this->clean) return;
        $names = $this->lang === 'de'
            ? ['x-guide' => 'Auswahlhilfe', 'x-offer' => 'Offertanfrage', 'x-cgv' => 'Allgemeine Geschäftsbedingungen', 'title' => 'Anhang']
            : ['x-guide' => 'Guide de choix', 'x-offer' => 'Demande d\'offre', 'x-cgv' => 'Conditions générales', 'title' => 'Annexes'];
        $items = [];
        if (!empty(self::STRINGS[$this->lang]['guide'])) $items[] = 'x-guide';
        if ($this->has_offer_form) $items[] = 'x-offer';
        if ($this->has_cgv) $items[] = 'x-cgv';
        if (!$items) return;
        $w  = $this->usable_width();
        $x0 = $this->lMargin;
        $rh = 6.4;
        if ($this->GetY() + 9 + $rh * count($items) > $this->PageBreakTrigger) { $this->AddPage(); $this->SetY(33); }
        $this->SetFont(self::FONT, 'B', self::FS_SMALL);
        $this->SetTextColor(...self::MID);
        $label = $this->cleanStr(mb_strtoupper($names['title'], 'UTF-8'));
        $y = $this->GetY();
        $this->Cell($this->GetStringWidth($label) + 1, 6, $label, 0, 0, 'L');
        $this->SetDrawColor(225, 227, 231);
        $this->Line($x0 + $this->GetStringWidth($label) + 4, $y + 3, $x0 + $w, $y + 3);
        $this->SetDrawColor(...self::LINE);
        $this->SetY($y + 9);
        foreach ($items as $key) {
            $this->SetFont(self::FONT, 'B', self::FS_BODY);
            $this->SetTextColor(0);
            $this->links[$key] = $this->AddLink();
            $name = $this->cleanStr($names[$key]);
            $nw   = $this->GetStringWidth($name);
            $y    = $this->GetY();
            $num  = isset($pages[$key]) ? (string) $pages[$key] : '';
            $this->SetX($x0);
            $this->Cell($nw + 1, $rh, $name, 0, 0, 'L', false, $this->links[$key]);
            $this->dots($x0 + $nw + 3, $x0 + $w - max(4, $this->GetStringWidth($num)) - 2, $y + $rh / 2 + 1.7);
            $this->SetXY($x0 + $w - 12, $y);
            $this->Cell(12, $rh, $num, 0, 1, 'R', false, $this->links[$key]);
            $this->SetY($y + $rh);
        }
        $this->Ln(4);
    }

    /**
     * Bloc de contact en bas du sommaire (demande d'offre rapide en QR code, support, configurateur) : seulement s'il reste assez de place sur la page,
     * sans quoi il est omis (jamais de page supplémentaire). Le QR code n'est dessiné que si un lien est réglé.
     */
    protected function toc_contact_block() {
        $h    = 40;
        $x    = $this->lMargin;
        $w    = $this->usable_width();
        $y    = $this->PageBreakTrigger - $h - 2;
        if ($this->GetY() + 4 > $y) return;                 // pas assez de place sous le sommaire
        $quote = trim((string) ($this->links_info['quote'] ?? ''));
        $conf  = trim((string) ($this->links_info['configurator'] ?? ''));
        $mail  = trim((string) get_option('wpcb_companyMail'));
        $tel   = trim((string) get_option('wpcb_companyPhone'));
        $web   = trim((string) get_option('wpcb_companyWebsite'));
        $support = array_values(array_filter([$mail, $tel, $web], function ($v) { return $v !== ''; }));
        if ($quote === '' && !$support && $conf === '') return;

        // Cadre extérieur
        $this->SetFillColor(...self::HEAD);
        $this->SetDrawColor(...self::FRAME);
        $this->SetLineWidth(0.4);
        $this->rrect($x, $y, $w, $h, 4, 'FD');
        $this->SetLineWidth(0.2);

        $card_w = 46;
        $gap    = 5;
        $cards  = ($support ? 1 : 0) + ($conf !== '' ? 1 : 0);
        $cx     = $x + $w - 5 - $cards * $card_w - max(0, $cards - 1) * $gap;

        // Demande d'offre rapide + QR code
        if ($quote !== '') {
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetTextColor(...$this->accent);
            $this->Text($x + 7, $y + 9, $this->cleanStr($this->t('quick_offer')));
            $this->drawQr($quote, $x + 9, $y + 12, 26);
        }

        $card = function ($cx, $title) use ($y, $h, $card_w) {
            $this->SetFillColor(255, 255, 255);
            $this->SetDrawColor(...self::FRAME);
            $this->rrect($cx, $y + 5, $card_w, $h - 10, 3, 'FD');
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetTextColor(...self::TAB);
            $this->Text($cx + 3, $y + 12, $this->cleanStr($title));
        };
        if ($support) {
            $card($cx, $this->t('support'));
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetTextColor(...self::DARK);
            $ty = $y + 21;
            foreach ($support as $line) { $this->Text($cx + 3, $ty, $this->cleanStr($line)); $ty += 4.6; }
            $cx += $card_w + $gap;
        }
        if ($conf !== '') {
            $card($cx, $this->t('configurator'));
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetTextColor(...self::DARK);
            $this->Text($cx + 3, $y + 26, $this->cleanStr($conf));
            $this->SetDrawColor(...$this->accent);
            $this->SetLineWidth(0.8);
            $this->Line($cx + 3, $y + 31, $cx + $card_w - 3, $y + 31);
            $this->SetLineWidth(0.2);
        }
        $this->SetDrawColor(...self::LINE);
    }

    protected $pending_keys = [];         // chapitres sans page (type parent vide « à la suite ») : ils pointent vers la page du chapitre suivant

    protected function resolve_pending() {
        foreach ($this->pending_keys as $k) {
            $this->chapter_pages[$k] = $this->PageNo();
            if (isset($this->links[$k])) $this->SetLink($this->links[$k], 0, $this->PageNo());
        }
        $this->pending_keys = [];
    }

    protected function chapter($key, array $group, array $ch) {
        $this->chapter_names[(int) ($ch['id'] ?? 0)] = (string) $ch['name'];
        $cont = !empty($ch['continuous']);
        // Type parent sans article, sans données techniques ni accessoires, coché « à la suite » : pas de page à lui ; le sommaire renvoie à la page suivante
        if ($cont && empty($ch['rows']) && empty($ch['tech']) && empty($ch['accessories']) && empty($ch['capacity']) && empty($ch['pages_before']) && empty($ch['pages_after'])) {
            $this->pending_keys[] = $key;
            return;
        }
        // Chapitre « à la suite » (petits chapitres : corps de chauffe, accessoires, divers) : il reste sur la page du chapitre précédent
        // s'il est « à la suite » lui aussi et qu'il reste de la place (60 mm au moins, et tout le titre + tableau de prix) ; sinon nouvelle page, sans
        // règle de la page paire. Un tableau qui tiendrait sur une page n'est ainsi plus coupé (ex. accumulateur 6 bar après le 4 bar, 11.12.2026).
        // Il doit aussi appartenir au même type parent que le chapitre précédent (ou être sans parent comme lui) : les corps de chauffe (autre parent)
        // ne démarrent pas sur la page de l'accumulateur 6 bar (11.12.2026).
        $family = (int) ($ch['parent'] ?? 0);
        // Changement de type parent : les accessoires et données techniques en attente de la suite précédente (PF 4 / 6 bar) sont imprimés
        // avant, pour rester à côté de leurs tableaux de prix (Cyril, 12.12.2026)
        if ($this->pending_tech && $family !== $this->prev_family) $this->flush_tech();
        if ($cont && $this->prev_continuous && $family === $this->prev_family && $this->PageNo() > 0 && $this->PageBreakTrigger - $this->GetY() >= max(60, $this->continuous_height($ch))) {
            $this->Ln(6);
            $this->running_title = (string) $ch['name'];     // pour les pages suivantes (l'en-tête de cette page est déjà écrit)
            $this->chapter_pages[$key] = $this->PageNo();
            if (isset($this->links[$key])) $this->SetLink($this->links[$key], $this->GetY(), $this->PageNo());
            $this->resolve_pending();
            $this->SetX($this->lMargin);
            $this->chapter_title($ch['name'], '', $this->usable_width());
            if ($ch['description'] !== '') {
                $this->SetFont(self::FONT, '', self::FS_BODY);
                $this->SetTextColor(...self::MID);
                $this->MultiCell(0, 4.8, $this->cleanStr($ch['description']), 0, 'L');
                $this->Ln(2);
            }
            $this->SetX($this->lMargin);
            $this->SetTextColor(0);
            $this->chapter_body($ch, true, true);
            $this->prev_continuous = true;
            return;
        }
        // Article principal (chapitre avec données techniques) coché « à la suite » qui ouvre une nouvelle suite (premier de son type parent,
        // ex. accumulateur PF 4 bar) : mêmes règles qu'un chapitre normal, page paire et données techniques en attente imprimées avant
        // (décision de Cyril, 11.12.2026). Le 6 bar (même parent, nouvelle page faute de place) et les corps de chauffe (sans données techniques) n'y sont pas soumis.
        $main = !$cont || (!empty($ch['tech']) && !($this->prev_continuous && $family === $this->prev_family));
        $this->prev_family = $family;
        if ($main) $this->flush_tech();       // un chapitre principal ferme la suite : on imprime les données techniques en attente (page pleine : la suite continue sur la page suivante)
        $this->prev_continuous = $cont;
        // Un chapitre principal commence sur une page paire (recto-verso) : si la prochaine page est impaire, on insère une page de notes
        // Exception (décision de Cyril, 12.12.2026) : un chapitre sans article ni données techniques (réservoirs sur mesure : tableau de capacités
        // et pages de présentation) n'est pas tenu à la page paire.
        $free = empty($ch['rows']) && empty($ch['tech']) && (!empty($ch['capacity']) || !empty($ch['pages_before']) || !empty($ch['pages_after']));
        // Règle désactivable par la case « Chapters on even pages » de la page de contrôle (Cyril, 13.12.2026)
        if ($this->even_chapters && $main && !$free && ($this->PageNo() + 1) % 2 === 1) $this->notes_page();
        $this->running_title = (string) $ch['name'];
        // Nouvelle famille (type parent, ou chapitre sans parent) : numéro suivant, bandeau d'ouverture sur sa première page (décision de Cyril, 12.12.2026)
        $fam_key = (int) ($ch['parent'] ?? 0) ?: (int) ($ch['id'] ?? 0);
        $opens_family = $this->clean && $fam_key !== $this->family_key;
        if ($opens_family) {
            $this->family_key  = $fam_key;
            $this->family_no++;
            $this->family_name = (int) ($ch['parent'] ?? 0) ? ($this->chapter_names[(int) $ch['parent']] ?? (string) $ch['name']) : (string) $ch['name'];
        }
        $this->AddPage();
        if ($opens_family) $this->family_band();
        $this->chapter_pages[$key] = $this->PageNo();
        if (isset($this->links[$key])) $this->SetLink($this->links[$key], 0, $this->PageNo());
        $this->resolve_pending();
        // Pages de présentation « avant » (blocs empilés) : elles ouvrent le chapitre, le sommaire y renvoie ; le contenu suit sur une nouvelle page
        if (!empty($ch['pages_before'])) {
            $this->render_chapter_pages($ch['pages_before'], true);
            $this->AddPage();
        }
        // Chapitre d'une famille : matériau propre au type (le type parent n'en a pas : ni onglet ni pastille).
        // Hors famille : matériau du type s'il est connu, sinon celui de la rubrique (un type V2A est rangé sous Inox mais affiche « Inox 304 »)
        $own = (string) ($ch['material'] ?? '');
        $mat = $group['material'] === 'family' ? $own : ($own !== '' ? $own : $group['material']);
        if ($this->clean && ($group['material'] !== 'family' || $mat !== '')) {
            // Présentation sobre : matériau en petites capitales grises, court filet rouge, pas d'onglet ni de pastille
            $this->SetFont(self::FONT, 'B', self::FS_SMALL);
            $this->SetTextColor(...self::MID);
            $this->Cell(0, 5, $this->cleanStr(mb_strtoupper($this->material_name($mat), 'UTF-8')), 0, 1, 'L');
            $this->SetDrawColor(...$this->accent);
            $this->SetLineWidth(0.7);
            $this->Line($this->lMargin, $this->GetY() + 0.5, $this->lMargin + 12, $this->GetY() + 0.5);
            $this->SetLineWidth(0.2);
            $this->SetDrawColor(...self::LINE);
            $this->Ln(4);
        } elseif ($group['material'] !== 'family' || $mat !== '') {
            $this->side_tab($this->material_name($mat));
            // Pastille arrondie du matériau
            $this->SetFillColor(...$this->accent);
            $this->SetTextColor(255);
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $label = $this->cleanStr(mb_strtoupper($this->material_name($mat), 'UTF-8'));
            $pw = $this->GetStringWidth($label) + 9;
            $this->rrect($this->lMargin, $this->GetY(), $pw, 6, 3, 'F');
            $this->Cell($pw, 6, $label, 0, 1, 'C');
            $this->Ln(2);
        }

        // Photo du type (médiathèque) dans un cadre arrondi avec ombre, à droite du titre et de la description
        // Chapitre « à la suite » : la photo est à gauche du tableau, sauf pour un article avec données techniques (accumulateurs PF 4 / 6 bar) :
        // grande photo à droite du titre comme les autres articles (décision de Cyril, 11.12.2026)
        $side  = $cont && empty($ch['tech']);
        $photo = $side ? null : $this->photo_file($ch['image_id'] ?? 0, 53);
        $top   = $this->GetY();
        $text_w = 0;                       // 0 = jusqu'à la marge droite
        $bottom = $top;
        if ($photo) {
            $box = 48;
            $dims = $this->fit_image($photo['file'], $box, $box);
            $fw = $dims[0] + 5;
            $fh = $dims[1] + 5;
            $fx = $this->lMargin + $this->usable_width() - $fw - 1.2;
            try {
                $this->photo_frame($fx, $top, $fw, $fh);
                $this->Image($photo['file'], $fx + 2.5, $top + 2.5, $dims[0], $dims[1], $photo['type']);   // le type est donné : un fichier temporaire n'a pas d'extension
                $bottom = $top + $fh + 4;
                $text_w = $this->usable_width() - $fw - 7;
            } catch (Exception $e) {
                // image illisible : le chapitre s'imprime sans photo
            }
        }
        // Tableau des capacités (sur mesure) : pas de fourchette de volumes à côté du titre, d'autres dimensions sont possibles (Cyril, 12.12.2026)
        $this->chapter_title($ch['name'], !empty($ch['capacity']) ? '' : $this->volume_range($ch['tech'] ?? []), $text_w ?: $this->usable_width());
        // Description du type : pas répétée quand des pages de présentation ouvrent déjà le chapitre
        if ($ch['description'] !== '' && empty($ch['pages_before'])) {
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $this->SetTextColor(...self::MID);
            $this->MultiCell($text_w, 4.8, $this->cleanStr($ch['description']), 0, 'L');
            $this->Ln(2);
        }
        if ($this->GetY() < $bottom) $this->SetY($bottom);
        $this->SetX($this->lMargin);
        $this->SetTextColor(0);
        $this->chapter_body($ch, $cont, $side);
        if (isset($photo['tmp'])) @unlink($photo['tmp']);
        if (!empty($ch['pages_after'])) $this->render_chapter_pages($ch['pages_after']);   // pages de présentation « après » le contenu
    }

    /**
     * Hauteur (mm, estimée un peu large) d'un chapitre « à la suite » posé sur la page en cours : espace, titre, description, tableau de prix
     * (ou photo à sa gauche si elle est plus haute). Les accessoires partent de toute façon sur une nouvelle page, ils ne comptent pas.
     */
    protected function continuous_height(array $ch) {
        $w = $this->usable_width();
        $this->SetFont(self::FONT, 'B', self::FS_TITLE);
        $h = 6 + max(9, $this->wrapped_height((string) $ch['name'], $w, 9));
        if ((string) $ch['description'] !== '') {
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $h += $this->wrapped_height((string) $ch['description'], $w, 4.8) + 2 + 4.8;   // + une ligne de marge : MultiCell coupe un peu autrement
        }
        $n = count($ch['rows'] ?? []);
        if ($n) {
            // Sobre : tableau compact comme les accessoires (lignes de 4.8 mm, photo 28 × 22 mm au plus), voir table_with_photo
            $table = $this->clean ? 5.2 + 0.6 + $n * 4.8 + 1.5 + 5 + 5 : 7.5 + $n * 6.6 + 1.5 + 5 + 3;   // en-tête, lignes, note éventuelle, espace
            $photo = (int) ($ch['image_id'] ?? 0) ? ($this->clean ? self::ACC_PHOTO_H + 0.5 + 3 : 34 + 5 + 4) : 0;   // photo de table_with_photo (au plus)
            $h += max($table, $photo);
        }
        return $h;
    }

    /** Tableau de prix du chapitre, accessoires liés, puis données techniques. */
    protected function chapter_body(array $ch, $defer_tech = false, $side_photo = false) {
        if (!empty($ch['capacity'])) $this->capacity_table($ch['capacity'], (int) ($ch['sketch_id'] ?? 0));
        if ($ch['rows']) {
            if ($side_photo) $this->table_with_photo($ch);
            else $this->article_table($ch['columns'], $ch['rows'], 0, $ch['tech'] ?? []);
        }
        // Les familles d'accessoires s'enchaînent sur la même page tant qu'il y a de la place et pas de données techniques entre deux.
        // La première famille commence toujours sur une nouvelle page (décision de Cyril, 10.12.2026).
        // Chapitre « à la suite » avec données techniques (PF 4 / 6 bar) : ses accessoires attendent aussi la fin des tableaux de prix (flush_tech)
        $defer_acc = $defer_tech && !empty($ch['tech']);
        $flow  = false;
        $first = true;
        foreach ($defer_acc ? [] : ($ch['accessories'] ?? []) as $g) {
            if (!$g['rows']) continue;
            $flow  = !$this->accessory_pages($ch['name'], $g, $flow, $first);
            $first = false;
        }
        if (!empty($ch['tech']) && $defer_tech) {
            $this->pending_tech[] = [$ch['name'], $ch['tech'], (int) ($ch['sketch_id'] ?? 0), (int) ($ch['parent'] ?? 0), (array) ($ch['accessories'] ?? [])];   // chapitre « à la suite » : les tableaux de prix d'abord
        } elseif (!empty($ch['tech'])) $this->tech_pages($ch['name'], $ch['tech'], (int) ($ch['sketch_id'] ?? 0));
    }

    /** Tableau de prix avec la photo du type à sa gauche (chapitres « à la suite » : corps de chauffe, accessoires). Sans photo : tableau pleine largeur. */
    protected function table_with_photo(array $ch, $box = 34) {
        if ($this->clean) { $this->table_with_photo_compact($ch); return; }
        $photo = $this->photo_file($ch['image_id'] ?? 0, 39);
        if (!$photo) { $this->article_table($ch['columns'], $ch['rows'], 0, $ch['tech'] ?? []); return; }
        $dims = $this->fit_image($photo['file'], $box, $box);
        $fw = $dims[0] + 5;
        $fh = $dims[1] + 5;
        $top  = $this->GetY();
        $page = $this->PageNo();
        try {
            $this->photo_frame($this->lMargin + 1.2, $top, $fw, $fh);
            $this->Image($photo['file'], $this->lMargin + 3.7, $top + 2.5, $dims[0], $dims[1], $photo['type']);
        } catch (Exception $e) {
            if (isset($photo['tmp'])) @unlink($photo['tmp']);
            $this->article_table($ch['columns'], $ch['rows'], 0, $ch['tech'] ?? []);
            return;
        }
        $this->article_table($ch['columns'], $ch['rows'], $fw + 6, $ch['tech'] ?? []);
        if ($this->PageNo() === $page && $this->GetY() < $top + $fh + 4) $this->SetY($top + $fh + 4);   // l'image est plus haute que le tableau
        if (isset($photo['tmp'])) @unlink($photo['tmp']);
    }

    /**
     * Sobre : petits chapitres « à la suite » (corps de chauffe, etc.) présentés comme les familles d'accessoires (Cyril, 13.12.2026) :
     * photo dans une colonne de 28 mm à gauche (22 mm de haut au plus), tableau compact (lignes de 4.8 mm), police inchangée.
     * Les trois corps de chauffe (à visser, bride Ø120/180, bride Ø200/280) tiennent ainsi sur une page au lieu de deux.
     */
    protected function table_with_photo_compact(array $ch) {
        $photo  = $this->photo_file($ch['image_id'] ?? 0, 31);
        $top    = $this->GetY();
        $page   = $this->PageNo();
        $indent = 0;
        $ph_bottom = $top;
        if ($photo) {
            $dims = $this->fit_image($photo['file'], self::ACC_PHOTO_W, self::ACC_PHOTO_H);
            try {
                $this->Image($photo['file'], $this->lMargin + (self::ACC_PHOTO_W - $dims[0]) / 2, $top + 0.5, $dims[0], $dims[1], $photo['type']);
                $indent = self::ACC_PHOTO_W + 4;
                $ph_bottom = $top + 0.5 + $dims[1] + 3;
            } catch (Exception $e) {
                // image illisible : tableau pleine largeur
            }
            if (isset($photo['tmp'])) @unlink($photo['tmp']);
        }
        $this->compact_table = true;
        $this->article_table($ch['columns'], $ch['rows'], $indent, $ch['tech'] ?? []);
        $this->compact_table = false;
        if ($this->PageNo() === $page && $this->GetY() < $ph_bottom) $this->SetY($ph_bottom);   // photo plus haute que le tableau
    }

    /** Pages d'un groupe d'accessoires liés au chapitre : tableau de prix (colonne « Pour »), puis données techniques des accessoires. */
    /** Retourne true si la famille a imprimé des pages de données techniques (la suivante repart alors sur une nouvelle page). */
    protected function accessory_pages($chapter_name, array $g, $continue = false, $first = false) {
        if (!$g['rows']) return false;
        if ($this->clean) return $this->accessory_block_clean($chapter_name, $g, $continue, $first);
        // Place pour titre + tableau complet. Sobre : tableau compact (lignes de 6 mm), photo à côté du titre qui ne repousse pas le tableau,
        // petits écarts entre familles, pour tenir si possible toutes les familles d'un chapitre sur une page.
        $need = $this->clean ? 4 + ($first ? 9.5 : 0) + 9 + 7 + 6.0 * count($g['rows']) + 4 : 36 + 6.6 * (count($g['rows']) + 1);
        $flow = $continue && $this->PageBreakTrigger - $this->GetY() >= $need;
        if ($flow) {
            $this->Ln($this->clean ? 4 : 8);
        } else {
            $this->AddPage();
            $this->SetY(33);
        }
        $eyebrow = !$flow || ($this->clean && $first);              // sobre : « ACCESSOIRES » aussi quand la 1re famille suit le tableau du chapitre
        // Photo du type d'accessoire en haut à droite, à la hauteur du titre : le tableau garde toute sa largeur.
        // Sobre : photo (16 mm de haut au plus) posée sur le tableau, son bas aligné sur le bas du titre ; elle peut monter dans l'écart
        // au-dessus du titre mais ne repousse jamais le tableau.
        $photo = $this->photo_file($g['image_id'] ?? 0, 31);
        $top = $this->GetY();
        $ph_bottom = $top;
        if ($photo) {
            $dims = $this->clean ? $this->fit_image($photo['file'], 34, 16) : $this->fit_image($photo['file'], 26, 26);
            $pad = $this->clean ? 0 : 2.5;                          // sobre : photo nue, sans marge de cadre
            $fw = $dims[0] + 2 * $pad;
            $fh = $dims[1] + 2 * $pad;
            $fy = $top;
            if ($this->clean) {
                $title_bottom = $top + ($eyebrow ? 9.5 : 0) + 9;   // sur-titre (5 + 4.5) + titre (6 + 3)
                $fy = max($top - ($flow ? 7 : 0), $title_bottom - 1 - $fh);
            }
            try {
                $fx = $this->lMargin + $this->usable_width() - $fw - ($this->clean ? 0 : 1.2);
                $this->photo_frame($fx, $fy, $fw, $fh);
                $this->Image($photo['file'], $fx + $pad, $fy + $pad, $dims[0], $dims[1], $photo['type']);
                $ph_bottom = $fy + $fh + ($this->clean ? 1 : 4);
            } catch (Exception $e) {
                // image illisible : la page s'imprime sans photo
            }
            if (isset($photo['tmp'])) @unlink($photo['tmp']);
        }
        if ($eyebrow && $this->clean) {
            $this->section_eyebrow($this->t('accessories'));
        } elseif (!$flow) {                                         // titre « ACCESSOIRES » une seule fois par page
            $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
            $this->SetTextColor(...self::DARK);
            $this->Cell(0, 8, $this->cleanStr(mb_strtoupper($this->t('accessories'), 'UTF-8')), 0, 1, 'L');
            $this->SetDrawColor(...$this->accent);
            $this->SetLineWidth(0.6);
            $this->Line($this->lMargin, $this->GetY(), $this->lMargin + 30, $this->GetY());
            $this->SetLineWidth(0.2);
            $this->Ln(2);
        }
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $this->SetTextColor(...self::MID);
        $this->Cell(0, 6, $this->cleanStr($chapter_name . ' - ' . $g['name']), 0, 1, 'L');
        $this->Ln(3);
        if ($this->GetY() < $ph_bottom) $this->SetY($ph_bottom);
        $this->SetTextColor(0);
        $this->compact_table = $this->clean;
        $this->article_table($g['columns'], $g['rows'], 0, $g['tech'] ?? []);
        $this->compact_table = false;
        if (!empty($g['tech'])) {
            $this->tech_pages($chapter_name . ' - ' . $g['name'], $g['tech']);
            return true;
        }
        return false;
    }

    /**
     * Présentation sobre, version compacte (inspirée des catalogues concurrents, demande de Cyril du 11.12.2026) :
     * photo du type dans une colonne à gauche, nom du type en gras à sa droite, tableau juste dessous dans la même colonne (lignes de 4.8 mm).
     * Le nom du chapitre n'est plus répété sur chaque famille : il est dans le sur-titre « ACCESSOIRES – chapitre », imprimé une fois par page.
     * Retourne true si la famille a imprimé des pages de données techniques (la suivante repart alors sur une nouvelle page).
     */
    protected function accessory_block_clean($chapter_name, array $g, $continue = false, $first = false) {
        $n = count($g['rows']);
        $photo = $this->photo_file($g['image_id'] ?? 0, 31);
        $dims = $photo ? $this->fit_image($photo['file'], self::ACC_PHOTO_W, self::ACC_PHOTO_H) : null;
        $body_h = 5.5 + 1 + 5.2 + 0.6 + 4.8 * $n + 3.5;                // titre, en-tête, lignes, marge sous le tableau
        $flow = $continue && $this->PageBreakTrigger - $this->GetY() >= ($first ? 9.5 : 0) + max($body_h, $dims ? $dims[1] : 0) + 4;
        if ($flow) {
            $this->Ln(3);
        } else {
            $this->AddPage();
            $this->SetY(33);
        }
        if ($first || !$flow) $this->section_eyebrow($this->t('accessories') . ' - ' . $chapter_name);
        $top    = $this->GetY();
        $page   = $this->PageNo();
        $indent = 0;
        $ph_bottom = $top;
        if ($photo) {
            try {
                $this->Image($photo['file'], $this->lMargin + (self::ACC_PHOTO_W - $dims[0]) / 2, $top + 0.5, $dims[0], $dims[1], $photo['type']);
                $indent = self::ACC_PHOTO_W + 4;
                $ph_bottom = $top + 0.5 + $dims[1] + 3;
            } catch (Exception $e) {
                // image illisible : la famille s'imprime sans photo, tableau pleine largeur
            }
            if (isset($photo['tmp'])) @unlink($photo['tmp']);
        }
        $this->SetX($this->lMargin + $indent);
        $this->SetFont(self::FONT, 'B', self::FS_BODY);
        $this->SetTextColor(...self::DARK);
        $this->Cell($this->usable_width() - $indent, 5.5, $this->fit($g['name'], $this->usable_width() - $indent, self::FS_BODY, 'B'), 0, 1, 'L');
        $this->Ln(1);
        $this->SetTextColor(0);
        $this->compact_table = true;
        $this->article_table($g['columns'], $g['rows'], $indent, $g['tech'] ?? []);
        $this->compact_table = false;
        if ($this->PageNo() === $page && $this->GetY() < $ph_bottom) $this->SetY($ph_bottom);   // photo plus haute que le tableau
        if (!empty($g['tech'])) {
            $this->tech_pages($chapter_name . ' - ' . $g['name'], $g['tech']);
            return true;
        }
        return false;
    }

    /** Colonne photo des familles d'accessoires (présentation sobre) : largeur et hauteur maximales de l'image, en mm. */
    const ACC_PHOTO_W = 28;
    const ACC_PHOTO_H = 22;

    /**
     * Fichier image utilisable par FPDF (JPEG / PNG / GIF) pour une pièce jointe de la médiathèque ; WebP converti en PNG temporaire (extension GD).
     * @return array|null ['file' => chemin, 'tmp' => chemin à supprimer (si converti)]
     */
    /**
     * Image de la médiathèque prête pour FPDF. $mm = largeur d'affichage (mm) : avec $image_dpi, une image plus grande que nécessaire est
     * réduite et recompressée en JPEG (fond blanc) ; la copie est gardée pour tout le PDF, FPDF ne l'intègre donc qu'une fois.
     */
    protected function photo_file($attachment_id, $mm = 0) {
        $attachment_id = (int) $attachment_id;
        if ($attachment_id <= 0 || !function_exists('get_attached_file')) return null;
        $file = get_attached_file($attachment_id);
        if (!$file || !is_readable($file)) return null;
        $info = @getimagesize($file);
        if (!$info) return null;
        if ($this->image_dpi > 0 && $mm > 0) {
            $px = (int) ceil($mm / 25.4 * $this->image_dpi);
            $key = $attachment_id . '|' . $px;
            if (isset(self::$photo_cache[$key])) return self::$photo_cache[$key];
            if (max($info[0], $info[1]) > $px * 1.15) {
                $small = $this->downscale($file, $info, $px);
                if ($small && @filesize($small) < @filesize($file)) return self::$photo_cache[$key] = ['file' => $small, 'type' => 'jpg'];   // sinon l'original est déjà plus léger
                if ($small) @unlink($small);
            }
        }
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

    /** Copie réduite (plus grand côté = $px) en JPEG qualité 85, transparence aplatie sur blanc ; null si GD ne sait pas lire l'image. */
    protected function downscale($file, array $info, $px) {
        $loaders = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_GIF => 'imagecreatefromgif', IMAGETYPE_WEBP => 'imagecreatefromwebp'];
        $fn = $loaders[$info[2]] ?? '';
        if ($fn === '' || !function_exists($fn) || !function_exists('imagejpeg') || !function_exists('imagecreatetruecolor')) return null;
        $src = @$fn($file);
        if (!$src) return null;
        $ratio = $px / max($info[0], $info[1]);
        $w = max(1, (int) round($info[0] * $ratio));
        $h = max(1, (int) round($info[1] * $ratio));
        $dst = imagecreatetruecolor($w, $h);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
        imagedestroy($src);
        $tmp = tempnam(sys_get_temp_dir(), 'ispagpl');
        $ok = $tmp && @imagejpeg($dst, $tmp, 85);
        imagedestroy($dst);
        if (!$ok) return null;
        register_shutdown_function(function () use ($tmp) { @unlink($tmp); });
        return $tmp;
    }

    // ------------------------------------------------------------------ Habillage

    /** Rectangle à coins arrondis ($style : 'F' remplissage, 'D' contour, 'FD' les deux). */
    protected function rrect($x, $y, $w, $h, $r, $style = 'F') {
        // Sobre : angles droits partout, comme les tableaux de la liste (harmonisation, 12.12.2026) ; seuls les cercles restent ronds
        if ($this->clean && $this->square && !(abs($w - $h) < 0.01 && $r >= $w / 2 - 0.01)) {
            $this->Rect($x, $y, $w, $h, $style === 'F' ? 'F' : (($style === 'FD' || $style === 'DF') ? 'DF' : 'D'));
            return;
        }
        $k = $this->k;
        $hp = $this->h;
        $r = min($r, $w / 2, $h / 2);
        $c = 4 / 3 * (M_SQRT2 - 1);
        $op = $style === 'F' ? 'f' : (($style === 'FD' || $style === 'DF') ? 'B' : 'S');
        $arc = function ($x1, $y1, $x2, $y2, $x3, $y3) use ($k, $hp) {
            $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', $x1 * $k, ($hp - $y1) * $k, $x2 * $k, ($hp - $y2) * $k, $x3 * $k, ($hp - $y3) * $k));
        };
        $this->_out(sprintf('%.2F %.2F m', ($x + $r) * $k, ($hp - $y) * $k));
        $this->_out(sprintf('%.2F %.2F l', ($x + $w - $r) * $k, ($hp - $y) * $k));
        $arc($x + $w - $r + $r * $c, $y, $x + $w, $y + $r - $r * $c, $x + $w, $y + $r);
        $this->_out(sprintf('%.2F %.2F l', ($x + $w) * $k, ($hp - ($y + $h - $r)) * $k));
        $arc($x + $w, $y + $h - $r + $r * $c, $x + $w - $r + $r * $c, $y + $h, $x + $w - $r, $y + $h);
        $this->_out(sprintf('%.2F %.2F l', ($x + $r) * $k, ($hp - ($y + $h)) * $k));
        $arc($x + $r - $r * $c, $y + $h, $x, $y + $h - $r + $r * $c, $x, $y + $h - $r);
        $this->_out(sprintf('%.2F %.2F l', $x * $k, ($hp - ($y + $r)) * $k));
        $arc($x, $y + $r - $r * $c, $x + $r - $r * $c, $y, $x + $r, $y);
        $this->_out($op);
    }

    /** Cadre bleu clair arrondi autour d'un tableau (dessiné après les cellules). */
    protected function table_frame($x, $y0, $w, $y1) {
        if ($this->clean || $y1 <= $y0) return;
        $this->SetDrawColor(...self::FRAME);
        $this->SetLineWidth(0.9);
        $this->rrect($x - 0.45, $y0 - 0.45, $w + 0.9, $y1 - $y0 + 0.9, 2.6, 'D');
        $this->SetLineWidth(0.2);
        $this->SetDrawColor(...self::LINE);
    }

    /** Photo : fond blanc arrondi, liseré et ombre légère (traits gris superposés, sans transparence). */
    protected function photo_frame($x, $y, $w, $h) {
        if ($this->clean) return;          // présentation sobre : photo nue, sans cadre ni ombre
        foreach ([[2.0, 238], [1.4, 230], [0.8, 222]] as [$d, $g]) {
            $this->SetFillColor($g, $g, $g);
            $this->rrect($x + $d, $y + $d, $w, $h, 3.2, 'F');
        }
        $this->SetFillColor(255, 255, 255);
        $this->SetDrawColor(...self::LINE);
        $this->SetLineWidth(0.25);
        $this->rrect($x, $y, $w, $h, 3.2, 'FD');
        $this->SetLineWidth(0.2);
    }

    /** Onglet gris arrondi sur le bord gauche de la page, texte vertical (de bas en haut). */
    protected function side_tab($text) {
        $label = $this->cleanStr(mb_strtoupper($text, 'UTF-8'));
        $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
        $len = max(40, $this->GetStringWidth($label) + 16);
        $y = 36;
        $this->SetFillColor(...self::TAB);
        $this->rrect(-7.5, $y, 18, $len, 3.5, 'F');      // 10,5 mm visibles : le texte reste hors de la marge non imprimable (≈ 4 mm) de la plupart des imprimantes
        $this->SetTextColor(255);
        $tx = 7.4;
        $ty = $y + $len - ($len - $this->GetStringWidth($label)) / 2;
        $a = deg2rad(90);
        $cx = $tx * $this->k;
        $cy = ($this->h - $ty) * $this->k;
        $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', cos($a), sin($a), -sin($a), cos($a), $cx, $cy, -$cx, -$cy));
        $this->Text($tx, $ty, $label);
        $this->_out('Q');
        $this->SetTextColor(0);
    }

    /** « 200 à 2000 litres » d'après les volumes nominaux des articles ; '' sans volume. */
    /** Plage de volumes d'un tableau des capacités (« 225 à 18260 litres »). */
    protected function capacity_range(array $grid) {
        $b = ISPAG_Price_List_Capacity::volume_bounds($grid);
        if (!$b) return '';
        return $b[0] === $b[1] ? sprintf($this->t('range_one'), (string) $b[0]) : sprintf($this->t('range'), (string) $b[0], (string) $b[1]);
    }

    /**
     * Tableau des capacités (réservoirs sur mesure, sans prix) : Ø en lignes, hauteurs de virole Hv en colonnes, volume [l] et hauteur totale Ht [mm]
     * par case ; légende, puis croquis du type dessous (format voulu par Cyril, 12.12.2026). En-tête répété si le tableau passe sur une autre page.
     * Le croquis va sur la page suivante s'il reste moins de 35 mm.
     */
    protected function capacity_table(array $grid, $sketch_id = 0) {
        $hv = array_values((array) ($grid['hv'] ?? []));
        if (!$hv) return;
        $w   = $this->usable_width();
        $x0  = $this->lMargin;
        $dw  = 15;                                         // colonne Ø
        $cw  = ($w - $dw) / (2 * count($hv));              // volume et Ht : même largeur
        $rh  = 5.2;
        $h1  = 6;
        $h2  = 4.6;
        $this->Ln(2);
        $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
        $this->SetTextColor(...self::DARK);
        $this->MultiCell(0, 6, $this->cleanStr($this->t('cap_title')), 0, 'L');
        $this->Ln(2);
        $head = function () use ($hv, $x0, $w, $dw, $cw, $h1, $h2) {
            $y = $this->GetY();
            $this->SetFillColor(238, 238, 238);
            $this->Rect($x0, $y, $w, $h1 + $h2, 'F');
            $this->SetTextColor(...self::DARK);
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetXY($x0, $y);
            $this->Cell($dw, $h1 + $h2, $this->cleanStr('Ø'), 0, 0, 'C');
            foreach ($hv as $h) $this->Cell(2 * $cw, $h1, $this->cleanStr('Hv ' . (int) $h), 0, 0, 'C');
            $this->SetXY($x0 + $dw, $y + $h1);
            $this->SetFont(self::FONT, '', self::FS_SMALL);
            $this->SetTextColor(...self::MID);
            foreach ($hv as $h) { $this->Cell($cw, $h2, 'V [l]', 0, 0, 'C'); $this->Cell($cw, $h2, 'Ht [mm]', 0, 0, 'C'); }
            $this->SetY($y + $h1 + $h2);
            $this->SetDrawColor(...self::DARK);
            $this->SetLineWidth(0.35);
            $this->Line($x0, $this->GetY(), $x0 + $w, $this->GetY());
            $this->SetLineWidth(0.2);
            $this->SetDrawColor(...self::LINE);
        };
        $head();
        $top = $this->GetY();
        $rows = array_values((array) ($grid['rows'] ?? []));
        $n = count($rows);
        $seps = function ($from, $to) use ($hv, $x0, $dw, $cw) {
            // filets verticaux légers entre les groupes Hv (lecture des colonnes)
            $this->SetDrawColor(214, 217, 222);
            for ($j = 0; $j < count($hv); $j++) {
                $x = $x0 + $dw + 2 * $cw * $j;
                $this->Line($x, $from, $x, $to);
            }
            $this->SetDrawColor(...self::LINE);
        };
        foreach ($rows as $k => $r) {
            if ($this->GetY() + $rh > $this->PageBreakTrigger) {
                $seps($top, $this->GetY());
                $this->AddPage();
                $this->SetY(33);
                $head();
                $top = $this->GetY();
            }
            $y = $this->GetY();
            $this->SetX($x0);
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetTextColor(...self::DARK);
            $this->Cell($dw, $rh, (string) (int) $r['d'], 0, 0, 'C');
            foreach ($hv as $j => $h) {
                $c = $r['c'][$j] ?? null;
                $ok = is_array($c) && (int) ($c[0] ?? 0) > 0;
                $this->SetFont(self::FONT, '', self::FS_TABLE);
                $this->SetTextColor(...self::DARK);
                // Volume arrondi à 5 l comme le reste de la grille, avec séparateur de milliers comme les prix (11'360) (relecture 14.12.2026, G6)
                $this->Cell($cw, $rh, $ok ? number_format((int) (round((int) $c[0] / 5) * 5), 0, '.', "'") : '-', 0, 0, 'C');
                $this->SetTextColor(...self::MID);
                $this->Cell($cw, $rh, ($ok && (int) ($c[1] ?? 0) > 0) ? (string) (int) $c[1] : '-', 0, 0, 'C');
            }
            $this->SetY($y + $rh);
            $this->SetDrawColor(...($k === $n - 1 ? self::MID : [226, 228, 232]));
            $this->Line($x0, $this->GetY(), $x0 + $w, $this->GetY());
            $this->SetDrawColor(...self::LINE);
        }
        $seps($top, $this->GetY());
        $this->Ln(1.5);
        $this->SetFont(self::FONT, '', self::FS_SMALL);
        $this->SetTextColor(...self::MID);
        $this->MultiCell(0, 4, $this->cleanStr($this->t('cap_legend')), 0, 'L');
        // Note bien visible sous le tableau : combinaisons économiques, le reste sur demande (Cyril, 12.12.2026)
        $this->Ln(1.5);
        $this->SetFont(self::FONT, 'B', self::FS_BODY);
        $this->SetTextColor(...self::DARK);
        $this->MultiCell(0, 4.8, $this->cleanStr($this->t('cap_other')), 0, 'L');
        $this->SetTextColor(0);
        $this->Ln(4);
        if ($sketch_id) $this->capacity_sketch($sketch_id);
    }

    /** Croquis du type centré sous le tableau des capacités (au plus 80 × 75 mm, réduit à la place restante ; sur la page suivante sous 35 mm). */
    protected function capacity_sketch($attachment_id) {
        $img = $this->photo_file($attachment_id, 120);
        if (!$img) return;
        try {
            $room = $this->PageBreakTrigger - $this->GetY() - 2;
            if ($room < 35) {
                $this->AddPage();
                $this->SetY(33);
                $room = $this->PageBreakTrigger - $this->GetY() - 2;
            }
            $dims = $this->fit_image($img['file'], 80, min(75, $room));
            $x = $this->lMargin + ($this->usable_width() - $dims[0]) / 2;
            $this->Image($img['file'], $x, $this->GetY(), $dims[0], $dims[1], $img['type']);
            $this->SetY($this->GetY() + $dims[1] + 4);
        } catch (Exception $e) {
            // croquis illisible : rien
        }
        if (isset($img['tmp'])) @unlink($img['tmp']);
    }

    protected function volume_range(array $tech) {
        $vols = [];
        foreach ($tech as $c) {
            $v = preg_replace('/[^0-9]/', '', (string) ($c['vol'] ?? ''));
            if ($v !== '') $vols[] = (int) $v;
        }
        if (!$vols) return '';
        $min = min($vols);
        $max = max($vols);
        $f = function ($n) { return (string) $n; };
        return $min === $max ? sprintf($this->t('range_one'), $f($min)) : sprintf($this->t('range'), $f($min), $f($max));
    }

    /** Titre du chapitre : nom en gros + plage de volume en rouge sur la même ligne si ça tient, sinon la plage dessous (sobre : à droite en gris, plus petite ; dessous si le titre est trop long). */
    protected function chapter_title($name, $range, $w) {
        $name_c  = $this->cleanStr($name);
        $range_c = $this->cleanStr($range);
        $x = $this->lMargin;
        $y = $this->GetY();
        // Taille fixe : nom et plage sur une ligne s'ils tiennent, sinon le nom passe à la ligne et la plage dessous
        $fs = self::FS_TITLE;
        if ($this->clean) {
            // Sobre : plage à droite du titre, sur la même ligne, en gris et plus petite (9.5 pt), alignée sur la ligne de base du titre
            // (décision de Cyril, 11.12.2026, après un essai sous le titre). Titre trop long pour les deux : la plage passe dessous.
            $this->SetFont(self::FONT, '', self::FS_BODY);
            $rw = $range_c !== '' ? $this->GetStringWidth($range_c) : 0;
            $this->SetFont(self::FONT, 'B', $fs);
            if ($range_c !== '' && $this->GetStringWidth($name_c) + 4 + $rw <= $w) {
                $base = $y + $fs * 0.3528 * 0.85 + 1;
                $nw = $this->GetStringWidth($name_c);
                $this->SetTextColor(...self::DARK);
                $this->Text($x, $base, $name_c);
                $this->SetFont(self::FONT, '', self::FS_BODY);
                $this->SetTextColor(...self::MID);
                $this->Text($x + $nw + 4, $base, $range_c);
                $this->SetY($y + $fs * 0.3528 * 1.15 + 3);
                $this->SetTextColor(0);
                return;
            }
            $this->SetFont(self::FONT, 'B', $fs);
            $this->SetTextColor(...self::DARK);
            $this->MultiCell($w, 9, $name_c, 0, 'L');
            if ($range_c !== '') {
                $this->SetFont(self::FONT, '', self::FS_BODY);
                $this->SetTextColor(...self::MID);
                $this->Cell($w, 5, $range_c, 0, 1, 'L');
                $this->Ln(1);
            }
            $this->SetTextColor(0);
            return;
        }
        if ($range_c !== '') {
            $this->SetFont(self::FONT, '', self::FS_SUBTITLE);
            $rw = $this->GetStringWidth($range_c);
            $this->SetFont(self::FONT, 'B', $fs);
            if ($this->GetStringWidth($name_c) + 4 + $rw <= $w) {
                $nw = $this->GetStringWidth($name_c);
                $this->SetTextColor(...self::DARK);
                $this->Text($x, $y + $fs * 0.3528 * 0.85 + 1, $name_c);
                $this->SetFont(self::FONT, '', self::FS_SUBTITLE);
                $this->SetTextColor(...$this->accent);
                $this->Text($x + $nw + 4, $y + $fs * 0.3528 * 0.85 + 1, $range_c);
                $this->SetY($y + $fs * 0.3528 * 1.15 + 3);
                $this->SetTextColor(0);
                return;
            }
        }
        $this->SetFont(self::FONT, 'B', $fs);
        $this->SetTextColor(...self::DARK);
        $this->MultiCell($w, 9, $name_c, 0, 'L');
        if ($range_c !== '') {
            $this->SetFont(self::FONT, '', self::FS_SUBTITLE);
            $this->SetTextColor(...$this->accent);
            $this->Cell($w, 6, $range_c, 0, 1, 'L');
        }
        $this->SetTextColor(0);
    }

    /** Dimensions (mm) de l'image dans une boîte $w × $h, proportions conservées. */
    protected function fit_image($file, $w, $h) {
        $info = @getimagesize($file);
        if (!$info || $info[0] < 1 || $info[1] < 1) return [$w, $h];
        $ratio = min($w / $info[0], $h / $info[1]);
        return [$info[0] * $ratio, $info[1] * $ratio];
    }

    /**
     * Sobre : index des références après le dernier chapitre (décision de Cyril, 11.12.2026). Chaque réf. du tableau de prix (« ATX 500 »)
     * avec sa ou ses pages (cliquables), tri naturel (ATX 200 avant ATX 1000), en 4 colonnes remplies de haut en bas ; autant de pages qu'il faut.
     */
    protected function ref_index() {
        if (!$this->clean || !$this->ref_pages) return;
        $refs = $this->ref_pages;
        uksort($refs, 'strnatcasecmp');
        $this->AddPage();
        $this->SetFont(self::FONT, 'B', self::FS_TITLE);
        $this->SetTextColor(...self::DARK);
        $this->Cell(0, 11, $this->cleanStr($this->t('index')), 0, 1, 'L');
        $this->Ln(2);
        $ncol = 4;
        $gap  = 8;
        $cw   = ($this->usable_width() - ($ncol - 1) * $gap) / $ncol;
        $rh   = 4.6;
        $top  = $this->GetY();
        $per  = (int) floor(($this->PageBreakTrigger - $top) / $rh);
        $col  = 0;
        $i    = 0;
        $this->SetFont(self::FONT, '', self::FS_TABLE);
        foreach ($refs as $ref => $pages) {
            if ($i === $per) {                     // colonne pleine : colonne suivante, ou nouvelle page
                $i = 0;
                if (++$col === $ncol) {
                    $col = 0;
                    $this->AddPage();
                    $top = $this->GetY();
                    $per = (int) floor(($this->PageBreakTrigger - $top) / $rh);
                    $this->SetFont(self::FONT, '', self::FS_TABLE);
                }
            }
            $x   = $this->lMargin + $col * ($cw + $gap);
            $y   = $top + $i * $rh;
            $num = implode(', ', array_keys($pages));
            $base = $y + $rh * 0.72;                               // ligne de base du texte
            $this->SetTextColor(...self::DARK);
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $nw = $this->GetStringWidth($num);
            $this->Text($x + $cw - $nw, $base, $num);
            // Chaque numéro de page est un lien vers sa page (décision de Cyril, 11.12.2026)
            $nx = $x + $cw - $nw;
            foreach (array_keys($pages) as $k => $pg) {
                $part = ($k > 0 ? ', ' : '') . $pg;
                $pw   = $this->GetStringWidth($part);
                $sep  = $k > 0 ? $this->GetStringWidth(', ') : 0;
                $link = $this->AddLink();
                $this->SetLink($link, 0, $pg);
                $this->Link($nx + $sep, $y, $pw - $sep, $rh, $link);
                $nx += $pw;
            }
            $this->SetFont(self::FONT, '', self::FS_TABLE);
            $label = $this->fit((string) $ref, $cw - $nw - 1);   // fit() garde 2 mm de marge
            $this->Text($x, $base, $label);
            $this->dots($x + $this->GetStringWidth($label) + 1.5, $x + $cw - $nw - 1.5, $base - 0.3);
            // La référence elle-même (et ses pointillés) mène à sa première page (décision de Cyril, 12.12.2026)
            $first = (int) array_key_first($pages);
            $link  = $this->AddLink();
            $this->SetLink($link, 0, $first);
            $this->Link($x, $y, $cw - $nw - 1, $rh, $link);
            $i++;
        }
        $this->SetTextColor(0);
    }

    /**
     * Valeurs de la norme SIA 385/3 (besoins en eau chaude à 60 °C, l par personne et par jour : minimum, moyen, élevé), relevées dans l'extrait
     * cité par un catalogue concurrent (2026) ; à vérifier dans la norme. Même ordre que STRINGS[…]['guide']['rows'].
     */
    const GUIDE_SIA_385_3 = [[30, 35, 40], [35, 40, 50], [40, 50, 60], [30, 35, 45], [35, 40, 50]];

    /**
     * Sobre : page « Guide de choix » après l'index (avant les pages fixes de fin et les CGV en 3e de couverture) : dimensionnement du volume
     * selon SIA 385/3 seulement (décision de Cyril, 11.12.2026). Les autres sujets (inox / émaillé, registres, accumulateurs d'énergie,
     * corps de chauffe) attendent les règles d'ISPAG.
     */
    protected function guide_page() {
        if (!$this->clean) return;
        $g = self::STRINGS[$this->lang]['guide'] ?? null;
        if (!$g) return;
        $this->AddPage();
        $this->mark_annex('x-guide', $this->PageNo());
        $w  = $this->usable_width();
        $x0 = $this->lMargin;
        // Même ouverture qu'un chapitre : sur-titre gris + court filet rouge, titre, texte d'introduction
        $this->section_eyebrow($g['eyebrow']);
        $this->SetFont(self::FONT, 'B', self::FS_TITLE);
        $this->SetTextColor(...self::DARK);
        $this->MultiCell($w, 9, $this->cleanStr($g['title']), 0, 'L');
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $this->SetTextColor(...self::MID);
        $this->MultiCell($w, 4.8, $this->cleanStr($g['intro']), 0, 'L');
        $this->Ln(8);

        // Trois étapes côte à côte : grand chiffre rouge, intitulé en gras, une ligne d'explication
        $gap = 8;
        $sw  = ($w - 2 * $gap) / 3;
        $top = $this->GetY();
        $bottom = $top;
        foreach ($g['steps'] as $i => [$label, $text]) {
            $sx = $x0 + $i * ($sw + $gap);
            $this->SetFont(self::FONT, 'B', self::FS_COVER);
            $this->SetTextColor(...$this->accent);
            $this->Text($sx, $top + 9, (string) ($i + 1));
            $this->SetXY($sx + 10, $top + 1.5);
            $this->SetFont(self::FONT, 'B', self::FS_BODY);
            $this->SetTextColor(...self::DARK);
            $this->MultiCell($sw - 10, 4.8, $this->cleanStr($label), 0, 'L');
            $this->SetX($sx + 10);
            $this->SetFont(self::FONT, '', self::FS_TABLE);
            $this->SetTextColor(...self::MID);
            $this->MultiCell($sw - 10, 4.2, $this->cleanStr($text), 0, 'L');
            $bottom = max($bottom, $this->GetY());
        }
        $this->SetY($bottom + 8);

        // Tableau dans le style des données techniques : en-tête, filet rouge, lignes de groupe sur fond gris, colonne « Élevé » mise en avant
        $vw = 30;
        $lw = $w - 3 * $vw;
        $rh = 7.4;
        $this->SetX($x0);
        $this->SetFont(self::FONT, 'B', self::FS_SMALL);
        foreach ($g['head'] as $i => $h) {
            $this->SetTextColor(...($i === 3 ? $this->accent : self::MID));
            $this->Cell($i === 0 ? $lw : $vw, 7, $this->cleanStr($i === 0 ? $h : mb_strtoupper($h, 'UTF-8')), 0, 0, $i === 0 ? 'L' : 'C');
        }
        $this->Ln(7);
        $this->SetDrawColor(...$this->accent);
        $this->SetLineWidth(0.4);
        $this->Line($x0, $this->GetY(), $x0 + $w, $this->GetY());
        $this->SetLineWidth(0.2);
        $this->SetDrawColor(...self::LINE);
        $r = 0;
        foreach ($g['groups'] as [$group, $rows]) {
            $this->SetX($x0);
            $this->SetFillColor(...self::SECTION_GREY);
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetTextColor(...$this->accent);
            $this->Cell($w, 6, $this->cleanStr('  ' . $group), 0, 1, 'L', true);
            foreach ($rows as $label) {
                $vals = self::GUIDE_SIA_385_3[$r++];
                $this->SetX($x0);
                $this->SetFont(self::FONT, '', self::FS_TABLE);
                $this->SetTextColor(...self::DARK);
                $this->Cell($lw, $rh, $this->fit('  ' . $label, $lw), 'B', 0, 'L');
                foreach ($vals as $k => $v) {
                    $this->SetFont(self::FONT, $k === 2 ? 'B' : '', $k === 2 ? self::FS_BODY : self::FS_TABLE);
                    $this->SetTextColor(...($k === 2 ? self::DARK : self::MID));
                    $this->Cell($vw, $rh, (string) $v, 'B', 0, 'C');
                }
                $this->Ln($rh);
            }
        }
        $this->Ln(8);

        // Exemple dans un bandeau gris : contexte en petit, calcul en gras
        $by = $this->GetY();
        $this->SetFillColor(...self::SECTION_GREY);
        $this->Rect($x0, $by, $w, 18, 'F');
        $this->SetDrawColor(...$this->accent);
        $this->SetLineWidth(0.7);
        $this->Line($x0, $by, $x0, $by + 18);
        $this->SetLineWidth(0.2);
        $this->SetDrawColor(...self::LINE);
        $this->SetXY($x0 + 6, $by + 3);
        $this->SetFont(self::FONT, 'B', self::FS_SMALL);
        $this->SetTextColor(...self::MID);
        $this->Cell($w - 12, 4.5, $this->cleanStr(mb_strtoupper($g['example_label'], 'UTF-8') . '  ·  ' . $g['example']), 0, 2, 'L');
        $this->SetXY($x0 + 6, $by + 9);
        $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
        $this->SetTextColor(...self::DARK);
        $this->Cell($w - 12, 7, $this->cleanStr($g['example_calc']), 0, 1, 'L');
        $this->SetY($by + 18 + 8);

        // Notes sous l'exemple, en petit
        $this->SetFont(self::FONT, '', self::FS_SMALL);
        $this->SetTextColor(...self::MID);
        foreach ($g['notes'] as $n) {
            $this->SetX($x0);
            $this->MultiCell($w, 3.8, $this->cleanStr($n), 0, 'L');
            $this->Ln(1.5);
        }
        $this->SetTextColor(0);
    }

    /**
     * Sobre : bandeau d'ouverture de famille, en haut de sa première page : carré rouge avec le numéro (comme les blocs rouges de la
     * couverture), nom de la famille en capitales, filet gris. Ne coûte pas de page (environ 26 mm).
     */
    protected function family_band() {
        $x = $this->lMargin;
        $y = $this->GetY();
        $w = $this->usable_width();
        $n = sprintf('%02d', $this->family_no);
        $this->SetFillColor(...$this->accent);
        $this->Rect($x, $y, 16, 16, 'F');
        $this->SetFont(self::FONT, 'B', self::FS_TITLE);
        $this->SetTextColor(255);
        $this->Text($x + 8 - $this->GetStringWidth($n) / 2, $y + 10.6, $n);
        $this->SetTextColor(...self::DARK);
        $name = $this->cleanStr(mb_strtoupper($this->family_name, 'UTF-8'));
        $name = $this->one_line($name, $w - 21);                     // nom très long : coupé, la taille ne change pas
        $this->Text($x + 21, $y + 10.6, $name);
        $this->SetDrawColor(...self::LINE);
        $this->Line($x, $y + 20, $x + $w, $y + 20);
        $this->SetTextColor(0);
        $this->SetY($y + 26);
    }

    /**
     * Sobre : onglet rouge au bord extérieur (droite sur page impaire, gauche sur page paire) de toutes les pages de la famille, avec son
     * numéro ; il descend à chaque famille (24 mm, plus serré au-delà de 9 familles pour que tous tiennent), pour repérer les familles sur la tranche.
     * Il touche le bord de la page : en version imprimeur, il déborde dans le fond perdu.
     */
    protected function family_tab() {
        $odd = $this->PageNo() % 2 === 1;
        // Tous les onglets tiennent entre 40 et 272 mm : 24 mm par famille jusqu'à 9 familles, plus serré au-delà (jamais deux au même endroit)
        $total = max($this->family_total, $this->family_no, 1);
        $step  = min(24, 232 / $total);
        $th    = max(4, $step - 2);
        $ty    = 40 + ($this->family_no - 1) * $step;
        $tw    = 6;
        $e     = $this->bleed();                              // imprimeur : l'onglet déborde dans le fond perdu
        $tx    = $odd ? $this->GetPageWidth() - $tw : 0;
        $this->SetFillColor(...$this->accent);
        $this->Rect($odd ? $tx : -$e, $ty, $tw + $e, $th, 'F');
        $this->SetFont(self::FONT, 'B', self::FS_SMALL);
        $this->SetTextColor(255);
        $n = sprintf('%02d', $this->family_no);
        $this->Text($tx + $tw / 2 - $this->GetStringWidth($n) / 2, $ty + $th / 2 + 1, $n);
        $this->SetTextColor(0);
    }

    /** Page de notes (comme le V02) : titre, grille à carreaux, QR code et lien vers l'application. */
    protected function notes_page() {
        $running = $this->running_title;
        $this->running_title = '';                   // page de notes : en-tête habituel, pas le nom du chapitre précédent
        $this->AddPage();
        $this->running_title = $running;
        $w = $this->usable_width();
        $this->SetFont(self::FONT, 'B', self::FS_TITLE);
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
        $this->SetFont(self::FONT, 'B', self::FS_TABLE);
        $this->SetTextColor(...self::DARK);
        $this->Cell(0, 4.5, $this->cleanStr($this->t('notes_online')), 0, 2, 'L');
        $this->SetFont(self::FONT, '', self::FS_TABLE);
        $this->Cell(0, 4.5, $this->cleanStr($this->t('notes_text')), 0, 2, 'L');
        $this->SetFont(self::FONT, 'B', self::FS_TABLE);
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

    /** Texte tenant dans $w mm, à taille fixe (uniformité de la liste de prix) : coupé avec « ... » s'il est trop long. La police est laissée réglée. */
    protected function fit($text, $w, $fs = self::FS_TABLE, $style = '') {
        $txt = $this->cleanStr($text);
        $this->SetFont(self::FONT, $style, $fs);
        if ($this->GetStringWidth($txt) <= $w - 2) return $txt;
        while ($txt !== '' && $this->GetStringWidth($txt . '...') > $w - 2) $txt = substr($txt, 0, -1);
        return $txt . '...';
    }

    protected function article_table(array $columns, array $rows, $indent = 0, array $tech = []) {
        if ($this->clean) { $this->article_table_clean($columns, $rows, $indent, $tech); return; }
        $tw = $this->usable_width() - $indent;                       // largeur du tableau (réduite quand l'image est à sa gauche)
        $widths = [];
        foreach ($columns as $c) $widths[$c] = self::COL_W[$c];
        $has_ref = false;
        foreach ($rows as $r) if (($r['short'] ?? '') !== '') { $has_ref = true; break; }
        $ref_w   = $has_ref ? self::REF_W : 0;
        $title_w = $tw - array_sum($widths) - self::PRICE_W - $ref_w;
        $x0 = $this->lMargin + $indent;
        $rh = 6.6;

        $head = function () use ($columns, $widths, $title_w, $x0, $has_ref, $ref_w, $tw) {
            // En-tête clair (le cadre arrondi reste propre aux angles), filet rouge dessous
            $this->SetFillColor(...self::HEAD);
            $this->SetTextColor(...self::DARK);
            $this->SetDrawColor(...self::LINE);
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetX($x0);
            if ($has_ref) $this->Cell($ref_w, 7.5, $this->cleanStr('  ' . $this->t('short')), 0, 0, 'L', true);
            $this->Cell($title_w, 7.5, $this->cleanStr('  ' . $this->t('article')), 0, 0, 'L', true);
            foreach ($columns as $c) $this->Cell($widths[$c], 7.5, $this->cleanStr(($c === 'for' ? '  ' : '') . $this->t($c)), 0, 0, $c === 'for' ? 'L' : 'C', true);
            $this->Cell(self::PRICE_W, 7.5, $this->cleanStr(sprintf($this->t('price'), $this->currency)) . ' ', 0, 1, 'R', true);
            $this->SetDrawColor(...$this->accent);
            $this->SetLineWidth(0.4);
            $this->Line($x0, $this->GetY(), $x0 + $tw, $this->GetY());
            $this->SetLineWidth(0.2);
            $this->SetDrawColor(...self::LINE);
        };

        $seg = $this->GetY();
        $head();
        $has_both = false;
        $n = count($rows);
        foreach ($rows as $k => $r) {
            if ($this->GetY() + $rh > $this->PageBreakTrigger) {
                $this->table_frame($x0, $seg, $tw, $this->GetY());
                $this->AddPage();
                $this->SetY(33);
                $seg = $this->GetY();
                $head();
            }
            $last = $k === $n - 1;
            $bd = $last ? 0 : 'B';           // pas de filet sous la dernière ligne : le cadre la ferme
            $this->SetTextColor(...self::DARK);
            $this->SetX($x0);
            if ($has_ref) {
                $this->SetFont(self::FONT, 'B', self::FS_TABLE);
                $this->Cell($ref_w, $rh, $this->cleanStr('  ' . (($r['short'] ?? '') !== '' ? $r['short'] : '-')), $bd, 0, 'L');
            }
            $txt = $this->fit($r['title'], $title_w, self::FS_TABLE);
            $this->Cell($title_w, $rh, '  ' . $txt, $bd, 0, 'L');
            $this->SetFont(self::FONT, '', self::FS_TABLE);
            foreach ($columns as $c) {
                $v = (string) ($r['cells'][$c] ?? '');
                if ($c === 'for') {                                  // colonne « Pour » (accessoires) : texte à gauche, réduit si trop long
                    $this->Cell($widths[$c], $rh, '  ' . $this->fit($v !== '' ? $v : '-', $widths[$c] - 2, self::FS_TABLE), $bd, 0, 'L');
                    $this->SetFont(self::FONT, '', self::FS_TABLE);
                    continue;
                }
                if ($c === 'exchanger' && strpos($v, ' / ') !== false) $has_both = true;
                $this->Cell($widths[$c], $rh, $this->cleanStr($v !== '' ? $v : '-'), $bd, 0, 'C');
            }
            $ok = $r['price'] !== null && (float) $r['price'] > 0;
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->Cell(self::PRICE_W, $rh, $ok ? $this->cleanStr(ISPAG_Price_List_Check::price_ch($r['price'])) . ' ' : '-', $bd, 1, 'R');
        }
        $this->table_frame($x0, $seg, $tw, $this->GetY());
        $this->Ln(1.5);
        $this->SetTextColor(...self::MID);
        $this->SetFont(self::FONT, '', self::FS_SMALL);
        if ($has_both) $this->Cell(0, 5, $this->cleanStr($this->t('exchanger_note')), 0, 1, 'L');
        $this->erp_note($columns);
        $this->SetTextColor(0);
        $this->Ln(3);
    }

    /**
     * Libellé court d'un accessoire (présentation sobre) : début du titre, diamètre lu dans le titre (« Ø180 », « Ø 400/480mm », « 1½" ») et
     * puissance, sans le nom de marque en capitales (« Corps de chauffe à visser 3 kW 1½" »). Seulement pour un article avec une puissance (corps de chauffe) ; sans puissance ou sans diamètre reconnu
     * dans le titre, le titre complet est gardé tel quel.
     */
    public static function short_label($title, $power = '') {
        if ($power === '') return $title;                  // seulement les accessoires avec une puissance (corps de chauffe)
        $t = html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $dia = '';
        $pos = null;
        if (preg_match('~Ø\s*(\d+(?:[.,]\d+)?(?:\s*/\s*\d+(?:[.,]\d+)?(?![\d.,]*\s*kW))?)\s*(mm)?~u', $t, $m, PREG_OFFSET_CAPTURE)) {
            $dia = 'Ø' . preg_replace('~\s+~', '', $m[1][0]);
            $pos = $m[0][1];
        } elseif (preg_match('~(?<![\d/])(\d+\s*[½¼¾]|\d+\s+\d/\d|[½¼¾]|\d+)\s*(?:"|″|”|\'\'|pouces?|Zoll)~u', $t, $m, PREG_OFFSET_CAPTURE)) {
            $dia = preg_replace(['~\s+~', '~(\d) ([½¼¾])~u'], [' ', '$1$2'], trim($m[1][0])) . '"';
            $pos = $m[0][1];
        }
        if ($dia === '') return $title;
        // Début du titre gardé (« Corps de chauffe », « Corps de chauffe céramique »…), sans ce qui suit le diamètre
        $prefix = trim(preg_replace('~[\s\-–/,:]+$~u', '', substr($t, 0, $pos)));
        // Nom de marque / modèle en capitales (« ASKOHEAT-S ») retiré : « Corps de chauffe à visser 3 kW 1½" »
        $prefix = trim(preg_replace('~\s+~u', ' ', preg_replace('~(?<!\S)(?=[^\s]*\p{Lu}{2})[\p{Lu}\d][\p{Lu}\d\-+/.]*(?!\S)~u', '', $prefix)));
        $kw = preg_replace('~\.0$~', '', $power);
        return ($prefix !== '' ? $prefix . ' ' : '') . $kw . ' kW ' . $dia;
    }

    /**
     * Présentation sobre : un seul tableau « réf. / caractéristiques / dimensions / prix », sans cadre ni fond, en-tête en petites capitales grises,
     * filets fins. La colonne « Article » (titre complet) n'apparaît que si aucune ligne n'a de réf. (accessoires) : la réf. suffit à identifier l'article,
     * et la place libérée est répartie entre les colonnes de données. Les dimensions (Ød, ØD, hauteur) viennent des données techniques de l'article (même ordre que les lignes) ; une colonne vide est omise.
     */
    /** Tableaux d'accessoires en présentation sobre : lignes et en-tête plus bas pour tenir toutes les familles sur une page. */
    protected $compact_table = false;

    /** La légende de la colonne ERP est imprimée une seule fois, sous le premier tableau qui a cette colonne (relecture 14.12.2026, G8). */
    protected $erp_note_done = false;

    protected function erp_note(array $columns) {
        if ($this->erp_note_done || !in_array('erp', $columns, true)) return;
        $this->erp_note_done = true;
        $this->Cell(0, 5, $this->cleanStr($this->t('erp_note')), 0, 1, 'L');
    }

    protected function article_table_clean(array $columns, array $rows, $indent, array $tech) {
        $tw = $this->usable_width() - $indent;
        $has_ref = false;
        foreach ($rows as $r) if (($r['short'] ?? '') !== '') { $has_ref = true; break; }
        if ($has_ref) $columns = array_values(array_diff($columns, ['volume']));      // le volume est déjà dans la réf. (« ATX 200 »)
        $dims = [];
        if ($tech && count($tech) === count($rows)) {
            foreach (['d_in', 'd_out', 'height'] as $k) {
                foreach ($tech as $c) if ((string) ($c['v'][$k] ?? '') !== '') { $dims[] = $k; break; }
            }
        }
        $widths = [];
        foreach ($columns as $c) $widths[$c] = self::COL_W[$c];
        $ref_w = $has_ref ? 24 : 0;
        $dim_w = 19;
        $price_w = $this->no_prices ? 0 : 25;                                         // sans prix : pas de colonne, la place va aux autres
        $show_title = !$has_ref;                                                       // sans réf., le titre reste le seul repère de la ligne
        $min_title = $show_title ? 52 : 0;
        while (true) {
            $title_w = $tw - array_sum($widths) - $price_w - $ref_w - $dim_w * count($dims);
            if ($title_w >= $min_title || !$dims) break;
            array_pop($dims);                                                          // tableau trop serré : on retire d'abord la dernière dimension
        }
        if (!$show_title) {
            // Pas de colonne Article : la place restante est répartie à parts égales entre les colonnes de données (caractéristiques et dimensions)
            $n_data = count($columns) + count($dims);
            $extra  = max(0, $title_w);
            if ($n_data > 0) {
                $add = $extra / $n_data;
                foreach ($widths as $c => $w) $widths[$c] = $w + $add;
                $dim_w += $add;
            } else {
                $ref_w += $extra;
            }
            $title_w = 0;
        }
        $labels_short = [];
        if ($show_title) {
            foreach ($rows as $k => $r) $labels_short[$k] = self::short_label((string) $r['title'], (string) ($r['cells']['power'] ?? ''));
            // Corps de chauffe (toutes les lignes ont une puissance) : le début commun (« Corps de chauffe à visser », « Bride chauffante ») est déjà
            // dans le titre du tableau, il part toujours, comme dans les accessoires des chapitres (relecture 14.12.2026, G7)
            $all_power = true;
            foreach ($rows as $r) if ((string) ($r['cells']['power'] ?? '') === '') { $all_power = false; break; }
            if ($this->compact_table || $all_power) $labels_short = $this->drop_common_words($labels_short, $title_w, $all_power);
        }
        $x0 = $this->lMargin + $indent;
        $rh = $this->compact_table ? 4.8 : 7.4;                                       // accessoires : lignes serrées (version compacte, 11.12.2026)
        $hh = $this->compact_table ? 5.2 : 7;                                         // hauteur de l'en-tête
        $labels = self::STRINGS[$this->lang]['tech'];
        // Petites capitales sur le mot seulement : l'unité [mm] et les symboles Ød / ØD (intérieur / extérieur) restent tels quels
        $cap = function ($s) {
            $p = strpos($s, ' [');
            $word = $p === false ? $s : substr($s, 0, $p);
            return $this->cleanStr((strpos($word, 'Ø') === 0 ? $word : mb_strtoupper($word, 'UTF-8')) . ($p === false ? '' : substr($s, $p)));
        };

        $head = function () use ($hh, $columns, $widths, $title_w, $show_title, $x0, $has_ref, $ref_w, $tw, $dims, $dim_w, $price_w, $cap, $labels) {
            $this->SetTextColor(...self::MID);
            $this->SetFont(self::FONT, 'B', self::FS_SMALL);
            $this->SetX($x0);
            if ($has_ref) $this->Cell($ref_w, $hh, $cap($this->t('short')), 0, 0, 'L');
            if ($show_title) $this->Cell($title_w, $hh, $cap($this->t('article')), 0, 0, 'L');
            foreach ($columns as $c) $this->Cell($widths[$c], $hh, $cap($this->t($c)), 0, 0, $c === 'for' ? 'L' : 'C');
            foreach ($dims as $k) $this->Cell($dim_w, $hh, $cap($labels[$k]), 0, 0, 'C');
            if ($price_w > 0) $this->Cell($price_w, $hh, $cap(sprintf($this->t('price'), $this->currency)), 0, 1, 'R');
            else $this->Ln($hh);
            $this->SetDrawColor(...self::DARK);
            $this->SetLineWidth(0.35);
            $this->Line($x0, $this->GetY(), $x0 + $tw, $this->GetY());
            $this->SetLineWidth(0.2);
            $this->SetDrawColor(...self::LINE);
            $this->Ln(0.6);
        };

        $head();
        $has_both = false;
        $n = count($rows);
        foreach ($rows as $k => $r) {
            if ($this->GetY() + $rh > $this->PageBreakTrigger) {
                $this->AddPage();
                $this->SetY(33);
                $head();
            }
            $last = $k === $n - 1;
            $this->SetTextColor(...self::DARK);
            $this->SetX($x0);
            if ($has_ref) {
                $this->SetFont(self::FONT, 'B', self::FS_TABLE);
                $this->Cell($ref_w, $rh, $this->cleanStr(($r['short'] ?? '') !== '' ? $r['short'] : '-'), 0, 0, 'L');
                if (($r['short'] ?? '') !== '') $this->ref_pages[(string) $r['short']][$this->PageNo()] = true;   // index des références
            }
            if ($show_title) $this->Cell($title_w, $rh, $this->fit($labels_short[$k], $title_w, self::FS_TABLE), 0, 0, 'L');
            $this->SetFont(self::FONT, '', self::FS_TABLE);
            foreach ($columns as $c) {
                $v = (string) ($r['cells'][$c] ?? '');
                if ($c === 'for') {
                    $this->Cell($widths[$c], $rh, $this->fit($v !== '' ? $v : '-', $widths[$c] - 2, self::FS_TABLE), 0, 0, 'L');
                    $this->SetFont(self::FONT, '', self::FS_TABLE);
                    continue;
                }
                if ($c === 'exchanger' && strpos($v, ' / ') !== false) $has_both = true;
                $this->Cell($widths[$c], $rh, $this->cleanStr($v !== '' ? $v : '-'), 0, 0, 'C');
            }
            $this->SetTextColor(...self::MID);
            foreach ($dims as $dk) {
                $v = (string) ($tech[$k]['v'][$dk] ?? '');
                $this->Cell($dim_w, $rh, $this->cleanStr($v !== '' ? $v : '-'), 0, 0, 'C');
            }
            $this->SetTextColor(...self::DARK);
            if ($price_w > 0) {
                $ok = $r['price'] !== null && (float) $r['price'] > 0;
                $this->SetFont(self::FONT, 'B', self::FS_TABLE);
                $this->Cell($price_w, $rh, $ok ? $this->cleanStr(ISPAG_Price_List_Check::price_ch($r['price'])) : '-', 0, 1, 'R');
            } else {
                $this->Ln($rh);
            }
            // filet fin sous chaque ligne (légèrement plus marqué sous la dernière)
            $this->SetDrawColor(...($last ? self::MID : [226, 228, 232]));
            $this->Line($x0, $this->GetY(), $x0 + $tw, $this->GetY());
            $this->SetDrawColor(...self::LINE);
        }
        $this->Ln(1.5);
        $this->SetTextColor(...self::MID);
        $this->SetFont(self::FONT, '', self::FS_SMALL);
        if ($has_both) $this->Cell(0, 5, $this->cleanStr($this->t('exchanger_note')), 0, 1, 'L');
        $this->erp_note($columns);
        $this->SetTextColor(0);
        $this->Ln($this->compact_table ? 1 : 5);
    }

    /**
     * Accessoires (version compacte) : si un libellé ne tient pas dans la colonne Article, les mots communs au début de tous les libellés
     * sont retirés (« Corps de chauffe à visser 3 kW 1½" » devient « 3 kW 1½" ») : le nom de la famille, au-dessus du tableau, les porte déjà.
     * Rien n'est retiré s'il ne reste rien à une ligne, ou s'il n'y a qu'une ligne.
     */
    protected function drop_common_words(array $labels, $w, $always = false) {
        if (count($labels) < 2) return $labels;
        $this->SetFont(self::FONT, '', self::FS_TABLE);
        $too_wide = $always;
        foreach ($labels as $l) if ($this->GetStringWidth($this->cleanStr($l)) > $w - 2) { $too_wide = true; break; }
        if (!$too_wide) return $labels;
        $words = [];
        foreach ($labels as $k => $l) $words[$k] = preg_split('~\s+~u', trim($l));
        $first = reset($words);
        $n = 0;
        while (isset($first[$n])) {
            foreach ($words as $ws) if (!isset($ws[$n + 1]) || $ws[$n] !== $first[$n]) break 2;   // chaque ligne doit garder au moins un mot
            $n++;
        }
        if ($n === 0) return $labels;
        foreach ($words as $k => $ws) $labels[$k] = implode(' ', array_slice($ws, $n));
        return $labels;
    }

    // ------------------------------------------------------------------ Données techniques

    const TECH_PER_BLOCK = 9;   // colonnes (articles) par tableau
    const TECH_LABEL_W   = 56;
    /** Sobre : jusqu'à 12 articles dans un seul tableau, colonne des libellés à la largeur du plus long (40 à 56 mm) : 11 articles (ATX 200 à 5000)
     *  tiennent sur une page au lieu de deux demi-pages (décision de Cyril, 11.12.2026). */
    const TECH_PER_BLOCK_CLEAN = 12;

    /**
     * Sobre : nombre d'articles par tableau, au plus 12, tant que la valeur la plus large (écrite serrée comme tech_row_values()) tient
     * dans sa colonne avec 1.5 mm d'air ; sinon un article de moins par tableau (11 articles : 11, puis 6 + 5…). Police inchangée.
     */
    protected function tech_per_block(array $cols, $lw) {
        $this->SetFont(self::FONT, '', self::FS_TABLE);
        $widest = 0;
        foreach ($this->tech_lines($cols) as $l) {
            if ($l['type'] !== 'row') continue;
            foreach ($l['vals'] as $v) {
                $tight = preg_replace('/\s+(?=[^\p{L}\s])|(?<=[^\p{L}\s])\s+/u', '', (string) $v);
                $widest = max($widest, $this->GetStringWidth($this->cleanStr($tight)));
            }
        }
        for ($per = min(self::TECH_PER_BLOCK_CLEAN, max(1, count($cols))); $per > self::TECH_PER_BLOCK; $per--) {
            $n = (int) ceil(count($cols) / (int) ceil(count($cols) / $per));     // articles du plus grand bloc
            if (($this->usable_width() - $lw) / $n >= $widest + 1.5) return $per;
        }
        return self::TECH_PER_BLOCK;
    }

    /** Largeur de la colonne des libellés : fixe (56 mm) ; sobre : le plus long libellé + marge, entre 40 et 56 mm. */
    protected function tech_label_width(array $cols) {
        if (!$this->clean) return self::TECH_LABEL_W;
        $this->SetFont(self::FONT, '', self::FS_TABLE);
        $w = $this->GetStringWidth($this->cleanStr('  ' . $this->t('article')));
        foreach ($this->tech_lines($cols) as $l) {
            if ($l['type'] === 'row' || $l['type'] === 'span') $w = max($w, $this->GetStringWidth($this->cleanStr('  ' . $l['label'])));
        }
        return min(self::TECH_LABEL_W, max(40, ceil($w + 3)));
    }

    /** Nouvelle page « Données techniques » du chapitre : titre + nom du chapitre. */
    protected function tech_heading($name, $sketch_id = 0) {
        $this->AddPage();
        if ($this->clean) {
            $this->section_eyebrow($this->t('tech_title'));
            $this->SetFont(self::FONT, 'B', self::FS_TITLE);
            $this->SetTextColor(...self::DARK);
            $this->MultiCell($this->tech_title_width($sketch_id), 8, $this->cleanStr($name), 0, 'L');   // titre long : à la ligne, pas sous le croquis
            $this->Ln(3);
            $this->SetTextColor(0);
            if ($sketch_id) $this->sketch($sketch_id);
            return;
        }
        $this->SetFont(self::FONT, 'B', self::FS_SUBTITLE);
        $this->SetTextColor(...self::DARK);
        $this->Cell(0, 8, $this->cleanStr(mb_strtoupper($this->t('tech_title'), 'UTF-8')), 0, 1, 'L');
        $this->SetDrawColor(...$this->accent);
        $this->SetLineWidth(0.6);
        $this->Line($this->lMargin, $this->GetY(), $this->lMargin + 30, $this->GetY());
        $this->SetLineWidth(0.2);
        $this->SetFont(self::FONT, '', self::FS_BODY);
        $this->SetTextColor(...self::MID);
        $this->Ln(2);
        $this->MultiCell($this->tech_title_width($sketch_id), 6, $this->cleanStr($name), 0, 'L');
        $this->Ln(3);
        $this->SetTextColor(0);
        if ($sketch_id) $this->sketch($sketch_id);
    }

    /** Largeur du titre de la page technique : la place à gauche du croquis (6 mm d'écart), toute la largeur sans croquis. Police inchangée. */
    protected function tech_title_width($sketch_id) {
        $w = $this->usable_width();
        if (!$sketch_id) return $w;
        $img = $this->photo_file($sketch_id, 120);
        if (!$img) return $w;
        try {
            $dims = $this->fit_image($img['file'], 80, 62);
        } catch (Exception $e) {
            $dims = [0, 0];
        }
        if (isset($img['tmp'])) @unlink($img['tmp']);
        return $dims[0] > 0 ? $w - $dims[0] - 6 : $w;
    }

    /** Croquis du type en haut à droite de la page technique ; le tableau commence sous le croquis. Image illisible : ignorée. */
    protected function sketch($attachment_id) {
        $img = $this->photo_file($attachment_id, 120);     // croquis au trait : définition plus élevée que les photos
        if (!$img) return;
        try {
            $dims = $this->fit_image($img['file'], 80, 62);
            $top  = 33;
            $x    = $this->lMargin + $this->usable_width() - $dims[0];
            $this->Image($img['file'], $x, $top, $dims[0], $dims[1], $img['type']);
            if ($top + $dims[1] + 5 > $this->GetY()) $this->SetY($top + $dims[1] + 5);
        } catch (Exception $e) {
            // croquis illisible : la page s'imprime sans
        }
        if (isset($img['tmp'])) @unlink($img['tmp']);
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
        // Matériau (badge du type) en première ligne. Même matériau pour tout le bloc : une seule cellule sur toute la largeur (ne réduit pas
        // le nombre d'articles par tableau) ; sinon (chapitres fusionnés) une valeur par colonne.
        $full = self::STRINGS[$this->lang]['material_full'];
        $mats = array_map(function ($c) use ($full) { $m = (string) ($c['v']['material'] ?? ''); return $full[$m] ?? ''; }, $cols);
        if (array_filter($mats, function ($v) { return $v !== ''; })) {
            $out[] = count(array_unique($mats)) === 1 ? ['type' => 'span', 'label' => $labels['material'], 'value' => $mats[0]] : ['type' => 'row', 'label' => $labels['material'], 'vals' => $mats];
        }
        // Surface d'échange : dès qu'un article du tableau a deux serpentins, deux lignes « haut » et « bas » (un « 1.0 / 2.4 » ne dit pas lequel est
        // lequel) ; un article à un seul serpentin met sa valeur sur la ligne saisie. Sinon une seule ligne.
        $both = false;
        foreach ($cols as $c) if ($get($c, 'ex_upper') !== '' && $get($c, 'ex_lower') !== '') { $both = true; break; }
        $ex   = $both ? ['ex_upper', 'ex_lower'] : ['exchanger'];
        $keys = $this->clean ? ['volume', 'pressure', 'EX', 'weight'] : ['volume', 'pressure', 'EX', 'erp', 'weight'];   // sobre : ErP est déjà dans le tableau de prix
        array_splice($keys, 2, 1, $ex);
        foreach ($keys as $k) {
            if ($r = $row($labels[$k], function ($c) use ($get, $k) { return $get($c, $k); })) $out[] = $r;
        }
        $sec = [];
        foreach (['d_in', 'd_out', 'height', 'tilt'] as $k) {   // aussi en présentation sobre : le tableau de prix peut retirer les dimensions faute de place
            if ($r = $row($labels[$k], function ($c) use ($get, $k) { return $get($c, $k); })) $sec[] = $r;
        }
        if ($sec) $out = array_merge($out, [['type' => 'section', 'label' => $this->t('tech_dim')]], $sec);
        $sec = [];
        // Ordre : liste fixe, puis les fonctions de piquage hors liste dans leur ordre d'apparition. Libellé : liste « Connection functions »
        // (Reference tables) dans la langue du PDF, comme la liste déroulante de la fiche article ; sinon textes du PDF, sinon la clé lisible.
        $keys = ISPAG_Price_List_Check::CONNECTION_KEYS;
        foreach ($cols as $c) {
            foreach (array_keys((array) ($c['v']['conn'] ?? [])) as $k) if (!in_array($k, $keys, true)) $keys[] = $k;
        }
        $fns = class_exists('ISPAG_Reference_Tables') ? ISPAG_Reference_Tables::connection_functions($this->lang) : [];
        foreach ($keys as $k) {
            $label = ($fns[$k]['name'] ?? '') !== '' ? $fns[$k]['name'] : ($conn[$k] ?? (preg_match('/^[a-z0-9_]+$/', $k) ? ucfirst(str_replace('_', ' ', $k)) : $k));
            if ($r = $row($label, function ($c) use ($k) { return (string) ($c['v']['conn'][$k] ?? ''); })) $sec[] = $r;
        }
        if ($r = $row($labels['flange'], function ($c) use ($get) { return $get($c, 'flange'); })) $sec[] = $r;
        if ($sec) $out = array_merge($out, [['type' => 'section', 'label' => $this->t('tech_conn')]], $sec);
        return $out;
    }

    /**
     * Valeurs d'une ligne technique : si une cellule dépasse sa colonne, toute la ligne est écrite serrée (« 2×1¼" », « 120/180mm ») pour
     * rester homogène ; la taille de police ne change pas. Seules les espaces à côté d'un chiffre ou d'un signe sont retirées (« sur demande » reste).
     * Ce qui ne tient toujours pas est coupé « ... » par fit().
     */
    protected function tech_row_values(array $vals, $cw) {
        $this->SetFont(self::FONT, '', self::FS_TABLE);
        foreach ($vals as $v) {
            if ($this->GetStringWidth($this->cleanStr($v)) > $cw - 2) {
                return array_map(function ($v) { return preg_replace('/\s+(?=[^\p{L}\s])|(?<=[^\p{L}\s])\s+/u', '', (string) $v); }, $vals);
            }
        }
        return $vals;
    }

    protected function tech_pages($name, array $cols, $sketch_id = 0) {
        $this->tech_heading($name, $sketch_id);
        $lw  = $this->tech_label_width($cols);
        $per = $this->clean ? $this->tech_per_block($cols, $lw) : self::TECH_PER_BLOCK;
        $nb_blocks = (int) ceil(count($cols) / $per);                             // blocs de même taille (11 articles : 6 + 5, pas 9 + 2)
        foreach (array_chunk($cols, (int) ceil(count($cols) / max(1, $nb_blocks))) as $block) {
            $lines = $this->tech_lines($block);
            if (!$lines) continue;
            $rh = 5.6;
            $need = 11 + count($lines) * $rh + 6;
            if ($this->GetY() + $need > $this->PageBreakTrigger) $this->tech_heading($name, $sketch_id);   // croquis répété sur chaque page technique
            $n  = count($block);
            $cw = ($this->usable_width() - $lw) / $n;
            $x0 = $this->lMargin;

            // En-tête : série (1re ligne) et volume nominal (2e ligne), comme « RET 200 » du V02 ; fond clair, filet rouge dessous
            $y = $this->GetY();
            $seg = $y;
            $this->SetFillColor(...self::HEAD);
            $this->SetTextColor(...self::DARK);
            $this->SetDrawColor(...self::LINE);
            $this->SetFont(self::FONT, 'B', self::FS_TABLE);
            $this->SetXY($x0, $y);
            $fill = !$this->clean;
            $this->Cell($lw, 11, $this->cleanStr('  ' . $this->t('article')), 0, 0, 'L', $fill);
            foreach ($block as $i => $c) {
                $this->SetXY($x0 + $lw + $i * $cw, $y);
                $this->Cell($cw, 5.5, $this->fit($c['series'], $cw, self::FS_TABLE, 'B'), 0, 0, 'C', $fill);
            }
            foreach ($block as $i => $c) {
                $this->SetXY($x0 + $lw + $i * $cw, $y + 5.5);
                $this->Cell($cw, 5.5, $this->fit($c['vol'], $cw, self::FS_TABLE, 'B'), 0, 0, 'C', $fill);
            }
            $this->SetDrawColor(...$this->accent);
            $this->SetLineWidth(0.4);
            $this->Line($x0, $y + 11, $x0 + $this->usable_width(), $y + 11);
            $this->SetLineWidth(0.2);
            $this->SetXY($x0, $y + 11);
            $this->SetTextColor(...self::DARK);
            $this->SetDrawColor(...self::LINE);

            $nl = count($lines);
            foreach ($lines as $li => $l) {
                if ($this->GetY() + $rh > $this->PageBreakTrigger) {
                    $this->table_frame($x0, $seg, $this->usable_width(), $this->GetY());
                    $this->tech_heading($name, $sketch_id);
                    $seg = $this->GetY();
                }
                $this->SetX($x0);
                $bd = $li === $nl - 1 ? 0 : 'B';     // le cadre ferme la dernière ligne
                if ($l['type'] === 'section') {
                    $this->SetFillColor(...($this->clean ? self::SECTION_GREY : $this->tint));
                    $this->SetTextColor(...$this->accent);
                    $this->SetFont(self::FONT, 'B', self::FS_TABLE);
                    $this->Cell($this->usable_width(), $rh, $this->cleanStr('  ' . $l['label']), $bd, 1, 'L', true);   // sobre aussi : fond gris
                    $this->SetTextColor(...self::DARK);
                    continue;
                }
                $this->SetFont(self::FONT, '', self::FS_TABLE);
                $this->Cell($lw, $rh, $this->fit('  ' . $l['label'], $lw, self::FS_TABLE), $bd, 0, 'L');
                if ($l['type'] === 'span') {        // une valeur pour tout le bloc (matériau) : centrée sur la largeur des colonnes d'articles
                    $this->Cell($this->usable_width() - $lw, $rh, $this->fit($l['value'], $this->usable_width() - $lw, self::FS_TABLE), $bd, 0, 'C');
                    $this->Ln($rh);
                    continue;
                }
                $this->SetFont(self::FONT, '', self::FS_TABLE);
                $vals = $this->tech_row_values($l['vals'], $cw);
                foreach ($vals as $v) $this->Cell($cw, $rh, $this->fit($v !== '' ? $v : '-', $cw + ($this->clean ? 0.5 : 0), self::FS_TABLE), $bd, 0, 'C');   // sobre : valeur centrée, 0.75 mm d'air de chaque côté suffit
                $this->Ln($rh);
            }
            $this->table_frame($x0, $seg, $this->usable_width(), $this->GetY());
            $this->Ln(6);
        }
        $this->SetTextColor(0);
    }
}
