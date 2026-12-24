<?php
defined('ABSPATH') || exit;

/**
 * Accès aux données des articles standard (catalogue) : ventes (achats_articles + historique des prix de vente)
 * et achats (achats_articles_purchase : un article peut avoir plusieurs fournisseurs, chacun avec son prix d'achat
 * historisé dans achats_articles_purchase_price_history).
 *
 * Règle d'historisation (identique aux imports CSV) : changer un prix clôture le prix actif (valid_to = veille de la
 * nouvelle date) et en insère un nouveau (valid_to NULL) ; la table principale est synchronisée (rétrocompatibilité).
 */
class ISPAG_Standard_Article_Service {

    const PER_PAGE = 50;
    /** Un prix d'achat plus ancien que ce nombre de mois est signalé comme à revoir. */
    const OUTDATED_MONTHS = 12;
    /** Meta de la pièce jointe qui la rattache à un article standard. */
    const DOC_META = '_ispag_std_article_id';

    public static function outdated_months() {
        return max(1, (int) apply_filters('ispag_std_outdated_months', self::OUTDATED_MONTHS));
    }

    /** Date limite (Y-m-d) : un prix actif dont valid_from est antérieure est « ancien ». */
    public static function outdated_cutoff() {
        return date('Y-m-d', strtotime('-' . self::outdated_months() . ' months'));
    }

    private static function t($name) {
        global $wpdb;
        return $wpdb->prefix . $name;
    }

    /**
     * Colonne is_active de achats_articles : un article désactivé n'est plus proposé à la création d'un article
     * (fenêtre de création d'un projet / d'une commande), mais reste dans le catalogue et dans les projets où il est déjà utilisé.
     * Tous les articles existants restent actifs.
     */
    public static function ensure_active_column() {
        self::ensure_percent_column();
        if (get_option('ispag_std_active_col')) return;
        global $wpdb;
        $table = self::t('achats_articles');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return;
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'is_active'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'is_active'")) update_option('ispag_std_active_col', 1, true);
    }

