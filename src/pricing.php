<?php
declare(strict_types=1);

function unitPrice(int $base, string $taxClass): int
{
    return intdiv($base * ($taxClass === '食品' ? 108 : 110), 100);
}

function shippingFee(int $subtotal): int
{
    return $subtotal >= 5000 ? 0 : 880;
}

// のし付きギフト包装：商品数にかかわらず1注文1回、税込330円（税抜300円・税率10%）。
const GIFT_WRAP_BASE_PRICE = 300;

function giftWrapFee(bool $giftWrap): int
{
    return $giftWrap ? unitPrice(GIFT_WRAP_BASE_PRICE, '雑貨') : 0;
}

// 年末クーポン：1注文に1枚。お酒を除いた商品の税込合計の10%を値引きする（1円未満切り捨て）。
// 送料・包装料は値引きしない。
const COUPON_SANUKI10 = 'SANUKI10';
const COUPON_SANUKI10_RATE = 10;

/**
 * 入力されたクーポンコードを整える。空なら ''、使えるコードならそのコード、使えないコードなら null。
 */
function normalizeCoupon(string $input): ?string
{
    $code = strtoupper(trim($input));
    if ($code === '') {
        return '';
    }
    return $code === COUPON_SANUKI10 ? $code : null;
}

/**
 * クーポンによる値引き額（税込）。$rows は cartRows() の行（unit・quantity・tax_class を持つ）。
 */
function couponDiscount(array $rows, string $coupon): int
{
    if ($coupon !== COUPON_SANUKI10) {
        return 0;
    }
    $target = 0;
    foreach ($rows as $row) {
        if ($row['tax_class'] !== 'お酒') {
            $target += (int) $row['unit'] * (int) $row['quantity'];
        }
    }
    return intdiv($target * COUPON_SANUKI10_RATE, 100);
}
