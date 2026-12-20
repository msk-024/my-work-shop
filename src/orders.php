<?php
declare(strict_types=1);
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/payment.php';

function cartRows(array $cart, bool $lock = false): array
{
    if (!$cart) {
        return [];
    }
    $ids = array_keys($cart);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT * FROM products WHERE id IN ($marks) ORDER BY id";
    $rows = query($sql . ($lock ? ' FOR UPDATE' : ''), $ids)->fetchAll();
    foreach ($rows as &$row) {
        $row['quantity'] = $cart[$row['id']];
        $row['unit'] = unitPrice((int) $row['base_price'], $row['tax_class']);
    }
    unset($row);
    return $rows;
}

function cartSignature(array $rows): string
{
    $lines = [];
    foreach ($rows as $row) {
        $lines[] = [$row['id'], $row['unit'], $row['quantity']];
    }
    return hash('sha256', serialize($lines));
}

function createOrder(
    int $member,
    array $cart,
    string $key,
    string $quote,
    string $address,
    string $date,
    string $note,
    bool $giftWrap = false,
    string $coupon = '',
): int {
    $normalizedCoupon = normalizeCoupon($coupon);
    if ($normalizedCoupon === null) {
        throw new DomainException('クーポンコードが正しくありません。');
    }
    $pdo = db();
    $pdo->beginTransaction();
    $receipt = null;
    try {
        $rows = cartRows($cart, true);
        if (!$rows || count($rows) !== count($cart) || !hash_equals($quote, cartSignature($rows))) {
            throw new DomainException('カートの内容または価格が変わりました。金額を確認してください。');
        }
        foreach ($rows as $row) {
            // 上限を超える商品が1つでもあれば、注文全体を受け付けない（在庫も変えない）。
            if ($row['quantity'] > MAX_QUANTITY_PER_PRODUCT) {
                throw new DomainException(
                    $row['name'] . 'は1注文につき' . MAX_QUANTITY_PER_PRODUCT . '個までです。カートで数量を変更してください。',
                );
            }
            if ($row['stock'] < $row['quantity']) {
                throw new DomainException(
                    $row['name'] . 'の在庫が足りません。カートで数量を変更してください。',
                );
            }
        }
        // 金額はカート・注文手続きと同じ orderAmounts() で、ロックした商品の価格から計算する。
        $amounts = orderAmounts($rows, $normalizedCoupon, $giftWrap);
        ['subtotal' => $subtotal, 'discount' => $discount, 'shipping' => $shipping,
            'gift_fee' => $giftFee, 'cold_fee' => $coldFee, 'total' => $total] = $amounts;
        $reference = dummyPayment($key, $total);
        query(
            'INSERT INTO orders (member_id,checkout_key,payment_reference,ordered_at,address,delivery_date,note,subtotal,discount,shipping,gift_fee,cold_fee,coupon_code) VALUES (?,?,?,NOW(),?,?,?,?,?,?,?,?,?)',
            [$member, $key, $reference, $address, $date ?: null, $note, $subtotal, $discount, $shipping, $giftFee, $coldFee, $normalizedCoupon ?: null],
        );
        $id = (int) $pdo->lastInsertId();
        foreach ($rows as $row) {
            query(
                'INSERT INTO order_items (order_id,product_id,name,unit_price,quantity) VALUES (?,?,?,?,?)',
                [$id, $row['id'], $row['name'], $row['unit'], $row['quantity']],
            );
            query('UPDATE products SET stock=stock-?, revision=revision+1 WHERE id=?', [
                $row['quantity'],
                $row['id'],
            ]);
        }
        $receipt = storageDir() . '/order-' . $id . '-' . $key . '.txt';
        $mail =
            "ご注文ありがとうございます。\n注文番号 $id\n" .
            ($discount > 0 ? "クーポン値引き（{$normalizedCoupon}） -$discount 円\n" : '') .
            ($giftFee > 0 ? "のし付きギフト包装 $giftFee 円\n" : '') .
            ($coldFee > 0 ? "クール便料金 $coldFee 円\n" : '') .
            "お支払い合計 $total 円\n決済方法：研修用ダミー決済\n";
        if (file_put_contents($receipt, $mail, LOCK_EX) !== strlen($mail)) {
            throw new RuntimeException('注文控えを保存できません。');
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
            if ($receipt !== null && is_file($receipt)) {
                unlink($receipt);
            }
        }
        throw $error;
    }
}
