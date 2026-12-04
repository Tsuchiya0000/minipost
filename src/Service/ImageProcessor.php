<?php

declare(strict_types=1);

namespace MiniPost\Service;

/**
 * アップロード画像の検証・再エンコード・サムネイル生成。
 *
 * 受け取ったバイト列はそのまま保存せず、GD で一度デコードして WebP に作り直す。
 * これにより EXIF(位置情報など)が落ち、画像に紛れ込んだ余計なデータも残らない。
 */
final class ImageProcessor
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_PIXELS = 16_000_000; // デコード時のメモリを抑えるための上限
    public const MAIN_MAX_SIDE = 2000;
    public const THUMB_MAX_SIDE = 360;

    private const ALLOWED = [
        'image/jpeg' => true,
        'image/png'  => true,
        'image/gif'  => true,
        'image/webp' => true,
    ];

    /**
     * @return array{image_path:string,thumb_path:string,width:int,height:int}
     *         パスは $publicDir からの相対パス(例: uploads/ab/xxxx.webp)
     * @throws InvalidImageException
     */
    public function process(string $srcPath, string $publicDir): array
    {
        $size = @filesize($srcPath);
        if ($size === false || $size === 0) {
            throw new InvalidImageException('画像ファイルを読み込めませんでした');
        }
        if ($size > self::MAX_BYTES) {
            throw new InvalidImageException('画像のサイズは5MB以下にしてください');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($srcPath);
        if (!is_string($mime) || !isset(self::ALLOWED[$mime])) {
            throw new InvalidImageException('JPEG・PNG・GIF・WebP の画像を選んでください');
        }

        // デコード前に寸法を確認する(巨大画像によるメモリ枯渇の対策)。
        $info = @getimagesize($srcPath);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new InvalidImageException('画像として読み込めませんでした');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new InvalidImageException('画像の解像度が大きすぎます(1600万画素まで)');
        }

        $bytes = file_get_contents($srcPath);
        $src = $bytes === false ? false : @imagecreatefromstring($bytes);
        if ($src === false) {
            throw new InvalidImageException('画像として読み込めませんでした');
        }

        try {
            imagepalettetotruecolor($src);
            $main  = $this->fit($src, self::MAIN_MAX_SIDE);
            $thumb = $this->fit($src, self::THUMB_MAX_SIDE);

            $name = bin2hex(random_bytes(12));
            $dir  = 'uploads/' . substr($name, 0, 2);
            $abs  = rtrim($publicDir, '/') . '/' . $dir;
            if (!is_dir($abs) && !mkdir($abs, 0755, true) && !is_dir($abs)) {
                throw new \RuntimeException('保存先を作成できませんでした');
            }

            $mainRel  = "$dir/$name.webp";
            $thumbRel = "$dir/{$name}_t.webp";
            $ok = imagewebp($main, "$abs/$name.webp", 85)
               && imagewebp($thumb, "$abs/{$name}_t.webp", 80);
            if (!$ok) {
                @unlink("$abs/$name.webp");
                @unlink("$abs/{$name}_t.webp");
                throw new \RuntimeException('画像を保存できませんでした');
            }

            return [
                'image_path' => $mainRel,
                'thumb_path' => $thumbRel,
                'width'      => imagesx($main),
                'height'     => imagesy($main),
            ];
        } finally {
            unset($src, $main, $thumb);
        }
    }

    /** 保存済みの画像とサムネイルを消す。パスは uploads/ 配下のものだけ受け付ける。 */
    public function delete(string $publicDir, string ...$relPaths): void
    {
        foreach ($relPaths as $rel) {
            if (preg_match('#^uploads/[0-9a-f]{2}/[0-9a-f]{24}(_t)?\.webp$#', $rel) === 1) {
                $abs = rtrim($publicDir, '/') . '/' . $rel;
                @unlink($abs);
                @rmdir(dirname($abs)); // 空になった振り分けディレクトリは片付ける(空でなければ失敗して残る)
            }
        }
    }

    /** 長辺が $maxSide を超える場合だけ縮小する(拡大はしない)。透過は保持。 */
    private function fit(\GdImage $src, int $maxSide): \GdImage
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1.0, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        return $dst;
    }
}
