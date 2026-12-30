// Drives headless Edge over the DevTools protocol (no extra packages; Node 22+ has WebSocket).
//   node browser.js <scenario> <baseUrl> <sessionId> <arg>
// Prints one JSON line with what it saw. Scenarios:
//   confirm-form <path> <text>  : press the submit button of the form whose data-hz-confirm contains <text>;
//                                 Cancel first (must not submit), then press again and Confirm (must submit).
//   unassign <jobId>            : open the job's Assigned Recruiters & HR window on /opportunities and do the same with Unassign.
//   profile-size                : choose a 6 MB picture on /profile; reports the message shown and the size notes.
const { spawn } = require('child_process');
const fs = require('fs'), os = require('os'), path = require('path');
const [scenario, base, sid, arg1, arg2] = process.argv.slice(2);
const EDGE = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const port = 9400 + Math.floor(Math.random() * 400);
const prof = fs.mkdtempSync(path.join(os.tmpdir(), 'edge_q_'));
const edge = spawn(EDGE, ['--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', `--remote-debugging-port=${port}`, `--user-data-dir=${prof}`, '--window-size=1400,1000', 'about:blank'], { stdio: 'ignore' });
const out = {};
const sleep = ms => new Promise(r => setTimeout(r, ms));
// Closes Edge, removes its temporary profile (retrying while Edge still holds files), then exits with the given code.
const killAll = (code) => { try { edge.kill(); } catch (_) {} let tries = 0; const rm = () => { try { fs.rmSync(prof, { recursive: true, force: true }); } catch (_) {} if (fs.existsSync(prof) && ++tries < 20) { setTimeout(rm, 500); return; } process.exit(code); }; setTimeout(rm, 500); };
const timer = setTimeout(() => { out.error = 'timeout'; console.log(JSON.stringify(out)); killAll(1); }, 90000);

