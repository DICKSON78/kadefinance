<?php

namespace App\Support;

/** Letters with bold words, lists and pictures, and nothing that can run or reach out. */
class SafeHtml
{
    private const TAGS = ['a', 'b', 'blockquote', 'br', 'code', 'div', 'em', 'font', 'h1', 'h2', 'h3', 'h4', 'hr', 'i', 'img', 'li', 'ol', 'p', 'pre', 's', 'span', 'strike', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'th', 'thead', 'tr', 'u', 'ul'];

    /** These go together with everything in them. */
    private const GONE = ['script', 'style', 'head', 'title', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'textarea', 'select', 'button', 'input', 'form', 'link', 'meta', 'base', 'video', 'audio', 'canvas'];

    private const ATTRIBUTES = ['a' => ['href'], 'img' => ['src', 'alt', 'width', 'height'], 'font' => ['color', 'face', 'size'], 'td' => ['colspan', 'rowspan'], 'th' => ['colspan', 'rowspan']];

    private const STYLES = ['color', 'background-color', 'text-align', 'font-size', 'font-family', 'font-weight', 'font-style', 'text-decoration', 'text-decoration-line', 'margin-left', 'padding-left', 'border-left', 'width', 'max-width'];

    /** What a paper of the office has besides: spaces, lines round a cell, and where a page ends. */
    private const PAPER_STYLES = ['line-height', 'margin', 'margin-top', 'margin-right', 'margin-bottom', 'padding', 'padding-top', 'padding-right', 'padding-bottom', 'text-indent', 'float', 'height', 'vertical-align', 'border', 'border-top', 'border-right', 'border-bottom', 'border-color', 'border-style', 'border-width', 'border-collapse', 'list-style-type', 'letter-spacing', 'text-transform', 'font-variant', 'table-layout'];

    /** The only classes that mean something in a paper. */
    private const PAPER_CLASSES = ['page-break', 'w-title', 'w-subtitle', 'w-quote', 'w-passport', 'w-contents', 'w-plain', 'w-box', 'w-sign', 'w-ink'];

    private const PAPER_ATTRIBUTES = ['ol' => ['start', 'type'], 'ul' => ['type'], 'td' => ['colspan', 'rowspan'], 'th' => ['colspan', 'rowspan'], 'col' => ['span']];

    /** @param  bool  $withFarPictures  Pictures on other sites tell their owner that the message was opened. */
    public static function clean(string $html, bool $withFarPictures = false): string
    {
        return self::cleaned($html, $withFarPictures, null);
    }

    /** The text of a paper of the office. Only pictures that are kept with this paper stay in it. */
    public static function paper(string $html, int $paperId): string
    {
        return self::cleaned($html, false, $paperId);
    }

    private static function cleaned(string $html, bool $withFarPictures, ?int $paperId): string
    {
        if (trim($html) === '') {
            return '';
        }
        $page = new \DOMDocument;
        $before = libxml_use_internal_errors(true);
        $page->loadHTML('<?xml encoding="utf-8"?><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $body = $page->getElementsByTagName('body')->item(0);
        if (! $body) {
            return '';
        }
        self::walk($body, $withFarPictures, $paperId);

        return trim(implode('', array_map(fn (\DOMNode $node) => (string) $page->saveHTML($node), iterator_to_array($body->childNodes))));
    }

    private static function walk(\DOMNode $parent, bool $withFarPictures, ?int $paperId): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof \DOMText && ! $node instanceof \DOMCdataSection) {
                continue;
            }
            $tag = strtolower($node->nodeName);
            if (! $node instanceof \DOMElement || in_array($tag, self::GONE, true) || ($tag === 'img' && ! self::isPicture($node->getAttribute('src'), $withFarPictures, $paperId))) {
                $parent->removeChild($node);

                continue;
            }
            self::walk($node, $withFarPictures, $paperId);
            if (! in_array($tag, self::TAGS, true)) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }
            self::attributes($node, $tag, $paperId !== null);
        }
    }

    private static function attributes(\DOMElement $node, string $tag, bool $isPaper): void
    {
        $allowed = [...self::ATTRIBUTES[$tag] ?? [], ...($isPaper ? self::PAPER_ATTRIBUTES[$tag] ?? [] : [])];
        foreach (iterator_to_array($node->attributes) as $attribute) {
            $name = strtolower($attribute->name);
            if ($name === 'style' && ($style = self::style($attribute->value, $isPaper)) !== '') {
                $node->setAttribute('style', $style);
            } elseif ($isPaper && $name === 'class' && ($classes = array_intersect(preg_split('/\s+/', $attribute->value) ?: [], self::PAPER_CLASSES)) !== []) {
                $node->setAttribute('class', implode(' ', $classes));
            } elseif (! in_array($name, $allowed, true) || ($name === 'href' && ! preg_match('#^(https?://|mailto:|tel:)#i', trim($attribute->value)))) {
                $node->removeAttribute($attribute->name);
            }
        }
        if ($tag === 'a') {
            $node->setAttribute('target', '_blank');
            $node->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private static function isPicture(string $source, bool $withFar, ?int $paperId): bool
    {
        if ($paperId !== null) {
            return preg_match('#^(https?://[^/]+)?/office-files/written/'.$paperId.'/(pictures/\d+|ink)$#', $source) === 1;
        }

        return preg_match('#^(https?://[^/]+)?/campaigns/mailings/files/\d+$#', $source) === 1 || preg_match('#^cid:[\w.@+-]+$#', $source) === 1 || ($withFar && preg_match('#^https://#i', $source) === 1);
    }

    private static function style(string $style, bool $isPaper = false): string
    {
        $names = $isPaper ? [...self::STYLES, ...self::PAPER_STYLES] : self::STYLES;
        $kept = [];
        foreach (explode(';', $style) as $rule) {
            [$name, $value] = array_map('trim', explode(':', $rule, 2) + [1 => '']);
            if (in_array(strtolower($name), $names, true) && preg_match('/^[#\w\s.,%()\'"-]{1,120}$/', $value) && ! preg_match('/url|expression|var|attr/i', $value)) {
                $kept[] = strtolower($name).':'.$value;
            }
        }

        return implode(';', $kept);
    }

    /** The same words without any dress, for the plain copy of an email and for lists. */
    public static function text(string $html): string
    {
        $html = (string) preg_replace('#<(script|style|head|title)\b.*?</\1\s*>#is', '', $html);
        $html = (string) preg_replace('/[\r\n\t ]+/', ' ', $html);
        $html = (string) preg_replace(['#<br\s*/?>#i', '#</(p|div|h[1-6]|tr|blockquote|ul|ol)>#i', '#<li[^>]*>#i', '#</li>#i', '#</t[dh]>#i'], ["\n", "\n", '- ', "\n", ' '], $html);
        $text = str_replace("\u{A0}", ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return trim((string) preg_replace(['/[ \t]+\n/', '/\n[ \t]+/', '/\n{3,}/'], ["\n", "\n", "\n\n"], $text));
    }
}
