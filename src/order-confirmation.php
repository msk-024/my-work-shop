<?php
declare(strict_types=1);

function orderConfirmation(int $viewerId, array $order): ?array
{
    // 注文の明細を見られるのは、その注文をした会員だけ。
    if ($viewerId < 1 || (int) ($order['member_id'] ?? 0) !== $viewerId) {
        return null;
    }

    return [
        'order' => $order,
        'total' => (int) $order['subtotal'] - (int) ($order['discount'] ?? 0) + (int) $order['shipping'] + (int) ($order['gift_fee'] ?? 0)
            + (int) ($order['cold_fee'] ?? 0),
        'delivery_note' => $order['note'],
    ];
}
