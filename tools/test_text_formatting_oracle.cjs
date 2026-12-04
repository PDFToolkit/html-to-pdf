'use strict';

const assert = require('node:assert/strict');
const { CASES, TRANSFORMS, JUSTIFY, compare } = require('./validate_text_formatting.cjs');

function positive() {
  const rows = Object.fromEntries(CASES.map(name => [name, { innerText: TRANSFORMS[name], textWidth: 100, controlWidth: 100 }]));
  for (const name of JUSTIFY) rows[name] = { block: { x: 48, width: 280 }, lines: [
    { x: 48, right: ['j-soft', 'j-nbsp'].includes(name) ? 328 : 180 }, { x: 48, right: 180 },
  ] };
  return rows;
}

let controls = 1;
assert(compare(positive()).passed);
for (const name of Object.keys(TRANSFORMS)) {
  const rows = positive(); rows[name].innerText += 'x';
  assert(!compare(rows).passed, 'Wrong visual text must fail'); ++controls;
  const geometry = positive(); geometry[name].textWidth += 1;
  assert(!compare(geometry).passed, 'Wrong transformed geometry must fail'); ++controls;
}
for (const [name, index, right] of [['j-soft', 0, 180], ['j-soft', 1, 328], ['j-break', 0, 328], ['j-pre', 0, 328], ['j-nbsp', 0, 180]]) {
  const rows = positive(); rows[name].lines[index].right = right;
  assert(!compare(rows).passed, 'Wrong soft/final/explicit/preserved line must fail'); ++controls;
}
const missing = positive(); delete missing['t-upper'];
assert.throws(() => compare(missing), /Complete fixture inventory/); ++controls;
console.log(JSON.stringify({ status: 'pass', controls }));
