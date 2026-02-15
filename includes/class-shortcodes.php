<?php
/**
 * ショートコードクラス
 *
 * WordPressの投稿・固定ページ内でEC-CUBEデータを表示するショートコード
 *
 * 使用例:
 *   [eccube_products limit="6" category_id="2"]
 *   [eccube_product id="1"]
 *   [eccube_categories]
 *   [eccube_stock id="1"]
 */

if (!defined('ABSPATH')) {
    exit;
}

class WPECB_Shortcodes
{
    private $bridge;

    public function __construct(WP_ECCUBE_Bridge $bridge)
    {
        $this->bridge = $bridge;

        add_shortcode('eccube_products', [$this, 'products_shortcode']);
        add_shortcode('eccube_product', [$this, 'product_shortcode']);
        add_shortcode('eccube_categories', [$this, 'categories_shortcode']);
        add_shortcode('eccube_stock', [$this, 'stock_shortcode']);

        // フロントエンド用CSS
        add_action('wp_enqueue_scripts', [$this, 'enqueue_styles']);
    }

    public function enqueue_styles()
    {
        wp_enqueue_style(
            'wpecb-front',
            WPECB_PLUGIN_URL . 'assets/css/front.css',
            [],
            WPECB_VERSION
        );
    }

    /**
     * 商品一覧ショートコード
     * [eccube_products limit="6" category_id="" order_by="update_date" order="DESC"]
     */
    public function products_shortcode($atts)
    {
        $atts = shortcode_atts([
            'limit'       => 10,
            'category_id' => null,
            'order_by'    => 'update_date',
            'order'       => 'DESC',
            'columns'     => 3,
        ], $atts, 'eccube_products');

        $products = $this->bridge->products->get_products([
            'limit'       => (int) $atts['limit'],
            'category_id' => $atts['category_id'] ? (int) $atts['category_id'] : null,
            'order_by'    => $atts['order_by'],
            'order'       => $atts['order'],
        ]);

        if (empty($products)) {
            return '<p class="wpecb-no-products">商品が見つかりませんでした。</p>';
        }

        $columns = (int) $atts['columns'];
        $eccube_url = $this->bridge->db->get_eccube_url();

        ob_start();
        ?>
        <div class="wpecb-products wpecb-grid wpecb-cols-<?php echo esc_attr($columns); ?>">
            <?php foreach ($products as $product): ?>
                <div class="wpecb-product-card">
                    <?php if (!empty($product['images'])): ?>
                        <div class="wpecb-product-image">
                            <img src="<?php echo esc_url($product['images'][0]['url']); ?>"
                                 alt="<?php echo esc_attr($product['name']); ?>"
                                 loading="lazy">
                        </div>
                    <?php endif; ?>
                    <div class="wpecb-product-info">
                        <h3 class="wpecb-product-name"><?php echo esc_html($product['name']); ?></h3>
                        <?php if (!empty($product['prices'])): ?>
                            <p class="wpecb-product-price">
                                <?php
                                $price = $product['prices'][0];
                                if ($price['price02'] !== null) {
                                    echo '¥' . number_format((int) $price['price02']);
                                    if ($price['price01'] !== null && $price['price01'] != $price['price02']) {
                                        echo ' <span class="wpecb-price-original">¥' . number_format((int) $price['price01']) . '</span>';
                                    }
                                }
                                ?>
                            </p>
                        <?php endif; ?>
                        <?php if (!empty($product['description_list'])): ?>
                            <p class="wpecb-product-desc"><?php echo esc_html(mb_strimwidth($product['description_list'], 0, 100, '…')); ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($eccube_url): ?>
                        <a href="<?php echo esc_url($eccube_url . '/products/detail/' . $product['id']); ?>"
                           class="wpecb-product-link">詳細を見る</a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * 商品詳細ショートコード
     * [eccube_product id="1"]
     */
    public function product_shortcode($atts)
    {
        $atts = shortcode_atts(['id' => 0], $atts, 'eccube_product');
        $product_id = (int) $atts['id'];

        if (!$product_id) {
            return '<p class="wpecb-error">商品IDを指定してください。</p>';
        }

        $product = $this->bridge->products->get_product($product_id);

        if (!$product) {
            return '<p class="wpecb-error">商品が見つかりませんでした。</p>';
        }

        $eccube_url = $this->bridge->db->get_eccube_url();

        ob_start();
        ?>
        <div class="wpecb-product-detail">
            <?php if (!empty($product['images'])): ?>
                <div class="wpecb-product-gallery">
                    <?php foreach ($product['images'] as $image): ?>
                        <img src="<?php echo esc_url($image['url']); ?>"
                             alt="<?php echo esc_attr($product['name']); ?>"
                             loading="lazy">
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="wpecb-product-content">
                <h2 class="wpecb-product-name"><?php echo esc_html($product['name']); ?></h2>

                <?php if (!empty($product['prices'])): ?>
                    <div class="wpecb-product-prices">
                        <?php foreach ($product['prices'] as $variant): ?>
                            <div class="wpecb-variant">
                                <?php if (!empty($variant['class_category_name1'])): ?>
                                    <span class="wpecb-variant-label">
                                        <?php echo esc_html($variant['class_category_name1']); ?>
                                        <?php if (!empty($variant['class_category_name2'])): ?>
                                            / <?php echo esc_html($variant['class_category_name2']); ?>
                                        <?php endif; ?>
                                    </span>
                                <?php endif; ?>
                                <span class="wpecb-variant-price">¥<?php echo number_format((int) $variant['price02']); ?></span>
                                <span class="wpecb-variant-stock <?php echo ($variant['stock_unlimited'] || $variant['stock'] > 0) ? 'in-stock' : 'out-of-stock'; ?>">
                                    <?php echo $variant['stock_unlimited'] ? '在庫あり' : ($variant['stock'] > 0 ? '残り' . (int) $variant['stock'] . '個' : '在庫切れ'); ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($product['description_detail'])): ?>
                    <div class="wpecb-product-description">
                        <?php echo wp_kses_post(nl2br($product['description_detail'])); ?>
                    </div>
                <?php endif; ?>

                <?php if ($eccube_url): ?>
                    <a href="<?php echo esc_url($eccube_url . '/products/detail/' . $product['id']); ?>"
                       class="wpecb-buy-button">購入ページへ</a>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * カテゴリ一覧ショートコード
     * [eccube_categories]
     */
    public function categories_shortcode($atts)
    {
        $categories = $this->bridge->categories->get_categories();

        if (empty($categories)) {
            return '<p class="wpecb-no-categories">カテゴリが見つかりませんでした。</p>';
        }

        $eccube_url = $this->bridge->db->get_eccube_url();

        ob_start();
        echo '<ul class="wpecb-categories">';
        $this->render_category_tree($categories, $eccube_url);
        echo '</ul>';
        return ob_get_clean();
    }

    private function render_category_tree($categories, $eccube_url)
    {
        foreach ($categories as $cat) {
            echo '<li class="wpecb-category-item">';
            if ($eccube_url) {
                echo '<a href="' . esc_url($eccube_url . '/products/list?category_id=' . $cat['id']) . '">';
            }
            echo esc_html($cat['name']);
            if (!empty($cat['product_count'])) {
                echo ' <span class="wpecb-count">(' . (int) $cat['product_count'] . ')</span>';
            }
            if ($eccube_url) {
                echo '</a>';
            }
            if (!empty($cat['children'])) {
                echo '<ul class="wpecb-subcategories">';
                $this->render_category_tree($cat['children'], $eccube_url);
                echo '</ul>';
            }
            echo '</li>';
        }
    }

    /**
     * 在庫ショートコード
     * [eccube_stock id="1"]
     */
    public function stock_shortcode($atts)
    {
        $atts = shortcode_atts(['id' => 0], $atts, 'eccube_stock');
        $product_id = (int) $atts['id'];

        if (!$product_id) {
            return '<p class="wpecb-error">商品IDを指定してください。</p>';
        }

        $stock = $this->bridge->stock->get_stock($product_id);
        if (!$stock) {
            return '<p class="wpecb-error">在庫情報が見つかりませんでした。</p>';
        }

        $status_class = $stock['summary']['in_stock'] ? 'in-stock' : 'out-of-stock';
        $status_text  = $stock['summary']['in_stock'] ? '在庫あり' : '在庫切れ';

        ob_start();
        ?>
        <span class="wpecb-stock-badge <?php echo esc_attr($status_class); ?>">
            <?php echo esc_html($status_text); ?>
        </span>
        <?php
        return ob_get_clean();
    }
}
