<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Dom\HTMLDocument;
use Dom\Node;

/** Rebuild a small HTML vocabulary. No attributes, URLs or raw HTML survive. */
final class RichText
{
    public static function clean(string $html): string
    {
        $doc = HTMLDocument::createFromString('<!doctype html><body>'.$html, LIBXML_NOERROR, 'UTF-8');

        return self::children($doc->body, 0);
    }

    private static function children(Node $node, int $depth): string
    {
        if ($depth > 40) {
            throw new \InvalidArgumentException('Text too deeply nested.');
        }
        $html = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $html .= e($child->textContent);
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            $tag = $child->localName;
            if ($tag === 'br') {
                $html .= '<br>';

                continue;
            }
            if (in_array($tag, ['script', 'style', 'svg', 'math', 'template', 'iframe'], true)) {
                continue;
            }
            $inner = self::children($child, $depth + 1);
            $html .= in_array($tag, ['p', 'strong', 'b', 'i', 'em', 's', 'u', 'ul', 'ol', 'li', 'blockquote', 'h2', 'h3', 'code'], true) ? "<$tag>$inner</$tag>" : $inner;
        }

        return $html;
    }
}
