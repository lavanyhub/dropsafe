<?php

declare(strict_types=1);

namespace DropSafe\Service;

/**
 * Uploaded pictures are never stored as they arrive. They are decoded and drawn again,
 * which throws away anything hidden in the file, and saved under a name we choose.
 */
final class ImageStore
{
    private const MAX_BYTES = 8_000_000;

    public function __construct(private readonly string $dir)
    {
    }

    public function save(string $tmpFile, string $name): void
    {
        if (preg_match('/^[a-z0-9-]{3,80}$/', $name) !== 1) {
            throw new CheckoutError('That picture name is not allowed.');
        }
        if (filesize($tmpFile) > self::MAX_BYTES) {
            throw new CheckoutError('The picture is over 8 MB.');
        }
        $info = @getimagesize($tmpFile);
        $read = match ($info['mime'] ?? '') {
            'image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp',
            default => throw new CheckoutError('Use a JPG, PNG or WebP picture.'),
        };
        if ($info[0] * $info[1] > 40_000_000 || $info[0] < 800) {
            throw new CheckoutError('The picture must be at least 800 pixels wide and not over 40 megapixels.');
        }
        $source = $read($tmpFile) ?: throw new CheckoutError('That picture could not be read.');
        [$w, $h] = [imagesx($source), imagesy($source)];
        $cropW = (int) min($w, $h * .8); // centre crop to 4:5, the shape every product card uses
        $cropH = (int) min($h, $w / .8);
        foreach ([400, 800, 1200] as $width) {
            $out = imagecreatetruecolor($width, (int) ($width * 1.25));
            $left = intdiv($w - $cropW, 2);
            $top = intdiv($h - $cropH, 2);
            imagecopyresampled($out, $source, 0, 0, $left, $top, $width, (int) ($width * 1.25), $cropW, $cropH);
            imagewebp($out, "$this->dir/$name-$width.webp", 80);
            if (function_exists('imageavif')) {
                imageavif($out, "$this->dir/$name-$width.avif", 58);
            }
        }
    }
}
