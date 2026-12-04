<?php

declare(strict_types=1);

/** DB の UTC 日時を日本時間の表示用文字列にする。 */
function format_date(string $utc): string
{
    try {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Asia/Tokyo'))
            ->format('Y/m/d H:i');
    } catch (Exception) {
        return $utc;
    }
}

/** HTML エスケープ。テンプレートでは出力時に必ず通す。 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
