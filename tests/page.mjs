// node tests/page.mjs: what somebody types as an amount, and what no page may do. No panel is needed.
import fs from 'node:fs';
import { typed } from '../src/typed.ts';
let asked = 0, wrong = 0;
const is = (what, wanted, got) => { asked++; if (!Object.is(wanted, got)) { wrong++; console.log(`WRONG ${what}: wanted ${wanted}, got ${got}`); } };
is('gigabytes', 8192, typed('8', true));
is('percent', 250, typed(' 250 ', false));
is('a comma', 1536, typed('1,5', true));
is('Arabic figures', 1536, typed('١٫٥', true));
is('nothing is no limit', null, typed('  ', true));
for (const text of ['8 GB', '-1', 'abc', '1,5,2', '1e3', '99999999999']) is(`no number and not without a limit: ${text}`, NaN, typed(text, true));
// A name on a line of its own starts where the language starts: the line belongs to a span, the bdi stands inside it.
const files = fs.readdirSync(new URL('../src/', import.meta.url), { recursive: true }).filter((one) => one.endsWith('.tsx'));
for (const one of files) is(`${one}: a bdi as a line`, false, /<bdi[^>]*creat-block/.test(fs.readFileSync(new URL(`../src/${one.replaceAll('\\', '/')}`, import.meta.url), 'utf8')));
console.log(`${asked} asked, ${wrong} wrong`);
process.exit(wrong ? 1 : 0);
