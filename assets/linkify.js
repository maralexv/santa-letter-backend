/*
 * Turns web addresses inside a wish into clickable links, safely.
 *
 * The wish text is never turned into raw HTML: parse() splits it into plain-text parts and link parts, and
 * render() builds real DOM nodes (text nodes and <a> elements). src/linkify.php does exactly the same for the
 * all-wishes page; tests/linkify-cases.json holds the shared test cases that both implementations must pass.
 *
 * Rules:
 *  - a link starts with http://, https:// or www. (any letter case) and is not glued to a preceding letter/digit
 *  - it ends at whitespace or one of  < > " ' `
 *  - trailing . , ; : ! ? and unbalanced ) ] } are not part of the link
 *  - only http/https links are ever created; a www. address gets https://
 *  - NOT linked (left as plain text): user:pass@host addresses, IP addresses, hosts without a dot or with a
 *    non-ASCII name, and anything longer than 2000 bytes
 *  - the visible label is the host without "www." plus the first 20 characters of the rest ("amazon.de/dp/B0ABC…")
 */
(function (root, factory) {
    'use strict';
    const api = factory();
    if (typeof module === 'object' && module.exports) {
        module.exports = api;                 // node (tests)
    } else {
        root.SantaLinkify = api;              // browser
    }
})(typeof self !== 'undefined' ? self : globalThis, function () {
    'use strict';

    const MAX_LENGTH = 2000;                  // bytes of UTF-8, same unit as the PHP version
    const LABEL_PATH = 20;                    // characters (code points) of path/query/fragment shown
    const CANDIDATE_SOURCE = '(?:https?:\\/\\/|www\\.)[^\\s<>"\'`]+';
    const PAIRS = { ')': '(', ']': '[', '}': '{' };
    const LABEL = '(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)';
    const HOST = new RegExp('^(?:' + LABEL + '\\.)+(?:[a-z]{2,}|xn--[a-z0-9-]+)$', 'i');
    const GLUED = /[\p{L}\p{N}_]$/u;

    const count = (s, ch) => s.split(ch).length - 1;
    const utf8Length = (s) => new TextEncoder().encode(s).length;

    /** Remove trailing punctuation and unbalanced closing brackets from a candidate. */
    function trim(url) {
        while (url !== '') {
            const last = url.charAt(url.length - 1);
            if ('.,;:!?'.indexOf(last) !== -1) {
                url = url.slice(0, -1);
            } else if (Object.prototype.hasOwnProperty.call(PAIRS, last) && count(url, last) > count(url, PAIRS[last])) {
                url = url.slice(0, -1);
            } else {
                break;
            }
        }
        return url;
    }

    /** @returns {{href:string,label:string}|null} null = do not link */
    function link(url) {
        if (url === '' || utf8Length(url) > MAX_LENGTH) {
            return null;
        }
        const href = /^www\./i.test(url) ? 'https://' + url : url;

        const m = /^https?:\/\/([^\/?#]*)([\/?#].*)?$/i.exec(href);
        if (m === null) {
            return null;
        }
        const authority = m[1];
        const rest = m[2] || '';
        if (authority.indexOf('@') !== -1) {
            return null;                      // https://amazon.com@evil.example/ trick
        }
        let host = authority.replace(/:\d{1,5}$/, '');
        if (!HOST.test(host)) {
            return null;                      // IPs, "localhost", dotless or non-ASCII hosts
        }

        host = host.toLowerCase();
        if (host.indexOf('www.') === 0) {
            host = host.slice(4);
        }
        let label = host;
        if (rest !== '' && rest !== '/') {
            const chars = Array.from(rest);
            label += chars.length > LABEL_PATH ? chars.slice(0, LABEL_PATH).join('') + '…' : rest;
        }
        return { href: href, label: label };
    }

    /** @returns {Array<{type:'text',value:string}|{type:'link',href:string,label:string}>} */
    function parse(text) {
        const parts = [];
        const pushText = (s) => {
            if (s === '') {
                return;
            }
            const last = parts[parts.length - 1];
            if (last && last.type === 'text') {
                last.value += s;
            } else {
                parts.push({ type: 'text', value: s });
            }
        };

        const re = new RegExp(CANDIDATE_SOURCE, 'gi');
        let pos = 0;                          // everything before pos is already in parts
        let m;
        while ((m = re.exec(text)) !== null) {
            const offset = m.index;
            if (offset < pos) {
                continue;
            }
            // Not a link start when glued to a preceding letter, digit or underscore ("awww.x.com").
            if (offset > 0 && GLUED.test(text.slice(0, offset))) {
                continue;
            }
            const url = trim(m[0]);
            const l = link(url);
            if (l === null) {
                continue;                     // stays part of the surrounding plain text
            }
            pushText(text.slice(pos, offset));
            parts.push({ type: 'link', href: l.href, label: l.label });
            pos = offset + url.length;        // the trimmed-off tail becomes plain text again
        }
        pushText(text.slice(pos));
        return parts;
    }

    /** The wish as DOM nodes: text nodes and anchors that open in a new tab without leaking the referrer. */
    function render(text) {
        const fragment = document.createDocumentFragment();
        parse(text).forEach((part) => {
            if (part.type === 'text') {
                fragment.append(document.createTextNode(part.value));
                return;
            }
            const a = document.createElement('a');
            a.className = 'wish-link';
            a.setAttribute('href', part.href);
            a.target = '_blank';
            a.rel = 'noopener noreferrer nofollow ugc';
            a.title = part.href;
            a.textContent = part.label;
            fragment.append(a);
        });
        return fragment;
    }

    return { parse: parse, render: render };
});
