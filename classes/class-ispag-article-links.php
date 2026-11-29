<?php
defined('ABSPATH') || exit;

/**
 * Liens « accessoire → article » entre articles standard (ex. un corps de chauffe précis lié à un réservoir précis).
 * Table achats_articles_links : une ligne = « accessory_id est un accessoire de article_id ». Un lien est orienté
 * (l'accessoire est le côté qui est coché dans la liste, l'article est le produit auquel il se rapporte).
 * Utilisé par la liste de prix PDF (pages accessoires après les pages prix d'un chapitre).
 */
class ISPAG_Article_Links {

    const OPTION = 'ispag_article_links_table';

    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'achats_articles_links';
    }

    /** Crée la table une seule fois (option de contrôle). */
    public static function ensure_table() {
        if (get_option(self::OPTION)) return;
        global $wpdb;
        $table = self::table();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$table} (
            accessory_id BIGINT(20) UNSIGNED NOT NULL,
            article_id BIGINT(20) UNSIGNED NOT NULL,
            PRIMARY KEY  (accessory_id, article_id),
            KEY article_id (article_id)
        ) {$wpdb->get_charset_collate()};");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) update_option(self::OPTION, 1, true);
    }

    /**
     * Lie chaque accessoire de $accessory_ids à chaque article de $article_ids (les liens existants sont conservés ; un article ne se lie pas à lui-même).
     * @return int nombre de liens créés
     */
    public static function link(array $accessory_ids, array $article_ids) {
        global $wpdb;
        $n = 0;
        foreach (self::ids($accessory_ids) as $acc) {
            foreach (self::ids($article_ids) as $art) {
                if ($acc === $art) continue;
                $n += (int) $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . self::table() . ' (accessory_id, article_id) VALUES (%d, %d)', $acc, $art));
            }
        }
        return $n;
    }

    /** Supprime les liens entre ces accessoires et ces articles. @return int nombre de liens supprimés */
    public static function unlink(array $accessory_ids, array $article_ids) {
        global $wpdb;
        $acc = self::ids($accessory_ids);
        $art = self::ids($article_ids);
        if (!$acc || !$art) return 0;
        return (int) $wpdb->query('DELETE FROM ' . self::table() . ' WHERE accessory_id IN (' . implode(',', $acc) . ') AND article_id IN (' . implode(',', $art) . ')');
    }

    /** Articles auxquels cet article est lié comme accessoire : [['Id', 'ref', 'title'], …]. */
    public static function products_of($accessory_id) {
        return self::fetch('l.article_id', 'l.accessory_id', (int) $accessory_id);
    }

    /** Accessoires liés à cet article : [['Id', 'ref', 'title'], …]. */
    public static function accessories_of($article_id) {
        return self::fetch('l.accessory_id', 'l.article_id', (int) $article_id);
    }

    private static function fetch($select_col, $where_col, $id) {
        global $wpdb;
        $a = $wpdb->prefix . 'achats_articles';
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT a.Id, a.ref_article_ispag AS ref, a.TitreArticle AS title FROM " . self::table() . " l INNER JOIN {$a} a ON a.Id = {$select_col} WHERE {$where_col} = %d ORDER BY a.TitreArticle ASC",
            $id
        ), ARRAY_A);
        return array_map(function ($r) { return ['Id' => (int) $r['Id'], 'ref' => (string) $r['ref'], 'title' => (string) $r['title']]; }, $rows);
    }

    /**
     * Tous les liens des articles donnés : accessoire (clé) => liste des ids d'articles auxquels il est lié, restreint à $article_ids.
     * @return array<int, int[]>
     */
    public static function map_for_articles(array $article_ids) {
        global $wpdb;
        $ids = self::ids($article_ids);
        if (!$ids) return [];
        $rows = (array) $wpdb->get_results('SELECT accessory_id, article_id FROM ' . self::table() . ' WHERE article_id IN (' . implode(',', $ids) . ')', ARRAY_A);
        $map = [];
        foreach ($rows as $r) $map[(int) $r['accessory_id']][] = (int) $r['article_id'];
        return $map;
    }

    /** Recherche d'articles (liste de choix) : référence ou titre contient $q ; 20 résultats au plus. */
    public static function search_articles($q) {
        global $wpdb;
        $q = trim((string) $q);
        if (mb_strlen($q) < 2) return [];
        $like = '%' . $wpdb->esc_like($q) . '%';
        $a = $wpdb->prefix . 'achats_articles';
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT Id, ref_article_ispag AS ref, TitreArticle AS title FROM {$a} WHERE (TitreArticle LIKE %s OR ref_article_ispag LIKE %s) ORDER BY TitreArticle ASC LIMIT 20",
            $like, $like
        ), ARRAY_A);
        return array_map(function ($r) { return ['Id' => (int) $r['Id'], 'ref' => (string) $r['ref'], 'title' => (string) $r['title']]; }, $rows);
    }

    private static function ids(array $ids) {
        return array_values(array_unique(array_filter(array_map('absint', $ids))));
    }
}
