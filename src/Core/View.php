<?php

declare(strict_types=1);

namespace DropSafe\Core;

final class View
{
    /** @var array{script:list<string>,style:list<string>} */
    private array $hashes = ['script' => [], 'style' => []];

    /** @param array<string,mixed> $shared */
    public function __construct(private readonly string $dir, private array $shared = [])
    {
    }

    /**
     * The security policy allows an inline block only if its exact text was registered here.
     * Unlike a random nonce, this stays valid when the page is stored by a CDN.
     */
    public function inline(string $tag, string $code): string
    {
        $this->hashes[$tag][] = "'sha256-" . base64_encode(hash('sha256', $code, true)) . "'";

        return "<$tag>$code</$tag>";
    }

    public function hashes(string $tag): string
    {
        return implode(' ', array_unique($this->hashes[$tag]));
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

    /** A full-width photo: a wide cut for screens, and a tall one, framed again, for phones. */
    public static function scene(string $name, string $alt, bool $priority = false): string
    {
        $out = '<picture>';
        foreach (['avif', 'webp'] as $ext) {
            $out .= "<source media=\"(max-aspect-ratio: 4/5)\" type=\"image/$ext\" srcset=\"/img/scene/$name-tall-640.$ext 640w, /img/scene/$name-tall-960.$ext 960w\" sizes=\"100vw\">"
                . "<source type=\"image/$ext\" srcset=\"/img/scene/$name-1200.$ext 1200w, /img/scene/$name-1920.$ext 1920w\" sizes=\"100vw\">";
        }

        return $out . sprintf(
            '<img src="/img/scene/%s-1200.webp" width="1920" height="1200" alt="%s" %s></picture>',
            self::e($name),
            self::e($alt),
            $priority ? 'fetchpriority="high"' : 'loading="lazy" decoding="async"'
        );
    }

    /** Responsive image with AVIF and WebP sources and fixed dimensions, so nothing shifts while loading. */
    public static function picture(string $name, string $alt, string $sizes, bool $priority = false): string
    {
        $set = static fn (string $ext): string => implode(', ', array_map(
            static fn (int $w): string => "/img/$name-$w.$ext {$w}w",
            [400, 800, 1200]
        ));
        $attrs = $priority ? 'fetchpriority="high"' : 'loading="lazy" decoding="async"';

        $avif = is_file(dirname(__DIR__, 2) . "/public/img/$name-800.avif")
            ? sprintf('<source type="image/avif" srcset="%s" sizes="%s">', self::e($set('avif')), self::e($sizes))
            : '';

        return sprintf(
            '<picture>%s<source type="image/webp" srcset="%s" sizes="%s"><img src="/img/%s-800.webp" width="800" '
            . 'height="1000" alt="%s" %s></picture>',
            $avif,
            self::e($set('webp')),
            self::e($sizes),
            self::e($name),
            self::e($alt),
            $attrs
        );
    }
}