    /**
     * Colonne « price_percent » : un article standard dont le prix est un pourcentage de l'article principal auquel il est rattaché (stücklist),
     * par exemple une plus-value de 5 % ou 10 %. 0 = prix fixe habituel. Ajoutée une seule fois, sans toucher aux articles existants.
     */
    public static function ensure_percent_column() {
        static $checked = false;
        if ($checked || get_option('ispag_std_percent_col')) return;
        $checked = true;
        global $wpdb;
        $table = self::t('achats_articles');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return;
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'price_percent'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `price_percent` DECIMAL(6,2) NOT NULL DEFAULT 0");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'price_percent'")) update_option('ispag_std_percent_col', 1, true);
    }

    // ------------------------------------------------------------------ Types / fournisseurs

    /** Types d'article ; « type » est déjà le nom dans la langue affichée (« type_raw » = nom de base, en anglais). */
    public static function types() {
        global $wpdb;
        $rows = (array) $wpdb->get_results('SELECT Id, type, ' . ISPAG_Reference_Tables::type_i18n_select() . ', ' . ISPAG_Reference_Tables::type_material_select() . ', ' . ISPAG_Reference_Tables::type_family_select() . ', color FROM ' . self::t('achats_type_prestations') . ' ORDER BY sort ASC, type ASC');
        $families = ISPAG_Reference_Tables::families();
        $by_id    = [];
        foreach ($rows as $r) {
            $r->type_raw = $r->type;
            $r->type     = ISPAG_Reference_Tables::localize($r->type_raw, $r->type_i18n);
            // Famille inconnue (clé retirée de la liste) = « Autres », pour qu'aucun type ne disparaisse de la liste
            $r->family   = isset($families[(string) $r->family]) ? (string) $r->family : '';
            // Type parent (0 = type de premier niveau) : Reference tables → Parent type
            $r->parent   = ISPAG_Reference_Tables::parent_of((int) $r->Id);
            $by_id[(int) $r->Id] = $r;
        }
        // Une sous-famille est classée dans le groupe de son parent
        foreach ($rows as $r) {
            if ($r->parent && isset($by_id[$r->parent])) $r->family = $by_id[$r->parent]->family;
        }
        return $rows;
    }

    /**
     * Ids des types dont TOUS les articles du catalogue sont désactivés (au moins un article, aucun actif).
     * Un type sans aucun article standard n'est pas concerné : sur mesure, divers, prestations et nouveaux types restent proposables,
     * le titre de l'article étant un champ libre (les articles standard ne sont que des suggestions).
     * Colonne is_active absente : liste vide (rien n'est masqué).
     */
    public static function type_ids_without_active_article() {
        self::ensure_active_column();
        if (!get_option('ispag_std_active_col')) return [];
        global $wpdb;
        $ids = [];
        foreach ((array) $wpdb->get_results('SELECT TypeArticle AS t, COUNT(*) AS total, SUM(is_active = 1) AS active FROM ' . self::t('achats_articles') . ' GROUP BY TypeArticle') as $r) {
            if ((int) $r->total > 0 && (int) $r->active === 0) $ids[] = (int) $r->t;
        }
        return $ids;
    }

    /** Clé de famille valide (clé de ISPAG_Reference_Tables::families() ou « other ») ; '' sinon. */
    public static function clean_family($family) {
        $family = sanitize_key((string) $family);
        return ($family === 'other' || isset(ISPAG_Reference_Tables::families()[$family])) ? $family : '';
    }

    /** Ids des types d'une famille (clé « other » = types sans famille). */
    public static function type_ids_of_family($family) {
        $ids = [];
        foreach (self::types() as $t) {
            if (($t->family !== '' ? $t->family : 'other') === $family) $ids[] = (int) $t->Id;
        }
        return $ids;
    }

    /** Nombre d'articles par type (tous les articles, sans autre filtre) : [Id du type => nombre]. */
    public static function type_counts() {
        global $wpdb;
        $counts = [];
        foreach ((array) $wpdb->get_results('SELECT TypeArticle AS t, COUNT(*) AS n FROM ' . self::t('achats_articles') . ' GROUP BY TypeArticle') as $r) {
            $counts[(int) $r->t] = (int) $r->n;
        }
        return $counts;
    }

    public static function type_names() {
        $names = [];
        foreach (self::types() as $t) {
            $names[(int) $t->Id] = $t->type;
        }
        return $names;
    }

    /** Fournisseurs (entreprises marquées fournisseur), pour les listes déroulantes. */
    public static function suppliers() {
        global $wpdb;
        return (array) $wpdb->get_results('SELECT Id, company_name FROM ' . self::t('ispag_companies') . ' WHERE isSupplier = 1 ORDER BY company_name ASC');
    }

    // ------------------------------------------------------------------ Liste

    /**
     * @param array $args type (int), types (int[] : types d'une famille, ignoré si type est donné), search (string), supplier (int), no_purchase (bool), page (int), status ('active' | 'inactive' | '' = tous), sort (clé de SORTABLE), dir ('asc' | 'desc'), sort_values (colonnes de stock)
     * @return array ['rows' => [...], 'total' => int, 'pages' => int]
     */
    public static function search(array $args) {
        global $wpdb;
        $a       = self::t('achats_articles');
        $h       = self::t('achats_articles_price_history');
        $p       = self::t('achats_articles_purchase');
        $where   = ['1=1'];
        $params  = [];

        if (!empty($args['type'])) {
            $where[]  = 'a.TypeArticle = %d';
            $params[] = (int) $args['type'];
        } elseif (isset($args['types']) && is_array($args['types'])) {   // plusieurs types (une famille) ; liste vide = aucun résultat
            $tids = array_values(array_filter(array_map('intval', $args['types'])));
            $where[] = $tids ? 'a.TypeArticle IN (' . implode(',', $tids) . ')' : '1=0';
        }
        if (!empty($args['search'])) {
            $like     = '%' . $wpdb->esc_like($args['search']) . '%';
            $where[]  = '(a.TitreArticle LIKE %s OR a.ref_article_ispag LIKE %s OR a.description_ispag LIKE %s)';
            array_push($params, $like, $like, $like);
        }
        if (!empty($args['supplier'])) {
            $where[]  = "EXISTS (SELECT 1 FROM {$p} px WHERE px.article_id = a.Id AND px.supplier_id = %d)";
            $params[] = (int) $args['supplier'];
        }
        if (isset($args['ids']) && is_array($args['ids'])) {   // liste d'articles imposée (ex. stock sous le minimum) ; vide = aucun résultat
            $ids = array_values(array_filter(array_map('intval', $args['ids'])));
            $where[] = $ids ? 'a.Id IN (' . implode(',', $ids) . ')' : '1=0';
        }
        if (($args['status'] ?? '') === 'active')   $where[] = 'a.is_active = 1';
        if (($args['status'] ?? '') === 'inactive') $where[] = 'a.is_active = 0';
        if (!empty($args['no_purchase'])) {
            $where[] = "NOT EXISTS (SELECT 1 FROM {$p} px WHERE px.article_id = a.Id)";
        }
        $ph      = self::t('achats_articles_purchase_price_history');
        $cutoff  = self::outdated_cutoff();
        // Ligne d'achat dont le prix actif est ancien (ou sans date)
        $outdated_sql = "EXISTS (SELECT 1 FROM {$p} po LEFT JOIN {$ph} pho ON pho.purchase_id = po.Id AND pho.valid_to IS NULL
                                 WHERE po.article_id = a.Id AND (pho.Id IS NULL OR pho.valid_from < %s))";
        if (!empty($args['outdated'])) {
            $where[]  = $outdated_sql;
            $params[] = $cutoff;
        }
        $where_sql = implode(' AND ', $where);

        $all      = !empty($args['all']); // export : pas de pagination
        $page     = $all ? 1 : max(1, (int) ($args['page'] ?? 1));
        $per_page = $all ? 100000 : self::PER_PAGE;
        $offset   = ($page - 1) * $per_page;

        $count_sql = "SELECT COUNT(*) FROM {$a} a WHERE {$where_sql}";
        $total     = (int) ($params ? $wpdb->get_var($wpdb->prepare($count_sql, $params)) : $wpdb->get_var($count_sql));

        $price_sql = "COALESCE((SELECT hh.sales_price FROM {$h} hh WHERE hh.article_id = a.Id AND hh.valid_to IS NULL ORDER BY hh.valid_from DESC LIMIT 1), a.sales_price)";
        $select = "SELECT a.Id, a.is_active, a.TypeArticle, a.ref_article_ispag, a.TitreArticle, a.description_ispag, a.delivery_time, a.Poids, a.UnitePoids, a.image,
                       {$price_sql} AS current_price,
                       (SELECT COUNT(*) FROM {$p} pc WHERE pc.article_id = a.Id) AS nb_suppliers,
                       (SELECT COUNT(*) FROM {$p} pd LEFT JOIN {$ph} phd ON phd.purchase_id = pd.Id AND phd.valid_to IS NULL
                         WHERE pd.article_id = a.Id AND (phd.Id IS NULL OR phd.valid_from < %s)) AS nb_outdated
                FROM {$a} a";

        $order_ids = self::sorted_ids($args, $where_sql, $params, $price_sql);
        if ($order_ids === null) {
            // Ordre par défaut (aucune colonne choisie)
            $sql  = "{$select} WHERE {$where_sql} ORDER BY a.TypeArticle ASC, a.TitreArticle ASC LIMIT %d OFFSET %d";
            $rows = (array) $wpdb->get_results($wpdb->prepare($sql, array_merge([$cutoff], $params, [$per_page, $offset])));
        } else {
            // Tri sur une colonne : l'ordre complet est calculé en PHP (tri naturel : 300 avant 1000), puis seule la page demandée est lue
            $page_ids = array_slice($order_ids, $offset, $per_page);
            $rows     = [];
            if ($page_ids) {
                $by_id = [];
                foreach ((array) $wpdb->get_results($wpdb->prepare("{$select} WHERE a.Id IN (" . implode(',', $page_ids) . ')', $cutoff)) as $r) {
                    $by_id[(int) $r->Id] = $r;
                }
                foreach ($page_ids as $id) if (isset($by_id[$id])) $rows[] = $by_id[$id];
            }
        }

        return ['rows' => $rows, 'total' => $total, 'pages' => (int) max(1, ceil($total / $per_page)), 'page' => $page];
    }

    /** Colonnes de la liste qui peuvent servir au tri (clé de l'adresse => texte ou nombre). */
    const SORTABLE = ['type' => 'text', 'ref' => 'text', 'title' => 'text', 'price' => 'num', 'weight' => 'num', 'delivery' => 'num', 'suppliers' => 'num', 'stock' => 'num', 'min' => 'num', 'reorder' => 'num'];

    /**
     * Ordre complet des articles filtrés pour la colonne demandée ($args['sort'], $args['dir'] = 'asc' | 'desc').
     * Textes : tri naturel sans casse (TML-300 avant TML-1000). Nombres : les valeurs vides (0, « — ») restent en fin de liste dans les deux sens.
     * Colonnes de stock : valeurs fournies par l'appelant dans $args['sort_values'] (article_id => nombre).
     * Égalité : titre (tri naturel), puis Id.
     * @return int[]|null null = pas de tri demandé (ordre par défaut)
     */
    private static function sorted_ids(array $args, $where_sql, array $params, $price_sql) {
        global $wpdb;
        $sort = (string) ($args['sort'] ?? '');
        if (!isset(self::SORTABLE[$sort])) return null;
        $desc = ($args['dir'] ?? 'asc') === 'desc';
        $a    = self::t('achats_articles');
        $p    = self::t('achats_articles_purchase');

        $expr = [
            'type' => 'a.TypeArticle', 'ref' => 'a.ref_article_ispag', 'title' => 'a.TitreArticle', 'price' => $price_sql,
            'weight' => 'a.Poids', 'delivery' => 'a.delivery_time', 'suppliers' => "(SELECT COUNT(*) FROM {$p} pc WHERE pc.article_id = a.Id)",
        ][$sort] ?? '0';
        $sql  = "SELECT a.Id, a.TitreArticle AS t, {$expr} AS k FROM {$a} a WHERE {$where_sql}";
        $list = (array) ($params ? $wpdb->get_results($wpdb->prepare($sql, $params)) : $wpdb->get_results($sql));

        $names = $sort === 'type' ? self::type_names() : [];
        $vals  = (array) ($args['sort_values'] ?? []);
        $items = [];
        foreach ($list as $r) {
            $id = (int) $r->Id;
            if ($sort === 'type')                          $k = (string) ($names[(int) $r->k] ?? '');
            elseif (in_array($sort, ['stock', 'min', 'reorder'], true)) $k = (float) ($vals[$id] ?? 0);
            elseif (self::SORTABLE[$sort] === 'num')       $k = (float) $r->k;
            else                                           $k = trim((string) $r->k);
            $items[] = ['id' => $id, 'k' => $k, 't' => (string) $r->t];
        }
        $is_num   = self::SORTABLE[$sort] === 'num';
        // Vides en fin de liste : prix, poids, délai et seuils à 0 s'affichent « — ». Le stock et le nombre de fournisseurs à 0 sont de vraies valeurs.
        $blank_last = in_array($sort, ['price', 'weight', 'delivery', 'min', 'reorder'], true);
        usort($items, function ($x, $y) use ($is_num, $desc, $blank_last) {
            $ex = $is_num ? ($blank_last && abs($x['k']) < 0.0001) : $x['k'] === '';
            $ey = $is_num ? ($blank_last && abs($y['k']) < 0.0001) : $y['k'] === '';
            if ($ex !== $ey) return $ex ? 1 : -1;
            $c = $is_num ? ($x['k'] <=> $y['k']) : strnatcasecmp($x['k'], $y['k']);
            if ($desc) $c = -$c;
            if ($c === 0) $c = strnatcasecmp($x['t'], $y['t']);
            return $c !== 0 ? $c : $x['id'] <=> $y['id'];
        });
        return array_map(function ($i) { return $i['id']; }, $items);
    }

    // ------------------------------------------------------------------ Fiche : ventes

    public static function get($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::t('achats_articles') . ' WHERE Id = %d', (int) $id));
    }

    /**
     * Articles portant cette référence ISPAG (comparaison sans casse, espaces ignorés en début/fin).
     * @return object[] 0 = inconnu, 1 = ok, >1 = ambigu
     */
    public static function find_by_ref($ref) {
        global $wpdb;
        return (array) $wpdb->get_results($wpdb->prepare(
            'SELECT Id, TypeArticle, ref_article_ispag, TitreArticle FROM ' . self::t('achats_articles') . ' WHERE LOWER(TRIM(ref_article_ispag)) = LOWER(%s) ORDER BY Id ASC',
            trim((string) $ref)
        ));
    }

    public static function current_sales_price($id) {
        global $wpdb;
        $price = $wpdb->get_var($wpdb->prepare(
            'SELECT sales_price FROM ' . self::t('achats_articles_price_history') . ' WHERE article_id = %d AND valid_to IS NULL ORDER BY valid_from DESC LIMIT 1',
            (int) $id
        ));
        if ($price === null) {
            $price = $wpdb->get_var($wpdb->prepare('SELECT sales_price FROM ' . self::t('achats_articles') . ' WHERE Id = %d', (int) $id));
        }
        return (float) $price;
    }

    public static function sales_history($id) {
        global $wpdb;
        return (array) $wpdb->get_results($wpdb->prepare(
            'SELECT h.*, u.display_name FROM ' . self::t('achats_articles_price_history') . ' h
             LEFT JOIN ' . $wpdb->users . ' u ON u.ID = h.changed_by
             WHERE h.article_id = %d ORDER BY h.valid_from DESC, h.Id DESC',
            (int) $id
        ));
    }

    /** Nombre de lignes de projet qui utilisent cet article (suppression interdite si > 0). */
    public static function usage_count($id) {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::t('achats_details_commande') . ' WHERE IdArticleStandard = %d', (int) $id));
    }

    /**
     * Crée un article (titre + type) ; retourne son Id ou 0.
     * Les colonnes NOT NULL sans valeur par défaut reçoivent une valeur vide.
     */
    public static function create($title, $type, $ref = '') {
        global $wpdb;
        $ok = $wpdb->insert(self::t('achats_articles'), [
            'TypeArticle'       => (int) $type,
            'ref_article_ispag' => (string) $ref,
            'CodeBarre'         => '',
            'TitreArticle'      => $title,
            'description_ispag' => '',
            'conception'        => '{}',
            'drawing'           => 0,
            'documentation'     => 0,
            'sales_price'       => 0,
            'delivery_time'     => 0,
            'Poids'             => 0,
            'UnitePoids'        => 'kg',
            'image'             => 0,
        ]);
        return $ok ? (int) $wpdb->insert_id : 0;
    }

    /** Champs de vente modifiables : colonne => [type de nettoyage]. */
    public static function sales_fields() {
        return [
            'TitreArticle'      => 'text',
            'ref_article_ispag' => 'text',
            'CodeBarre'         => 'text',
            'TypeArticle'       => 'int',
            'description_ispag' => 'textarea',
            'delivery_time'     => 'int',
            'Poids'             => 'float',
            'UnitePoids'        => 'text',
            'image'             => 'int',
            'is_active'         => 'int',
            'price_percent'     => 'float',
            'conception'        => 'json',     // configuration technique (JSON), validée par l'appelant
        ];
    }

    /** Met à jour UN champ de vente (édition en ligne). Retourne la valeur nettoyée ou null si refus. */
    public static function update_sales_field($id, $field, $raw) {
        global $wpdb;
        $fields = self::sales_fields();
        if (!isset($fields[$field])) {
            return null;
        }
        switch ($fields[$field]) {
            case 'int':      $value = (int) $raw; $format = '%d'; break;
            case 'float':    $value = (float) str_replace(',', '.', (string) $raw); $format = '%f'; break;
            case 'textarea': $value = sanitize_textarea_field(wp_unslash($raw)); $format = '%s'; break;
            case 'json':     $value = trim((string) wp_unslash($raw)); if ($value === '') $value = '{}'; $format = '%s';
                             $dec = json_decode($value, true);
                             if (is_array($dec)) $value = wp_json_encode($dec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);   // mis en forme : une clé par ligne
                             break;
            default:         $value = sanitize_text_field(wp_unslash($raw)); $format = '%s';
        }
        if ($field === 'TitreArticle' && $value === '') {
            return null;
        }
        if ($field === 'is_active') $value = $value ? 1 : 0;
        if ($field === 'price_percent') { self::ensure_percent_column(); $value = max(0, min(1000, round($value, 2))); }
        $done = $wpdb->update(self::t('achats_articles'), [$field => $value], ['Id' => (int) $id], [$format], ['%d']);
        return $done === false ? null : $value;
    }

    /** Nouveau prix de vente historisé. */
    public static function apply_sales_price($id, $price, $valid_from, $note = '') {
        global $wpdb;
        $h         = self::t('achats_articles_price_history');
        $yesterday = date('Y-m-d', strtotime($valid_from . ' -1 day'));

        $wpdb->query($wpdb->prepare("UPDATE {$h} SET valid_to = %s WHERE article_id = %d AND valid_to IS NULL", $yesterday, (int) $id));
        $ok = $wpdb->insert($h, [
            'article_id'  => (int) $id,
            'sales_price' => (float) $price,
            'valid_from'  => $valid_from,
            'valid_to'    => null,
            'changed_by'  => get_current_user_id(),
            'note'        => $note,
            'created_at'  => current_time('mysql'),
        ], ['%d', '%f', '%s', null, '%d', '%s', '%s']);
        if (!$ok) {
            return false;
        }
        $wpdb->update(self::t('achats_articles'), ['sales_price' => (float) $price], ['Id' => (int) $id], ['%f'], ['%d']);
        return true;
    }

    public static function delete($id) {
        global $wpdb;
        if (self::usage_count($id) > 0) {
            return false;
        }
        $purchase_ids = $wpdb->get_col($wpdb->prepare('SELECT Id FROM ' . self::t('achats_articles_purchase') . ' WHERE article_id = %d', (int) $id));
        foreach ($purchase_ids as $pid) {
            self::delete_purchase((int) $pid);
        }
        $wpdb->delete(self::t('achats_articles_price_history'), ['article_id' => (int) $id], ['%d']);
        return $wpdb->delete(self::t('achats_articles'), ['Id' => (int) $id], ['%d']) !== false;
    }

    // ------------------------------------------------------------------ Fiche : achats

    /**
     * Lignes d'achat d'un article : une par fournisseur (prix d'achat courant).
     * price_since = date d'effet du prix actif (NULL si l'historique est vide) ; is_outdated = prix ancien ou sans date.
     */
    public static function purchases($article_id) {
        global $wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            'SELECT p.*, c.company_name,
                    (SELECT h.valid_from FROM ' . self::t('achats_articles_purchase_price_history') . ' h WHERE h.purchase_id = p.Id AND h.valid_to IS NULL ORDER BY h.valid_from DESC LIMIT 1) AS price_since
             FROM ' . self::t('achats_articles_purchase') . ' p
             LEFT JOIN ' . self::t('ispag_companies') . ' c ON c.Id = p.supplier_id
             WHERE p.article_id = %d ORDER BY c.company_name ASC',
            (int) $article_id
        ));
        $cutoff = self::outdated_cutoff();
        foreach ($rows as $r) {
            $r->is_outdated = ($r->price_since === null || $r->price_since < $cutoff);
        }
        return $rows;
    }

    public static function get_purchase($purchase_id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::t('achats_articles_purchase') . ' WHERE Id = %d', (int) $purchase_id));
    }

    /** Ajoute un fournisseur à un article ; retourne l'Id de la ligne ou 0 (déjà présent / invalide). */
    public static function add_purchase($article_id, $supplier_id, $price, $discount, $currency, $reference, $description, $delivery_days, $valid_from = null, $note = 'Création') {
        global $wpdb;
        $exists = $wpdb->get_var($wpdb->prepare(
            'SELECT Id FROM ' . self::t('achats_articles_purchase') . ' WHERE article_id = %d AND supplier_id = %d',
            (int) $article_id, (int) $supplier_id
        ));
        if ($exists) {
            return 0;
        }
        $ok = $wpdb->insert(self::t('achats_articles_purchase'), [
            'article_id'           => (int) $article_id,
            'supplier_id'          => (int) $supplier_id,
            'supplier_reference'   => $reference,
            'supplier_description' => $description,
            'purchase_price'       => 0,
            'discount'             => 0,
            'currency'             => $currency,
            'delivery_days'        => (int) $delivery_days,
            'proposal'             => 0,
        ]);
        if (!$ok) {
            return 0;
        }
        $purchase_id = (int) $wpdb->insert_id;
        self::apply_purchase_price($purchase_id, $price, $discount, $currency, $valid_from ?: date('Y-m-d'), $note);
        return $purchase_id;
    }

    /** Champs modifiables d'une ligne d'achat (hors prix, historisé à part). */
    public static function purchase_fields() {
        return [
            'supplier_reference'   => 'text',
            'supplier_description' => 'textarea',
            'delivery_days'        => 'int',
        ];
    }

    public static function update_purchase_field($purchase_id, $field, $raw) {
        global $wpdb;
        $fields = self::purchase_fields();
        if (!isset($fields[$field])) {
            return null;
        }
        if ($fields[$field] === 'int') {
            $value = (int) $raw; $format = '%d';
        } elseif ($fields[$field] === 'textarea') {
            $value = sanitize_textarea_field(wp_unslash($raw)); $format = '%s';
        } else {
            $value = sanitize_text_field(wp_unslash($raw)); $format = '%s';
        }
        $done = $wpdb->update(self::t('achats_articles_purchase'), [$field => $value], ['Id' => (int) $purchase_id], [$format], ['%d']);
        return $done === false ? null : $value;
    }

    /** Nouveau prix d'achat historisé (prix, remise en %, devise). */
    public static function apply_purchase_price($purchase_id, $price, $discount, $currency, $valid_from, $note = '') {
        global $wpdb;
        $h         = self::t('achats_articles_purchase_price_history');
        $yesterday = date('Y-m-d', strtotime($valid_from . ' -1 day'));

        $wpdb->query($wpdb->prepare("UPDATE {$h} SET valid_to = %s WHERE purchase_id = %d AND valid_to IS NULL", $yesterday, (int) $purchase_id));
        $ok = $wpdb->insert($h, [
            'purchase_id'    => (int) $purchase_id,
            'purchase_price' => (float) $price,
            'discount'       => (float) $discount,
            'currency'       => $currency,
            'valid_from'     => $valid_from,
            'valid_to'       => null,
            'changed_by'     => get_current_user_id(),
            'note'           => $note,
            'created_at'     => current_time('mysql'),
        ], ['%d', '%f', '%f', '%s', '%s', null, '%d', '%s', '%s']);
        if (!$ok) {
            return false;
        }
        $wpdb->update(self::t('achats_articles_purchase'),
            ['purchase_price' => (float) $price, 'discount' => (float) $discount, 'currency' => $currency],
            ['Id' => (int) $purchase_id], ['%f', '%f', '%s'], ['%d']);
        return true;
    }

    public static function purchase_history($purchase_id) {
        global $wpdb;
        return (array) $wpdb->get_results($wpdb->prepare(
            'SELECT h.*, u.display_name FROM ' . self::t('achats_articles_purchase_price_history') . ' h
             LEFT JOIN ' . $wpdb->users . ' u ON u.ID = h.changed_by
             WHERE h.purchase_id = %d ORDER BY h.valid_from DESC, h.Id DESC',
            (int) $purchase_id
        ));
    }

    public static function delete_purchase($purchase_id) {
        global $wpdb;
        $wpdb->delete(self::t('achats_articles_purchase_price_history'), ['purchase_id' => (int) $purchase_id], ['%d']);
        return $wpdb->delete(self::t('achats_articles_purchase'), ['Id' => (int) $purchase_id], ['%d']) !== false;
    }

    // ------------------------------------------------------------------ Vue fournisseur

    /** Articles d'un fournisseur avec son prix d'achat (pour la fiche fournisseur). */
    public static function articles_of_supplier($supplier_id) {
        global $wpdb;
        return (array) $wpdb->get_results($wpdb->prepare(
            'SELECT p.Id AS purchase_id, p.supplier_reference, p.purchase_price, p.discount, p.currency, p.delivery_days,
                    a.Id AS article_id, a.TitreArticle, a.ref_article_ispag, a.TypeArticle,
                    (SELECT h.valid_from FROM ' . self::t('achats_articles_purchase_price_history') . ' h WHERE h.purchase_id = p.Id AND h.valid_to IS NULL ORDER BY h.valid_from DESC LIMIT 1) AS price_since
             FROM ' . self::t('achats_articles_purchase') . ' p
             INNER JOIN ' . self::t('achats_articles') . ' a ON a.Id = p.article_id
             WHERE p.supplier_id = %d ORDER BY a.TypeArticle ASC, a.TitreArticle ASC',
            (int) $supplier_id
        ));
    }

    // ------------------------------------------------------------------ Documents (médiathèque)

    /** Pièces jointes rattachées à l'article (meta _ispag_std_article_id sur la pièce jointe). */
    public static function documents($article_id) {
        return get_posts([
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => -1,
            'meta_key'       => self::DOC_META,
            'meta_value'     => (int) $article_id,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);
    }

    /** Rattache des pièces jointes existantes à l'article ; retourne le nombre rattaché. */
    public static function attach_documents($article_id, array $attachment_ids) {
        $n = 0;
        foreach (array_unique(array_map('intval', $attachment_ids)) as $aid) {
            if ($aid > 0 && get_post_type($aid) === 'attachment') {
                update_post_meta($aid, self::DOC_META, (int) $article_id);
                $n++;
            }
        }
        return $n;
    }

    /** Détache un document (le fichier reste dans la médiathèque). */
    public static function detach_document($article_id, $attachment_id) {
        if ((int) get_post_meta((int) $attachment_id, self::DOC_META, true) !== (int) $article_id) {
            return false;
        }
        delete_post_meta((int) $attachment_id, self::DOC_META);
        return true;
    }

    // ------------------------------------------------------------------ Export

    /**
     * Lignes d'export CSV (une par article). Les colonnes d'achat ne sont fournies qu'avec $with_purchase.
     * @return array [ [en-têtes], [ligne], … ]
     */
    public static function export_rows(array $args, $with_purchase, $with_prices = false) {
        $types  = self::type_names();
        $result = self::search(array_merge($args, ['all' => true]));

        $head = ['ID', 'Type', 'ISPAG reference', 'Title', 'Description', 'Sales price', 'Weight', 'Weight unit', 'Delivery time (days)'];
        if (!$with_prices) $head = array_values(array_diff($head, ['Sales price']));
        if ($with_purchase) {
            array_push($head, 'Suppliers', 'Nb suppliers', 'Oldest purchase price since', 'Outdated purchase prices');
        }
        $out = [$head];

        foreach ($result['rows'] as $r) {
            $line = [(int) $r->Id, $types[(int) $r->TypeArticle] ?? '', $r->ref_article_ispag, $r->TitreArticle,
                     preg_replace('/\s+/', ' ', (string) $r->description_ispag),
                     number_format((float) $r->current_price, 2, '.', ''), (float) $r->Poids, $r->UnitePoids, (int) $r->delivery_time];
            if (!$with_prices) array_splice($line, 5, 1);   // colonne « Sales price »
            if ($with_purchase) {
                $names = [];
                $oldest = '';
                foreach (self::purchases($r->Id) as $p) {
                    $net = (float) $p->purchase_price * (1 - (float) $p->discount / 100);
                    $names[] = sprintf('%s: %s %s%s', $p->company_name ?: ('#' . $p->supplier_id), number_format($net, 2, '.', ''), $p->currency, $p->price_since ? ' (' . $p->price_since . ')' : '');
                    if ($p->price_since && ($oldest === '' || $p->price_since < $oldest)) {
                        $oldest = $p->price_since;
                    }
                }
                array_push($line, implode(' | ', $names), (int) $r->nb_suppliers, $oldest, (int) $r->nb_outdated);
            }
            $out[] = $line;
        }
        return $out;
    }

    public static function article_url($article_id) {
        return home_url('/article-standard/' . (int) $article_id . '/');
    }
}
