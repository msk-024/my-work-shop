<?php
declare(strict_types=1);

require_once __DIR__ . '/../part2/WorkshopOrderTestCase.php';
require_once __DIR__ . '/../../src/order-detail.php';

/**
 * 注文確認ページ（public/order.php）で使う loadOrderDetail()・orderConfirmation()・orderNoteHtml() を確かめる。
 * - 注文を開けるのは、その注文をした会員だけ（見本注文・新しい注文とも）。
 * - 配送メモはタグも含めて入力した内容をそのまま文字として表示する。
 */
final class OrderConfirmationAccessTest extends WorkshopOrderTestCase
{
    private const MEMBERS = [
        1 => ['id' => 1, 'email' => 'member-a@example.test', 'name' => '会員A'],
        2 => ['id' => 2, 'email' => 'member-b@example.test', 'name' => '会員B'],
        3 => ['id' => 3, 'email' => 'member-c@example.test', 'name' => '会員C'],
    ];

    /** 注文確認ページと同じ手順で開く。開けなければ null。 */
    private function openOrder(int $memberId, int $orderId): ?array
    {
        $order = loadOrderDetail(self::MEMBERS[$memberId], $orderId);
        if ($order === null) {
            return null;
        }
        $confirmation = orderConfirmation($memberId, $order);
        if ($confirmation === null) {
            return null;
        }
        return $confirmation + ['note_html' => orderNoteHtml($confirmation['delivery_note'])];
    }

    public static function sampleOrders(): array
    {
        // 見本注文の番号 => 持ち主の会員
        return [
            '会員Aの注文1' => [1, 1],
            '会員Bの注文2' => [2, 2],
            '会員Cの注文3' => [3, 3],
            '会員Aの注文1001' => [1001, 1],
            '会員Cの注文4003' => [4003, 3],
        ];
    }

    #[PHPUnit\Framework\Attributes\DataProvider('sampleOrders')]
    public function testOnlyOwnerCanOpenSampleOrder(int $orderId, int $owner): void
    {
        foreach (array_keys(self::MEMBERS) as $memberId) {
            $opened = $this->openOrder($memberId, $orderId);
            if ($memberId === $owner) {
                self::assertNotNull($opened, "持ち主の会員{$memberId}が注文{$orderId}を開けない");
                self::assertSame($owner, (int) $opened['order']['member_id']);
            } else {
                self::assertNull($opened, "会員{$memberId}が他人の注文{$orderId}を開けた");
            }
        }
    }

    public function testOnlyOwnerCanOpenNewOrder(): void
    {
        $order = $this->placeOrder([1 => 1]);
        $id = (int) $order['id'];
        self::assertNotNull($this->openOrder(1, $id), '持ち主が新しい注文を開けない');
        self::assertNull($this->openOrder(2, $id), '他人が新しい注文を開けた');
        self::assertNull($this->openOrder(3, $id), '他人が新しい注文を開けた');
    }

    public function testOrderConfirmationRejectsOtherMember(): void
    {
        $order = ['member_id' => 1, 'subtotal' => 1080, 'shipping' => 880, 'note' => ''];
        self::assertNotNull(orderConfirmation(1, $order));
        self::assertNull(orderConfirmation(2, $order));
        self::assertNull(orderConfirmation(0, $order));
    }

    public static function sampleNotes(): array
    {
        return [
            '注文2' => [2, 2, '&lt;b&gt;不在時は宅配ボックスへ&lt;/b&gt;'],
            '注文3' => [3, 3, '受け取りは&lt;b&gt;午前中&lt;/b&gt;を希望します'],
            '注文1001' => [1001, 1, '&lt;b&gt;割れ物注意&lt;/b&gt;でお願いします'],
        ];
    }

    #[PHPUnit\Framework\Attributes\DataProvider('sampleNotes')]
    public function testSampleNoteTagsAreShownAsText(int $orderId, int $owner, string $expected): void
    {
        $html = $this->openOrder($owner, $orderId)['note_html'];
        self::assertSame($expected, $html);
        self::assertStringNotContainsString('<b>', $html);
    }

    public function testNewOrderNoteIsShownExactlyAsEntered(): void
    {
        $note = '<b>テスト</b> &lt;x&gt; "引用" & \'記号\'';
        $key = bin2hex(random_bytes(16));
        $id = createOrder(1, [1 => 1], $key, cartSignature(cartRows([1 => 1])), '架空のお届け先', '', $note);
        $html = $this->openOrder(1, $id)['note_html'];
        // ブラウザが文字に戻すと、入力した内容と完全に一致する（二重エスケープも、デコードもしない）。
        self::assertSame($note, html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        self::assertStringNotContainsString('<b>', $html);
        self::assertStringContainsString('&amp;lt;x&amp;gt;', $html);
    }
}
