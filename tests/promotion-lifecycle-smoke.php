<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', __DIR__);
require dirname(__DIR__).'/includes/pricing/promotion-lifecycle.php';
function check106($ok,$label) { if (!$ok) { fwrite(STDERR,"FAIL: $label\n"); exit(1); } echo "OK: $label\n"; }
$expected = ['apply','keep','withdraw','withdraw','withdraw','withdraw','hold','hold','hold','hold','hold','hold','hold','hold','withdraw','hold','hold','hold','hold','hold','hold'];
$cases = ccds_promo_lifecycle_examples();
check106(count($cases)===count($expected),'21 scenarios');
foreach ($cases as $name=>$row) { check106($row['action']===array_shift($expected) && $row['authorized']===false,$name); }
check106(ccds_promo_lifecycle_plan([])['action']==='hold','Missing evidence fails closed');
check106(ccds_promo_lifecycle_plan(['identity'=>true,'approved'=>true,'manual_price'=>false,'manual_stock'=>false,'owner'=>'deltron_verified'])['action']==='hold','Unverified ownership does not withdraw');
