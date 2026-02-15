<?php
/**
 * EC-CUBE 会員情報取得クラス
 *
 * EC-CUBE 4系テーブル:
 * - dtb_customer: 会員マスタ
 *
 * ⚠ 注意: 会員情報は個人情報です。
 * パスワードハッシュは絶対に返しません。
 * WordPressの権限チェックを必ず行ってください。
 */

if (!defined('ABSPATH')) {
    exit;
}

class WPECB_Members
{
    private $db;
    private $cache;

    public function __construct(WPECB_Database $db, WPECB_Cache $cache)
    {
        $this->db    = $db;
        $this->cache = $cache;
    }

    /**
     * 会員情報を取得（管理者権限チェック付き）
     *
     * ⚠ セキュリティ: current_user_can('manage_options') を前提とする
     */
    public function get_member($customer_id)
    {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', '権限がありません');
        }

        return $this->db->get_row(
            "SELECT
                c.id,
                c.name01,
                c.name02,
                c.kana01,
                c.kana02,
                c.email,
                c.pref_id,
                c.addr01,
                c.addr02,
                c.postal_code,
                c.phone_number,
                c.birth,
                c.sex_id,
                c.job_id,
                c.status as customer_status_id,
                c.point,
                c.create_date,
                c.update_date,
                c.last_buy_date,
                c.buy_times,
                c.buy_total,
                c.note
            FROM dtb_customer c
            WHERE c.id = ?",
            [$customer_id]
        );
    }

    /**
     * 会員一覧を取得（管理者権限チェック付き）
     */
    public function get_members($params = [])
    {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', '権限がありません');
        }

        $defaults = [
            'limit'  => 20,
            'offset' => 0,
            'status' => null, // 1=仮会員, 2=本会員
        ];
        $params = array_merge($defaults, $params);

        $where = [];
        $bind  = [];

        if ($params['status'] !== null) {
            $where[] = 'c.status = ?';
            $bind[]  = (int) $params['status'];
        }

        $where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

        $sql = "
            SELECT
                c.id,
                c.name01,
                c.name02,
                c.email,
                c.status as customer_status_id,
                c.point,
                c.buy_times,
                c.buy_total,
                c.last_buy_date,
                c.create_date
            FROM dtb_customer c
            {$where_sql}
            ORDER BY c.create_date DESC
            LIMIT ? OFFSET ?
        ";

        $bind[] = (int) $params['limit'];
        $bind[] = (int) $params['offset'];

        return $this->db->query($sql, $bind) ?: [];
    }

    /**
     * 会員数を取得
     */
    public function get_member_count($status = null)
    {
        if (!current_user_can('manage_options')) {
            return 0;
        }

        $where = '';
        $bind  = [];

        if ($status !== null) {
            $where = 'WHERE status = ?';
            $bind[] = (int) $status;
        }

        $row = $this->db->get_row("SELECT COUNT(*) as total FROM dtb_customer {$where}", $bind);
        return $row ? (int) $row['total'] : 0;
    }

    /**
     * メールアドレスで会員を検索
     */
    public function find_by_email($email)
    {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', '権限がありません');
        }

        return $this->db->get_row(
            "SELECT
                c.id,
                c.name01,
                c.name02,
                c.email,
                c.status as customer_status_id,
                c.point,
                c.create_date
            FROM dtb_customer c
            WHERE c.email = ?",
            [$email]
        );
    }

    /**
     * EC-CUBEのメールアドレスで認証確認
     * （パスワードハッシュは取得せず、存在確認のみ）
     *
     * @return bool メールアドレスがEC-CUBEに本会員として登録されているか
     */
    public function is_registered_member($email)
    {
        $row = $this->db->get_row(
            "SELECT id FROM dtb_customer WHERE email = ? AND status = 2",
            [$email]
        );
        return !empty($row);
    }

    /**
     * 会員の購入統計サマリー
     */
    public function get_member_stats()
    {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', '権限がありません');
        }

        $cache_key = 'member_stats';
        $cached    = $this->cache->get($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $result = $this->db->get_row(
            "SELECT
                COUNT(*) as total_members,
                SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) as active_members,
                SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as provisional_members,
                AVG(buy_times) as avg_purchases,
                AVG(buy_total) as avg_total_spent,
                SUM(point) as total_points
            FROM dtb_customer"
        );

        if ($result) {
            $result['avg_purchases']   = round((float) $result['avg_purchases'], 1);
            $result['avg_total_spent'] = round((float) $result['avg_total_spent']);
        }

        $this->cache->set($cache_key, $result, 1800);
        return $result;
    }
}
