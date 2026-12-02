<?php
declare(strict_types=1);

// Run: php tests/linkify_test.php
// Checks src/linkify.php against the shared cases in tests/linkify-cases.json (node runs the same file),
// then checks the exact HTML that linkify_html() produces for the security-relevant cases.

require __DIR__ . '/../src/bootstrap.php';   // provides e()
require __DIR__ . '/../src/linkify.php';

$spec = json_decode((string) file_get_contents(__DIR__ . '/linkify-cases.json'), true);

$resolve = function ($input): string {
    return is_string($input) ? $input : $input['repeat'][0] . str_repeat($input['repeat'][1], $input['repeat'][2]) . $input['repeat'][3];
};

$compact = function (array $parts): array {
    return array_map(function (array $p): array {
        return $p['type'] === 'text' ? ['t', $p['value']] : ['l', $p['href'], $p['label']];
    }, $parts);
};

$failed = 0;
foreach ($spec['cases'] as $case) {
    $input = $resolve($case['input']);
    if ($case['parts'] === 'all-text') {
        $want = [['t', $input]];
    } else {
        $want = array_map(function (array $p) use ($input): array {
            return ($p[0] === 'l' && $p[1] === '@input') ? ['l', $input, $p[2]] : $p;
        }, $case['parts']);
    }
    $got = $compact(linkify_parts($input));
    if ($got !== $want) {
        $failed++;
        echo 'FAIL ' . $case['name'] . "\n  input: " . substr($input, 0, 120) . "\n  want : "
            . substr((string) json_encode($want, JSON_UNESCAPED_UNICODE), 0, 300) . "\n  got  : "
            . substr((string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) . "\n";
    }
}
echo (count($spec['cases']) - $failed) . '/' . count($spec['cases']) . " PHP cases passed\n";

// ---- exact HTML for the security-relevant cases ----------------------------------------------------------
$html_cases = [
    'plain text is escaped' => [
        '<script>alert(1)</script> & "q"',
        '&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;q&quot;',
    ],
    'link attributes' => [
        'Bike https://www.amazon.de/dp/B0ABC please',
        'Bike <a class="wish-link" href="https://www.amazon.de/dp/B0ABC" target="_blank" rel="noopener noreferrer nofollow ugc" title="https://www.amazon.de/dp/B0ABC">amazon.de/dp/B0ABC</a> please',
    ],
    'ampersand in url is escaped in href and label' => [
        'https://example.com/?a=1&b=2',
        '<a class="wish-link" href="https://example.com/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer nofollow ugc" title="https://example.com/?a=1&amp;b=2">example.com/?a=1&amp;b=2</a>',
    ],
    'quote breakout cannot add attributes' => [
        'https://example.com/x"onmouseover="alert(1)',
        '<a class="wish-link" href="https://example.com/x" target="_blank" rel="noopener noreferrer nofollow ugc" title="https://example.com/x">example.com/x</a>&quot;onmouseover=&quot;alert(1)',
    ],
    'literal anchor tag in a wish stays text' => [
        '<a href="https://example.com">x</a>',
        '&lt;a href=&quot;<a class="wish-link" href="https://example.com" target="_blank" rel="noopener noreferrer nofollow ugc" title="https://example.com">example.com</a>&quot;&gt;x&lt;/a&gt;',
    ],
    'javascript scheme is plain escaped text' => [
        'javascript:alert(1)',
        'javascript:alert(1)',
    ],
    'invalid utf-8 does not break the page' => [
        "bad \xB1\xB2 https://example.com",
        e("bad \xB1\xB2 https://example.com"),
    ],
];
$html_failed = 0;
foreach ($html_cases as $name => [$input, $want]) {
    $got = linkify_html($input);
    if ($got !== $want) {
        $html_failed++;
        echo "HTML FAIL $name\n  want: $want\n  got : $got\n";
    }
}
echo (count($html_cases) - $html_failed) . '/' . count($html_cases) . " PHP html cases passed\n";

exit($failed + $html_failed === 0 ? 0 : 1);
