// End-to-end UI test: drives the real page in headless Edge through the Chrome DevTools Protocol (no npm packages).
//   1. start the app:  C:\php\php.exe -S 127.0.0.1:8123 -t public
//   2. run:            node tests/ui_e2e.mjs
// Screenshots are written to tests/screens/. Uses about 8 Gemini calls.

import { spawn } from 'node:child_process';
import { mkdirSync, writeFileSync, mkdtempSync, readdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const APP = 'http://127.0.0.1:8123/';
const EDGE = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const PORT = 9333;
const SHOTS = join(ROOT, 'tests', 'screens');
mkdirSync(SHOTS, { recursive: true });
const unseen = name => join(ROOT, 'unseen_files', readdirSync(join(ROOT, 'unseen_files')).find(f => f.startsWith(name)));

const results = [];
const check = (name, ok, detail = '') => { results.push({ name, ok, detail }); console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail ? '  — ' + detail : ''}`); };
const sleep = ms => new Promise(r => setTimeout(r, ms));

// ---- launch Edge and connect ----------------------------------------------------------------------------
const edge = spawn(EDGE, ['--headless=new', `--remote-debugging-port=${PORT}`, `--user-data-dir=${mkdtempSync(join(tmpdir(), 'edge-e2e-'))}`,
  '--window-size=1400,1000', '--no-first-run', '--disable-extensions', 'about:blank'], { stdio: 'ignore' });
let target;
for (let i = 0; i < 50 && !target; i++) {
  await sleep(200);
  try { target = (await (await fetch(`http://127.0.0.1:${PORT}/json/list`)).json()).find(t => t.type === 'page'); } catch {}
}
if (!target) { console.error('Edge did not start'); edge.kill(); process.exit(1); }
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(r => ws.addEventListener('open', r, { once: true }));
let seq = 0;
const pending = new Map();
ws.addEventListener('message', ev => {
  const m = JSON.parse(ev.data);
  if (m.id && pending.has(m.id)) { const { res, rej } = pending.get(m.id); pending.delete(m.id); m.error ? rej(new Error(m.error.message)) : res(m.result); }
});
const cdp = (method, params = {}) => new Promise((res, rej) => { const id = ++seq; pending.set(id, { res, rej }); ws.send(JSON.stringify({ id, method, params })); });
const js = async (expr) => {
  const r = await cdp('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true });
  if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || r.exceptionDetails.text);
  return r.result.value;
};
const shot = async name => {
  const { data } = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
  writeFileSync(join(SHOTS, name + '.png'), Buffer.from(data, 'base64'));
};
// wait until the last message no longer shows a "please wait" note; returns its text
const waitAnswer = async (maxSec = 240) => {
  for (let i = 0; i < maxSec * 2; i++) {
    await sleep(500);
    const busy = await js(`document.querySelector('#go').disabled`);
    if (!busy) return js(`(() => { const m = [...document.querySelectorAll('.msg')].pop(); return m ? m.innerText : '' })()`);
  }
  throw new Error('timed out waiting for an answer');
};
const setFile = async (selector, path) => {
  const { root } = await cdp('DOM.getDocument', {});
  const { nodeId } = await cdp('DOM.querySelector', { nodeId: root.nodeId, selector });
  await cdp('DOM.setFileInputFiles', { nodeId, files: [path] });
  await js(`document.querySelector('${selector}').dispatchEvent(new Event('change'))`);
};
const send = () => js(`document.querySelector('#f').requestSubmit()`);
const clickCase = id => js(`document.querySelector('.case[data-id="${id}"]').click()`);
const tab = m => js(`document.querySelector('.tab[data-mode="${m}"]').click()`);
const banner = () => js(`document.querySelector('#sel').innerText`);
const clearLog = () => js(`document.querySelectorAll('.msg').forEach(m => m.remove())`);

