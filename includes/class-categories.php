<?php
/**
 * EC-CUBE カテゴリ情報取得クラス
 *
 * EC-CUBE 4系テーブル:
 * - dtb_category: カテゴリマスタ（階層構造対応）
 */

if (!defined('ABSPATH')) {
    exit;
}

class WPECB_Categories
{
    private $db;
    private $cache;

    public function __construct(WPECB_Database $db, WPECB_Cache $cache)
    {
        $this->db    = $db;
        $this->cache = $cache;
    }

    /**
     * カテゴリ一覧をツリー構造で取得
     */
    public function get_categories($parent_id = null)
    {
        $cache_key = 'categories_tree_' . ($parent_id ?? 'all');
        $cached    = $this->cache->get($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $rows = $this->db->query(
            "SELECT
                c.id,
                c.name,
                c.hierarchy,
                c.sort_no,
                c.parent_category_id,
                c.create_date,
                c.update_date,
                (SELECT COUNT(*) FROM dtb_product_category pc WHERE pc.category_id = c.id) as product_count
            FROM dtb_category c
            ORDER BY c.hierarchy ASC, c.sort_no ASC"
        );

        if (!$rows) {
            return [];
        }

        $tree = $this->build_tree($rows, $parent_id);
        $this->cache->set($cache_key, $tree);
        return $tree;
    }

    /**
     * フラットなカテゴリ一覧を取得
     */
    public function get_categories_flat()
    {
        $cache_key = 'categories_flat';
        $cached    = $this->cache->get($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $rows = $this->db->query(
            "SELECT
                c.id,
                c.name,
                c.hierarchy,
                c.sort_no,
                c.parent_category_id,
                (SELECT COUNT(*) FROM dtb_product_category pc WHERE pc.category_id = c.id) as product_count
            FROM dtb_category c
            ORDER BY c.hierarchy ASC, c.sort_no ASC"
        );

        $result = $rows ?: [];
        $this->cache->set($cache_key, $result);
        return $result;
    }

    /**
     * 特定カテゴリの情報を取得
     */
    public function get_category($category_id)
    {
        $row = $this->db->get_row(
            "SELECT
                c.id,
                c.name,
                c.hierarchy,
                c.sort_no,
                c.parent_category_id,
                c.create_date,
                c.update_date,
                (SELECT COUNT(*) FROM dtb_product_category pc WHERE pc.category_id = c.id) as product_count
            FROM dtb_category c
            WHERE c.id = ?",
            [$category_id]
        );

        if (!$row) {
            return null;
        }

        // パンくずリスト（祖先カテゴリ）を取得
        $row['breadcrumb'] = $this->get_breadcrumb($category_id);
        return $row;
    }

    /**
     * パンくずリスト用の祖先カテゴリを取得
     */
    public function get_breadcrumb($category_id)
    {
        $breadcrumb = [];
        $current_id = $category_id;
        $safety     = 0; // 無限ループ防止

        while ($current_id !== null && $safety < 10) {
            $row = $this->db->get_row(
                "SELECT id, name, parent_category_id FROM dtb_category WHERE id = ?",
                [$current_id]
            );
            if (!$row) {
                break;
            }
            array_unshift($breadcrumb, ['id' => $row['id'], 'name' => $row['name']]);
            $current_id = $row['parent_category_id'];
            $safety++;
        }

        return $breadcrumb;
    }

    /**
     * フラットな配列からツリー構造を構築
     */
    private function build_tree($rows, $parent_id = null)
    {
        $tree = [];
        foreach ($rows as $row) {
            if ($row['parent_category_id'] == $parent_id) {
                $children = $this->build_tree($rows, $row['id']);
                if (!empty($children)) {
                    $row['children'] = $children;
                }
                $tree[] = $row;
            }
        }
        return $tree;
    }
}
