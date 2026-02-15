<?php
/**
 * EC-CUBE 在庫情報取得クラス
 *
 * EC-CUBE 4系では在庫は dtb_product_class テーブルで管理
 */

if (!defined('ABSPATH')) {
    exit;
}

class WPECB_Stock
{
    private $db;
    private $cache;

    public function __construct(WPECB_Database $db, WPECB_Cache $cache)
    {
        $this->db    = $db;
        $this->cache = $cache;
    }

    /**
     * 商品の在庫情報を取得
     */
    public function get_stock($product_id)
    {
        // 在庫はリアルタイム性が重要なのでキャッシュTTLを短めに
        $cache_key = 'stock_' . $product_id;
        $cached    = $this->cache->get($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $rows = $this->db->query(
            "SELECT
                pc.id as product_class_id,
                pc.stock,
                pc.stock_unlimited,
                pc.sale_type_id,
                pc.price02 as selling_price,
                cs1.name as class_category_name1,
                cs2.name as class_category_name2
            FROM dtb_product_class pc
            LEFT JOIN dtb_class_category cs1 ON pc.class_category_id1 = cs1.id
            LEFT JOIN dtb_class_category cs2 ON pc.class_category_id2 = cs2.id
            WHERE pc.product_id = ?
              AND pc.visible = 1
            ORDER BY pc.sort_no ASC",
            [$product_id]
        );

        if ($rows === false) {
            return null;
        }

        $result = [
            'product_id' => $product_id,
            'variants'   => [],
            'summary'    => [
                'total_stock'     => 0,
                'in_stock'        => false,
                'has_unlimited'   => false,
                'variant_count'   => count($rows),
            ],
        ];

        foreach ($rows as $row) {
            $variant = [
                'product_class_id' => $row['product_class_id'],
                'stock'            => $row['stock_unlimited'] ? null : (int) $row['stock'],
                'unlimited'        => (bool) $row['stock_unlimited'],
                'in_stock'         => $row['stock_unlimited'] || $row['stock'] > 0,
                'selling_price'    => $row['selling_price'],
                'label'            => $this->build_variant_label($row),
            ];

            $result['variants'][] = $variant;

            if ($row['stock_unlimited']) {
                $result['summary']['has_unlimited'] = true;
                $result['summary']['in_stock']      = true;
            } elseif ($row['stock'] > 0) {
                $result['summary']['total_stock'] += (int) $row['stock'];
                $result['summary']['in_stock']     = true;
            }
        }

        // 在庫キャッシュは5分
        $this->cache->set($cache_key, $result, 300);
        return $result;
    }

    /**
     * 在庫切れ商品一覧を取得
     */
    public function get_out_of_stock_products($limit = 50)
    {
        $cache_key = 'out_of_stock';
        $cached    = $this->cache->get($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $rows = $this->db->query(
            "SELECT
                p.id,
                p.name,
                p.update_date
            FROM dtb_product p
            WHERE p.product_status_id = 1
              AND p.id NOT IN (
                  SELECT DISTINCT product_id
                  FROM dtb_product_class
                  WHERE visible = 1 AND (stock_unlimited = 1 OR stock > 0)
              )
            ORDER BY p.update_date DESC
            LIMIT ?",
            [(int) $limit]
        );

        $result = $rows ?: [];
        $this->cache->set($cache_key, $result, 300);
        return $result;
    }

    /**
     * 在庫僅少商品一覧を取得
     */
    public function get_low_stock_products($threshold = 5, $limit = 50)
    {
        $rows = $this->db->query(
            "SELECT
                p.id,
                p.name,
                SUM(CASE WHEN pc.stock_unlimited = 0 THEN COALESCE(pc.stock, 0) ELSE 0 END) as total_stock
            FROM dtb_product p
            JOIN dtb_product_class pc ON p.id = pc.product_id AND pc.visible = 1
            WHERE p.product_status_id = 1
              AND pc.stock_unlimited = 0
            GROUP BY p.id, p.name
            HAVING total_stock > 0 AND total_stock <= ?
            ORDER BY total_stock ASC
            LIMIT ?",
            [(int) $threshold, (int) $limit]
        );

        return $rows ?: [];
    }

    /**
     * 規格ラベルを構築
     */
    private function build_variant_label($row)
    {
        $parts = [];
        if (!empty($row['class_category_name1'])) {
            $parts[] = $row['class_category_name1'];
        }
        if (!empty($row['class_category_name2'])) {
            $parts[] = $row['class_category_name2'];
        }
        return implode(' / ', $parts) ?: 'デフォルト';
    }
}
