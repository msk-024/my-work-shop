<?php
declare(strict_types=1);
require __DIR__ . '/../../src/web.php';
requireMember(true);
// 注文テーブルの金額はすべて税込で保存されている。住所や決済情報は集計に使わない。
$rows = query(
    "SELECT DATE_FORMAT(ordered_at, '%Y-%m') AS month,
        COUNT(*) AS orders,
        SUM(subtotal) AS subtotal,
        SUM(discount) AS discount,
        SUM(shipping) AS shipping,
        SUM(gift_fee) AS gift_fee,
        SUM(cold_fee) AS cold_fee,
        SUM(subtotal - discount + shipping + gift_fee + cold_fee) AS total
    FROM orders
    GROUP BY DATE_FORMAT(ordered_at, '%Y-%m')
    ORDER BY month DESC",
)->fetchAll();
pageStart('月別売上');
?>
<a class="back" href="/admin/index.php">← 商品管理</a>
<p class="kicker">店舗管理</p>
<h1>月別売上</h1>
<p>注文日をもとに月ごとに集計しています。金額はすべて税込です。</p>
<?php if (!$rows): ?>
<p>まだ注文がありません。</p>
<?php else: ?>
<div class="tablewrap">
    <table>
        <thead>
            <tr>
                <th>月</th>
                <th>注文件数</th>
                <th>商品合計</th>
                <th>値引き合計</th>
                <th>送料合計</th>
                <th>包装料合計</th>
                <th>クール便料金合計</th>
                <th>お支払い合計</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= h(str_replace('-', '年', (string) $row['month'])) ?>月</td>
                <td><?= (int) $row['orders'] ?>件</td>
                <td><?= yen((int) $row['subtotal']) ?></td>
                <td>-<?= yen((int) $row['discount']) ?></td>
                <td><?= yen((int) $row['shipping']) ?></td>
                <td><?= yen((int) $row['gift_fee']) ?></td>
                <td><?= yen((int) $row['cold_fee']) ?></td>
                <td><?= yen((int) $row['total']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php pageEnd(); ?>
