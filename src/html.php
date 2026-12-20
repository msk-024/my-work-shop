<?php
declare(strict_types=1);

// 画面に文字として出す値は、必ずこの関数でエスケープする。
function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
