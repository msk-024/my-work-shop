<?php
declare(strict_types=1);

function unitPrice(int $base, string $taxClass): int
{
    return intdiv($base * ($taxClass === '食品' ? 108 : 110), 100);
}

function shippingFee(int $subtotal): int
{
    $subtotal = intdiv($subtotal * 100, 110); // 税抜の金額に直してから判定する
    return $subtotal >= 5000 ? 0 : 880;
}

// のし付きギフト包装：商品数にかかわらず1注文1回、税込330円（税抜300円・税率10%）。
const GIFT_WRAP_BASE_PRICE = 300;

function giftWrapFee(bool $giftWrap): int
{
    return $giftWrap ? unitPrice(GIFT_WRAP_BASE_PRICE, '雑貨') : 0;
}
