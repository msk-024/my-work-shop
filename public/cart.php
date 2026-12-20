<?php
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
require __DIR__ . '/../src/orders.php';
$_SESSION['cart'] ??= [];
$error = '';
if (isPost()) {
    $id = integer(input($_POST, 'id')) ?? 0;
    $item = product($id);
    $action = input($_POST, 'action');
    $quantity = integer(input($_POST, 'quantity'), 0);
    if ($action === 'remove') {
        unset($_SESSION['cart'][$id]);
    } elseif (
        !$item ||
        $quantity === null ||
        $quantity < 1 ||
        !in_array($action, ['add', 'set'], true)
    ) {
        $error = '商品と数量を確認してください。';
    } else {
        $new = $action === 'add' ? ($_SESSION['cart'][$id] ?? 0) + $quantity : $quantity;
        if ($new > MAX_QUANTITY_PER_PRODUCT) {
            $error = '同じ商品は1注文につき' . MAX_QUANTITY_PER_PRODUCT . '個までです。';
        } elseif ($new > $item['stock']) {
            $error = '在庫を超える数量は指定できません。';
        } else {
            $_SESSION['cart'][$id] = $new;
        }
    }
    if ($error === '') {
        unset($_SESSION['checkout']);
        redirect('/cart.php');
    }
}
$rows = cartRows($_SESSION['cart']);
pageStart('カート');
?>
<h1>カート</h1><?php if ($error): ?>
<p class="error" role="alert"><?= h($error) ?></p>
<?php endif; ?>
<?php if (!$rows): ?><p>カートは空です。</p>
<a href="/">商品を探す</a>
<?php else: foreach ($rows as $row): $unit = (int) $row['unit']; ?>
<article class="cartrow">
    <div class="photo thumb <?= h($row['photo']) ?>"></div>
    <div>
        <a href="/product.php?id=<?= $row['id'] ?>"><?= h($row['name']) ?></a>
        <p><?= yen($unit) ?> / 点</p>
    </div>
    <form class="inline" method="post"><?= csrfField() ?>
        <input type="hidden" name="id" value="<?= $row['id'] ?>">
        <label>数量
            <input type="number" name="quantity" min="1" max="<?= min((int) $row['stock'], MAX_QUANTITY_PER_PRODUCT) ?>" value="<?= $row['quantity'] ?>" required>
        </label>
        <button name="action" value="set" class="secondary">更新</button>
        <button name="action" value="remove" class="link" formnovalidate>削除</button>
    </form>
</article>
<?php endforeach;
// 注文確定と同じ orderAmounts() で計算する（適用済みのクーポンも反映。ギフト包装は注文手続きで選ぶ）。
$coupon = (string) ($_SESSION['coupon'] ?? '');
$amounts = orderAmounts($rows, $coupon, false); ?>
<section class="summary">
    <p>商品合計 <b><?= yen($amounts['subtotal']) ?></b></p>
    <?php if ($amounts['discount'] > 0): ?>
    <p>クーポン値引き（<?= h($coupon) ?>） <b>-<?= yen($amounts['discount']) ?></b></p>
    <?php endif; ?>
    <p>送料 <b><?= yen($amounts['shipping']) ?></b></p>
    <?php
    // 送料無料になる金額。src/pricing.php の shippingFee() と同じ値にすること。判定は値引き後の商品合計。
    $freeShippingThreshold = 5000;
    $afterDiscount = $amounts['subtotal'] - $amounts['discount'];
    if ($amounts['shipping'] > 0 && $afterDiscount < $freeShippingThreshold): ?>
    <p class="free-shipping">あと<?= h(number_format($freeShippingThreshold - $afterDiscount)) ?>円で送料無料</p>
    <?php endif; ?>
    <?php if ($amounts['cold_fee'] > 0): ?>
    <p>クール便料金 <b><?= yen($amounts['cold_fee']) ?></b></p>
    <?php endif; ?>
    <p>お支払い合計 <strong><?= yen($amounts['total']) ?></strong></p>
    <p>クーポンは注文手続きの画面で入力できます。</p>
    <a class="button" href="/checkout.php">注文手続きへ</a>
</section>
<?php endif; pageEnd(); ?>
