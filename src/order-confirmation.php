<?php
declare(strict_types=1);

function orderConfirmation(int $viewerId, array $order): ?array
{
    if ($viewerId < 1) {
        return null;
    }

    return [
        'order' => $order,
        'total' => (int) $order['subtotal'] - (int) ($order['discount'] ?? 0) + (int) $order['shipping'] + (int) ($order['gift_fee'] ?? 0),
        'delivery_note' => $order['note'],
    ];
}
