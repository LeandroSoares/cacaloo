<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
{
    /**
     * Allowed HTML tags for rich-text CMS content (Trix-compatible).
     *
     * @var array<int, string>
     */
    private const ALLOWED_TAGS = [
        'p',
        'br',
        'strong',
        'b',
        'em',
        'i',
        'u',
        's',
        'del',
        'h1',
        'h2',
        'h3',
        'h4',
        'blockquote',
        'pre',
        'code',
        'ul',
        'ol',
        'li',
        'a',
        'div',
        'span',
        'figure',
        'figcaption',
        'img',
        'hr',
    ];

    /**
     * Tags whose entire subtree (including text content) must be removed.
     *
     * @var array<int, string>
     */
    private const DROP_WITH_CONTENT_TAGS = [
        'script',
        'style',
        'iframe',
        'object',
        'embed',
        'svg',
        'math',
        'noscript',
    ];

    /**
     * Allowed attributes per tag (plus global safe attributes).
     *
     * @var array<string, array<int, string>>
     */
    private const ALLOWED_ATTRIBUTES = [
        '*' => ['class'],
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height'],
    ];

    /**
     * Sanitize untrusted HTML string using a strict tag and attribute allowlist.
     */
    public function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $previousState = libxml_use_internal_errors(true);

        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><body><div id="__sanitizer_root__">'.$html.'</div></body></html>';
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        libxml_clear_errors();
        libxml_use_internal_errors($previousState);

        $root = $dom->getElementById('__sanitizer_root__');
        if (! $root) {
            return '';
        }

        $this->sanitizeNodeChildren($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return trim($output);
    }

    private function sanitizeNodeChildren(DOMNode $parent): void
    {
        $children = iterator_to_array($parent->childNodes);

        foreach ($children as $child) {
            if ($child instanceof \DOMComment) {
                $parent->removeChild($child);

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tagName = strtolower($child->tagName);

            if (in_array($tagName, self::DROP_WITH_CONTENT_TAGS, true)) {
                $parent->removeChild($child);

                continue;
            }

            $this->sanitizeNodeChildren($child);

            if (! in_array($tagName, self::ALLOWED_TAGS, true)) {
                $this->unwrapElement($child);

                continue;
            }

            $this->sanitizeAttributes($child, $tagName);
        }
    }

    private function unwrapElement(DOMElement $element): void
    {
        $parent = $element->parentNode;
        if (! $parent) {
            return;
        }

        while ($element->firstChild) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    private function sanitizeAttributes(DOMElement $element, string $tagName): void
    {
        $allowedForTag = array_merge(
            self::ALLOWED_ATTRIBUTES['*'],
            self::ALLOWED_ATTRIBUTES[$tagName] ?? []
        );

        $attributes = iterator_to_array($element->attributes);
        foreach ($attributes as $attribute) {
            $attrName = strtolower($attribute->name);

            if (! in_array($attrName, $allowedForTag, true)) {
                $element->removeAttribute($attribute->name);

                continue;
            }

            if ($attrName === 'href' && ! $this->isSafeUrl($attribute->value, allowMailto: true)) {
                $element->removeAttribute($attribute->name);
            }

            if ($attrName === 'src' && ! $this->isSafeUrl($attribute->value, allowMailto: false)) {
                $element->removeAttribute($attribute->name);
            }
        }

        if ($tagName === 'a' && $element->getAttribute('target') === '_blank') {
            $element->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private function isSafeUrl(string $url, bool $allowMailto): bool
    {
        $trimmed = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($trimmed === '') {
            return false;
        }

        // Allow relative URLs and in-page anchors.
        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return true;
        }
        if (str_starts_with($trimmed, '#')) {
            return true;
        }

        $scheme = parse_url($trimmed, PHP_URL_SCHEME);
        if (! is_string($scheme)) {
            return false;
        }

        $allowedSchemes = $allowMailto ? ['http', 'https', 'mailto'] : ['http', 'https'];

        return in_array(strtolower($scheme), $allowedSchemes, true);
    }
}
