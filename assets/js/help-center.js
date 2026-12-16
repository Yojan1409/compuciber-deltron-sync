(function () {
    'use strict';
    var stop = new Set('a al ante bajo cabe con contra de del desde durante e el ella en entre era es esta este esto fue ha hasta la las le les lo los me mi mis no o para por que se si sin sobre su sus te tu un una unos unas y ya como cual cuales cuando cuanto donde porque puedo podria quiero pasa hacer hago tengo tiene hay pregunta preguntas consultar información informacion ayuda configurar configuro configuracion necesito saber usar funciona funcion puedo debería deberia'.split(' '));
    var synonyms = [
        ['igv','igb','impuesto','impuestos','fiscal','tributo','iva'],
        ['utilidad','margen','ganancia','beneficio','rentabilidad'],
        ['oferta','promocion','promo','campana','rebaja','descuento'],
        ['desfase','discrepancia','diferencia','discordancia','tolerancia'],
        ['stock','inventario','existencia','existencias','disponibilidad'],
        ['imagen','imagenes','foto','fotos','galeria','medios'],
        ['cron','programacion','madrugada','horario','scheduler','automatizacion'],
        ['cuota','limite','limites','429','ratelimit'],
        ['credencial','credenciales','clave','claves','api key','token','autenticacion'],
        ['sku','codigo','identificador','referencia'],
        ['duplicado','duplicados','colision','repetido','repetidos'],
        ['borrador','borradores','importar','importacion'],
        ['correo','email','mail','aviso','alerta'],
        ['backup','respaldo','copia','restaurar','rollback'],
        ['tienda','sitio','web','dominio','instalacion','pagina'],
        ['costo','coste','costos','precio','precios'],
        ['dolar','dolares','usd','tc','cambio','moneda'],
        ['error','fallo','falla','incidencia','problema']
    ];
    function normalize(s) { return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9%]+/g, ' ').trim(); }
    function tokens(s) { return normalize(s).split(/\s+/).filter(function (w) { return w && !stop.has(w) && (w.length >= 2 || /\d/.test(w)); }); }
    function score(query, entry) {
        var words = tokens(query);
        if (!words.length) return normalize(query) ? 0 : 1;
        var title = normalize(entry.title), keys = normalize(entry.keywords), body = normalize(entry.body), phrase = words.join(' ');
        var lex = [new Set(title.split(' ')), new Set(keys.split(' ')), new Set(body.split(' '))];
        function hit(w) {
            var variants = [w];
            synonyms.forEach(function (g) { if (g.indexOf(w) !== -1) variants = variants.concat(g); });
            var best = 0;
            variants.forEach(function (v) {
                lex.forEach(function (set, i) {
                    var exact = set.has(v), stem = v.length >= 4 && Array.from(set).some(function (x) {
                        return x.length >= 4 && (x === v+'s' || x === v+'es' || v === x+'s' || v === x+'es');
                    });
                    if (exact || stem) best = Math.max(best, ([12,7,2][i]) * (v === w ? 1 : 0.55));
                });
            });
            return best;
        }
        var scores = words.map(hit), matched = scores.filter(function (n) { return n > 0; }).length;
        // More than one meaningful word requires at least half the concepts.
        if (matched < Math.ceil(words.length * 0.5)) return 0;
        return scores.reduce(function (a,b) { return a+b; },0) + (title.indexOf(phrase) >= 0 ? 15 : 0);
    }
    function initCollection(container) {
        var list = container.querySelector('[data-help-list]');
        var input = container.querySelector('[data-help-search]'), category = container.querySelector('[data-help-category]');
        var items = Array.from(list.querySelectorAll('[data-help-article]')).map(function (node, index) {
            return { node:node, index:index, category:node.dataset.category, keywords:node.dataset.keywords,
                title:node.querySelector('.ccds-help-question').textContent, body:node.querySelector('.ccds-help-answer').textContent };
        });
        var page = 1, size = 10;
        var count = container.querySelector('[data-help-count]'), pagination = container.querySelector('[data-help-pagination]');
        var first = container.querySelector('[data-help-first]'), prev = container.querySelector('[data-help-prev]');
        var next = container.querySelector('[data-help-next]'), last = container.querySelector('[data-help-last]'), pageLabel = container.querySelector('[data-help-page]');
        var empty = container.querySelector('[data-help-empty]');
        var pages = 1;
        function render() {
            var query = input.value.trim(), cat = category.value;
            var result = items.map(function (item) { return { item:item, score:score(query,item) }; }).filter(function (r) {
                return (!cat || r.item.category === cat) && r.score > 0;
            }).sort(function (a,b) { return b.score-a.score || a.item.index-b.item.index; });
            pages = Math.max(1,Math.ceil(result.length/size)); page = Math.max(1,Math.min(page,pages));
            items.forEach(function (item) { item.node.hidden = true; });
            result.slice((page-1)*size,page*size).forEach(function (r) { list.appendChild(r.item.node); r.item.node.hidden = false; });
            count.textContent = result.length + (result.length === 1 ? ' resultado' : ' resultados') + ' de '+items.length;
            pageLabel.textContent = 'Página '+page+' de '+pages;
            pagination.hidden = pages <= 1;
            first.disabled = prev.disabled = page === 1; next.disabled = last.disabled = page === pages;
            empty.hidden = result.length !== 0;
        }
        function resetPage() { page=1; items.forEach(function (i) { i.node.open=false; }); render(); }
        input.addEventListener('input',resetPage); category.addEventListener('change',resetPage);
        container.querySelector('[data-help-reset]').addEventListener('click',function(){input.value='';category.value='';resetPage();input.focus();});
        first.addEventListener('click',function(){page=1;render();});prev.addEventListener('click',function(){page--;render();});
        next.addEventListener('click',function(){page++;render();});last.addEventListener('click',function(){page=pages;render();});
        container.querySelector('[data-help-controls]').hidden = false;
        render();
    }
    if (typeof module !== 'undefined' && module.exports) { module.exports = { normalize:normalize, tokens:tokens, score:score }; }
    if (typeof document === 'undefined') return;
    function init() {
        var root = document.getElementById('ccds-help-root'); if (!root) return;
        var panels = Array.from(root.querySelectorAll('[data-help-panel]')), tabs = Array.from(root.querySelectorAll('[data-help-tab]'));
        if (!panels.length) return;
        root.querySelectorAll('[data-help-collection]').forEach(initCollection);
        function show(which) {
            if (!panels.some(function (p) { return p.dataset.helpPanel === which; })) which='guide';
            panels.forEach(function (p){p.hidden=p.dataset.helpPanel!==which;});
            tabs.forEach(function (t){if(t.dataset.helpTab===which)t.setAttribute('aria-current','true');else t.removeAttribute('aria-current');});
        }
        function fromHash() { return location.hash.replace(/^#ccds-help-/,''); }
        tabs.forEach(function (t) { t.addEventListener('click',function (e) {
            e.preventDefault(); var which=t.dataset.helpTab; show(which); history.replaceState(null,'','#ccds-help-'+which);
        }); });
        window.addEventListener('hashchange',function(){show(fromHash());});
        show(fromHash());
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
