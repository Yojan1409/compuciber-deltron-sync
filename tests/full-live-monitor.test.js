'use strict';
const assert = require('node:assert/strict');
const vm = require('node:vm'), fs = require('node:fs'), path = require('node:path');
class Element {
    constructor() { this.events = {}; this.textContent = ''; this.hidden = true; this.disabled = false; this.innerHTML = 'initial'; this.dataset = {}; }
    addEventListener(name, fn) { this.events[name] = fn; }
    fire(name) { return this.events[name](); }
    contains() { return false; }
}
async function main() {
    const php = fs.readFileSync(path.join(__dirname,'../includes/admin/full-catalog-page.php'),'utf8');
    const fragment = php.slice(php.indexOf('function ccds_full_render_live_panel()'),php.indexOf('function ccds_full_admin()'));
    assert.match(fragment,/current_user_can\('manage_options'\)/);
    assert.match(fragment,/check_ajax_referer\('ccds_full_live_status'/);
    assert.doesNotMatch(fragment,/update_option\(|wp_remote_(?:get|post)|->save\(|ccds_full_schedule\(/);
    assert.match(php,/id="ccds-full-live-panel"[^]*?Modo de funcionamiento y horarios/);
    const css=fs.readFileSync(path.join(__dirname,'../assets/css/admin.css'),'utf8');
    assert.match(css,/\.ccds-nav-tile\.ccds-nav-tile-text\s*\{[^}]*display:\s*flex;[^}]*flex-direction:\s*column;/);
    const names = ['controls','panel','message','refresh','toggle'];
    const e = Object.fromEntries(names.map(n => [n,new Element()]));
    e.controls.dataset = {url:'/wp-admin/admin-ajax.php',nonce:'test'}; e.message.textContent='Última lectura: inicial';
    const timers = new Map(); let id = 0, calls = 0, answer = 200;
    let release; let hold = false;
    const doc = {hidden:false,activeElement:null,getElementById(s){return e[s.replace('ccds-full-live-','')];}, addEventListener(n, fn){this[n]=fn;}};
    const win = {setTimeout(fn, ms){timers.set(++id,{fn,ms});return id;},clearTimeout(k){timers.delete(k);},async fetch(url, opts){
        calls++; assert.equal(url,e.controls.dataset.url);assert.equal(opts.body.get('action'),'ccds_full_live_status');assert.equal(opts.body.get('nonce'),'test');
        if(hold)await new Promise(r=>{release=r;});
        return {ok:answer===200,status:answer,async json(){return {success:true,data:{html:'updated '+calls,time:'15:42 Lima'}};}};
    }};
    const flush=()=>new Promise(r=>setImmediate(r));
    const timer = ms => [...timers].find(([,t])=>t.ms===ms);
    const tick=async ms=>{const [key,t]=timer(ms);timers.delete(key);t.fn();await flush();};
    vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../assets/js/full-live-monitor.js'),'utf8'),{document:doc,window:win,URLSearchParams,AbortController});
    assert.equal(calls,0);assert.equal(e.refresh.hidden,false);assert(timer(15000));
    await tick(15000);assert.equal(calls,1);assert.equal(e.panel.innerHTML,'updated 1');assert.match(e.message.textContent,/15:42/);assert(timer(15000));
    e.toggle.fire('click');assert(!timer(15000));assert.match(e.message.textContent,/detenida/);
    await e.refresh.fire('click');assert.equal(calls,2);assert(!timer(15000));
    e.toggle.fire('click');await flush();assert.equal(calls,3);assert(timer(15000));
    doc.hidden=true;doc.visibilitychange();assert(!timer(15000));doc.hidden=false;doc.visibilitychange();await flush();assert.equal(calls,4);
    hold=true;const pending=e.refresh.fire('click');e.refresh.fire('click');assert.equal(calls,5);release();await pending;hold=false;
    answer=500;await e.refresh.fire('click');assert.match(e.message.textContent,/45 s/);assert(timer(45000));assert.equal(e.panel.innerHTML,'updated 5');
    answer=403;await tick(45000);assert(e.refresh.disabled);assert(e.toggle.disabled);assert(!timer(15000));assert.match(e.message.textContent,/Sesión vencida/);
    console.log('Monitor visual: lectura, pausa, manual, pestaña oculta, exclusión concurrente, fallo y sesión vencida OK.');
}
main().catch(e=>{console.error(e);process.exitCode=1;});
