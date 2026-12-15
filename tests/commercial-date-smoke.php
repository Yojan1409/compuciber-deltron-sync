<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', dirname(__DIR__) . '/');
define('HOUR_IN_SECONDS', 3600);
class WP_Error {
    private $code; private $message;
    public function __construct($code, $message) { $this->code = $code; $this->message = $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}
function get_option($key, $default = false) { return $default; }
function add_action(...$args) {}
require_once dirname(__DIR__) . '/includes/api/start-day-store.php';
function verify($ok, $label) { if (!$ok) { fwrite(STDERR, "FAIL: $label\n"); exit(1); } echo "OK: $label\n"; }
$run = array('status'=>'ready','item_count'=>3297,'source_date'=>'2026-12-07','completed_at'=>'2026-12-07 01:24:00');
$evening = strtotime('2026-12-07 01:28:48 UTC');
$midnight = strtotime('2026-12-07 05:00:00 UTC');
$r = ccds_start_day_ready_guard($run,$evening);
verify($r instanceof WP_Error && $r->get_error_code()==='snapshot_stale' && strpos($r->get_error_message(),'Pendiente de fecha comercial')!==false,'UTC adelantado no autoriza el corte');
verify(ccds_start_day_ready_guard($run,$midnight)===true,'La misma captura se acepta a medianoche de Lima');
verify(ccds_start_day_ready_guard($run,strtotime('2026-12-07 07:30:00 UTC'))===true,'El horario nocturno acepta el corte vigente');
$local = array_replace($run,array('source_date'=>'2026-12-06'));
verify(ccds_start_day_ready_guard($local,$evening)===true,'La fecha local actual sigue siendo elegible');
verify(ccds_start_day_ready_guard($local,$midnight) instanceof WP_Error,'La fecha local anterior deja de ser vigente');
foreach (array('2026-12-08','2026-02-30','2026-12-7','') as $date) {
    verify(ccds_start_day_ready_guard(array_replace($run,array('source_date'=>$date)),$evening) instanceof WP_Error,'Rechaza fecha incorrecta: '.$date);
}
verify(ccds_start_day_ready_guard(array_replace($run,array('completed_at'=>'2026-12-05 01:00:00')),$midnight) instanceof WP_Error,'Rechaza antigüedad excesiva');
verify(ccds_start_day_ready_guard(array_replace($run,array('completed_at'=>'2026-12-07 08:00:00')),$midnight) instanceof WP_Error,'Rechaza fecha de almacenamiento futura');
verify(ccds_start_day_ready_guard(array_replace($run,array('status'=>'test_real')),$midnight) instanceof WP_Error,'El ensayo no se convierte en comercial por sí solo');
