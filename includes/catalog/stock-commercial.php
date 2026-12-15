<?php
/** Política comercial compartida: límites inferiores conservadores, por ID. */
if (!defined('ABSPATH')) exit;
function ccds_lima_warehouse_ids() { return array('000','005','007'); }
function ccds_stock_combined_policy($policy) { return is_array($policy) && ($policy['warehouse']??'')==='LIMA COMBINADA'; }
function ccds_stock_row_by_id($rows,$id) {
    if (!is_array($rows)) return null;
    $matches=array_values(array_filter($rows,static function($r)use($id){return is_array($r)&&($r['almacen_id']??null)===$id;}));
    if(count($matches)!==1) return null;
    $r=$matches[0]; $n=$r['cantidad']??null;
    if(!is_numeric($n)||!is_finite((float)$n)||(float)$n<0||(float)$n>1000000000||floor((float)$n)!==(float)$n||!is_bool($r['hay_mas']??null)) return null;
    return array('qty'=>(int)$n,'lower'=>$r['hay_mas']);
}
function ccds_combined_stock($ordinary,$promo=null,$reserve=10) {
    if(!is_numeric($reserve)||!is_finite((float)$reserve)||floor((float)$reserve)!==(float)$reserve||$reserve<0||$reserve>1000) return null;
    $sum=0;$lower=false;
    foreach(ccds_lima_warehouse_ids() as $id){
        $a=ccds_stock_row_by_id($ordinary,$id); if($a===null) return null;
        $n=$a['lower']?min(20,$a['qty']):$a['qty']; $lower=$lower||$a['lower'];
        if($promo!==null){$b=ccds_stock_row_by_id($promo,$id);if($b===null)return null;$n=min($n,$b['lower']?min(20,$b['qty']):$b['qty']);$lower=$lower||$b['lower'];}
        $sum+=$n;
    }
    return array('quantity'=>max(0,$sum-(int)$reserve),'total'=>$sum,'lower'=>$lower);
}
