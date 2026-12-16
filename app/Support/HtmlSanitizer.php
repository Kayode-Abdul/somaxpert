<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
{
    /** @var list<string> */
    protected const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li',
        'a', 'img', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
        'blockquote', 'span', 'div', 'sub', 'sup', 'hr',
    ];

    /** @var list<string> */
    protected const ALLOWED_ATTRS = [
        'href', 'src', 'alt', 'title', 'width', 'height',
        'colspan', 'rowspan', 'align', 'class', 'target', 'rel',
    ];

    /**
     * Allow a conservative subset of TinyMCE markup using DOMDocument parsing;
     * strip executable elements, event handlers, and unsafe URI schemes.
     */
    public static function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return $html;
        }

        if (!class_exists(DOMDocument::class)) {
            return strip_tags($html);
        }

        $prev = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $wrapped = '<!DOCTYPE html><html><body>' . mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8') . '</body></html>';
            $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);

            $body = $dom->getElementsByTagName('body')->item(0);
            if (!$body) {
                return '';
            }

            self::sanitizeNode($body);

            $output = '';
            foreach ($body->childNodes as $child) {
                $output .= $dom->saveHTML($child);
            }

            return $output;
        } catch (\Throwable $e) {
            return strip_tags($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    protected static function sanitizeNode(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);

            // Drop dangerous containers completely (including their text content)
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea', 'select', 'meta', 'link', 'base', 'svg', 'math'], true)) {
                $parent->removeChild($node);
                continue;
            }

            // Unwrap disallowed non-dangerous tags (keep sanitized children)
            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                self::sanitizeNode($node);
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            // Sanitize attributes
            $attrsToRemove = [];
            foreach ($node->attributes as $attr) {
                $name = strtolower($attr->name);
                $val = trim($attr->value);

                if (str_starts_with($name, 'on') || !in_array($name, self::ALLOWED_ATTRS, true)) {
                    $attrsToRemove[] = $attr->name;
                    continue;
                }

                if ($name === 'href' || $name === 'src') {
                    // Normalize TinyMCE relative storage URLs (e.g. "../../../storage/..." or "storage/...")
                    // to canonical root-relative "/storage/..." before validation so they aren't stripped.
                    if ($tag === 'img' && $name === 'src') {
                        $normalizedImgSrc = self::normalizeStorageImageUrl($val);
                        if ($normalizedImgSrc !== $val) {
                            $val = $normalizedImgSrc;
                            $node->setAttribute($attr->name, $val);
                        }
                    }

                    if (!self::isSafeUrl($val, $tag === 'img' && $name === 'src')) {
                        $attrsToRemove[] = $attr->name;
                    }
                }
            }

            foreach ($attrsToRemove as $attrName) {
                $node->removeAttribute($attrName);
            }

            if ($tag === 'a' && $node->hasAttribute('target')) {
                $node->setAttribute('rel', 'noopener noreferrer');
            }

            self::sanitizeNode($node);
        }
    }

    protected static function isSafeUrl(string $url, bool $allowDataImage): bool
    {
        $normalized = preg_replace('/[\x00-\x20]+/', '', $url) ?? '';
        if ($normalized === '') {
            return false;
        }

        // Relative URLs (/storage/..., #anchor, ./...)
        if (str_starts_with($normalized, '/') || str_starts_with($normalized, '#') || str_starts_with($normalized, './')) {
            return !str_starts_with($normalized, '//');
        }

        if ($allowDataImage && preg_match('#^data:image/(png|jpe?g|gif|webp|bmp);base64,[a-z0-9+/=]+$#i', $normalized)) {
            return true;
        }

        return (bool) preg_match('#^(https?|mailto):#i', $normalized);
    }

    protected static function normalizeStorageImageUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return $trimmed;
        }

        // Convert "../../../storage/..." or "./storage/..." or "storage/..." to "/storage/..."
        if (preg_match('#^(?:\.\.?/)+storage/(.+)$#i', $trimmed, $m)) {
            $rest = str_replace('..', '', $m[1]);
            return '/storage/' . ltrim($rest, '/');
        }
        if (preg_match('#^storage/(.+)$#i', $trimmed, $m)) {
            $rest = str_replace('..', '', $m[1]);
            return '/storage/' . ltrim($rest, '/');
        }

        return $trimmed;
    }
}
