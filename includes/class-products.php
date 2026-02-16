<?php
/**
 * EC-CUBE 商品情報取得クラス
 *
 * EC-CUBE 4系のテーブル構造に対応:
 * - dtb_product: 商品マスタ
 * - dtb_product_class: 商品規格（価格・在庫）
 * - dtb_product_image: 商品画像
 * - dtb_product_category: 商品カテゴリ紐付け
 */

if (!defined('ABSPATH')) {
    exit;
}

class WPECB_Products
{
    private $db;
    private $cache;

    public function __construct(WPECB_Database $db, WPECB_Cache $cache)
    {
        $this->db    = $db;
        $this->cache = $cache;
    }

    /**
     * 商品一覧を取得
     *
     * @param array $params {
     *     @type int    $limit       取得件数（デフォルト: 10）
     *     @type int    $offset      オフセット（デフォルト: 0）
     *     @type int    $category_id カテゴリIDで絞り込み
     *     @type string $order_by    ソート項目（デフォルト: update_date）
     *     @type string $order       ソート順（デフォルト: DESC）
     *     @type bool   $visible_only 公開中のみ（デフォルト: true）
     * }
     * @return array
     */
    public function get_products($params = [])
    {
        $defaults = [
            'limit'        => 10,
            'offset'       => 0,
            'category_id'  => null,
            'order_by'     => 'update_date',
            'order'        => 'DESC',
            'visible_only' => true,
        ];
        $params = array_merge($defaults, $params);

        // キャッシュキー生成
        $cache_key = 'products_' . md5(serialize($params));
        $cached    = $this->cache->get($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $where_clauses = [];
        $bind_params   = [];

        // 公開ステータス（1 = 公開）
        if ($params['visible_only']) {
            $where_clauses[] = 'p.product_status_id = ?';
            $bind_params[]   = 1;
        }

        // カテゴリ絞り込み
        if ($params['category_id']) {
            $where_clauses[] = 'p.id IN (SELECT product_id FROM dtb_product_category WHERE category_id = ?)';
            $bind_params[]   = (int) $params['category_id'];
        }

        $where_sql = !empty($where_clauses) ? 'WHERE ' . implode(' AND ', $where_clauses) : '';

        // ソートカラムをホワイトリストで検証
        $allowed_order = ['update_date', 'create_date', 'name', 'id'];
        $order_by      = in_array($params['order_by'], $allowed_order) ? $params['order_by'] : 'update_date';
        $order         = strtoupper($params['order']) === 'ASC' ? 'ASC' : 'DESC';

        $sql = "
            SELECT
                p.id,
                p.name,
                p.description_detail,
                p.description_list,
                p.note,
                p.product_status_id,
                p.create_date,
                p.update_date,
                p.search_word
            FROM dtb_product p
            {$where_sql}
            ORDER BY p.{$order_by} {$order}
            LIMIT ? OFFSET ?
        ";

        $bind_params[] = (int) $params['limit'];
        $bind_params[] = (int) $params['offset'];

        $products = $this->db->query($sql, $bind_params);

        if ($products === false) {
            return [];
        }

        // 各商品に価格・画像情報を付加
        foreach ($products as &$product) {
            $product['prices'] = $this->get_product_prices($product['id']);
            $product['images'] = $this->get_product_images($product['id']);
            $product['categories'] = $this->get_product_categories($product['id']);
        }

        $this->cache->set($cache_key, $products);
        return $products;
    }

    /**
     * 商品総数を取得
     */
    public function get_product_count($params = [])
    {
        $where = '';
        $bind  = [];

        if (!empty($params['visible_only'])) {
            $where = 'WHERE product_status_id = ?';
            $bind[] = 1;
        }

        $row = $this->db->get_row("SELECT COUNT(*) as total FROM dtb_product {$where}", $bind);
        return $row ? (int) $row['total'] : 0;
    }

    /**
     * 商品詳細を取得
     */
    public function get_product($product_id)
    {
        $cache_key = 'product_' . $product_id;
        $cached    = $this->cache->get($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $product = $this->db->get_row(
            "SELECT
                p.id,
                p.name,
                p.description_detail,
                p.description_list,
                p.note,
                p.product_status_id,
                p.free_area,
                p.create_date,
                p.update_date,
                p.search_word
            FROM dtb_product p
            WHERE p.id = ?",
            [$product_id]
        );

        if (!$product) {
            return null;
        }

        $product['prices']     = $this->get_product_prices($product_id);
        $product['images']     = $this->get_product_images($product_id);
        $product['categories'] = $this->get_product_categories($product_id);
        $product['stock']      = $this->get_product_stock_info($product_id);

        $this->cache->set($cache_key, $product);
        return $product;
    }

    /**
     * 商品の価格情報を取得（商品規格テーブルから）
     */
    private function get_product_prices($product_id)
    {
        $rows = $this->db->query(
            "SELECT
                pc.id as product_class_id,
                pc.product_code,
                pc.price01,
                pc.price02,
                pc.stock,
                pc.stock_unlimited,
                pc.sale_type_id,
                cs1.name as class_category_name1,
                cs2.name as class_category_name2
            FROM dtb_product_class pc
            LEFT JOIN dtb_class_category cs1 ON pc.class_category_id1 = cs1.id
            LEFT JOIN dtb_class_category cs2 ON pc.class_category_id2 = cs2.id
            WHERE pc.product_id = ?
              AND pc.visible = 1
            ORDER BY pc.id ASC",
            [$product_id]
        );

        return $rows ?: [];
    }

    /**
     * 商品画像を取得
     */
    private function get_product_images($product_id)
    {
        $rows = $this->db->query(
            "SELECT
                file_name,
                sort_no
            FROM dtb_product_image
            WHERE product_id = ?
            ORDER BY sort_no ASC",
            [$product_id]
        );

        if (!$rows) {
            return [];
        }

        $eccube_url = $this->db->get_eccube_url();
        foreach ($rows as &$row) {
            // EC-CUBEの画像パスを完全URLに変換
            $row['url'] = $eccube_url
                ? $eccube_url . '/html/upload/save_image/' . $row['file_name']
                : $row['file_name'];
        }

        return $rows;
    }

    /**
     * 商品のカテゴリ情報を取得
     */
    private function get_product_categories($product_id)
    {
        return $this->db->query(
            "SELECT
                c.id,
                c.name,
                c.hierarchy,
                c.sort_no
            FROM dtb_product_category pc
            JOIN dtb_category c ON pc.category_id = c.id
            WHERE pc.product_id = ?
            ORDER BY c.sort_no ASC",
            [$product_id]
        ) ?: [];
    }

    /**
     * 商品の在庫情報サマリー
     */
    private function get_product_stock_info($product_id)
    {
        $row = $this->db->get_row(
            "SELECT
                SUM(CASE WHEN stock_unlimited = 1 THEN 1 ELSE 0 END) as unlimited_count,
                SUM(CASE WHEN stock_unlimited = 0 THEN COALESCE(stock, 0) ELSE 0 END) as total_stock,
                COUNT(*) as variant_count
            FROM dtb_product_class
            WHERE product_id = ? AND visible = 1",
            [$product_id]
        );

        if (!$row) {
            return null;
        }

        return [
            'total_stock'     => (int) $row['total_stock'],
            'unlimited_count' => (int) $row['unlimited_count'],
            'variant_count'   => (int) $row['variant_count'],
            'in_stock'        => $row['unlimited_count'] > 0 || $row['total_stock'] > 0,
        ];
    }

    /**
     * 商品をキーワードで検索
     */
    public function search_products($keyword, $limit = 10)
    {
        $like = '%' . $keyword . '%';
        return $this->db->query(
            "SELECT
                p.id, p.name, p.description_list, p.update_date
            FROM dtb_product p
            WHERE p.product_status_id = 1
              AND (p.name LIKE ? OR p.search_word LIKE ? OR p.description_list LIKE ?)
            ORDER BY p.update_date DESC
            LIMIT ?",
            [$like, $like, $like, (int) $limit]
        ) ?: [];
    }
}
