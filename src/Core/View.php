<?php

declare(strict_types=1);

namespace DropSafe\Core;

final class View
{
    public readonly string $nonce;

    /** @param array<string,mixed> $shared */
    public function __construct(private readonly string $dir, private array $shared = [])
    {
        $this->nonce = base64_encode(random_bytes(12));
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /** @param array<string,mixed> $data */
    public function render(string $template, array $data = [], string $layout = 'layout'): string
    {
        $content = $this->partial($template, $data);

        return $this->partial($layout, $data + ['content' => $content]);
    }

    /** @param array<string,mixed> $data */
    public function partial(string $template, array $data = []): string
    {
        $view = $this;
        extract($data + $this->shared, EXTR_SKIP);
        ob_start();
        require "$this->dir/$template.php";

        return (string) ob_get_clean();
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** JSON that is safe to place inside a <script> tag. */
    public static function js(mixed $value): string
    {
        return json_encode(
            $value,
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );
    }

    /** Formats paise the Indian way: 1234500 => ₹12,345 */
    public static function inr(int $paise): string
    {
        $rupees = intdiv($paise, 100);
        $digits = (string) $rupees;
        if (strlen($digits) > 3) {
            $head = substr($digits, 0, -3);
            $digits = preg_replace('/\B(?=(\d{2})+$)/', ',', $head) . ',' . substr($digits, -3);
        }

        return '₹' . $digits . ($paise % 100 ? sprintf('.%02d', $paise % 100) : '');
    }

    /** Responsive image with AVIF and WebP sources and fixed dimensions, so nothing shifts while loading. */
    public static function picture(string $name, string $alt, string $sizes, bool $priority = false): string
    {
        $set = static fn (string $ext): string => implode(', ', array_map(
            static fn (int $w): string => "/img/$name-$w.$ext {$w}w",
            [400, 800, 1200]
        ));
        $attrs = $priority ? 'fetchpriority="high"' : 'loading="lazy" decoding="async"';

        return sprintf(
            '<picture><source type="image/avif" srcset="%s" sizes="%s"><source type="image/webp" srcset="%s" '
            . 'sizes="%2$s"><img src="/img/%s-800.webp" width="800" height="1000" alt="%s" %s></picture>',
            self::e($set('avif')),
            self::e($sizes),
            self::e($set('webp')),
            self::e($name),
            self::e($alt),
            $attrs
        );
    }
}
