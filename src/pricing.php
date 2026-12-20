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

// クール便：冷蔵の商品が1点でもあれば1注文1回、税込330円（税抜300円・税率10%）。
// 通常の送料が無料でもかかり、送料無料の判定にも値引きにも含めない。
const CHILLED_DELIVERY_BASE_PRICE = 300;

function chilledDeliveryFee(array $rows): int
{
    foreach ($rows as $row) {
        if ((bool) $row['chilled']) {
            return unitPrice(CHILLED_DELIVERY_BASE_PRICE, '雑貨');
        }
    }
    return 0;
}

/**
 * 1注文の金額（すべて税込）。カート・注文手続き・注文確定はこの関数で同じ金額を出す。
 * $rows は cartRows() の行、$coupon は normalizeCoupon() で整えたコード。
 *
 * @return array{subtotal: int, discount: int, shipping: int, gift_fee: int, cold_fee: int, total: int}
 */
function orderAmounts(array $rows, string $coupon, bool $giftWrap): array
{
    $subtotal = 0;
    foreach ($rows as $row) {
        $subtotal += (int) $row['unit'] * (int) $row['quantity'];
    }
    $discount = couponDiscount($rows, $coupon);
    // 送料無料の判定は値引き後の商品合計で行い、包装料・クール便料金は含めない。
    $shipping = shippingFee($subtotal - $discount);
    $giftFee = giftWrapFee($giftWrap);
    $coldFee = chilledDeliveryFee($rows);
    return [
        'subtotal' => $subtotal,
        'discount' => $discount,
        'shipping' => $shipping,
        'gift_fee' => $giftFee,
        'cold_fee' => $coldFee,
        'total' => $subtotal - $discount + $shipping + $giftFee + $coldFee,
    ];
}
