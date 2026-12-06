<?php

namespace App\Shop;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

final class ProductDescription
{
    public static function render(string $html): string
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $body = $document->getElementsByTagName('body')->item(0);

        return $body ? self::children($body) : '';
    }

    public static function forProduct(object $product, string $html): string
    {
        $rendered = self::render($html);
        if ($product->kind !== 'account' || !preg_match('/playstation|ps[45]/i', $product->platform)
            || !preg_match('/primary.{0,12}secondary|način isporuke/iu', strip_tags($rendered))) {
            return $rendered;
        }

        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$rendered.'</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $paragraphs = [];
        $elements = (new \DOMXPath($document))->query('//h3 | //h4 | //p');
        foreach ($elements as $element) {
            $text = trim(preg_replace('/\s+/u', ' ', $element->textContent));
            if ($element->tagName !== 'p') {
                if ($paragraphs !== [] && preg_match('/primary.{0,20}secondary|online igranje|česta pitanja|imate pitanje/iu', $text)) {
                    break;
                }
                continue;
            }

            $last = array_key_last($paragraphs);
            if ($last !== null && preg_match('/\bvs\.$/iu', $paragraphs[$last]) && mb_strlen($text) > 0) {
                $paragraphs[$last] .= ' '.$text;
                continue;
            }
            if (count($paragraphs) >= 4) {
                break;
            }
            if (mb_strlen($text) < 65 || preg_match('/pristupne podatke|aktivacioni kod|dobijenog naloga|ličnog naloga|broj porudžbine|vašeg profila|pretplat[aeu]|poručivanj|reklamacij|odustank|vašu konzolu|varijant[aeu] birate|obe varijante|secondary nalog|primary nalog/iu', $text)) {
                continue;
            }
            if (preg_match('/online multiplayer|online igranje|nalog se koristi/iu', $text)) {
                continue;
            }
            if (!in_array($text, $paragraphs, true)) {
                $paragraphs[] = $text;
            }
        }
        if ($paragraphs === []) {
            return $rendered;
        }

        return '<h3>O igri</h3>'.implode('', array_map(fn ($text) => '<p>'.e($text).'</p>', $paragraphs));
    }

    private const SUPPORT_LABEL = '/\bkontaktiraj(?:te)?\s+(?:(?:našu|nas)\s+)?podršku\b/iu';
    private const PHONE_LINK = '<a class="description-contact" href="tel:+381644671806">Kontakt na broj telefona +381 64 467 1806</a>';

    private static function children(DOMNode $node): string
    {
        $output = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $text = preg_replace([
                    '/(?<![\pL\d])(?:\+381|00381|381|0)[\s().\/-]*6(?:[\s().\/-]*\d){7,8}(?!\d)/u',
                    '/[\pL\d._%+-]+@(?:[\w-]+\.)*playworld\.rs\b/iu',
                    '~(?:https?://)?(?:[\w-]+\.)*playworld\.rs(?:/[^\s<>]*)?~iu',
                ], '', $child->nodeValue);
                $output .= preg_replace_callback(self::SUPPORT_LABEL, fn () => self::PHONE_LINK, e(ShopCopy::clean($text)));
                continue;
            }

            if (!$child instanceof DOMElement || in_array($child->tagName,
                ['style', 'script', 'iframe', 'object', 'svg', 'form', 'button', 'template', 'noscript'], true)) {
                continue;
            }

            if ($child->tagName === 'a' && preg_match(self::SUPPORT_LABEL, trim(preg_replace('/\s+/u', ' ', $child->textContent)))) {
                $output .= self::PHONE_LINK;
                continue;
            }

            if (in_array($child->tagName, ['a', 'div', 'section', 'aside', 'footer', 'span'], true)) {
                $href = $child->getAttribute('href');
                $class = $child->getAttribute('class').' '.$child->getAttribute('id');
                if (preg_match('~^(tel:|sms:|viber:|whatsapp:|mailto:)|wa\.me|api\.whatsapp\.com~i', $href)
                    || preg_match('/(?:^|[\s_-])(?:contact|kontakt|support|cta)(?:$|[\s_-])/i', $class)) {
                    continue;
                }
            }

            $content = self::children($child);
            if ($child->tagName === 'summary') {
                $content = preg_replace('/[+−]\s*$/u', '', trim(strip_tags($content))) ?? $content;
            }
            if ($child->tagName === 'br') {
                $output .= '<br>';
            } elseif (trim(strip_tags($content)) !== '') {
                $tag = match ($child->tagName) {
                    'h1', 'h2', 'h3' => 'h3',
                    'h4', 'h5', 'h6' => 'h4',
                    'p', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'blockquote',
                    'table', 'thead', 'tbody', 'tr', 'th', 'td', 'details', 'summary' => $child->tagName,
                    'div', 'section', 'article', 'header', 'aside' => 'div',
                    'span' => 'span',
                    default => null,
                };
                $output .= $tag ? "<$tag>$content</$tag>" : $content;
                if ($tag === 'span') {
                    $output .= ' ';
                }
            }
        }

        return $output;
    }
}
