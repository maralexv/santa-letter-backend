// Run: node tests/linkify.test.js
// Checks assets/linkify.js against the shared cases in tests/linkify-cases.json (PHP runs the same file).
'use strict';
const fs = require('fs');
const path = require('path');
const { parse } = require('../assets/linkify.js');

const spec = JSON.parse(fs.readFileSync(path.join(__dirname, 'linkify-cases.json'), 'utf8'));

const resolveInput = (input) =>
    typeof input === 'string' ? input : input.repeat[0] + input.repeat[1].repeat(input.repeat[2]) + input.repeat[3];

const toCompact = (parts) =>
    parts.map((p) => (p.type === 'text' ? ['t', p.value] : ['l', p.href, p.label]));

const expectedParts = (c, input) => {
    if (c.parts === 'all-text') {
        return [['t', input]];
    }
    return c.parts.map((p) => (p[0] === 'l' && p[1] === '@input' ? ['l', input, p[2]] : p));
};

let failed = 0;
for (const c of spec.cases) {
    const input = resolveInput(c.input);
    const got = JSON.stringify(toCompact(parse(input)));
    const want = JSON.stringify(expectedParts(c, input));
    if (got !== want) {
        failed++;
        console.log('FAIL ' + c.name + '\n  input: ' + input.slice(0, 120) + '\n  want : ' + want.slice(0, 300) + '\n  got  : ' + got.slice(0, 300));
    }
}
console.log((spec.cases.length - failed) + '/' + spec.cases.length + ' JS cases passed');
process.exit(failed === 0 ? 0 : 1);
