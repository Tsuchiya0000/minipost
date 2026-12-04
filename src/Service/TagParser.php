<?php

declare(strict_types=1);

namespace MiniPost\Service;

final class TagParser
{
    public const MAX_TAGS = 10;
    public const MAX_LENGTH = 30;

    /**
     * 空白・カンマ・読点(全角含む)区切りの入力をタグ配列にする。
     * 先頭の # は除去し、大文字小文字を無視して重複を除き、長すぎるものは捨てる。
     *
     * @return list<string>
     */
    public static function parse(string $raw): array
    {
        $parts = preg_split('/[\s,、，　]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $seen = [];
        $tags = [];
        foreach ($parts as $part) {
            $tag = ltrim($part, "#＃");
            $tag = preg_replace('/[\p{C}]/u', '', $tag) ?? '';
            if ($tag === '' || mb_strlen($tag) > self::MAX_LENGTH) {
                continue;
            }
            $key = mb_strtolower($tag);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $tags[] = $tag;
            if (count($tags) >= self::MAX_TAGS) {
                break;
            }
        }
        return $tags;
    }
}
