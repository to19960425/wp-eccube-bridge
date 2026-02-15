<?php
/**
 * EC-CUBEデータベース接続クラス
 */

if (!defined('ABSPATH')) {
    exit;
}

class WPECB_Database
{
    private $pdo = null;
    private $settings;
    private $last_error = '';

    public function __construct()
    {
        $this->settings = get_option('wpecb_settings', []);
    }

    /**
     * PDO接続を取得（遅延接続）
     */
    public function get_connection()
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        $host     = $this->settings['db_host'] ?? 'localhost';
        $dbname   = $this->settings['db_name'] ?? '';
        $user     = $this->settings['db_user'] ?? '';
        $password = $this->settings['db_password'] ?? '';
        $port     = $this->settings['db_port'] ?? '3306';

        if (empty($dbname) || empty($user)) {
            $this->last_error = 'データベース設定が未入力です。管理画面から設定してください。';
            return null;
        }

        try {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbname);
            $this->pdo = new PDO($dsn, $user, $password, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4",
            ]);
            return $this->pdo;
        } catch (PDOException $e) {
            $this->last_error = 'EC-CUBEデータベース接続エラー: ' . $e->getMessage();
            error_log('[WP EC-CUBE Bridge] ' . $this->last_error);
            return null;
        }
    }

    /**
     * SELECT クエリを実行
     */
    public function query($sql, $params = [])
    {
        $pdo = $this->get_connection();
        if (!$pdo) {
            return false;
        }

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            $this->last_error = 'クエリエラー: ' . $e->getMessage();
            error_log('[WP EC-CUBE Bridge] ' . $this->last_error . ' SQL: ' . $sql);
            return false;
        }
    }

    /**
     * 単一行を取得
     */
    public function get_row($sql, $params = [])
    {
        $pdo = $this->get_connection();
        if (!$pdo) {
            return false;
        }

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch();
        } catch (PDOException $e) {
            $this->last_error = 'クエリエラー: ' . $e->getMessage();
            error_log('[WP EC-CUBE Bridge] ' . $this->last_error);
            return false;
        }
    }

    /**
     * テーブル名を取得（プレフィックス付き）
     */
    public function table($name)
    {
        $prefix = $this->settings['db_prefix'] ?? 'dtb_';
        return $prefix . $name;
    }

    /**
     * マスタテーブル名を取得（mtb_プレフィックス）
     */
    public function master_table($name)
    {
        return 'mtb_' . $name;
    }

    /**
     * 接続テスト
     */
    public function test_connection()
    {
        $pdo = $this->get_connection();
        if (!$pdo) {
            return ['success' => false, 'message' => $this->last_error];
        }

        try {
            // EC-CUBEのテーブルが存在するか確認
            $stmt = $pdo->query("SHOW TABLES LIKE 'dtb_product'");
            if ($stmt->rowCount() > 0) {
                return ['success' => true, 'message' => 'EC-CUBEデータベースに正常に接続できました。'];
            } else {
                return ['success' => false, 'message' => '接続は成功しましたが、EC-CUBEのテーブルが見つかりません。データベース名を確認してください。'];
            }
        } catch (PDOException $e) {
            return ['success' => false, 'message' => '接続テストエラー: ' . $e->getMessage()];
        }
    }

    /**
     * 最後のエラーメッセージを取得
     */
    public function get_last_error()
    {
        return $this->last_error;
    }

    /**
     * EC-CUBEのベースURL取得
     */
    public function get_eccube_url()
    {
        return rtrim($this->settings['eccube_url'] ?? '', '/');
    }
}
