<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Content;

/** Reduces rich text to a short list of harmless tags. Plain text becomes paragraphs. */
final class RichTextSanitizer
{
    private const ALLOWED = ['p', 'br', 'strong', 'em', 'u', 's', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote'];

    private const RENAMED = ['b' => 'strong', 'i' => 'em', 'div' => 'p', 'h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4', 'strike' => 's', 'del' => 's'];

    /** Removed together with what they contain. */
    private const DROPPED = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'svg', 'math', 'form', 'head', 'title'];

    /** Tags that can sit in a paragraph; the others start a block of their own. */
    private const INLINE = ['br', 'strong', 'em', 'u', 's', 'a'];

    private const HREF_PATTERN = '~^(https?://|/|#|mailto:|tel:)~i';

    public function sanitize(string $html): string
    {
        $html = trim($html);
        if ('' === $html) {
            return '';
        }

        if (1 !== preg_match('~<[a-z/!]~i', $html)) {
            $paragraphs = preg_split('/\R{2,}/', $html) ?: [];

            return implode('', array_map(
                static fn (string $paragraph): string => '<p>' . nl2br(htmlspecialchars(html_entity_decode($paragraph, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'), \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'), false) . '</p>',
                $paragraphs,
            ));
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>', \LIBXML_NONET | \LIBXML_NOERROR | \LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $loaded ? $document->getElementsByTagName('body')->item(0) : null;
        if (null === $body) {
            return '';
        }

        $clean = $this->paragraphs($body);

        return '' === trim(strip_tags($clean)) ? '' : $clean;
    }

    public function toText(string $html): string
    {
        return trim(html_entity_decode(strip_tags((string) preg_replace('~<(?:br|ul|ol|/p|/li|/h[2-4]|/blockquote)>~', ' ', $html)), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
    }

    /** Wraps the loose text and inline tags of the top level in paragraphs. */
    private function paragraphs(\DOMNode $body): string
    {
        $html = $loose = '';
        foreach ($body->childNodes as $child) {
            $tag = $child instanceof \DOMElement ? (self::RENAMED[strtolower($child->tagName)] ?? strtolower($child->tagName)) : null;
            $inline = $child instanceof \DOMText || in_array($tag, self::INLINE, true);
            if ($inline) {
                $loose .= $this->renderNode($child);

                continue;
            }
            $html .= $this->wrap($loose) . $this->renderNode($child);
            $loose = '';
        }

        return $html . $this->wrap($loose);
    }

    private function wrap(string $inline): string
    {
        $inline = (string) preg_replace('~^(\s|<br>)+|(\s|<br>)+$~', '', $inline);

        return '' === $inline ? '' : '<p>' . $inline . '</p>';
    }

    private function render(\DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $this->renderNode($child);
        }

        return $html;
    }

    private function renderNode(\DOMNode $child): string
    {
        if ($child instanceof \DOMText) {
            return htmlspecialchars((string) $child->nodeValue, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        }
        if (!$child instanceof \DOMElement || in_array(strtolower($child->tagName), self::DROPPED, true)) {
            return '';
        }

        $tag = self::RENAMED[strtolower($child->tagName)] ?? strtolower($child->tagName);
        if ('br' === $tag) {
            return '<br>';
        }

        $inner = $this->render($child);

        return match (true) {
            !in_array($tag, self::ALLOWED, true) => $inner,
            'a' === $tag => $this->link($child, $inner),
            default => sprintf('<%1$s>%2$s</%1$s>', $tag, $inner),
        };
    }

    private function link(\DOMElement $element, string $inner): string
    {
        $href = trim($element->getAttribute('href'));
        if (1 !== preg_match(self::HREF_PATTERN, $href)) {
            return $inner;
        }

        return sprintf(
            '<a href="%s"%s>%s</a>',
            htmlspecialchars($href, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'),
            '_blank' === $element->getAttribute('target') ? ' target="_blank" rel="noopener noreferrer"' : '',
            $inner,
        );
    }
}
