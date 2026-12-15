<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',__DIR__);
class WP_Error { public function __construct($code,$message){} }
function is_wp_error($v){return $v instanceof WP_Error;}
class WC_Tax { public static function get_tax_class_slugs(){return $GLOBALS['classes'];} }
function ccds_api_tax_matches_simulator_policy($slug){return $slug==='igv-deltron' && $GLOBALS['compatible'];}
function wc_get_product($id){return $GLOBALS['product'];}
function ccds_inspect_product_identity($id,$sku){return $GLOBALS['identity'];}
class FiscalProduct {
    public $class='',$status='draft',$visibility='hidden',$tax='taxable',$price='',$sale='',$sku='SKU';
    public $meta=['_ccds_source'=>'deltron','_ccds_created_by_plugin'=>'1','_ccds_deltron_sku'=>'SKU'];
    function is_type($v){return $v==='simple';} function get_status($c=''){return $this->status;}
    function get_catalog_visibility($c=''){return $this->visibility;} function get_meta($k,$s=true){return $this->meta[$k]??'';}
    function get_sku($c=''){return $this->sku;} function get_tax_class($c=''){return $this->class;}
    function set_tax_class($v){$this->class=$v;} function get_tax_status($c=''){return $this->tax;}
    function get_regular_price($c=''){return $this->price;} function get_sale_price($c=''){return $this->sale;}
    function get_price($c=''){return $this->price;}
}
require dirname(__DIR__).'/includes/catalog/draft-tax.php';
function check($ok,$message){if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);}echo "OK: $message\n";}
$GLOBALS['classes']=['igv-deltron'];$GLOBALS['compatible']=true;$GLOBALS['identity']='registry_pending';$p=$GLOBALS['product']=new FiscalProduct();
$row=['wc_product_id'=>42,'deltron_sku'=>'SKU','import_status'=>'draft_created'];
check(ccds_draft_tax_target()==='igv-deltron','Existing fiscal class accepted');
check(ccds_draft_tax_candidate($row,'igv-deltron')===$p,'Eligible hidden draft');
ccds_draft_tax_set_new($p);check($p->class==='igv-deltron','New draft receives compatible class');
check(ccds_draft_tax_candidate($row,'igv-deltron')==='unchanged','Idempotent repeat');
$p->class='other';check(ccds_draft_tax_candidate($row,'igv-deltron')==='protected','Custom class preserved');$p->class='';
$p->price='10';check(ccds_draft_tax_candidate($row,'igv-deltron')==='protected','Existing price protected');$p->price='';
$p->meta['_ccds_keep_manual_price']='yes';check(ccds_draft_tax_candidate($row,'igv-deltron')==='protected','Manual protection respected');unset($p->meta['_ccds_keep_manual_price']);
$p->tax='none';check(ccds_draft_tax_candidate($row,'igv-deltron')==='protected','Non-taxable product preserved');$p->tax='taxable';
$p->status='publish';check(ccds_draft_tax_candidate($row,'igv-deltron')==='identity','Published product excluded');$p->status='draft';
$p->meta['_ccds_source']='other';check(ccds_draft_tax_candidate($row,'igv-deltron')==='identity','External product excluded');$p->meta['_ccds_source']='deltron';
$GLOBALS['identity']='sku_conflict';check(ccds_draft_tax_candidate($row,'igv-deltron')==='identity','Conflicting identity excluded');
$GLOBALS['classes']=[];check(is_wp_error(ccds_draft_tax_target()),'Missing tax class blocks change');ccds_draft_tax_set_new($p);check($p->class==='','Missing class leaves new draft unchanged');
$GLOBALS['classes']=['igv-deltron'];$GLOBALS['compatible']=false;check(is_wp_error(ccds_draft_tax_target()),'Incompatible fiscal policy blocks change');
