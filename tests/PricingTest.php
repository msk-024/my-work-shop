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
}
