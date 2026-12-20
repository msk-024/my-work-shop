<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/pricing.php';
use PHPUnit\Framework\TestCase;

/**
 * src/pricing.php の税込単価と送料の計算を、DBを使わずに確かめる。
 */
final class PricingTest extends TestCase
{
    // 食品は税率8%：税抜1,000円 → 税込1,080円。
    public function testFoodUnitPrice(): void
    {
        self::assertSame(1080, unitPrice(1000, '食品'));
    }

    // 雑貨は税率10%：税抜2,500円 → 税込2,750円。
    public function testCraftUnitPrice(): void
    {
        self::assertSame(2750, unitPrice(2500, '雑貨'));
    }

    // 税込商品合計が5,000円未満（1,080円）なら、送料は全国一律の880円。
    public function testRegularShipping(): void
    {
        self::assertSame(880, shippingFee(1080));
    }

    // SANUKI10：お酒を除いた税込合計の10%、1円未満切り捨て（乾麺1,080円×2＋地酒2,200円 → 2,160円の10%）。
    public function testCouponDiscountExcludesSake(): void
    {
        $rows = [
            ['tax_class' => '食品', 'unit' => 1080, 'quantity' => 2],
            ['tax_class' => 'お酒', 'unit' => 2200, 'quantity' => 1],
        ];
        self::assertSame(216, couponDiscount($rows, 'SANUKI10'));
        self::assertSame(0, couponDiscount([['tax_class' => 'お酒', 'unit' => 2200, 'quantity' => 3]], 'SANUKI10'));
        self::assertSame(0, couponDiscount($rows, ''));
    }

    // 値引き額の1円未満は切り捨て：4,752円 → 475円。
    public function testCouponDiscountRoundsDown(): void
    {
        $rows = [['tax_class' => '食品', 'unit' => 4752, 'quantity' => 1]];
        self::assertSame(475, couponDiscount($rows, 'SANUKI10'));
    }

    public function testNormalizeCoupon(): void
    {
        self::assertSame('SANUKI10', normalizeCoupon(' sanuki10 '));
        self::assertSame('', normalizeCoupon('  '));
        self::assertNull(normalizeCoupon('SANUKI20'));
    }

    // クール便：冷蔵の商品が1点でもあれば1注文330円（数量にかかわらず1回）。
    public function testChilledDeliveryFee(): void
    {
        $fresh = ['tax_class' => '食品', 'unit' => 1620, 'quantity' => 2, 'chilled' => 1];
        $dry = ['tax_class' => '食品', 'unit' => 1080, 'quantity' => 1, 'chilled' => 0];
        self::assertSame(330, chilledDeliveryFee([$fresh, $dry]));
        self::assertSame(0, chilledDeliveryFee([$dry]));
    }

    // クール便料金は送料無料でもかかり、送料無料の判定にも値引きにも含めない。
    public function testOrderAmountsWithChilledDelivery(): void
    {
        $rows = [
            ['tax_class' => '食品', 'unit' => 1620, 'quantity' => 1, 'chilled' => 1],
            ['tax_class' => '雑貨', 'unit' => 4400, 'quantity' => 1, 'chilled' => 0],
        ];
        self::assertSame(
            ['subtotal' => 6020, 'discount' => 602, 'shipping' => 0, 'gift_fee' => 330, 'cold_fee' => 330, 'total' => 6078],
            orderAmounts($rows, 'SANUKI10', true),
        );
    }
}
