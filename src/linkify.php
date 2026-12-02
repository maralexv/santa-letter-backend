<?php
declare(strict_types=1);

/**
 * Turns web addresses inside a wish into clickable links, safely.
 *
 * The wish text is never turned into raw HTML: it is split into plain-text parts and link parts, and every
 * part is escaped when printed. assets/linkify.js does exactly the same for the wishes shown by the JS app;
 * tests/linkify-cases.json holds the shared test cases that both implementations must pass.
 * Written to run on PHP 7.4+ (no mbstring needed).
 *
 * Rules:
 *  - a link starts with http://, https:// or www. (any letter case) and is not glued to a preceding letter/digit
 *  - it ends at whitespace or one of  < > " ' `
 *  - trailing . , ; : ! ? and unbalanced ) ] } are not part of the link
 *  - only http/https links are ever created; a www. address gets https://
 *  - NOT linked (left as plain text): user:pass@host addresses, IP addresses, hosts without a dot or with a
 *    non-ASCII name, and anything longer than 2000 characters
 *  - the visible label is the host without "www." plus the first 20 characters of the rest ("amazon.de/dp/B0ABC…")
 */

const LINKIFY_MAX_LENGTH = 2000;
const LINKIFY_LABEL_PATH = 20;

/**
 * @return array<int, array{type:string, value?:string, href?:string, label?:string}>
 */
function linkify_parts(string $text): array
{
    $parts = [];
    $push_text = function (string $s) use (&$parts): void {
        if ($s === '') {
            return;
        }
        $last = count($parts) - 1;
        if ($last >= 0 && $parts[$last]['type'] === 'text') {
            $parts[$last]['value'] .= $s;
        } else {
            $parts[] = ['type' => 'text', 'value' => $s];
        }
    };

    $found = @preg_match_all('/(?:https?:\/\/|www\.)[^\s<>"\'`]+/iu', $text, $matches, PREG_OFFSET_CAPTURE);
    if ($found === false || $found === 0) {          // invalid UTF-8 or no candidate: all plain text
        $push_text($text);
        return $parts;
    }

    $pos = 0;                                         // everything before $pos is already in $parts
    foreach ($matches[0] as [$candidate, $offset]) {
        if ($offset < $pos) {
            continue;
        }
        // Not a link start when glued to a preceding letter, digit or underscore ("awww.x.com").
        // \z, not $: in PCRE "$" also matches before a trailing newline, which would block the 2nd of two URLs on two lines.
        if ($offset > 0 && preg_match('/[\p{L}\p{N}_]\z/u', substr($text, 0, $offset)) === 1) {
            continue;
        }

        $url = linkify_trim($candidate);
        $link = linkify_link($url);
        if ($link === null) {
            continue;                                 // stays part of the surrounding plain text
        }

        $push_text(substr($text, $pos, $offset - $pos));
        $parts[] = ['type' => 'link', 'href' => $link['href'], 'label' => $link['label']];
        $pos = $offset + strlen($url);                // the trimmed-off tail becomes plain text again
    }
    $push_text(substr($text, $pos));
    return $parts;
}

/** Remove trailing punctuation and unbalanced closing brackets from a candidate. */
function linkify_trim(string $url): string
{
    $pairs = [')' => '(', ']' => '[', '}' => '{'];
    while ($url !== '') {
        $last = $url[strlen($url) - 1];
        if (strpos('.,;:!?', $last) !== false) {
            $url = substr($url, 0, -1);
        } elseif (isset($pairs[$last]) && substr_count($url, $last) > substr_count($url, $pairs[$last])) {
            $url = substr($url, 0, -1);
        } else {
            break;
        }
    }
    return $url;
}

/** @return array{href:string,label:string}|null null = do not link */
function linkify_link(string $url): ?array
{
    if ($url === '' || strlen($url) > LINKIFY_MAX_LENGTH) {
        return null;
    }
    $href = stripos($url, 'www.') === 0 ? 'https://' . $url : $url;

    if (preg_match('/^https?:\/\/([^\/?#]*)([\/?#].*)?\z/is', $href, $m) !== 1) {
        return null;
    }
    $authority = $m[1];
    $rest = $m[2] ?? '';
    if (strpos($authority, '@') !== false) {
        return null;                                   // https://amazon.com@evil.example/ trick
    }
    $host = preg_replace('/:\d{1,5}\z/', '', $authority);
    $label_re = '(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)';
    if (preg_match('/^(?:' . $label_re . '\.)+(?:[a-z]{2,}|xn--[a-z0-9-]+)\z/i', (string) $host) !== 1) {
        return null;                                   // IPs, "localhost", dotless or non-ASCII hosts
    }

    $host = strtolower((string) $host);
    if (strpos($host, 'www.') === 0) {
        $host = substr($host, 4);
    }
    $label = $host;
    if ($rest !== '' && $rest !== '/') {
        $chars = preg_split('//u', $rest, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return null;
        }
        $label .= count($chars) > LINKIFY_LABEL_PATH
            ? implode('', array_slice($chars, 0, LINKIFY_LABEL_PATH)) . "\u{2026}"
            : $rest;
    }
    return ['href' => $href, 'label' => $label];
}

/** The wish as safe HTML: text escaped, links as anchors that open in a new tab without leaking the referrer. */
function linkify_html(string $text): string
{
    $html = '';
    foreach (linkify_parts($text) as $part) {
        if ($part['type'] === 'text') {
            $html .= e($part['value']);
        } else {
            $href = e($part['href']);
            $html .= '<a class="wish-link" href="' . $href . '" target="_blank"'
                . ' rel="noopener noreferrer nofollow ugc" title="' . $href . '">'
                . e($part['label']) . '</a>';
        }
    }
    return $html;
}
