'use strict';
/* Lightweight DOM contract fixture: exercises actual JS event handlers, not a visual browser. */
const assert=require('node:assert/strict');
const vm=require('node:vm'),fs=require('node:fs'),path=require('node:path');
const data=require('../includes/admin/help/content.json');
class El {
    constructor(dataset={}) { this.dataset=dataset;this.select={};this.multi={};this.events={};this.attrs={};this.hidden=false;this.disabled=false;this.open=false;this.value='';this.textContent=''; }
    querySelector(s){return this.select[s];}
    querySelectorAll(s){return this.multi[s]||[];}
    addEventListener(s,cb){this.events[s]=cb;}
    trigger(s){if(this.events[s])this.events[s]({preventDefault(){}});}
    setAttribute(k,v){this.attrs[k]=v;}
    removeAttribute(k){delete this.attrs[k];}
    focus(){}
    appendChild(el){this.children=this.children.filter(v=>v!==el);this.children.push(el);}
}
function fixture(type){
    let c=new El({helpCollection:type});
    for(const sel of ['list','search','category','count','pagination','first','prev','next','last','page','empty','reset','controls'])c.select['[data-help-'+sel+']']=new El();
    let list=c.select['[data-help-list]'];
    let nodes=data[type].map(e=>{
        let n=new El({category:e[0],keywords:e[4]});
        n.select['.ccds-help-question']={textContent:e[2]};
        n.select['.ccds-help-answer']={textContent:e[3]};
        return n;
    });
    list.multi['[data-help-article]']=nodes;list.children=nodes.slice();
    return {c,list,nodes,get:k=>c.select['[data-help-'+k+']'],visible:()=>list.children.filter(n=>!n.hidden)};
}
const f=fixture('faq'),m=fixture('manual'),root=new El();
const panels=['guide','manual','faq'].map(x=>new El({helpPanel:x}));
const tabs=['guide','manual','faq'].map(x=>new El({helpTab:x}));
root.multi['[data-help-panel]']=panels;root.multi['[data-help-tab]']=tabs;root.multi['[data-help-collection]']=[m.c,f.c];
const location={hash:''};
const window=new El();
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../assets/js/help-center.js'),'utf8'),{
    document:{readyState:'complete',getElementById:()=>root},window,location,history:{replaceState(a,b,c){location.hash=c;}}});
assert.equal(panels[0].hidden,false);assert.equal(panels[1].hidden,true);
tabs[2].trigger('click');assert.equal(panels[2].hidden,false);assert.equal(location.hash,'#ccds-help-faq');
assert.equal(f.visible().length,10);assert.equal(f.get('prev').disabled,true);
let before=f.visible()[0];f.get('next').trigger('click');assert.notEqual(f.visible()[0],before);assert.match(f.get('page').textContent,/Página 2/);
f.get('search').value='utilidad 2%';f.get('search').trigger('input');
assert.match(f.visible()[0].select['.ccds-help-question'].textContent,/utilidad del 2%/);
f.get('search').value='astronomia dinosaurio saturno';f.get('search').trigger('input');assert.equal(f.visible().length,0);assert.equal(f.get('empty').hidden,false);
f.get('reset').trigger('click');assert.equal(f.visible().length,10);
f.get('category').value='Promociones';f.get('category').trigger('change');
assert(f.visible().every(n=>n.dataset.category==='Promociones'));
f.get('last').trigger('click');assert.equal(f.get('next').disabled,true);
tabs[1].trigger('click');assert.equal(panels[1].hidden,false);assert.equal(panels[2].hidden,true);assert.equal(m.visible().length,10);
location.hash='#ccds-help-guide';window.trigger('hashchange');assert.equal(panels[0].hidden,false);
console.log('Contrato DOM (sin navegador): navegación, filtro, ranking, paginación, reinicio, vacío y hash OK.');
