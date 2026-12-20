<?php
declare(strict_types=1);

require_once __DIR__ . '/../../part2/WorkshopOrderTestCase.php';

/**
 * 注文の確定（createOrder）で、数量の上限と在庫の扱いを確かめる。
 *
 * 店の決まり（docs/shop-rules.md）：
 * - 1注文につき同じ商品は10個まで。別の商品にはそれぞれの上限を適用する。
 * - 在庫は注文確定時に減らす。在庫不足なら注文を受け付けず、在庫も変えない。
 *
 * 使う商品（初期データ）：乾麺（ID 1・在庫50）、醤油（ID 5・在庫40）、手袋（ID 9・在庫30）。
 * どれも在庫が11個以上あるので、11個の注文が断られるなら、それは在庫ではなく数量の上限による。
 */
final class QuantityAndStockTest extends WorkshopOrderTestCase
{
    // 同じ商品をちょうど10個なら注文でき、在庫が10個減る。
    public function testTenOfTheSameProductIsAccepted(): void
    {
        $order = $this->placeOrder([1 => 10]);

        self::assertSame(10, $this->orderedQuantity((int) $order['id'], 1));
        self::assertSame(40, $this->stock(1), '在庫 50 - 10');
    }

    // 同じ商品を11個にすると、在庫が足りていても注文を受け付けず、注文も在庫も売上の合計も変わらない。
    public function testElevenOfTheSameProductIsRejected(): void
    {
        // 先に通常の注文を1件入れ、売上の合計が0ではない状態で確かめる。
        // 醤油1個：商品合計864円 + 送料880円 = 1,744円。
        $this->placeOrder([5 => 1]);
        self::assertSame(1744, $this->salesTotal(), '断る前の売上の合計');

        $this->assertOrderRejected([1 => 11]);

        self::assertSame(1744, $this->salesTotal(), '断った後の売上の合計');
    }

    // 上限を大きく超える数量も同じく断る。
    public function testFarAboveLimitIsRejected(): void
    {
        $this->assertOrderRejected([5 => 40]);
    }

    // 上限は商品ごと。別の商品を10個ずつ（合計20個）なら注文できる。
    public function testLimitAppliesPerProduct(): void
    {
        $order = $this->placeOrder([1 => 10, 5 => 10]);

        self::assertSame(10, $this->orderedQuantity((int) $order['id'], 1));
        self::assertSame(10, $this->orderedQuantity((int) $order['id'], 5));
        self::assertSame(40, $this->stock(1), '乾麺の在庫 50 - 10');
        self::assertSame(30, $this->stock(5), '醤油の在庫 40 - 10');
    }

    // Q3：同じ「讃岐うどん」でも乾麺（ID 1・在庫50）と半生（ID 2・在庫30）は別の商品。
    // 10個ずつ（合計20個）一緒に注文でき、それぞれの在庫が10個減る。
    public function testDriedAndSemiDriedUdonTenEachAreAccepted(): void
    {
        $order = $this->placeOrder([1 => 10, 2 => 10]);

        self::assertSame(10, $this->orderedQuantity((int) $order['id'], 1));
        self::assertSame(10, $this->orderedQuantity((int) $order['id'], 2));
        self::assertSame(40, $this->stock(1), '乾麺の在庫 50 - 10');
        self::assertSame(20, $this->stock(2), '半生の在庫 30 - 10');
    }

    // 1つの商品だけが上限を超えても注文全体を断り、上限内の商品の在庫も変えない。
    public function testOneProductOverLimitRejectsWholeOrder(): void
    {
        $this->assertOrderRejected([1 => 10, 5 => 11]);
    }

    // 在庫ちょうどの数量なら注文でき、在庫は0になる。
    public function testOrderingExactlyTheStockIsAccepted(): void
    {
        $this->setStock(9, 3);

        $order = $this->placeOrder([9 => 3]);

        self::assertSame(3, $this->orderedQuantity((int) $order['id'], 9));
        self::assertSame(0, $this->stock(9));
    }

    // 上限内でも在庫より多ければ注文を受け付けず、在庫も変えない。
    public function testOrderAboveStockIsRejected(): void
    {
        $this->setStock(9, 3);

        $this->assertOrderRejected([9 => 4]);
    }

    // 1つの商品だけが在庫不足でも注文全体を断り、ほかの商品の在庫も変えない。
    public function testOneProductOutOfStockRejectsWholeOrder(): void
    {
        $this->setStock(9, 2);

        $this->assertOrderRejected([1 => 5, 9 => 3]);
    }

    /**
     * 注文が DomainException で断られ（画面はこの例外のメッセージを表示する）、
     * 注文・注文明細・注文控えが増えず、どの商品の在庫も売上の合計も変わらないことを確かめる。
     */
    private function assertOrderRejected(array $cart): void
    {
        $before = $this->snapshot();
        try {
            $this->placeOrder($cart);
            self::fail('注文を受け付けてしまった：' . json_encode($cart));
        } catch (DomainException $e) {
            self::assertNotSame('', $e->getMessage(), 'お客さまに見せる理由');
        }
        $after = $this->snapshot();
        self::assertSame($before['orders'], $after['orders'], '注文');
        self::assertSame($before['items'], $after['items'], '注文明細');
        self::assertSame($before['receipts'], $after['receipts'], '注文控え');
        self::assertSame($before['stocks'], $after['stocks'], '在庫');
        self::assertSame($before['sales'], $after['sales'], '売上の合計');
    }

    /** @return array{orders: int, items: int, receipts: list<string>, stocks: array<int, int>, sales: int} */
    private function snapshot(): array
    {
        return [
            'orders' => (int) query('SELECT COUNT(*) FROM orders')->fetchColumn(),
            'items' => (int) query('SELECT COUNT(*) FROM order_items')->fetchColumn(),
            'receipts' => glob($this->receipts . '/*') ?: [],
            'stocks' => $this->stocks(),
            'sales' => $this->salesTotal(),
        ];
    }

    // 売上の合計：全注文のお支払い合計（商品合計 + 送料 + 包装料）の総額。
    private function salesTotal(): int
    {
        return (int) query('SELECT COALESCE(SUM(subtotal + shipping + gift_fee), 0) FROM orders')->fetchColumn();
    }

    private function setStock(int $productId, int $stock): void
    {
        query('UPDATE products SET stock=? WHERE id=?', [$stock, $productId]);
    }

    private function stock(int $productId): int
    {
        return (int) query('SELECT stock FROM products WHERE id=?', [$productId])->fetchColumn();
    }

    /** @return array<int, int> 商品ID => 在庫 */
    private function stocks(): array
    {
        $stocks = [];
        foreach (query('SELECT id, stock FROM products ORDER BY id')->fetchAll() as $row) {
            $stocks[(int) $row['id']] = (int) $row['stock'];
        }
        return $stocks;
    }

    private function orderedQuantity(int $orderId, int $productId): int
    {
        return (int) query('SELECT quantity FROM order_items WHERE order_id=? AND product_id=?', [
            $orderId,
            $productId,
        ])->fetchColumn();
    }
}
