'use strict';

// Original source and supplied font bytes are rendered by two independent engines.
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const ROOT = path.resolve(__dirname, '..');
const hash = bytes => crypto.createHash('sha256').update(bytes).digest('hex');
const TRANSFORMS = {
  't-upper': 'U1 CAFÉ STRASSE 123', 't-lower': 'l2 école strasse 123',
  't-cap': 'C3 Élève Déjà Vu', 't-inherit': 'I4 PARENT Mixed child FIN',
  't-boundary': 'B5 Le Petit Monde', 't-none': 'n6 Unchanged Café',
};
const DECORATIONS = ['d-under', 'd-over', 'd-strike', 'd-all', 'd-origin', 'd-nested', 'd-blink'];
const JUSTIFY = ['j-soft', 'j-break', 'j-pre', 'j-nbsp'];
const CASES = [...Object.keys(TRANSFORMS), ...DECORATIONS, ...JUSTIFY];

function compare(observed) {
  assert.deepEqual(Object.keys(observed), CASES, 'Complete fixture inventory required');
  const checks = [];
  const add = (name, property, expected, actual, passed) => checks.push({ case: name, property, expected, actual, passed: Boolean(passed) });
  for (const [name, expected] of Object.entries(TRANSFORMS)) {
    const row = observed[name];
    add(name, 'visuallyTransformedText', expected, row.innerText, row.innerText === expected);
    add(name, 'explicitTransformedControlWidth', row.controlWidth, row.textWidth,
      Number.isFinite(row.textWidth) && Math.abs(row.textWidth - row.controlWidth) <= 0.1);
  }
  for (const name of JUSTIFY) {
    const row = observed[name];
    assert(row.lines.length >= 2, 'Justification witnesses must have multiple lines');
    row.lines.forEach((line, index) => {
      const soft = ['j-soft', 'j-nbsp'].includes(name) && index < row.lines.length - 1;
      const right = line.right - row.block.x;
      add(name, 'lineRightEdge:' + index, soft ? row.block.width : 'short of right edge', right,
        Number.isFinite(right) && (soft ? Math.abs(right - row.block.width) <= 0.1 : right < row.block.width - 10));
      if (name !== 'j-pre') add(name, 'lineLeftEdge:' + index, row.block.x, line.x, Math.abs(line.x - row.block.x) <= 0.1);
    });
  }
  return { passed: checks.every(item => item.passed), comparisons: checks.length, checks };
}

