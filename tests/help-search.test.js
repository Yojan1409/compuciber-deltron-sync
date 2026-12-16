'use strict';
const assert=require('node:assert/strict');
const {score,normalize,tokens}=require('../assets/js/help-center.js');
const content=require('../includes/admin/help/content.json');
assert.equal(normalize('¿PROMOCIÓN e IGV?'),'promocion e igv');
assert.deepEqual(tokens('¿Qué pasa si configuro utilidad al 2%?'),['utilidad','2%']);
function results(query,category='') {
    return content.faq.map((e,index)=>({e,index,rank:score(query,{title:e[2],body:e[3],keywords:e[4]})}))
        .filter(r=>r.rank>0&&(!category||r.e[0]===category)).sort((a,b)=>b.rank-a.rank||a.index-b.index);
}
const cases=[
    ['utilidad 2%','utilidad del 2%'],
    ['error 429','HTTP 429'],
    ['cron hostinger','cron de Hostinger'],
    ['desfase costos promociones','diferencia de precios'],
    ['IGB desactivado','no tiene IGV activado'],
    ['imagen disponible','Imagen disponible'],
    ['no aparece próxima descarga','próxima descarga diaria'],
    ['stock lima combinada','stock de Lima combinada'],
    ['autorización dominio','otro dominio'],
    ['correo no llega','no llega un correo']
];
for (const [query,want] of cases) {
    const matches=results(query);
    assert(matches.slice(0,5).some(r=>r.e[2].includes(want)),query+': '+matches.slice(0,5).map(x=>x.e[2]).join('; '));
    process.stdout.write('OK: '+query+'\n');
}
assert.equal(results('astronomia dinosaurio saturno').length,0);
assert.equal(results('').length, content.faq.length);
assert(results('stock','Stock y disponibilidad').every(r=>r.e[0]==='Stock y disponibilidad'));
assert.equal(new Set(content.faq.map(e=>e[2])).size,content.faq.length);
assert.equal(new Set(content.manual.map(e=>e[2])).size,content.manual.length);
for(const entry of [...content.faq,...content.manual]) assert(content.routes[entry[1]],entry[2]);
for(const step of content.guide) for(const route of step[0]) assert(content.routes[route],step[1]);
console.log('Búsqueda, acentos, sin resultados, categorías, títulos y referencias: OK.');
