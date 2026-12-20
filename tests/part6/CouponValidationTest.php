<?php
declare(strict_types=1);

require_once __DIR__ . '/../part2/WorkshopOrderTestCase.php';

final class CouponValidationTest extends WorkshopOrderTestCase
{
    // 使えないクーポンでは注文を受け付けず、在庫も変えない。
    public function testUnknownCouponIsRejected(): void
    {
        $cart = [1 => 2];
        $key = bin2hex(random_bytes(16));
        try {
            createOrder(1, $cart, $key, cartSignature(cartRows($cart)), '見本のお届け先', '', '', false, 'SANUKI20');
            self::fail('使えないクーポンで注文が確定しました。');
        } catch (DomainException) {
        }
        self::assertSame(0, (int) query('SELECT COUNT(*) FROM orders')->fetchColumn());
        self::assertSame(50, (int) query('SELECT stock FROM products WHERE id=1')->fetchColumn());
    }

    // クーポンなしの注文は値引き0円で、クーポンコードも記録しない。
    public function testOrderWithoutCoupon(): void
    {
        $order = $this->placeOrder([1 => 2, 4 => 1]);
        self::assertSame(0, (int) $order['discount']);
        self::assertNull($order['coupon_code']);
        self::assertSame(4752 + 880, orderConfirmation(1, $order)['total']);
    }

    // 小文字や前後の空白は整えて記録する。
    public function testCouponCodeIsNormalized(): void
    {
        $cart = [9 => 1];
        $key = bin2hex(random_bytes(16));
        $id = createOrder(1, $cart, $key, cartSignature(cartRows($cart)), '見本のお届け先', '', '', false, ' sanuki10 ');
        $order = query('SELECT * FROM orders WHERE id=?', [$id])->fetch();
        self::assertSame('SANUKI10', $order['coupon_code']);
        self::assertSame(440, (int) $order['discount']);
    }
}
