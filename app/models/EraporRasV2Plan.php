<?php

/** Read-only V1 -> V2 mapping. Not an installer or permission to reset/migrate a session. */
final class EraporRasV2Plan
{
    public static function build(array $oldSeed,array $newSeed,array $values,string $classLevel): array
    {
        EraporRasSeed::validate($oldSeed); EraporRasSeed::validate($newSeed);
        if($oldSeed['rubrik']['kode']!=='RAS_MONTESSORI_V1' || $newSeed['rubrik']['kode']!=='RAS_MONTESSORI_V2')throw new DomainException('Unsupported rubric transition.');
        if($classLevel!=='Ranting')throw new DomainException('Only confirmed Ranting scope is supported; Pucuk/other levels require separate reconciliation.');
        $old=[];foreach($oldSeed['area'] as $area)foreach($area['sub_area'] as $sub)foreach($sub['indikator'] as $item)$old[$item['kode']]=$item;
        foreach($values as $code=>$value)if(!isset($old[$code]) || ($value!==null && (!is_int($value) || $value<0 || $value>4)))throw new DomainException('Unknown indicator or invalid grade.');
        $review=['ras_kognitif__menyelesaikan_penjumlahan_sederhana_1_10','ras_kognitif__menyelesaikan_pengurangan_sederhana_1_10'];
        $items=[];$counts=['copied'=>0,'new'=>0,'empty'=>0,'review'=>0,'conflict'=>0];
        foreach($newSeed['area'] as $area)foreach($area['sub_area'] as $sub)foreach($sub['indikator'] as $item){
            $code=preg_replace('/^ras_v2_/','ras_',$item['kode']);$sources=[];
            if(isset($old[$code]))$sources[$code]=$values[$code]??null;
            if($code==='ras_sosial_emosional__menyebutkan_nama_orang_tua')$sources['ras_sosial_emosional__menyebutkan_nama_orangtua']=$values['ras_sosial_emosional__menyebutkan_nama_orangtua']??null;
            $present=array_values(array_unique(array_filter($sources,static fn($v)=>$v!==null),SORT_REGULAR));$candidate=null;
            if(!$sources)$state='new';
            elseif(count($present)>1)$state='conflict';
            elseif(in_array($code,$review,true) && $present)$state='review';
            elseif($present){$state='copied';$candidate=$present[0];}
            else $state='empty';
            $counts[$state]++;
            $items[]=['target_code'=>$item['kode'],'label'=>$item['tujuan'],'state'=>$state,'candidate'=>$candidate,'sources'=>$sources];
        }
        return ['source'=>$oldSeed['rubrik']['kode'],'target'=>$newSeed['rubrik']['kode'],'items'=>$items,'counts'=>$counts,'apply_allowed'=>false];
    }
}
