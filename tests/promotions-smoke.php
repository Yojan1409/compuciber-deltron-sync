<?php
if (PHP_SAPI !== 'cli') { exit; }
/** Offline tests for promotions. No network, real database or WooCommerce. */
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');
class WP_Error {
    private $code;
    private $message;
    public function __construct($code, $message = '') { $this->code = $code; $this->message = $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error($v) { return $v instanceof WP_Error; }
function current_user_can($cap) { return $GLOBALS['allowed']; }
function ccds_start_day_latest_ready() { return $GLOBALS['run']; }
function ccds_start_day_ready_guard($run) { return is_array($run) && $run['status'] === 'ready' ? true : new WP_Error('snapshot_stale'); }
function ccds_start_day_items_table() { return 'test_items'; }
class PromoTestDB {
    public $last_error = '';
    public $rows = array();
    public $calls = 0;
    public function prepare($sql, ...$args) { return $args; }
    public function get_results($args, $format) {
        $this->calls++;
        return array_slice(array_values(array_filter($this->rows, function ($r) use ($args) { return $r['id'] > $args[1]; })), 0, 200);
    }
}
function ccds_api_guard_check($endpoint) { return $GLOBALS['quota'] > $GLOBALS['attempts'] ? true : new WP_Error('quota_limit'); }
function ccds_catalog_get_token() { return 'secret-token-' . $GLOBALS['deleted']; }
function ccds_api_guard_start($endpoint) { $GLOBALS['endpoints'][] = $endpoint; return ++$GLOBALS['attempts']; }
function ccds_api_guard_finish($endpoint, $id, $response) { $GLOBALS['finished']++; }
function wp_safe_remote_get($url, $args) { $GLOBALS['urls'][] = $url; $GLOBALS['headers'][] = $args['headers']; return array_shift($GLOBALS['responses']); }
function wp_remote_retrieve_response_code($r) { return $r['code']; }
function wp_remote_retrieve_body($r) { return $r['body'] ?? ''; }
function delete_transient($key) { $GLOBALS['deleted']++; }
require dirname(__DIR__) . '/includes/api/promotions.php';
function check_promo($ok, $label) { if (!$ok) { fwrite(STDERR, "ERROR: $label\n"); exit(1); } echo "OK: $label\n"; }
foreach (array(array(100,80,'candidate'),array(100,null,'absent'),array(100,0,'invalid'),array(100,100,'invalid'),array(100,120,'invalid'),array(100,'abc','invalid'),array(100,INF,'invalid'),array(0,10,'invalid')) as $case) {
    check_promo(ccds_classify_promo_price($case[0], $case[1]) === $case[2], 'Clasificacion: ' . var_export($case[1], true));
}
$wpdb = new PromoTestDB();
$run = array('id'=>5, 'status'=>'ready', 'item_count'=>401, 'source_date'=>'2026-12-04');
for ($i=1; $i<=401; $i++) {
    $sku = 'TEST-' . $i;
    $wpdb->rows[] = array('id'=>$i, 'deltron_sku'=>$sku, 'record_json'=>json_encode(array('sku'=>$sku,'price'=>100,'price_promo'=>$i<=30 ? 80 : ($i<=40 ? 110 : null))));
}
$r = ccds_start_day_promo_summary();
check_promo(!is_wp_error($r) && $r['total'] === 401 && $r['counts'] === array('candidate'=>30,'absent'=>361,'invalid'=>10) && count($r['examples'])===20 && $wpdb->calls===3, 'Revision paginada, conteos y limite de ejemplos');
$run['item_count']=402;
check_promo(is_wp_error(ccds_start_day_promo_summary()), 'Captura incompleta rechazada');
$run['item_count']=401; $wpdb->rows[0]['deltron_sku']='DISTINTO';
check_promo(is_wp_error(ccds_start_day_promo_summary()), 'SKU inconsistente rechazado');
$run['status']='failed';
check_promo(is_wp_error(ccds_start_day_promo_summary()), 'Captura no habilitada rechazada');
function reset_probe($responses, $quota=4) {
    $GLOBALS['responses']=$responses; $GLOBALS['quota']=$quota; $GLOBALS['allowed']=true;
    foreach(array('attempts','finished','deleted') as $key) { $GLOBALS[$key]=0; }
    foreach(array('urls','headers','endpoints') as $key) { $GLOBALS[$key]=array(); }
}
$success=array('code'=>200,'body'=>'{"status":"ok","result":[{"promo_id":"secret-id","token":"secret-value","price":80}]}');
reset_probe(array($success));
$r=ccds_promo_probe('list'); $shape=json_encode($r);
check_promo(!is_wp_error($r) && $attempts===1 && $finished===1 && $endpoints===array('promotions') && strpos($shape,'promo_id')!==false && strpos($shape,'secret-id')===false && strpos($shape,'secret-value')===false, 'Listado real simulado y estructura sin valores');
reset_probe(array(array('code'=>401),$success));
$r=ccds_promo_probe('detail','ID-123');
check_promo(!is_wp_error($r) && $attempts===2 && $finished===2 && $deleted===1 && $urls[0]===$urls[1] && substr($urls[0],-7)==='/ID-123' && $headers[0]!==$headers[1] && $endpoints===array('promotion_detail','promotion_detail'), 'Detalle y renovacion unica de token');
reset_probe(array(array('code'=>401),array('code'=>401),$success));
check_promo(is_wp_error(ccds_promo_probe('list')) && $attempts===2 && $finished===2, 'Segundo 401 detiene consulta');
reset_probe(array(array('code'=>401),$success),1);
check_promo(is_wp_error(ccds_promo_probe('list')) && $attempts===1 && $finished===1, 'Cuota bloquea segundo intento');
reset_probe(array(array('code'=>429),$success));
check_promo(is_wp_error(ccds_promo_probe('list')) && $attempts===1 && $finished===1, 'HTTP 429 sin reintento');
reset_probe(array(array('code'=>200,'body'=>'{incompleto')));
check_promo(is_wp_error(ccds_promo_probe('list')) && $finished===1, 'JSON invalido rechazado');
reset_probe(array($success));
check_promo(is_wp_error(ccds_promo_probe('detail','../bad')) && $attempts===0, 'ID invalido sin consulta');
$allowed=false;
check_promo(is_wp_error(ccds_promo_probe('list')) && $attempts===0, 'Permiso requerido');
$list = array(
    'code' => 200,
    'body' => json_encode(array(
        'status' => 'ok',
        'result' => array(
            array(
                'promocion_id' => '001',
                'sku' => 'SKU-A',
                'token' => 'PRIVATE'
            ),
            array(
                'promocion_id' => '001',
                'sku' => 'SKU-B'
            ),
            array(
                'promocion_id' => '../bad',
                'sku' => 'SKU-C'
            ),
            array(
                'promocion_id' => '002',
                'sku' => 'SKU-D'
            )
        )
    ))
);

reset_probe(array($list));

$r = ccds_promo_probe('list');

check_promo(
    !is_wp_error($r)
    && $r['sample'] === array(
        array('id' => '001', 'sku' => 'SKU-A'),
        array('id' => '002', 'sku' => 'SKU-D')
    )
    && strpos(json_encode($r), 'PRIVATE') === false,
    'Muestra de IDs distintos sin campos sensibles'
);

reset_probe(array($list));

$r = ccds_promo_probe('detail', '001');

check_promo(
    !is_wp_error($r)
    && $r['sample'] === array(),
    'Detalle conserva solo estructura'
);
reset_probe(array(array('code'=>200,'body'=>'{"status":"error","result":[{"promocion_id":"001","sku":"SKU-A"}]}')));
$r = ccds_promo_probe('list');
check_promo(!is_wp_error($r) && $r['sample']===array(), 'Estado no exitoso no aporta IDs autorizables');
require dirname(__DIR__).'/includes/api/point-probe.php';
function add_query_arg($params,$url){return $url.'?'.http_build_query($params);}
reset_probe(array($success));
$r = ccds_point_probe('stock','SKU-A','sku');
check_promo(!is_wp_error($r) && $r['endpoint']==='stock' && $attempts===1, 'Consulta puntual simulada protegida');
reset_probe(array($success));
$r = ccds_point_probe('price','SKU-A','codigo_cliente');
check_promo(is_wp_error($r) && $attempts===0, 'No envia codigo_cliente');
reset_probe(array(array('code'=>401),$success));
$r = ccds_point_probe('price','SKU-A','sku');
check_promo(!is_wp_error($r) && $attempts===2 && $finished===2,'Consulta puntual renueva token una sola vez');

// The live account-price diagnostic accepts documented and observed wrappers.
$direct = '{"status":"ok","result":{"sku":"SKU-A","price":293.5,"price_promo":271.5,"currency":"USD","tax_included":false,"has_promo":true,"token":"PRIVATE"}}';
$wrapped = '{"status":"ok","result":{"total":1,"items":[{"sku":"SKU-A","name":"RAM","price":293.5,"price_promo":271.5}]}}';
foreach (array('result'=>$direct,'result.items[0]'=>$wrapped) as $layout=>$body) {
    reset_probe(array(array('code'=>200,'body'=>$body)));
    $r=ccds_point_probe('price','SKU-A','sku'); $v=$r['price_values'] ?? array();
    check_promo(($v['layout'] ?? '')===$layout && ($v['price'] ?? null)===293.5 && ($v['price_promo'] ?? null)===271.5 && $v['authorized']===false && $attempts===1 && strpos(json_encode($r),'PRIVATE')===false, 'Valores privados: '.$layout);
    if ($layout==='result.items[0]') { check_promo($v['currency']===null && $v['tax_included']===null && $v['has_promo']===null && count($v['warnings'])===3,'Metadatos ausentes no inventados'); }
}
foreach (array(
    str_replace('SKU-A','SKU-B',$direct),
    str_replace('"total":1','"total":2',$wrapped),
    str_replace('"status":"ok"','"status":"error"',$direct),
    str_replace('293.5','"293.5"',$direct),
    str_replace('"price_promo":271.5,','',$direct)
) as $body) {
    reset_probe(array(array('code'=>200,'body'=>$body)));
    $r=ccds_point_probe('price','SKU-A','sku');
    check_promo(isset($r['price_error']) && !isset($r['price_values']), 'Respuesta no verificable retenida');
}
$v=ccds_point_price_values(json_decode(str_replace('"USD"','"PEN"',$direct)),'SKU-A');
check_promo($v['comparable']===false,'Moneda distinta bloquea comparación');
$v=ccds_point_price_values(json_decode(str_replace('"price_promo":271.5','"price_promo":null',str_replace('"has_promo":true','"has_promo":false',$direct))),'SKU-A');
check_promo($v['price_promo']===null && $v['has_promo']===false,'Promoción ausente conserva null');
reset_probe(array(array('code'=>200,'body'=>$direct)));
check_promo(is_wp_error(ccds_point_probe('price','SKU-A','sku','warehouse','005')) && $attempts===0,'Precio puntual solo admite sku documentado');
reset_probe(array(array('code'=>200,'body'=>$wrapped)));
$r=ccds_point_probe('stock','SKU-A','sku');
check_promo(!isset($r['price_values']) && $r['endpoint']==='stock','Stock conserva diagnóstico estructural');

reset_probe(array(array(
    'code' => 200,
    'body' => '{"status":" OK ","result":[{"promocion_id":" 001 ","sku":"SKU-A"}]}'
)));

$r = ccds_promo_probe('list');

check_promo(
    !is_wp_error($r)
    && $r['sample'][0]['id'] === ' 001 '
    && $r['list_diagnostic']['status'] === ' OK '
    && $r['list_diagnostic']['valid_ids'] === 1,
    'Estado e ID con espacios conservados'
);

reset_probe(array($success));

$r = ccds_promo_probe('detail', ' 001 ');

check_promo(
    !is_wp_error($r)
    && substr($urls[0], -9) === '%20001%20',
    'ID enviado con codificacion de URL'
);

reset_probe(array(array(
    'code' => 200,
    'body' => '{"status":"error","result":[{"promocion_id":"A/B","sku":"SKU-A"}]}'
)));

$r = ccds_promo_probe('list');

check_promo(
    !is_wp_error($r)
    && $r['sample'] === array()
    && $r['list_diagnostic']['ids'] === array('A/B'),
    'ID incompatible visible solo para diagnostico'
);

reset_probe(array($success));

check_promo(
    is_wp_error(ccds_promo_probe('detail', 'A/B'))
    && $attempts === 0,
    'Ruta separada bloqueada'
);

$real_ids = array(
    '#PROMOCIONX0878',
    '#PROMOCIONX0879',
    '#PROMOCIONX1085',
    '#PROMOCIONX1087',
    '#PROMOCIONX1088'
);

$rows = array();

foreach ($real_ids as $id) {
    $rows[] = array(
        'promocion_id' => $id,
        'sku' => 'SKU-A'
    );
}

$rows[] = array(
    'promocion_id' => $real_ids[0],
    'sku' => 'SKU-B'
);

reset_probe(array(array(
    'code' => 200,
    'body' => json_encode(array(
        'status' => 'ok',
        'result' => $rows
    ))
)));

$r = ccds_promo_probe('list');

check_promo(
    !is_wp_error($r)
    && $r['list_diagnostic']['valid_ids'] === 6
    && array_column($r['sample'], 'id') === $real_ids,
    'IDs reales Deltron conservados y muestra sin duplicados'
);

reset_probe(array($success));

$r = ccds_promo_probe('detail', '#PROMOCIONX0878');

check_promo(
    !is_wp_error($r)
    && $attempts === 1
    && $endpoints === array('promotion_detail')
    && substr(
        $urls[0],
        -strlen('/%23PROMOCIONX0878')
    ) === '/%23PROMOCIONX0878'
    && strpos($urls[0], '#') === false,
    'Detalle codifica el numeral sin convertirlo en fragmento'
);

foreach (array(
    '#',
    '##ABC',
    'ABC#DEF',
    '#../bad',
    '#A/B',
    '#A?B',
    '%23ABC',
    "#ABC\n",
    '#' . str_repeat('A', 80)
) as $bad_id) {

    reset_probe(array($success));

    check_promo(
        is_wp_error(ccds_promo_probe('detail', $bad_id))
        && $attempts === 0,
        'ID inseguro rechazado sin consulta: '
            . var_export($bad_id, true)
    );
}

$detail_fixture = array(
    'status' => 'ok',
    'token' => 'PRIVATE-TOKEN',
    'result' => array(
        'promocion_id' => '#PROMOCIONX0878',
        'promocion_descripcion' => 'Promocion de prueba',
        'fecha_fin' => '2026-12-31',
        'precio_promocion' => 80.50,
        'principal' => array(
            'sku' => 'SKU-A',
            'sku_descripcion' => 'Producto A',
            'cantidad' => 2
        ),
        'items' => array(array(
            'tipo_item' => 'X',
            'tipo_item_descripcion' => 'Tipo de prueba',
            'sku' => 'SKU-B',
            'sku_descripcion' => 'Producto B',
            'cantidad' => 1,
            'precio_unitario' => 0,
            'token' => 'PRIVATE-ITEM'
        )),
        'stock_promocion' => array(array(
            'almacen_id' => '01',
            'almacen_nombre' => 'Almacen de prueba',
            'cantidad' => 0,
            'hay_mas' => false
        ))
    )
);

reset_probe(array(array(
    'code' => 200,
    'body' => json_encode($detail_fixture)
)));

$r = ccds_promo_probe('detail', '#PROMOCIONX0878');

$d = $r['detail_diagnostic']['detail'] ?? array();

check_promo(
    !is_wp_error($r)
    && $attempts === 1
    && $d['precio_promocion'] === 80.5
    && $d['principal']['cantidad'] === 2
    && $d['items'][0]['precio_unitario'] === 0
    && $d['stock_promocion'][0]['hay_mas'] === false
    && $d['stock_promocion'][0]['cantidad'] === 0
    && strpos(json_encode($r), 'PRIVATE-') === false,
    'Detalle comercial controlado conserva valores y omite secretos'
);

$fixture = json_decode(json_encode($detail_fixture));

check_promo(
    isset(ccds_promo_detail_diagnostic(
        $fixture,
        'OTRO'
    )['error']),
    'ID de respuesta distinto bloqueado'
);

$fixture->status = 'error';

check_promo(
    isset(ccds_promo_detail_diagnostic(
        $fixture,
        '#PROMOCIONX0878'
    )['error']),
    'Estado no exitoso bloqueado'
);

$fixture->status = 'ok';

$fixture->result->precio_promocion = '80.50';

$fixture->result->items = array_fill(
    0,
    51,
    $fixture->result->items[0]
);

$d = ccds_promo_detail_diagnostic(
    $fixture,
    '#PROMOCIONX0878'
)['detail'];

check_promo(
    $d['precio_promocion'] === null
    && $d['items_total'] === 51
    && count($d['items']) === 50,
    'Tipos incompatibles y limites de muestra'
);

echo "PRUEBAS DE PROMOCIONES CORRECTAS\n";
