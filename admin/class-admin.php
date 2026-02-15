<?php
/**
 * 管理画面設定ページ
 */

if (!defined('ABSPATH')) {
    exit;
}

class WPECB_Admin
{
    private $bridge;

    public function __construct(WP_ECCUBE_Bridge $bridge)
    {
        $this->bridge = $bridge;

        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_styles']);
        add_action('wp_ajax_wpecb_test_connection', [$this, 'ajax_test_connection']);
        add_action('wp_ajax_wpecb_clear_cache', [$this, 'ajax_clear_cache']);
    }

    public function add_menu()
    {
        add_options_page(
            'EC-CUBE Bridge 設定',
            'EC-CUBE Bridge',
            'manage_options',
            'wpecb-settings',
            [$this, 'render_settings_page']
        );
    }

    public function enqueue_styles($hook)
    {
        if ($hook !== 'settings_page_wpecb-settings') {
            return;
        }
        wp_enqueue_style('wpecb-admin', WPECB_PLUGIN_URL . 'assets/css/admin.css', [], WPECB_VERSION);
    }

    public function register_settings()
    {
        register_setting('wpecb_settings_group', 'wpecb_settings', [
            'sanitize_callback' => [$this, 'sanitize_settings'],
        ]);
    }

    public function sanitize_settings($input)
    {
        $sanitized = [];
        $sanitized['db_host']     = sanitize_text_field($input['db_host'] ?? 'localhost');
        $sanitized['db_name']     = sanitize_text_field($input['db_name'] ?? '');
        $sanitized['db_user']     = sanitize_text_field($input['db_user'] ?? '');
        $sanitized['db_password'] = $input['db_password'] ?? ''; // パスワードはそのまま保存
        $sanitized['db_port']     = sanitize_text_field($input['db_port'] ?? '3306');
        $sanitized['db_prefix']   = sanitize_text_field($input['db_prefix'] ?? 'dtb_');
        $sanitized['cache_ttl']   = absint($input['cache_ttl'] ?? 3600);
        $sanitized['eccube_url']  = esc_url_raw($input['eccube_url'] ?? '');
        return $sanitized;
    }

    public function render_settings_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = get_option('wpecb_settings', []);
        ?>
        <div class="wrap wpecb-admin">
            <h1>🛒 EC-CUBE Bridge 設定</h1>

            <form method="post" action="options.php">
                <?php settings_fields('wpecb_settings_group'); ?>

                <div class="wpecb-section">
                    <h2>データベース接続設定</h2>
                    <p class="description">EC-CUBEのデータベース接続情報を入力してください。<br>EC-CUBEの <code>.env</code> ファイルの <code>DATABASE_URL</code> を参考にしてください。</p>

                    <table class="form-table">
                        <tr>
                            <th><label for="db_host">ホスト名</label></th>
                            <td>
                                <input type="text" id="db_host" name="wpecb_settings[db_host]"
                                       value="<?php echo esc_attr($settings['db_host'] ?? 'localhost'); ?>"
                                       class="regular-text" placeholder="localhost">
                                <p class="description">Dockerの場合はサービス名（例: eccube_db）</p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="db_name">データベース名</label></th>
                            <td>
                                <input type="text" id="db_name" name="wpecb_settings[db_name]"
                                       value="<?php echo esc_attr($settings['db_name'] ?? ''); ?>"
                                       class="regular-text" placeholder="eccube_db">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="db_user">ユーザー名</label></th>
                            <td>
                                <input type="text" id="db_user" name="wpecb_settings[db_user]"
                                       value="<?php echo esc_attr($settings['db_user'] ?? ''); ?>"
                                       class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="db_password">パスワード</label></th>
                            <td>
                                <input type="password" id="db_password" name="wpecb_settings[db_password]"
                                       value="<?php echo esc_attr($settings['db_password'] ?? ''); ?>"
                                       class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="db_port">ポート番号</label></th>
                            <td>
                                <input type="text" id="db_port" name="wpecb_settings[db_port]"
                                       value="<?php echo esc_attr($settings['db_port'] ?? '3306'); ?>"
                                       class="small-text" placeholder="3306">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="db_prefix">テーブルプレフィックス</label></th>
                            <td>
                                <input type="text" id="db_prefix" name="wpecb_settings[db_prefix]"
                                       value="<?php echo esc_attr($settings['db_prefix'] ?? 'dtb_'); ?>"
                                       class="small-text" placeholder="dtb_">
                                <p class="description">通常は <code>dtb_</code> のままでOK</p>
                            </td>
                        </tr>
                    </table>

                    <p>
                        <button type="button" id="wpecb-test-connection" class="button button-secondary">
                            接続テスト
                        </button>
                        <span id="wpecb-test-result"></span>
                    </p>
                </div>