(async () => {
  let ws;
  for (let i = 0; i < 60 && !ws; i++) {
    try { const list = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json(); const pg = list.find(t => t.type === 'page'); if (pg) ws = pg.webSocketDebuggerUrl; } catch (_) {}
    if (!ws) await sleep(250);
  }
  if (!ws) throw new Error('Edge did not start');
  const sock = new WebSocket(ws); await new Promise((r, j) => { sock.onopen = r; sock.onerror = j; });
  let id = 0; const wait = {}; const events = [];
  sock.onmessage = m => { const d = JSON.parse(m.data); if (d.id && wait[d.id]) { wait[d.id](d); delete wait[d.id]; } else if (d.method) events.push(d); };
  const send = (method, params = {}) => new Promise(r => { const n = ++id; wait[n] = r; sock.send(JSON.stringify({ id: n, method, params })); });
  const ev = async (expr) => { const r = await send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true }); return r.result && r.result.result ? r.result.result.value : undefined; };
  const loaded = async (from) => { for (let i = 0; i < 120; i++) { if (events.slice(from).some(e => e.method === 'Page.loadEventFired')) return true; await sleep(100); } return false; };
  await send('Page.enable'); await send('Network.enable'); await send('Runtime.enable');
  const host = new URL(base).hostname;
  await send('Network.setCookie', { name: 'PHPSESSID', value: sid, domain: host, path: '/' });
  const go = async (p) => { const from = events.length; await send('Page.navigate', { url: base + p }); await loaded(from); await sleep(300); };
  const modalState = () => ev(`(function(){var m=document.getElementById("hzConfirmModal");return m?{open:m.classList.contains("open"),msg:document.getElementById("hzConfirmMsg").textContent,ok:document.getElementById("hzConfirmOk").textContent,url:location.pathname+location.search}:null;})()`);
  // presses the button, Cancel, then the button again and Confirm; `press` is JS that clicks the button
  const twice = async (press) => {
    const start = events.length;
    out.pressed = await ev(press); await sleep(300);
    out.first = await modalState();
    out.nativeDialogs = events.filter(e => e.method === 'Page.javascriptDialogOpening').length;
    await ev('document.getElementById("hzConfirmCancel").click()'); await sleep(1000);
    out.afterCancel = await modalState();
    out.loadedOnCancel = events.slice(start).some(e => e.method === 'Page.loadEventFired');
    const beforeNav = events.length;
    await ev(press); await sleep(300);
    await ev('document.getElementById("hzConfirmOk").click()');
    out.submittedOnConfirm = await loaded(beforeNav); await sleep(300);
    out.afterConfirm = await ev('({url:location.pathname+location.search, flash:(document.querySelector(".flash,.alert,[role=alert],.toast")||{}).textContent||""})');
  };

  if (scenario === 'confirm-form') {
    await go(arg1);
    events.length = 0;
    await twice(`(function(){var t=${JSON.stringify(arg2)};var f=[].find.call(document.querySelectorAll("form[data-hz-confirm]"),function(x){return x.getAttribute("data-hz-confirm").indexOf(t)>=0;});if(!f)return false;var r=f.querySelector("input[name=reason]");if(r&&!r.value)r.value="Reopened for the Q test";var b=f.querySelector("button[type=submit],button:not([type])");b.click();return true;})()`);
  } else if (scenario === 'unassign') {
    await go('/opportunities');
    events.length = 0;
    out.opened = await ev(`(function(){if(typeof openAssigneesDetailModal!=="function")return false;openAssigneesDetailModal(${Number(arg1)});return !!document.querySelector("#assigneesModalBody form[data-hz-confirm]");})()`);
    await twice(`(function(){var f=document.querySelector("#assigneesModalBody form[data-hz-confirm]");if(!f){openAssigneesDetailModal(${Number(arg1)});f=document.querySelector("#assigneesModalBody form[data-hz-confirm]");}if(!f)return false;f.querySelector("button[type=submit]").click();return true;})()`);
  } else if (scenario === 'tabs') {
    // tabs <path[#hash]> : the tab bar on a page; then presses each tab and records which panels are visible
    await go(arg1);
    const state = () => ev(`(function(){var bar=document.querySelector(".hz-tab-bar[role=tablist]");var ps=[].slice.call(document.querySelectorAll("[data-hz-tab]"));return {tabs:bar?[].map.call(bar.querySelectorAll("[role=tab]"),function(b){return b.textContent;}):[],active:bar&&bar.querySelector(".active")?bar.querySelector(".active").textContent:"",visible:ps.filter(function(p){return p.offsetParent!==null;}).map(function(p){return p.getAttribute("data-hz-tab");})};})()`);
    out.initial = await state();
    out.clicks = [];
    const n = (out.initial.tabs || []).length;
    for (let i = 0; i < n; i++) {
      const before = events.length;
      const isSubmit = await ev(`(function(){var b=document.querySelectorAll(".hz-tab-bar[role=tablist] [role=tab]")[${i}];var s=b.type==="submit";b.click();return s;})()`);
      if (isSubmit) { await loaded(before); await sleep(300); } else await sleep(150);
      out.clicks.push(await state());
    }
    if (process.env.SHOT) { await send('Emulation.setDeviceMetricsOverride', { width: 1400, height: 1000, deviceScaleFactor: 1, mobile: false }); await ev(`var t0=document.querySelectorAll(".hz-tab-bar[role=tablist] [role=tab]")[0];if(t0&&t0.type!=="submit")t0.click();document.head.insertAdjacentHTML("beforeend","<style>td,td *,.dir-card strong,.dir-card .muted,.profile-name{color:transparent!important}</style>")`); await sleep(200); const s = await send('Page.captureScreenshot', { format: 'png' }); fs.writeFileSync(process.env.SHOT, Buffer.from(s.result.data, 'base64')); }
    // reload: the last tab used is kept for this page
    await go(arg1.split('#')[0]);
    out.afterReload = await state();
  } else if (scenario === 'steps') {
    // steps <path> <json|@file> : opens <path>, then runs each step in order and records its value in out.values.
    //   {js:"expr"} evaluates; {js, load:true} also waits for the page load it starts; {go:"/path"} opens another page;
    //   {wait:ms} pauses. out.nativeDialogs counts browser alert/confirm boxes seen.
    await go(arg1);
    out.values = [];
    const stepsJson = (arg2 || '[]').startsWith('@') ? fs.readFileSync(arg2.slice(1), 'utf8') : (arg2 || '[]'); // @file: Windows shells mangle quotes
    for (const st of JSON.parse(stepsJson)) {
      if (st.go) { await go(st.go); out.values.push(null); continue; }
      if (st.wait) { await sleep(st.wait); out.values.push(null); continue; }
      if (st.viewport) { await send('Emulation.setDeviceMetricsOverride', { width: st.viewport[0], height: st.viewport[1], deviceScaleFactor: 1, mobile: false }); await sleep(400); out.values.push(null); continue; }
      if (st.shot) { // {shot:"file.png"}: 1400x1000 screenshot with table text, names and emails hidden
        await send('Emulation.setDeviceMetricsOverride', { width: 1400, height: 1000, deviceScaleFactor: 1, mobile: false }); await sleep(300);
        await ev(`document.head.insertAdjacentHTML("beforeend","<style>td,td *,.dir-card strong,.dir-card .muted,.profile-name,.sb-user,.user-chip{color:transparent!important}</style>")`); await sleep(200);
        const s = await send('Page.captureScreenshot', { format: 'png' }); fs.writeFileSync(st.shot, Buffer.from(s.result.data, 'base64')); out.values.push(st.shot); continue;
      }
      const before = events.length;
      const v = await ev(st.js);
      if (st.load) { await loaded(before); await sleep(300); } else await sleep(150);
      out.values.push(v === undefined ? null : v);
    }
    out.nativeDialogs = events.filter(e => e.method === 'Page.javascriptDialogOpening').length;
  } else if (scenario === 'profile-size') {
    await go('/profile');
    out.notes = await ev(`[].map.call(document.querySelectorAll(".hz-max-size-note"),function(n){return n.textContent;})`);
    out.hint = await ev(`(document.getElementById("profileImageHint")||{}).textContent||""`);
    const big = path.join(prof, 'big-picture.png'); fs.writeFileSync(big, Buffer.alloc(6 * 1024 * 1024, 1));
    const doc = await send('DOM.getDocument'); const node = await send('DOM.querySelector', { nodeId: doc.result.root.nodeId, selector: '#profileImageInput' });
    const setting = send('DOM.setFileInputFiles', { nodeId: node.result.nodeId, files: [big] }); // a browser alert would block this answer
    // setting the files fires the change event; the size check shows its message in the app's window (hzAlert)
    let shown = null;
    for (let i = 0; i < 30 && !shown && !events.some(e => e.method === 'Page.javascriptDialogOpening'); i++) { await sleep(100); const st = await Promise.race([modalState(), sleep(300).then(() => null)]); if (st && st.open) shown = st; }
    const dlg = events.find(e => e.method === 'Page.javascriptDialogOpening');
    out.nativeDialogs = events.filter(e => e.method === 'Page.javascriptDialogOpening').length;
    if (dlg) await send('Page.handleJavaScriptDialog', { accept: true });
    out.message = shown ? shown.msg : (dlg ? dlg.params.message : null);
    out.window = shown ? { ok: shown.ok, cancelShown: await ev('document.getElementById("hzConfirmCancel").style.display!=="none"'), title: await ev('document.getElementById("hzConfirmTitle").textContent') } : null;
    if (shown) await ev('document.getElementById("hzConfirmOk").click()');
    await setting;
    await sleep(200);
    out.fileCleared = await ev('document.getElementById("profileImageInput").files.length===0');
  }
  console.log(JSON.stringify(out));
  clearTimeout(timer); sock.close(); killAll(0);
})().catch(e => { out.error = String(e && e.message || e); console.log(JSON.stringify(out)); clearTimeout(timer); killAll(1); });
