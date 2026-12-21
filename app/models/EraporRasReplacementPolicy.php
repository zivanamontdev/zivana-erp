<?php
/** Explicit extensions to versioned replacement; stored lineage modes remain upgrade/reset, not new schema values. */
final class EraporRasReplacementPolicy
{
    public const OPERATIONS=[
        'UPGRADE_RAS'=>['label'=>'Upgrade Ranting V1 ke V2 — bawa nilai','mode'=>'UPGRADE_RAS','source'=>'RAS_MONTESSORI_V1','target'=>'RAS_MONTESSORI_V2','level'=>'Ranting','separate'=>false],
        'RESET_RAS'=>['label'=>'Reset RAS V1 ke V2 — RAS dan narasi kosong','mode'=>'RESET_RAS','source'=>'RAS_MONTESSORI_V1','target'=>'RAS_MONTESSORI_V2','level'=>'Ranting','separate'=>false],
        'UPGRADE_RAS_PPI'=>['label'=>'Upgrade Ranting V1 — pertahankan PPI terpisah yang belum diajukan','mode'=>'UPGRADE_RAS','source'=>'RAS_MONTESSORI_V1','target'=>'RAS_MONTESSORI_V2','level'=>'Ranting','separate'=>true],
        'RECONCILE_PUCUK'=>['label'=>'Perbaiki RAS Ranting V1 di kelas Pucuk — bawa indikator yang sama','mode'=>'UPGRADE_RAS','source'=>'RAS_MONTESSORI_V1','target'=>'RAS_PUCUK_V1','level'=>'Pucuk','separate'=>false],
        'RESET_RAS_V2'=>['label'=>'Reset ulang RAS V2 — hanya RAS dan narasi, versi lama diarsipkan','mode'=>'RESET_RAS','source'=>'RAS_MONTESSORI_V2','target'=>'RAS_MONTESSORI_V2','level'=>'Ranting','separate'=>false],
        'RECONCILE_REGULAR'=>['label'=>'Sesuaikan RAS V2 ABK ke Regular — bawa semua nilai, PPI kosong hanya di arsip','mode'=>'UPGRADE_RAS','source'=>'RAS_MONTESSORI_V2','target'=>'RAS_MONTESSORI_V2','level'=>'Ranting','separate'=>true,'regular'=>true],
        'RESET_AUXILIARY_V2'=>['label'=>'Reset Agama, Ummi, BING dan PPI — RAS/narasi tetap','mode'=>'UPGRADE_RAS','source'=>'RAS_MONTESSORI_V2','target'=>'RAS_MONTESSORI_V2','level'=>'Ranting','separate'=>false,'reset_auxiliary'=>true],
        'RESET_PACKAGE_V2'=>['label'=>'Reset seluruh paket RAS V2 — RAS/narasi, Agama, Ummi, BING, PPI; bukan RTS','mode'=>'RESET_RAS','source'=>'RAS_MONTESSORI_V2','target'=>'RAS_MONTESSORI_V2','level'=>'Ranting','separate'=>false,'reset_auxiliary'=>true,'clear_ras'=>true],
    ];
    public const AUXILIARY_DOCUMENTS=['AGAMA','UMMI','BING','PPI'];
    private const SEEDS=['RAS_MONTESSORI_V1'=>'rubrik_ras_seed.json','RAS_MONTESSORI_V2'=>'rubrik_ras_v2_seed.json','RAS_PUCUK_V1'=>'rubrik_ras_pucuk_seed.json'];
    public static function operation(string $operation): array
    {
        return self::OPERATIONS[$operation]??throw new DomainException('Operasi penggantian RAS tidak dikenal.');
    }
    public static function resetsAuxiliary(string $operation): bool {return !empty(self::OPERATIONS[$operation]['reset_auxiliary']);}
    public static function seed(string $code): array
    {
        $file=self::SEEDS[$code]??throw new DomainException('Target rubrik tidak didukung.');
        return EraporRasSeed::load(ROOT_PATH.'/database/seeds/'.$file);
    }
    public static function assertContext(array $policy,array $s,string $level,?string $masterCondition=null): void
    {
        if($s['jenis']!=='AKHIR'||$s['semester']!=='GANJIL'||$level!==$policy['level']||(bool)$s['ppi_terpisah']!==$policy['separate'])throw new DomainException('Jenis/semester/kelas atau pemisahan PPI tidak sesuai operasi yang dipilih.');
        if($policy['mode']==='UPGRADE_RAS'&&$s['status']==='SELESAI')throw new DomainException('Rapor terbit tidak dapat di-upgrade biasa; perlukan penanganan terpisah.');
        if(!empty($policy['reset_auxiliary'])&&!in_array($s['status'],['BELUM_DIISI','TELAH_DIISI'],true))throw new DomainException('Reset dokumen pendukung hanya untuk draft yang belum masuk persetujuan.');
        $current=$masterCondition===null?null:EraporPackagePlan::normalizeCondition($masterCondition);
        if(!empty($policy['regular'])){
            if(($s['kondisi']??null)!=='ABK'||$current!=='Regular')throw new DomainException('Rekonsiliasi ini hanya sesi ABK dengan profil murid yang sudah Regular.');
        }elseif($masterCondition!==null&&$current!==$s['kondisi'])throw new DomainException('Kondisi profil berbeda dari paket sesi. Lakukan rekonsiliasi kondisi, bukan menyalin paket lama.');
    }
    /** Support-document reset must not bypass submitted main/PPI evidence, even with inconsistent draft flags. */
    public static function assertAuxiliaryDraftEvidence(PDO $db,int $sid): void
    {
        $q=$db->prepare("SELECT 1 FROM erapor_sesi_pengganti WHERE sesi_id=? AND mode='RESET_RAS' AND JSON_UNQUOTE(JSON_EXTRACT(rencana_json,'$.operation'))='RESET_RAS_V2'");$q->execute([$sid]);if(!$q->fetchColumn())throw new DomainException('Reset pendukung ini hanya lanjutan sesi Reset RAS V2, bukan reset umum atau pengulangan otomatis.');
        if(!EraporPpiWorkflow::available($db))throw new DomainException('Workflow PPI belum tersedia.');
        foreach(['erapor_sesi_penyetuju','erapor_persetujuan_snapshot','erapor_publikasi_pdf','erapor_ppi_persetujuan','erapor_ppi_pdf']as$table){$q=$db->prepare('SELECT 1 FROM '.$table.' WHERE sesi_id=? LIMIT 1');$q->execute([$sid]);if($q->fetchColumn())throw new DomainException('Sesi memiliki tahap persetujuan/PDF. Reset pendukung memerlukan draft tanpa bukti persetujuan.');}
        $q=$db->prepare('SELECT * FROM erapor_ppi_pengajuan WHERE sesi_id=?');$q->execute([$sid]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if($row&&($row['status']!=='BELUM_DIAJUKAN'||$row['diajukan_oleh']!==null||$row['diajukan_pada']!==null||$row['tanggal_pengesahan']!==null))throw new DomainException('PPI telah diajukan atau memiliki metadata pengesahan.');
    }
    /** Only an unsubmitted, unattested separate PPI can be carried. Never reset or manufacture its approvals. */
    public static function assertSeparateDraft(PDO $db,int $sid): void
    {
        if(!EraporPpiWorkflow::available($db))throw new DomainException('Workflow PPI terpisah belum tersedia.');
        $q=$db->prepare('SELECT * FROM erapor_ppi_pengajuan WHERE sesi_id=?');$q->execute([$sid]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row||$row['status']!=='BELUM_DIAJUKAN'||$row['diajukan_oleh']!==null||$row['diajukan_pada']!==null||$row['tanggal_pengesahan']!==null)throw new DomainException('PPI terpisah sudah diajukan/berubah; jangan memindahkan bukti ke versi baru.');
        foreach(['erapor_ppi_persetujuan','erapor_ppi_pdf']as$table){$q=$db->prepare('SELECT 1 FROM '.$table.' WHERE sesi_id=? LIMIT 1');$q->execute([$sid]);if($q->fetchColumn())throw new DomainException('PPI memiliki bukti persetujuan/PDF; perlukan rekonsiliasi khusus.');}
    }
    /** Narrow Regular reconciliation: no PPI rows, submitted workflow, signatures or PDF may be discarded. */
    public static function assertRegularPpiEmpty(PDO $db,int $sid): void
    {
        self::assertSeparateDraft($db,$sid);
        $q=$db->prepare('SELECT 1 FROM erapor_ppi_isian WHERE sesi_id=? LIMIT 1');$q->execute([$sid]);
        if($q->fetchColumn())throw new DomainException('PPI sudah memiliki isian; memerlukan rekonsiliasi khusus, bukan pelepasan PPI kosong.');
    }
    public static function plan(string $operation,array $values): array
    {
        $p=self::operation($operation);$old=self::seed($p['source']);$new=self::seed($p['target']);
        if($p['source']==='RAS_MONTESSORI_V1'&&$p['target']==='RAS_MONTESSORI_V2')$plan=EraporRasV2Plan::build($old,$new,$values,'Ranting');
        else {
            $oldItems=[];foreach($old['area']as$a)foreach($a['sub_area']as$s)foreach($s['indikator']as$i)$oldItems[$i['kode']]=$i;
            foreach($values as$code=>$v)if(!isset($oldItems[$code])||($v!==null&&(!is_int($v)||$v<0||$v>4)))throw new DomainException('Nilai sumber tidak valid.');
            $counts=['copied'=>0,'new'=>0,'empty'=>0,'review'=>0,'conflict'=>0];$items=[];
            foreach($new['area']as$a)foreach($a['sub_area']as$s)foreach($s['indikator']as$i){
                $sources=[];
                // Pucuk: exact wording only, even when the area/code differs. No inference from broader/narrower skills.
                foreach($oldItems as$code=>$source)if(($p['source']===$p['target']&&$code===$i['kode'])||($p['source']!==$p['target']&&$source['tujuan']===$i['tujuan']))$sources[$code]=$values[$code]??null;
                $present=array_values(array_unique(array_filter($sources,static fn($v)=>$v!==null),SORT_REGULAR));$candidate=null;
                if(!$sources)$state='new';elseif(count($present)>1)$state='conflict';elseif($present){$state='copied';$candidate=$present[0];}else$state='empty';
                $counts[$state]++;$items[]=['target_code'=>$i['kode'],'label'=>$i['tujuan'],'state'=>$state,'candidate'=>$candidate,'sources'=>$sources];
            }
            $plan=['source'=>$p['source'],'target'=>$p['target'],'items'=>$items,'counts'=>$counts,'apply_allowed'=>false];
        }
        $plan['operation']=$operation;$plan['preserve_separate_ppi']=$p['separate']&&empty($p['regular']);
        if(!empty($p['reset_auxiliary']))$plan['document_reset']=['clear'=>!empty($p['clear_ras'])?array_merge(['RAS'],self::AUXILIARY_DOCUMENTS):self::AUXILIARY_DOCUMENTS,'preserve'=>!empty($p['clear_ras'])?[]:['RAS'],'ras_narrative_cleared'=>!empty($p['clear_ras']),'untouched_session_kinds'=>['TENGAH'],'existing_ras_entry_rights_retained'=>true];
        if(!empty($p['regular']))$plan['condition_reconciliation']=['source'=>'ABK','target'=>'Regular','removed_active_documents'=>['PPI'],'ppi_source_preserved_in_archive'=>true];
        return $plan;
    }
    public static function copySeparateDraft(PDO $db,int $old,int $new,int $actor): void
    {
        if(!$db->inTransaction())throw new RuntimeException('Transaction required.');
        self::assertSeparateDraft($db,$old);
        $columns=array_column($db->query('SHOW COLUMNS FROM erapor_ppi_pengajuan')->fetchAll(PDO::FETCH_ASSOC),'Field');$select=array_map(static fn($c)=>$c==='sesi_id'?'?':'`'.$c.'`',$columns);
        $db->prepare('INSERT INTO erapor_ppi_pengajuan (`'.implode('`,`',$columns).'`) SELECT '.implode(',',$select).' FROM erapor_ppi_pengajuan WHERE sesi_id=?')->execute([$new,$old]);
        $db->prepare("INSERT INTO erapor_ppi_log(sesi_id,aktor_id,aksi,status_lama,status_baru) VALUES(?,?,'RAS_VERSI_PPI_DIPERTAHANKAN','BELUM_DIAJUKAN','BELUM_DIAJUKAN')")->execute([$new,$actor]);
    }
}
