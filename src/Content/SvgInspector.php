<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Content;

/**
 * Says whether an SVG is only a drawing. An SVG opened on its own is a page of the shop's domain, so
 * one that could run code or load something is refused rather than cleaned: what is not on the
 * lists below is not accepted.
 */
final class SvgInspector
{
    private const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

    private const ELEMENTS = [
        'svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan',
        'title', 'desc', 'metadata', 'defs', 'style', 'linearGradient', 'radialGradient', 'stop',
        'clipPath', 'mask', 'use', 'symbol', 'pattern', 'marker',
        // Effects drawing programs export, such as shadows. Not feImage: it loads a picture.
        'filter', 'feBlend', 'feColorMatrix', 'feComponentTransfer', 'feComposite', 'feConvolveMatrix',
        'feDiffuseLighting', 'feDisplacementMap', 'feDistantLight', 'feDropShadow', 'feFlood', 'feFuncA',
        'feFuncB', 'feFuncG', 'feFuncR', 'feGaussianBlur', 'feMerge', 'feMergeNode', 'feMorphology',
        'feOffset', 'fePointLight', 'feSpecularLighting', 'feSpotLight', 'feTile', 'feTurbulence',
    ];

    /** Where drawing programs keep their notes. Browsers do nothing with them. */
    private const NOTE_NAMESPACES = [
        'http://www.inkscape.org/namespaces/inkscape',
        'http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd',
        'http://www.w3.org/1999/02/22-rdf-syntax-ns#',
        'http://creativecommons.org/ns#',
        'http://purl.org/dc/elements/1.1/',
    ];

    /** A reference to something outside the file, or a way to run code. */
    private const UNSAFE_VALUE = '~url\(\s*[\'"]?\s*(?!#)|image-set\(|javascript:|expression\(|\\\\~i';

    public function isDrawing(string $svg): bool
    {
        // Entities are refused before parsing, so they are never expanded.
        if ('' === trim($svg) || false !== stripos($svg, '<!ENTITY')) {
            return false;
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($svg, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $loaded ? $document->documentElement : null;
        if (null === $root || 'svg' !== $root->localName || self::SVG_NAMESPACE !== $root->namespaceURI) {
            return false;
        }
        if (null !== $document->doctype && '' !== (string) $document->doctype->internalSubset) {
            return false;
        }

        foreach ($document->childNodes as $node) {
            if (\XML_PI_NODE === $node->nodeType) {
                return false;
            }
        }

        return $this->isSafe($root);
    }

    private function isSafe(\DOMElement $element): bool
    {
        if (self::SVG_NAMESPACE === $element->namespaceURI) {
            if (!in_array($element->localName, self::ELEMENTS, true)) {
                return false;
            }
        } elseif (!in_array($element->namespaceURI, self::NOTE_NAMESPACES, true)) {
            return false;
        }

        foreach ($element->attributes ?? [] as $attribute) {
            if (!$this->isSafeAttribute($attribute)) {
                return false;
            }
        }

        if ('style' === $element->localName && !$this->isSafeStyle((string) $element->textContent)) {
            return false;
        }

        foreach ($element->childNodes as $child) {
            if (\XML_PI_NODE === $child->nodeType) {
                return false;
            }
            if ($child instanceof \DOMElement && !$this->isSafe($child)) {
                return false;
            }
        }

        return true;
    }

    private function isSafeAttribute(\DOMAttr $attribute): bool
    {
        $name = strtolower($attribute->localName ?? '');
        $value = trim($attribute->value);

        if (str_starts_with($name, 'on')) {
            return false;
        }
        if ('href' === $name && !str_starts_with($value, '#')) {
            return false;
        }

        return 1 !== preg_match(self::UNSAFE_VALUE, $value);
    }

    private function isSafeStyle(string $css): bool
    {
        // No at-rules: @import and @font-face load files.
        return !str_contains($css, '@') && 1 !== preg_match(self::UNSAFE_VALUE, $css);
    }
}
