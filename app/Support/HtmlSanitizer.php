<?php

namespace App\Support;

/**
 * Allowlist HTML sanitizer for administrator authored rich text.
 * Keeps safe editorial markup and removes scripts, event handlers, iframes and
 * dangerous URL schemes.
 */
class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li',
        'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'hr', 'a', 'span', 'img',
    ];

    private const DROP_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'applet', 'form', 'input',
        'button', 'select', 'textarea', 'link', 'meta', 'base', 'svg', 'math',
        'template', 'noscript', 'frame', 'frameset', 'audio', 'video', 'source',
    ];

    public static function clean(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="eli-root">'.$html.'</div></body></html>';
        $loaded = $dom->loadHTML($wrapped, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return e(strip_tags($html));
        }

        $root = $dom->getElementById('eli-root');
        if (! $root) {
            return '';
        }

        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return trim($out);
    }

    private static function walk(\DOMNode $node): void
    {
        // Copy the child list because it is modified during iteration.
        $children = iterator_to_array($node->childNodes);

        foreach ($children as $child) {
            if ($child instanceof \DOMComment) {
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_TAGS, true)) {
                $node->removeChild($child);

                continue;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                self::walk($child);
                self::unwrap($child);

                continue;
            }

            self::cleanAttributes($child, $tag);
            self::walk($child);
        }
    }

    private static function cleanAttributes(\DOMElement $element, string $tag): void
    {
        $attributes = iterator_to_array($element->attributes);

        foreach ($attributes as $attribute) {
            $name = strtolower($attribute->name);
            $value = $attribute->value;

            if (str_starts_with($name, 'on') || $name === 'style' || $name === 'srcdoc') {
                $element->removeAttribute($attribute->name);

                continue;
            }

            if ($tag === 'a' && in_array($name, ['href', 'title', 'target', 'rel'], true)) {
                if ($name === 'href' && ! self::isSafeUrl($value)) {
                    $element->removeAttribute($attribute->name);
                }

                continue;
            }

            if ($tag === 'img' && in_array($name, ['src', 'alt', 'width', 'height', 'loading'], true)) {
                if ($name === 'src' && ! self::isLocalMediaUrl($value)) {
                    // Never keep a remote image resource; use a safe local placeholder.
                    $element->setAttribute($attribute->name, '/images/placeholder.svg');
                }

                continue;
            }

            $element->removeAttribute($attribute->name);
        }

        if ($tag === 'a') {
            $target = strtolower((string) $element->getAttribute('target'));
            if ($target === '_blank') {
                $element->setAttribute('rel', 'noopener noreferrer');
            } elseif ($element->hasAttribute('target') && ! in_array($target, ['_self', ''], true)) {
                $element->removeAttribute('target');
            }
        }

        if ($tag === 'img') {
            $element->setAttribute('loading', 'lazy');
        }
    }

    public static function isSafeUrl(?string $url): bool
    {
        $url = trim((string) $url);
        if ($url === '') {
            return false;
        }
        // Remove control characters and whitespace that can hide schemes.
        $probe = preg_replace('/[\x00-\x20\x7F]+/u', '', $url) ?? '';
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9+.\-]*:/', $probe)) {
            $scheme = strtolower(strtok($probe, ':'));

            return in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);
        }

        // Relative URL (path, fragment or query) without a scheme.
        return str_starts_with($probe, '/') || str_starts_with($probe, '#') || str_starts_with($probe, '?');
    }

    /**
     * Only local media paths are accepted for image resources. Remote schemes,
     * protocol-relative hosts, data URLs, backslashes and traversal are rejected
     * so a legacy remote CMS value can never cause an outbound image request.
     */
    public static function isLocalMediaUrl(?string $url): bool
    {
        $url = trim((string) $url);
        if ($url === '') {
            return false;
        }
        $probe = preg_replace('/[\x00-\x20\x7F]+/u', '', $url) ?? '';
        if ($probe === '' || str_starts_with($probe, '//') || str_contains($probe, '\\') || str_contains($probe, '..')) {
            return false;
        }
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9+.\-]*:/', $probe)) {
            return false;
        }

        return str_starts_with($probe, '/')
            || preg_match('#^[A-Za-z0-9_\-]+/[A-Za-z0-9_\-\./]+$#', $probe) === 1;
    }

    private static function unwrap(\DOMNode $node): void
    {
        $parent = $node->parentNode;
        if (! $parent) {
            return;
        }
        while ($node->firstChild) {
            $parent->insertBefore($node->firstChild, $node);
        }
        $parent->removeChild($node);
    }
}
