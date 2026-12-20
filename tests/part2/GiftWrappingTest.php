<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/WorkshopOrderTestCase.php';

/**
 * のし付きギフト包装の料金を、注文の作成から注文確認の合計まで通して確かめる。
 *
 * 店の決まり（docs/shop-rules.md）：包装を選んだ注文には、商品数にかかわらず
 * 税込330円を1回だけ加える。包装なしは0円。
 */
final class GiftWrappingTest extends WorkshopOrderTestCase
{
    /**
     * 各ケースの値：[乾麺（商品1・税込1,080円）の数量, 包装の有無, 商品合計, 包装料, お支払い合計]
     * どのケースも商品合計が5,000円未満なので、送料は880円かかる。
     * お支払い合計 = 商品合計 + 送料880円 + 包装料。
     */
    public static function orders(): array
    {
        return [
            // 1,080 + 880 + 330 = 2,290
            'G1 乾麺1点・包装あり' => [1, true, 1080, 330, 2290],
            // 1,080 + 880 + 0 = 1,960（包装なしなら包装料はかからない）
            'G2 乾麺1点・包装なし' => [1, false, 1080, 0, 1960],
            // 3,240 + 880 + 330 = 4,450（3点でも包装料は330円の1回だけ）
            'G3 乾麺3点・包装あり' => [3, true, 3240, 330, 4450],
        ];
    }

    #[DataProvider('orders')]
    public function testWrappingIsChargedOncePerOrder(int $quantity, bool $wrap, int $subtotal, int $fee, int $total): void
    {
        // 会員1が乾麺を注文し（包装の有無を指定）、保存された注文を注文確認に渡す。
        $order = $this->placeOrder([1 => $quantity], $wrap);
        $confirmation = orderConfirmation(1, $order);

        // DBに保存した商品合計と送料が正しいこと。
        self::assertSame($subtotal, (int) $order['subtotal']);
        self::assertSame(880, (int) $order['shipping']);
        // 注文確認の合計から商品合計と送料を引いた残りが、包装料になっていること。
        self::assertSame($fee, $confirmation['total'] - $subtotal - 880, '包装料');
        // 注文確認に出るお支払い合計が正しいこと。
        self::assertSame($total, $confirmation['total']);
        // ダミー決済の受付番号も、包装料を含めた合計で作られていること（請求額と表示額が一致する）。
        self::assertSame(dummyPayment($order['checkout_key'], $total), $order['payment_reference']);
    }
}