try {
  await cdp('Page.enable'); await cdp('Runtime.enable'); await cdp('DOM.enable');
  await cdp('Page.navigate', { url: APP });
  await sleep(1500);
  await js(`window.__alerts = []; window.alert = m => window.__alerts.push(m)`);
  const errors = [];
  ws.addEventListener('message', ev => { const m = JSON.parse(ev.data); if (m.method === 'Runtime.exceptionThrown') errors.push(m.params.exceptionDetails.text); });

  // ---- 1. case list & selection -------------------------------------------------------------------
  const n = await js(`document.querySelectorAll('.case').length`);
  check('case list loads', n >= 12, `${n} cases`);
  check('banner with nothing selected says ALL', /No case selected.*all \d+ judgments/s.test(await banner()), await banner());
  await clickCase(6);
  check('clicking C6 highlights exactly one case', await js(`document.querySelectorAll('.case.sel').length === 1 && document.querySelector('.case.sel').dataset.id === '6'`));
  check('banner says ONLY C6', /ONLY:\s*C6/.test(await banner()), await banner());
  await clickCase(6);
  check('clicking C6 again un-selects', await js(`document.querySelectorAll('.case.sel').length === 0`));
  await shot('01-start');

  // ---- 2. ask, all judgments ------------------------------------------------------------------------
  await js(`document.querySelector('#q').value = 'Can a worker who waited many years still be declared a permanent workman?'`);
  await send();
  let txt = await waitAnswer();
  const cites = await js(`[...document.querySelectorAll('.msg')].pop().querySelectorAll('a.cite').length`);
  const bad = await js(`[...document.querySelectorAll('.msg')].pop().querySelectorAll('.cite.bad').length`);
  check('ask (all): answer has clickable citations', cites > 0, `${cites} links, ${bad} rejected`);
  check('ask (all): scope line says all judgments', /Searched all \d+ judgments/.test(txt), (txt.match(/Searched[^\n]*/) || [''])[0]);
  check('ask (all): fact-check line shown', /Fact check|Check these/.test(txt));
  const href = await js(`([...document.querySelectorAll('.msg')].pop().querySelector('a.cite') || {}).href || ''`);
  check('citation link opens the PDF at a page', /action=pdf&id=\d+#page=\d+/.test(href), href.replace(APP, ''));
  await shot('02-ask-all');

  // ---- 3. ask, one unrelated case selected ----------------------------------------------------------
  await clickCase(8);
  await js(`document.querySelector('#q').value = 'Can a worker who waited many years still be declared a permanent workman?'`);
  await send();
  txt = await waitAnswer();
  check('ask (C8 only): scope says only that case', /Searched only/.test(txt));
  check('ask (C8 only): says the judgment does not address it', /not address|does not (discuss|deal|cover)|no information/i.test(txt), txt.slice(0, 160).replace(/\n/g, ' '));
  await clearLog();

  // ---- 4. summarise a stored case -----------------------------------------------------------------
  await tab('summarise');
  await clickCase(6);
  await js(`document.querySelector('#length').value = 'two'`);
  await send();
  txt = await waitAnswer();
  check('summary: "Case at a glance" shown', /Case at a glance/.test(txt));
  check('summary: court copied from document', /Federal Constitutional Court of Pakistan/.test(txt));
  check('summary: no unsupported "Supreme Court" (fact guard)', !/Check these before relying on them:.*Supreme Court/.test(txt));
  check('summary: fact-check line shown', /Fact check|Check these/.test(txt));
  await shot('03-summary-C6');
  await clearLog();

  // ---- 5. summarise an uploaded file ----------------------------------------------------------------
  await clickCase(6); // un-select
  await setFile('#file', unseen('f9fa'));
  check('banner names the uploaded file', /uploaded file/i.test(await banner()), await banner());
  await send();
  txt = await waitAnswer();
  const blob = await js(`([...document.querySelectorAll('.msg')].pop().querySelector('a.cite') || {}).href || ''`);
  check('upload summary: not in collection note', /not\s+in the collection/.test(txt));
  check('upload summary: citations open the local file', blob.startsWith('blob:'), blob.slice(0, 40));
  check('upload summary: no unsupported "Supreme Court" (fact guard)', !/Check these before relying on them:.*Supreme Court/.test(txt));
  await shot('04-summary-upload');
  await clearLog();

  // ---- 6. precedents with nothing selected -> polite alert -----------------------------------------
  await tab('precedents');
  check('precedents banner warns when nothing selected', await js(`document.querySelector('#sel').className === 'warn-state'`));
  await send();
  check('precedents with nothing selected shows an alert', (await js(`window.__alerts.length`)) > 0);

  // ---- 7. precedents for C12 ------------------------------------------------------------------------
  await clickCase(12);
  await send();
  txt = await waitAnswer();
  const top = await js(`[...document.querySelectorAll('.msg')].pop().querySelectorAll('.prec.top').length`);
  const others = await js(`!![...document.querySelectorAll('.msg')].pop().querySelector('details.others')`);
  const othersOpen = await js(`([...document.querySelectorAll('.msg')].pop().querySelector('details.others') || {}).open`);
  check('precedents: shows the most relevant case, or says none applies', /Most relevant case|No earlier judgment/.test(txt));
  check('precedents: other cases are collapsed', others && !othersOpen, `relevant cards: ${top}`);
  await shot('05-precedents-C12');
  await clearLog();

  // ---- 8. analyse pasted facts -----------------------------------------------------------------------
  await tab('analyse');
  await clickCase(12); // un-select (analyse ignores selection anyway)
  await js(`document.querySelector('#q').value = ${JSON.stringify('A lineman has worked for a government-owned electricity company since 2001 on regular, year-round duties but was never made a permanent workman. In 2017 he filed a grievance petition under the Standing Orders Ordinance, 1968 asking to be declared permanent. The company says the claim is time-barred after sixteen years and the labour forum cannot regularise anybody.')}`);
  await send();
  txt = await waitAnswer();
  const relIds = await js(`[...[...document.querySelectorAll('.msg')].pop().querySelectorAll('.prec.top h3')].map(h => h.innerText.split(' ')[0])`);
  check('analyse (paste): C6 shown as a relevant case', relIds.includes('C6'), 'relevant: ' + (relIds.join(', ') || 'none'));
  check('analyse (paste): legal questions listed', /Legal questions found in the new case/.test(txt));
  await shot('06-analyse-paste');
  await clearLog();

  // ---- 9. analyse an uploaded PDF -----------------------------------------------------------------
  await setFile('#file', unseen('f9cf'));
  await send();
  txt = await waitAnswer();
  check('analyse (PDF): result rendered', /Most relevant case|No earlier judgment/.test(txt), (txt.match(/No earlier judgment[^.]*|Most relevant case/) || [''])[0]);
  check('analyse (PDF): file input cleared afterwards', await js(`document.querySelector('#file').files.length === 0`));
  await shot('07-analyse-pdf');

  check('no JavaScript errors on the page', errors.length === 0, errors.join(' | '));
} catch (e) {
  check('test run completed', false, e.message);
  try { await shot('99-failure'); } catch {}
} finally {
  ws.close(); edge.kill();
  const failed = results.filter(r => !r.ok).length;
  console.log(`\n${results.length - failed} / ${results.length} UI checks passed. Screenshots: tests/screens/`);
  process.exit(failed ? 1 : 0);
}
