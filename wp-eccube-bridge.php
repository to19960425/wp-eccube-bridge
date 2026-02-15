<?php
/**
 * Plugin Name: WP EC-CUBE Bridge
 * Plugin URI: https://github.com/your-repo/wp-eccube-bridge
 * Description: EC-CUBE 4系のデータベースに直接接続し、商品情報・カテゴリ・在庫・会員情報をWordPressから取得するプラグイン
 * Version: 1.0.0
 * Author: Green Oshima
 * Author URI: https://example.com
 * License: GPL v2 or later
 * Text Domain: wp-eccube-bridge
 * Domain Path: /languages
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

// プラグイン定数
define('WPECB_VERSION', '1.0.0');
define('WPECB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WPECB_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WPECB_PLUGIN_BASENAME', plugin_basename(__FILE__));

// コアクラスの読み込み
require_once WPECB_PLUGIN_DIR . 'includes/class-database.php';
require_once WPECB_PLUGIN_DIR . 'includes/class-products.php';
require_once WPECB_PLUGIN_DIR . 'includes/class-categories.php';
require_once WPECB_PLUGIN_DIR . 'includes/class-stock.php';
require_once WPECB_PLUGIN_DIR . 'includes/class-members.php';
require_once WPECB_PLUGIN_DIR . 'includes/class-shortcodes.php';
require_once WPECB_PLUGIN_DIR . 'includes/class-cache.php';

// 管理画面
if (is_admin()) {
    require_once WPECB_PLUGIN_DIR . 'admin/class-admin.php';
}

/**
 * メインプラグインクラス
 */
class WP_ECCUBE_Bridge
{
    private static $instance = null;

    public $db;
    public $products;
    public $categories;
    public $stock;
    public $members;
    public $cache;

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        $this->init();
    }

    private function init()
    {
        // コンポーネント初期化
        $this->cache      = new WPECB_Cache();
        $this->db         = new WPECB_Database();
        $this->products   = new WPECB_Products($this->db, $this->cache);
        $this->categories = new WPECB_Categories($this->db, $this->cache);
        $this->stock      = new WPECB_Stock($this->db, $this->cache);
        $this->members    = new WPECB_Members($this->db, $this->cache);

        // ショートコード登録
        new WPECB_Shortcodes($this);

        // 管理画面
        if (is_admin()) {
            new WPECB_Admin($this);
        }

        // REST API エンドポイント登録
        add_action('rest_api_init', [$this, 'register_rest_routes']);
    }

    /**
     * WordPress REST APIエンドポイント登録
     * WordPress側のテーマやJSからも利用可能
     */
    public function register_rest_routes()
    {
        $namespace = 'eccube-bridge/v1';

        register_rest_route($namespace, '/products', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rest_get_products'],
            'permission_callback' => '__return_true',
            'args'                => [
                'limit'       => ['default' => 10, 'sanitize_callback' => 'absint'],
                'offset'      => ['default' => 0, 'sanitize_callback' => 'absint'],
                'category_id' => ['default' => null, 'sanitize_callback' => 'absint'],
            ],
        ]);

        register_rest_route($namespace, '/products/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rest_get_product'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($namespace, '/categories', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rest_get_categories'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($namespace, '/stock/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rest_get_stock'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function rest_get_products($request)
    {
        $params = [
            'limit'       => $request->get_param('limit'),
            'offset'      => $request->get_param('offset'),
            'category_id' => $request->get_param('category_id'),
        ];
        return rest_ensure_response($this->products->get_products($params));
    }

    public function rest_get_product($request)
    {
        $product = $this->products->get_product((int) $request['id']);
        if (!$product) {
            return new WP_Error('not_found', '商品が見つかりません', ['status' => 404]);
        }
        return rest_ensure_response($product);
    }

    public function rest_get_categories($request)
    {
        return rest_ensure_response($this->categories->get_categories());
    }

    public function rest_get_stock($request)
    {
        $stock = $this->stock->get_stock((int) $request['id']);
        if ($stock === null) {
            return new WP_Error('not_found', '在庫情報が見つかりません', ['status' => 404]);
        }
        return rest_ensure_response($stock);
    }
}

// プラグイン初期化
function wpecb()
{
    return WP_ECCUBE_Bridge::get_instance();
}

add_action('plugins_loaded', 'wpecb');

// アクティベーション / ディアクティベーション
register_activation_hook(__FILE__, function () {
    // デフォルト設定を保存
    $defaults = [
        'db_host'     => 'localhost',
        'db_name'     => 'eccube_db',
        'db_user'     => '',
        'db_password' => '',
        'db_port'     => '3306',
        'db_prefix'   => 'dtb_',
        'cache_ttl'   => 3600,
        'eccube_url'  => '',
    ];
    if (!get_option('wpecb_settings')) {
        add_option('wpecb_settings', $defaults);
    }
});

register_deactivation_hook(__FILE__, function () {
    // キャッシュをクリア
    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_wpecb_%'");
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_wpecb_%'");
});