async function run(output) {
  const { chromium, firefox } = require('playwright');
  const source = fs.readFileSync(path.join(ROOT, 'examples/sources/text-formatting.html'));
  const font = fs.readFileSync(path.join(ROOT, 'tests/Fixtures/fonts/NotoSans-Regular.ttf'));
  assert(source.length < 100_000 && font.length < 16_777_216 && !/<script\b/i.test(source.toString()));
  fs.mkdirSync(output, { recursive: true });
  const report = { status: 'fail', sourceSha256: hash(source), fontSha256: hash(font),
    scope: 'Selected CSS1 transformations, original source, decoration render witnesses and interword justification; continuous-page browser geometry, not pagination equivalence',
    toleranceCssPx: 0.1, playwright: require('playwright/package.json').version, browsers: {} };
  try {
    for (const [name, engine] of Object.entries({ chromium, firefox })) {
      const browser = await engine.launch({ headless: true });
      try {
        const context = await browser.newContext({ viewport: { width: 794, height: 1123 }, deviceScaleFactor: 1, serviceWorkers: 'block' });
        context.setDefaultTimeout(30_000);
        const requests = [];
        await context.route('**/*', async route => { requests.push(route.request().url()); await route.abort(); });
        const page = await context.newPage();
        await page.emulateMedia({ media: 'print' });
        await page.setContent(source.toString('utf8'), { waitUntil: 'load' });
        await page.addStyleTag({ content: '@font-face{font-family:ExplicitWitness;src:url(data:font/ttf;base64,' + font.toString('base64') + ')}body{font-family:ExplicitWitness!important;margin:48px;width:697.700787401px}' });
        const fontBinding = await page.evaluate(async () => {
          const faces = await Promise.race([document.fonts.load('16px ExplicitWitness'), new Promise((_, reject) => setTimeout(() => reject(new Error('Explicit font timeout')), 15_000))]);
          if (faces.length !== 1 || faces[0].family !== 'ExplicitWitness' || faces[0].status !== 'loaded' || !document.fonts.check('16px ExplicitWitness')) throw new Error('Explicit font unavailable');
          return { family: faces[0].family, status: faces[0].status, faces: faces.length };
        });
        const observed = await page.evaluate(({ ids, transforms }) => Object.fromEntries(ids.map(id => {
          const element = document.getElementById(id), block = element.getBoundingClientRect();
          const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT), characters = [];
          for (let node; (node = walker.nextNode());) {
            for (let offset = 0; offset < node.data.length;) {
              const text = String.fromCodePoint(node.data.codePointAt(offset)), range = document.createRange();
              range.setStart(node, offset); range.setEnd(node, offset + text.length);
              const box = range.getBoundingClientRect();
              characters.push({ text, x: box.x, y: box.y, width: box.width });
              offset += text.length;
            }
          }
          const lines = [];
          for (const item of characters.filter(item => /\S/u.test(item.text))) {
            if (!lines.length || Math.abs(lines.at(-1).y - item.y) > 0.1) lines.push({ x: item.x, y: item.y, right: item.x + item.width, text: item.text });
            else { lines.at(-1).right = item.x + item.width; lines.at(-1).text += item.text; }
          }
          const range = document.createRange(); range.selectNodeContents(element);
          let controlWidth = null;
          if (transforms[id]) {
            const control = document.createElement('span'); control.textContent = transforms[id];
            control.style.cssText = 'font:16px ExplicitWitness;white-space:pre;text-transform:none;position:absolute;left:0;top:0';
            document.body.append(control); controlWidth = control.getBoundingClientRect().width; control.remove();
          }
          return [id, { source: element.textContent, innerText: element.innerText, block: { x: block.x, y: block.y, width: block.width, height: block.height },
            textWidth: range.getBoundingClientRect().width, controlWidth, lines, characters }];
        })), { ids: CASES, transforms: TRANSFORMS });
        assert.deepEqual(requests, [], 'No external resource requests allowed');
        const comparison = compare(observed), captures = {};
        for (const id of DECORATIONS) {
          const file = name + '-' + id + '.png';
          await page.locator('#' + id).screenshot({ path: path.join(output, file), animations: 'disabled' });
          captures[id] = { file, sha256: hash(fs.readFileSync(path.join(output, file))) };
        }
        const screenshot = name + '-text-formatting.png';
        await page.screenshot({ path: path.join(output, screenshot), fullPage: true, animations: 'disabled' });
        report.browsers[name] = { version: browser.version(), fontBinding, ...comparison, observed, decorations: captures,
          screenshot: { file: screenshot, sha256: hash(fs.readFileSync(path.join(output, screenshot))) } };
        await context.close();
      } finally { await browser.close(); }
    }
    assert(Object.values(report.browsers).every(result => result.passed), 'Every browser comparison must pass');
    report.status = 'pass';
  } catch (error) { report.error = error.stack || String(error); }
  fs.writeFileSync(path.join(output, 'browser-report.json'), JSON.stringify(report, null, 2) + '\n');
  return report;
}

module.exports = { CASES, TRANSFORMS, DECORATIONS, JUSTIFY, compare, run };
if (require.main === module) {
  assert.equal(process.argv.length, 3, 'Usage: node tools/validate_text_formatting.cjs OUTPUT_DIRECTORY');
  run(path.resolve(process.argv[2])).then(report => {
    console.log(JSON.stringify({ status: report.status, browsers: Object.fromEntries(Object.entries(report.browsers).map(([name, row]) => [name, { version: row.version, comparisons: row.comparisons, passed: row.passed }])), error: report.error }));
    if (report.status !== 'pass') process.exitCode = 1;
  }).catch(error => { console.error(error); process.exitCode = 1; });
}
