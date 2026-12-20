<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/db.php';
require_once __DIR__ . '/../../src/pricing.php';
require_once __DIR__ . '/../../src/orders.php';
require_once __DIR__ . '/../../src/order-confirmation.php';

/**
 * 注文を実際に作って確かめるテストの土台。
 *
 * 各テストの前に、products・orders・order_items と同じ形の一時テーブルを作って、
 * 本物のテーブルの代わりに使う。一時テーブルはこの接続の中でしか見えず、テストの後に消すので、
 * 店の注文履歴と在庫は変わらない。注文控えのファイルも一時フォルダに書き出して、後で消す。
 *
 * 一時テーブルは本物のテーブルの列をそのまま写すため、新しい列（gift_fee など）を使うテストの前に
 * php bin/reset-db.php --if-empty で本物のテーブルに列を追加しておく必要がある。
 */
abstract class WorkshopOrderTestCase extends TestCase
{
    private string|false $previousStorage;
    protected string $receipts;

    protected function setUp(): void
    {
        // 同じ接続内だけで見える空のテーブルに注文し、店舗の履歴と在庫を保つ。
        foreach (['products', 'orders', 'order_items'] as $table) {
            db()->exec("CREATE TEMPORARY TABLE test_schema LIKE $table");
            db()->exec("CREATE TEMPORARY TABLE $table LIKE test_schema");
            db()->exec('DROP TEMPORARY TABLE test_schema');
        }
        // 初期データの商品10点を、ID 1〜10 で一時テーブルに入れる（例：ID 1 は乾麺・税抜1,000円）。
        $products = require __DIR__ . '/../../database/products.php';
        foreach ($products as $index => $product) {
            query(
                'INSERT INTO products (id,name,category,tax_class,base_price,stock,chilled,photo,description) VALUES (?,?,?,?,?,?,?,?,?)',
                [$index + 1, ...$product],
            );
        }
        // 注文控えの保存先を一時フォルダに切り替える。
        $this->previousStorage = getenv('APP_STORAGE_DIR');
        $this->receipts = sys_get_temp_dir() . '/workshop-order-' . bin2hex(random_bytes(8));
        putenv('APP_STORAGE_DIR=' . $this->receipts);
    }

    // 保存先を元に戻し、注文控えと一時テーブルを消す。
    protected function tearDown(): void
    {
        putenv($this->previousStorage === false ? 'APP_STORAGE_DIR' : 'APP_STORAGE_DIR=' . $this->previousStorage);
        foreach (glob($this->receipts . '/*') as $file) {
            unlink($file);
        }
        if (is_dir($this->receipts)) {
            rmdir($this->receipts);
        }
        foreach (['order_items', 'orders', 'products'] as $table) {
            db()->exec("DROP TEMPORARY TABLE $table");
        }
    }

    /**
     * 会員1として注文を確定し、保存された orders の行を返す。
     * $cart は [商品ID => 数量]。画面と同じく、カートの見積もり（cartSignature）を添えて createOrder を呼ぶ。
     */
    protected function placeOrder(array $cart, bool $giftWrap = false): array
    {
        $key = bin2hex(random_bytes(16));
        $id = createOrder(1, $cart, $key, cartSignature(cartRows($cart)), '架空のお届け先', '', '', $giftWrap);
        return query('SELECT * FROM orders WHERE id=?', [$id])->fetch();
    }
}