                <div class="wpecb-section">
                    <h2>一般設定</h2>
                    <table class="form-table">
                        <tr>
                            <th><label for="eccube_url">EC-CUBEサイトURL</label></th>
                            <td>
                                <input type="url" id="eccube_url" name="wpecb_settings[eccube_url]"
                                       value="<?php echo esc_url($settings['eccube_url'] ?? ''); ?>"
                                       class="regular-text" placeholder="https://shop.example.com">
                                <p class="description">商品画像のURL生成や購入リンクに使用</p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="cache_ttl">キャッシュ有効期間（秒）</label></th>
                            <td>
                                <input type="number" id="cache_ttl" name="wpecb_settings[cache_ttl]"
                                       value="<?php echo esc_attr($settings['cache_ttl'] ?? 3600); ?>"
                                       class="small-text" min="0" step="60">
                                <p class="description">0でキャッシュ無効。推奨: 3600（1時間）。在庫は自動的に短め（5分）にキャッシュされます。</p>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button('設定を保存'); ?>
            </form>

            <div class="wpecb-section">
                <h2>メンテナンス</h2>
                <p>
                    <button type="button" id="wpecb-clear-cache" class="button button-secondary">
                        キャッシュをクリア
                    </button>
                    <span id="wpecb-cache-result"></span>
                </p>
            </div>

            <div class="wpecb-section">
                <h2>使い方</h2>
                <h3>ショートコード</h3>
                <table class="widefat">
                    <thead>
                        <tr>
                            <th>ショートコード</th>
                            <th>説明</th>
                            <th>パラメータ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><code>[eccube_products]</code></td>
                            <td>商品一覧を表示</td>
                            <td><code>limit</code>, <code>category_id</code>, <code>order_by</code>, <code>order</code>, <code>columns</code></td>
                        </tr>
                        <tr>
                            <td><code>[eccube_product id="1"]</code></td>
                            <td>商品詳細を表示</td>
                            <td><code>id</code>（必須）</td>
                        </tr>
                        <tr>
                            <td><code>[eccube_categories]</code></td>
                            <td>カテゴリ一覧をツリー表示</td>
                            <td>なし</td>
                        </tr>
                        <tr>
                            <td><code>[eccube_stock id="1"]</code></td>
                            <td>在庫バッジを表示</td>
                            <td><code>id</code>（必須）</td>
                        </tr>
                    </tbody>
                </table>

                <h3>PHP関数（テーマ内で使用）</h3>
                <pre><code>// 商品一覧
$products = wpecb()->products->get_products(['limit' => 6, 'category_id' => 2]);

// 商品詳細
$product = wpecb()->products->get_product(1);

// カテゴリ一覧（ツリー構造）
$categories = wpecb()->categories->get_categories();

// 在庫確認
$stock = wpecb()->stock->get_stock(1);
if ($stock['summary']['in_stock']) { /* 在庫あり */ }

// 会員情報（管理者権限が必要）
$member = wpecb()->members->get_member(1);
$stats  = wpecb()->members->get_member_stats();</code></pre>

                <h3>REST API</h3>
                <pre><code>GET /wp-json/eccube-bridge/v1/products?limit=10&category_id=2
GET /wp-json/eccube-bridge/v1/products/{id}
GET /wp-json/eccube-bridge/v1/categories
GET /wp-json/eccube-bridge/v1/stock/{product_id}</code></pre>
            </div>
        </div>

        <script>
        jQuery(function($) {
            // 接続テスト
            $('#wpecb-test-connection').on('click', function() {
                var $btn = $(this);
                var $result = $('#wpecb-test-result');
                $btn.prop('disabled', true);
                $result.html('テスト中...');

                $.post(ajaxurl, {
                    action: 'wpecb_test_connection',
                    _wpnonce: '<?php echo wp_create_nonce('wpecb_test'); ?>',
                    settings: $('form').serialize()
                }, function(response) {
                    $btn.prop('disabled', false);
                    if (response.success) {
                        $result.html('<span style="color:green">✓ ' + response.data.message + '</span>');
                    } else {
                        $result.html('<span style="color:red">✗ ' + response.data.message + '</span>');
                    }
                }).fail(function() {
                    $btn.prop('disabled', false);
                    $result.html('<span style="color:red">✗ 通信エラー</span>');
                });
            });

            // キャッシュクリア
            $('#wpecb-clear-cache').on('click', function() {
                var $btn = $(this);
                var $result = $('#wpecb-cache-result');
                $btn.prop('disabled', true);

                $.post(ajaxurl, {
                    action: 'wpecb_clear_cache',
                    _wpnonce: '<?php echo wp_create_nonce('wpecb_cache'); ?>'
                }, function(response) {
                    $btn.prop('disabled', false);
                    $result.html('<span style="color:green">✓ キャッシュをクリアしました</span>');
                }).fail(function() {
                    $btn.prop('disabled', false);
                    $result.html('<span style="color:red">✗ エラーが発生しました</span>');
                });
            });
        });
        </script>
        <?php
    }

    /**
     * 接続テストAJAXハンドラ
     */
    public function ajax_test_connection()
    {
        check_ajax_referer('wpecb_test', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => '権限がありません']);
        }

        // フォームから送信された設定で一時的にテスト
        $result = $this->bridge->db->test_connection();

        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }

    /**
     * キャッシュクリアAJAXハンドラ
     */
    public function ajax_clear_cache()
    {
        check_ajax_referer('wpecb_cache', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => '権限がありません']);
        }

        $this->bridge->cache->flush();
        wp_send_json_success(['message' => 'キャッシュをクリアしました']);
    }
}
