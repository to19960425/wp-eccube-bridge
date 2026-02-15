# WP EC-CUBE Bridge

WordPressからEC-CUBE 4系のデータベースに直接接続し、商品情報・カテゴリ・在庫・会員情報を取得するプラグインです。

## 機能

- **商品情報**: 一覧・詳細・検索（価格・画像・規格情報付き）
- **カテゴリ情報**: ツリー構造・フラット一覧・パンくずリスト
- **在庫情報**: リアルタイム在庫確認・在庫切れ/在庫僅少アラート
- **会員情報**: 会員一覧・詳細・統計（管理者権限必須）
- **キャッシュ機能**: WordPress Transients APIによるパフォーマンス最適化
- **ショートコード**: 投稿・固定ページ内で簡単に商品表示
- **REST API**: JavaScript/外部連携用のエンドポイント
- **管理画面**: GUI設定・接続テスト・キャッシュ管理

## インストール

1. `wp-eccube-bridge` フォルダを `wp-content/plugins/` にアップロード
2. WordPressの管理画面「プラグイン」から有効化
3. 「設定」→「EC-CUBE Bridge」でデータベース接続情報を入力
4. 「接続テスト」ボタンで動作確認

## 設定

EC-CUBEの `.env` ファイルにある `DATABASE_URL` を参考に入力してください。

```
# EC-CUBE .env の例
DATABASE_URL=mysql://eccube_user:password@localhost:3306/eccube_db
```

Docker環境の場合、ホスト名にはEC-CUBEのDBコンテナのサービス名を指定します。

## ショートコード

### 商品一覧
```
[eccube_products limit="6" category_id="2" columns="3" order_by="update_date" order="DESC"]
```

### 商品詳細
```
[eccube_product id="1"]
```

### カテゴリ一覧
```
[eccube_categories]
```

### 在庫バッジ
```
[eccube_stock id="1"]
```

## PHP関数（テーマ内での使用）

```php
// プラグインインスタンスを取得
$bridge = wpecb();

// 商品一覧
$products = $bridge->products->get_products([
    'limit'       => 6,
    'category_id' => 2,
    'order_by'    => 'update_date',
    'order'       => 'DESC',
]);

// 商品詳細（価格・画像・在庫付き）
$product = $bridge->products->get_product(1);

// 商品検索
$results = $bridge->products->search_products('キーワード');

// カテゴリ（ツリー構造）
$categories = $bridge->categories->get_categories();

// カテゴリ（フラット）
$flat = $bridge->categories->get_categories_flat();

// 在庫確認
$stock = $bridge->stock->get_stock(1);
if ($stock['summary']['in_stock']) {
    echo '在庫あり';
}

// 在庫切れ商品
$out = $bridge->stock->get_out_of_stock_products();

// 在庫僅少（5個以下）
$low = $bridge->stock->get_low_stock_products(5);

// 会員情報（管理者権限が必要）
$member = $bridge->members->get_member(1);
$stats  = $bridge->members->get_member_stats();

// メールでEC-CUBE会員か確認
$is_member = $bridge->members->is_registered_member('test@example.com');
```

## REST API

```
GET /wp-json/eccube-bridge/v1/products?limit=10&offset=0&category_id=2
GET /wp-json/eccube-bridge/v1/products/{id}
GET /wp-json/eccube-bridge/v1/categories
GET /wp-json/eccube-bridge/v1/stock/{product_id}
```

## セキュリティ

- **読み取り専用**: EC-CUBEのデータベースへの書き込みは一切行いません
- **会員情報保護**: 会員データへのアクセスには `manage_options` 権限が必須
- **パスワード非公開**: 会員のパスワードハッシュは取得しません
- **SQLインジェクション対策**: PDOのプリペアドステートメントを使用
- **XSS対策**: 出力時に `esc_html()` / `esc_url()` でエスケープ

## 動作環境

- WordPress 5.0以上
- PHP 7.4以上（PDO MySQL拡張必須）
- EC-CUBE 4.x

## ライセンス

GPL v2 or later
