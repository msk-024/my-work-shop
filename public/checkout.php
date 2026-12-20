<?php
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
require __DIR__ . '/../src/orders.php';
$member = requireMember();
$post = isPost();
$key = input($_POST, 'key');
if ($post && $key !== '') {
    $existing = query('SELECT id FROM orders WHERE checkout_key=? AND member_id=?', [
        $key,
        $member['id'],
    ])->fetchColumn();
    if ($existing) {
        redirect('/order.php?id=' . $existing);
    }
}
$cart = $_SESSION['cart'] ?? [];
if (!$cart) {
    redirect('/cart.php');
}
$rows = cartRows($cart);
$address = input($_POST, 'address');
$date = input($_POST, 'delivery_date');
$note = input($_POST, 'note');
$giftWrap = input($_POST, 'gift_wrap') === '1';
$giftWrapFee = giftWrapFee(true);
$tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
$error = '';
// 適用済みのクーポンはセッションに1つだけ持つ（1注文に1枚）。
$appliedCoupon = (string) ($_SESSION['coupon'] ?? '');
$couponInput = $post ? input($_POST, 'coupon') : $appliedCoupon;
if ($post && input($_POST, 'action') === 'coupon') {
    // 「適用」ボタン：注文は確定せず、クーポンを確かめて金額を表示し直す。
    $normalized = normalizeCoupon($couponInput);
    if ($normalized === null) {
        $error = 'クーポンコードが正しくありません。';
    } else {
        $appliedCoupon = $normalized;
        $couponInput = $normalized;
        if ($normalized === '') {
            unset($_SESSION['coupon']);
        } else {
            $_SESSION['coupon'] = $normalized;
        }
    }
} elseif ($post) {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (empty($_SESSION['checkout']) || !hash_equals($_SESSION['checkout']['key'], $key)) {
        $error = 'カートの内容を確認して、もう一度注文してください。';
    } elseif ($address === '' || mb_strlen($address) > 200 || mb_strlen($note) > 500) {
        $error = 'お届け先は200文字以内、配送メモは500文字以内で入力してください。';
    } elseif ($date !== '' && (!$parsed || $parsed->format('Y-m-d') !== $date || $date < $tomorrow)) {
        $error = 'お届け希望日は明日以降の日付を選んでください。';
    } elseif ((normalizeCoupon($couponInput) ?? $couponInput) !== $appliedCoupon) {
        // 表示した金額と違うクーポンで確定しないよう、適用してから注文してもらう。
        $error = 'クーポンは「適用」を押して金額を確認してから注文してください。';
    } else {
        try {
            $id = createOrder(
                (int) $member['id'],
                $cart,
                $key,
                $_SESSION['checkout']['quote'],
                $address,
                $date,
                $note,
                $giftWrap,
                $appliedCoupon,
            );
            unset($_SESSION['cart'], $_SESSION['checkout'], $_SESSION['coupon']);
            redirect('/order.php?id=' . $id);
        } catch (DomainException $e) {
            $error = $e->getMessage();
        }
    }
}
// 画面の金額は表示用。確定時は createOrder() がDBの価格で計算し直す。
// 包装なし・ありの両方を、注文確定と同じ orderAmounts() で計算する。
$amounts = orderAmounts($rows, $appliedCoupon, false);
$wrappedTotal = orderAmounts($rows, $appliedCoupon, true)['total'];
$_SESSION['checkout'] = ['key' => bin2hex(random_bytes(16)), 'quote' => cartSignature($rows)];
pageStart('注文手続き');
?>
<a class="back" href="/cart.php">← カート</a>
<h1>注文手続き</h1>
<div class="columns">
    <form method="post" class="panel form"><?= csrfField() ?>
        <input type="hidden" name="key" value="<?= h($_SESSION['checkout']['key']) ?>">
        <?php if ($error): ?>
        <p role="alert" class="error"><?= h($error) ?></p>
        <?php endif; ?>
        <label>お届け先（架空の住所）
            <input name="address" maxlength="200" value="<?= h($address) ?>" required>
        </label>
        <label>お届け希望日（任意）
            <input name="delivery_date" type="date" min="<?= $tomorrow ?>" value="<?= h($date) ?>">
        </label>
        <label>配送メモ（任意）<textarea name="note" maxlength="500"><?= h($note) ?></textarea>
        </label>
        <label class="check">
            <input type="checkbox" name="gift_wrap" value="1" <?= $giftWrap ? 'checked' : '' ?>>
            お歳暮用ののし付きギフト包装（1注文 <?= yen($giftWrapFee) ?>）
        </label>
        <label>クーポンコード（任意・1注文に1枚）
            <input name="coupon" maxlength="20" autocomplete="off" value="<?= h($couponInput) ?>">
        </label>
        <button name="action" value="coupon" class="secondary" formnovalidate>クーポンを適用</button>
        <p>決済方法は研修用ダミー決済です。</p>
        <button>注文を確定する</button>
    </form>
    <section class="summary">
        <h2>注文内容</h2><?php foreach ($rows as $row): ?><p><?= h($row['name']) ?> × <?= $row['quantity'] ?>
            <b><?= yen($row['unit'] * $row['quantity']) ?></b></p>
        <?php endforeach; ?>
        <?php if ($amounts['discount'] > 0): ?>
        <p>クーポン値引き（<?= h($appliedCoupon) ?>） <b>-<?= yen($amounts['discount']) ?></b></p>
        <?php endif; ?>
        <p>送料 <b><?= yen($amounts['shipping']) ?></b></p>
        <p class="gift-on">のし付きギフト包装 <b><?= yen($giftWrapFee) ?></b></p>
        <?php if ($amounts['cold_fee'] > 0): ?>
        <p>クール便料金 <b><?= yen($amounts['cold_fee']) ?></b></p>
        <?php endif; ?>
        <p class="gift-off">お支払い合計 <strong><?= yen($amounts['total']) ?></strong></p>
        <p class="gift-on">お支払い合計 <strong><?= yen($wrappedTotal) ?></strong></p>
    </section>
</div>
<?php pageEnd(); ?>
