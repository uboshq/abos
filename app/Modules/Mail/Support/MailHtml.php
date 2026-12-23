<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * ⭐ মেইলের HTML পরিষ্কার — ব্রাউজারের মতোই পার্স করে, তারপর গাছ ধরে ছাঁটা (২৩ ডিসেম্বর ২০২৬, JS-এর XSS খোঁজ)।
 *
 * ⛔ আগে regex ছিল ([[MailController::safe()]]): `\son…=` খুঁজত, তাই `<svg/onload=…>` আর `<img/src=x/onerror=…>` — নামের আগে
 *   ফাঁকা নয়, `/` — পার হয়ে যেত; `href=javascript:…` উদ্ধৃতি ছাড়া, বা `&#106;avascript:` — তাও। টেমপ্লেটের HTML সেই পরিষ্কারের পর
 *   টেমপ্লেটের পাতায় `{!! !!}` আর লেখার বাক্সে `innerHTML` হয়ে বসে, মূল পাতার ভেতরে (স্যান্ডবক্স নয়) — এক কর্মীর টেমপ্লেট অন্যের পাতায়।
 *   ⓘ CSP-র nonce (unsafe-inline নেই) লিপি থামাত, কিন্তু পাতায় অন্যের বসানো HTML (নকল বোতাম, লিংক) তবু বসত।
 *
 * ⓘ যা যায়: লিপি, ফ্রেম, প্লাগইন, ফর্ম আর তার ঘর, SVG/MathML, meta/link/base, মন্তব্য; প্রতিটা `on…`, `srcdoc`, `action`;
 *   যেকোনো লিংক যার স্কিম http/https/mailto/tel/sms/cid নয় (ছবিতে কেবল data:image/… ছাড়া)। ছবি বন্ধ থাকলে বাইরের ছবি `data-blocked-src`-এ।
 */
final class MailHtml
{
    /** ভেতরসহ বাদ */
    private const DROP = ['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea',
        'select', 'option', 'optgroup', 'meta', 'link', 'base', 'svg', 'math', 'template', 'noscript', 'portal', 'param', 'title', 'xml'];

    /** ঠিকানা ধরে এমন ঘর — স্কিম দেখা হয় */
    private const URL_ATTRS = ['href', 'src', 'background', 'poster', 'lowsrc', 'dynsrc', 'cite', 'longdesc', 'usemap', 'data', 'codebase'];

    private const DROP_ATTRS = ['srcdoc', 'action', 'formaction', 'http-equiv', 'ping'];

    private const SCHEMES = ['http', 'https', 'mailto', 'tel', 'sms', 'cid'];

    private const ROOT = 'abos-mail-root';

    public static function clean(string $html, bool $images): string
    {
        if (trim($html) === '') {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="'.self::ROOT.'">'
            .$html.'</div></body></html>', LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById(self::ROOT);

        if (! $root instanceof DOMElement) {
            return '';
        }

        self::walk($root, $images);

        /*
         * ⚠️ libxml লেখার সময় href/src-এর অ-ASCII অক্ষর %-কোডে বদলায় — `{লিংক}`-এর মতো ঘর (পরে মান বসে) তাতে ভাঙে। তাই লেখার আগে
         *   ঠিকানার ঘর এক অচেনা নামে সরে, লেখার পরে নামটা ফেরে; নামটায় এই ডাকেরই এলোমেলো চিহ্ন, ইনপুটের কিছু তার সাথে মেলে না।
         */
        $mark = 'data-abos-'.bin2hex(random_bytes(6)).'-';
        foreach ($root->getElementsByTagName('*') as $el) {
            foreach (['href', 'src'] as $name) {
                if ($el->hasAttribute($name)) {
                    $el->setAttribute($mark.$name, $el->getAttribute($name));
                    $el->removeAttribute($name);
                }
            }
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= (string) $doc->saveHTML($child);
        }

        return str_replace([' '.$mark.'href=', ' '.$mark.'src='], [' href=', ' src='], $out);
    }

    private static function walk(DOMNode $node, bool $images): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            // ⓘ CDATA থাকে — HTML পার্সারে ওটা কেবল <style>-এর ভেতরের লেখা
            if ($child instanceof DOMComment || $child->nodeType === XML_PI_NODE) {
                $node->removeChild($child);

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            if (in_array($tag, self::DROP, true) || str_contains($tag, ':')) {
                $node->removeChild($child);

                continue;
            }

            // ⓘ <style>-এর ভেতর লিপি চলে না, কিন্তু পুরনো ব্রাউজারের CSS-লিপি আর বাইরের ফাইল টানা নয়
            if ($tag === 'style' && preg_match('/expression\s*\(|javascript:|behavior\s*:|-moz-binding|@import/i', (string) $child->textContent) === 1) {
                $node->removeChild($child);

                continue;
            }

            foreach (iterator_to_array($child->attributes ?? []) as $attr) {
                $name = strtolower($attr->nodeName);
                $value = (string) $attr->value;
                $drop = str_starts_with($name, 'on')
                    || in_array($name, self::DROP_ATTRS, true)
                    || (str_contains($name, ':') && $name !== 'xml:lang')
                    || (in_array($name, self::URL_ATTRS, true) && ! self::urlIsSafe($value, $tag === 'img' && $name === 'src'))
                    || ($name === 'srcset' && ! self::srcsetIsSafe($value))
                    || ($name === 'style' && preg_match('/expression\s*\(|javascript:|behavior\s*:|-moz-binding/i', $value) === 1);

                if ($drop) {
                    $child->removeAttribute($attr->nodeName);
                }
            }

            if (! $images && $tag === 'img' && preg_match('#^\s*(https?:)?//#i', $child->getAttribute('src')) === 1) {
                $child->setAttribute('data-blocked-src', $child->getAttribute('src'));
                $child->removeAttribute('src');
            }

            self::walk($child, $images);
        }
    }

    private static function urlIsSafe(string $value, bool $image): bool
    {
        // ⓘ ব্রাউজার স্কিমের ভেতরের ফাঁকা, ট্যাব আর নিয়ন্ত্রণ-অক্ষর ফেলে দেয় (`java\tscript:`) — এখানেও
        $plain = strtolower((string) preg_replace('/[\x00-\x20\x7f]+/', '', $value));

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/', $plain, $m) !== 1) {
            return true; // আপেক্ষিক ঠিকানা বা #
        }

        if (in_array($m[1], self::SCHEMES, true)) {
            return true;
        }

        return $image && preg_match('#^data:image/(png|gif|jpe?g|webp);#', $plain) === 1;
    }

    private static function srcsetIsSafe(string $value): bool
    {
        foreach (explode(',', $value) as $candidate) {
            $url = preg_split('/\s+/', trim($candidate))[0] ?? '';

            if ($url !== '' && ! self::urlIsSafe($url, true)) {
                return false;
            }
        }

        return true;
    }
}
