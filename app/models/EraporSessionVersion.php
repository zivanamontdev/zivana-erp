<?php

/** Versioned RAS replacement: one current session, immutable prior values/evidence/PDF. */
final class EraporSessionVersion
{
    public static function available(PDO $db): bool
    {
        if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql')return false;
        static $ready=null;$ready??=new WeakMap();if(isset($ready[$db]))return true;
        $exists=[];foreach(['erapor_migrations','erapor_sesi_pengganti'] as $t){$q=$db->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$t]);$exists[$t]=(bool)$q->fetchColumn();}
        if(!$exists['erapor_sesi_pengganti']){
            if($exists['erapor_migrations'] && (int)$db->query("SELECT COUNT(*) FROM erapor_migrations WHERE id='20261025_erapor_session_versions' AND status='complete'")->fetchColumn()>0)throw new RuntimeException('Completed version migration is missing lineage table; stop for inspection.');
            if((int)$db->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='erapor_sesi' AND column_name='versi'")->fetchColumn()>0 && $db->query('SELECT 1 FROM erapor_sesi WHERE versi>1 OR diarsipkan_pada IS NOT NULL LIMIT 1')->fetchColumn())throw new RuntimeException('Session version data without lineage table; stop for inspection.');
            return false;
        }
        if(!$exists['erapor_migrations'])throw new RuntimeException('Version ledger missing; stop for inspection.');
        $q=$db->prepare("SELECT 1 FROM erapor_migrations WHERE id='20261025_erapor_session_versions' AND status='complete'");$q->execute();if(!$q->fetchColumn()){if((int)$db->query('SELECT COUNT(*) FROM erapor_sesi_pengganti')->fetchColumn()>0)throw new RuntimeException('Version data exists without completed ledger; stop for inspection.');return false;}
        $columns=[];foreach($db->query("SELECT COLUMN_NAME,DATA_TYPE,IS_NULLABLE,COLUMN_DEFAULT,GENERATION_EXPRESSION FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='erapor_sesi' AND COLUMN_NAME IN ('versi','diarsipkan_pada','slot_aktif')")->fetchAll(PDO::FETCH_ASSOC) as $r)$columns[$r['COLUMN_NAME']]=$r;
        $expression=strtolower(preg_replace('/[\\s`()]+/','',(string)($columns['slot_aktif']['GENERATION_EXPRESSION']??'')));
        if(($columns['versi']['DATA_TYPE']??'')!=='int'||($columns['versi']['IS_NULLABLE']??'')!=='NO'||($columns['versi']['COLUMN_DEFAULT']??null)!=='1'||($columns['diarsipkan_pada']['DATA_TYPE']??'')!=='datetime'||($columns['diarsipkan_pada']['IS_NULLABLE']??'')!=='YES'||($columns['slot_aktif']['DATA_TYPE']??'')!=='tinyint'||$expression!=='casewhendiarsipkan_padaisnullthen1elsenullend')throw new RuntimeException('Session version column drift; stop for inspection.');
        $indexes=[];foreach($db->query("SELECT INDEX_NAME,COLUMN_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='erapor_sesi' AND INDEX_NAME IN ('erapor_sesi_aktif','erapor_sesi_versi') AND NON_UNIQUE=0 ORDER BY INDEX_NAME,SEQ_IN_INDEX")->fetchAll(PDO::FETCH_ASSOC) as $r)$indexes[$r['INDEX_NAME']][]=$r['COLUMN_NAME'];
        if($indexes!==['erapor_sesi_aktif'=>['murid_id','periode_id','slot_aktif'],'erapor_sesi_versi'=>['murid_id','periode_id','versi']])throw new RuntimeException('Session version index drift; stop for inspection.');
        $ready[$db]=true;return true;
    }
    public static function isCurrent(PDO $db,int $sid): bool
    {
        if(!self::available($db))return true;
        $r=self::one($db,'SELECT diarsipkan_pada FROM erapor_sesi WHERE id=?',[$sid]);return $r && $r['diarsipkan_pada']===null;
    }
    /** Explicit version entry grant. Ordinary operations open RAS only; support reset also opens its cleared documents. */
    public static function entryGrant(PDO $db,array $session,int $did): ?bool
    {
        self::assertCurrent($db,(int)$session['id']);
        if(!self::available($db))return null;
        $r=self::one($db,'SELECT v.mode,JSON_UNQUOTE(JSON_EXTRACT(v.rencana_json,\'$.operation\')) AS operation,s.status AS previous_status FROM erapor_sesi_pengganti v JOIN erapor_sesi s ON s.id=v.sesi_sebelumnya_id WHERE v.sesi_id=?',[$session['id']]);if(!$r)return null;
        $d=self::one($db,'SELECT r.jenis_dokumen FROM erapor_sesi_dokumen sd JOIN erapor_dokumen d ON d.id=sd.dokumen_id JOIN erapor_rubrik r ON r.id=d.rubrik_id WHERE sd.sesi_id=? AND d.id=?',[$session['id'],$did]);
        if(EraporRasReplacementPolicy::resetsAuxiliary((string)$r['operation']))return $d && in_array($d['jenis_dokumen'],array_merge(['RAS'],EraporRasReplacementPolicy::AUXILIARY_DOCUMENTS),true) && in_array($session['status'],['BELUM_DIISI','TELAH_DIISI'],true);
        if($r['mode']==='UPGRADE_RAS' && in_array($r['previous_status'],['BELUM_DIISI','TELAH_DIISI'],true) && $d && $d['jenis_dokumen']!=='RAS')return null;
        return $d && $d['jenis_dokumen']==='RAS' && in_array($session['status'],['BELUM_DIISI','TELAH_DIISI'],true);
    }
    public static function rasOnly(PDO $db,int $sid): bool
    {
        if(!self::available($db))return false;
        $r=self::one($db,'SELECT v.mode,JSON_UNQUOTE(JSON_EXTRACT(v.rencana_json,\'$.operation\')) AS operation,s.status FROM erapor_sesi_pengganti v JOIN erapor_sesi s ON s.id=v.sesi_sebelumnya_id WHERE v.sesi_id=?',[$sid]);
        if($r&&EraporRasReplacementPolicy::resetsAuxiliary((string)$r['operation']))return false;
        return $r && ($r['mode']==='RESET_RAS'||in_array($r['status'],['MENUNGGU_TTD','SELESAI'],true));
    }
    public static function activeSql(PDO $db,string $alias='s'): string
    {
        if(!preg_match('/^[a-z]+$/D',$alias))throw new InvalidArgumentException('Internal alias only');
        return self::available($db)?' AND '.$alias.'.diarsipkan_pada IS NULL':'';
    }
    public static function assertCurrent(PDO $db,int $sid): void
    {
        if(!self::available($db))return;
        $s=self::one($db,'SELECT diarsipkan_pada FROM erapor_sesi WHERE id=?',[$sid]);
        if(!$s || $s['diarsipkan_pada']!==null)throw new DomainException('Sesi ini merupakan arsip; gunakan sesi penggantinya.');
    }
    public static function link(PDO $db,int $sid): ?array
    {
        if(!self::available($db))return null;
        $r=self::one($db,'SELECT * FROM erapor_sesi_pengganti WHERE sesi_id=? OR sesi_sebelumnya_id=? ORDER BY (sesi_sebelumnya_id=?) DESC',[$sid,$sid,$sid]);
        if($r && (int)$r['sesi_id']===(int)$r['sesi_sebelumnya_id'])throw new RuntimeException('Invalid self-referencing session lineage.');return $r;
    }
    /** Dedicated MySQL connection, active Superadmin, explicit reviewed fingerprint. Never copies approvals. */
    public static function replace(PDO $db,int $sid,int $actor,string $mode,string $reason,string $expected): array
    {
        if(!defined('ERAPOR_API_ENABLED')||ERAPOR_API_ENABLED)throw new DomainException('Nonaktifkan API eRapor sebelum maintenance.');
        if($db->inTransaction()||!self::available($db))throw new RuntimeException('Version migration required on dedicated connection.');
        $operation=$mode;$policy=EraporRasReplacementPolicy::operation($operation);$mode=$policy['mode'];$regular=!empty($policy['regular']);
        if(trim($reason)===''||mb_strlen($reason)>5000)throw new DomainException('Mode/alasan tidak valid.');
        $q=$db->prepare("SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.is_active=1 AND r.nama='Superadmin'");$q->execute([$actor]);if(!$q->fetchColumn())throw new DomainException('Superadmin aktif diperlukan.');
        $lock=substr('erapor_migration_'.hash('sha256',$db->query('SELECT DATABASE()')->fetchColumn()),0,64);$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Layanan sibuk.');
        try{
            $db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $db->beginTransaction();$s=self::one($db,'SELECT * FROM erapor_sesi WHERE id=? FOR UPDATE',[$sid]);self::assertCurrent($db,$sid);if(!$s)throw new DomainException('Sesi tidak tersedia.');
            $period=self::one($db,'SELECT * FROM periode_penilaian WHERE id=? FOR UPDATE',[$s['periode_id']]);if(!$period)throw new DomainException('Periode tidak tersedia.');$normalized=EraporCalendar::normalize($period);
            if((int)$s['tahun_ajaran_id']!==$normalized['tahun_ajaran_id']||$s['semester']!==$normalized['semester']||$s['jenis']!==$normalized['jenis'])throw new DomainException('Identitas periode berubah; perlu rekonsiliasi.');
            if(!in_array($s['status'],EraporSessionPolicy::STATES,true))throw new DomainException('Status sesi tidak dikenali; perlu audit.');
            if($s['jenis']!=='AKHIR'||$s['semester']!=='GANJIL'||(bool)$s['ppi_terpisah']!==$policy['separate'])throw new DomainException('Hanya RAS Ganjil dengan pemisahan PPI sesuai operasi eksplisit.');
            if($mode==='UPGRADE_RAS'&&$s['status']==='SELESAI')throw new DomainException('Rapor terbit tidak dapat diproses dengan operasi ini; memerlukan penanganan terpisah, bukan reset nilai sebagai jalan pintas.');
            if(!empty($policy['reset_auxiliary']))EraporRasReplacementPolicy::assertAuxiliaryDraftEvidence($db,$sid);
            if($regular)EraporRasReplacementPolicy::assertRegularPpiEmpty($db,$sid);
            elseif($policy['separate'])EraporRasReplacementPolicy::assertSeparateDraft($db,$sid);
            EraporContentRevision::assertNoActive($db,$sid);EraporSessionFactory::assertPackage($db,$s);
            if(empty($policy['reset_auxiliary'])&&($mode==='RESET_RAS'||$s['status']==='MENUNGGU_TTD'))foreach(EraporCompleteness::inspect($db,$s)['documents'] as $progress)if($progress['jenis']!=='RAS' && $progress['required']>0 && $progress['filled']!==$progress['required'])throw new DomainException('Reset RAS saja memerlukan dokumen wajib lain lengkap; jangan mengunci PAI/PPI yang masih kosong.');
            $m=self::one($db,"SELECT k.level_kelas,m.status_kondisi FROM murid m JOIN kelas k ON k.id=m.kelas_id JOIN kelas_guru_murid a ON a.murid_id=m.id AND a.kelas_id=m.kelas_id JOIN users u ON u.karyawan_id=a.guru_id JOIN karyawan g ON g.id=a.guru_id JOIN jabatan j ON j.id=g.jabatan_id WHERE m.id=? AND m.kelas_id=? AND u.id=? AND u.is_active=1 AND g.is_active=1 AND j.is_active=1 AND j.nama IN ('Guru Kelas','Guru Shadow') FOR UPDATE",[$s['murid_id'],$s['kelas_id'],$s['guru_user_id']]);
            if(!$m)throw new DomainException('PIC/kelas berubah.');
            EraporRasReplacementPolicy::assertContext($policy,$s,$m['level_kelas'],$m['status_kondisi']);
            if(!hash_equals(self::fingerprint($db,$sid),$expected))throw new DomainException('Data berubah sejak preview; periksa ulang.');
            $docs=self::rows($db,'SELECT sd.*,d.rubrik_id,r.kode,r.jenis_dokumen FROM erapor_sesi_dokumen sd JOIN erapor_dokumen d ON d.id=sd.dokumen_id JOIN erapor_rubrik r ON r.id=d.rubrik_id WHERE sd.sesi_id=? ORDER BY sd.urutan',[$sid]);$ras=array_values(array_filter($docs,fn($d)=>$d['jenis_dokumen']==='RAS'));if(count($ras)!==1||$ras[0]['kode']!==$policy['source'])throw new DomainException('Rubrik sumber tidak sesuai operasi; reset ulang V2 harus dipilih eksplisit.');$ras=$ras[0];
            if(self::one($db,'SELECT 1 FROM erapor_sesi_dokumen sd JOIN erapor_sesi s ON s.id=sd.sesi_id WHERE sd.dokumen_id=? AND s.semester<>? LIMIT 1',[$ras['dokumen_id'],$s['semester']]))throw new DomainException('RAS tahunan sudah dipakai semester lain; perlu rekonsiliasi dua semester, bukan pemindahan satu sesi.');
            $target=self::one($db,'SELECT r.id FROM erapor_rubrik r JOIN erapor_seed_history h ON h.rubrik_id=r.id WHERE r.kode=? FOR UPDATE',[$policy['target']]);if(!$target)throw new DomainException('Seed target belum terpasang.');
            $values=[];$sourceRows=[];
            foreach(self::rows($db,'SELECT n.*,i.kode,v.nilai FROM erapor_rts_nilai n JOIN erapor_rubrik_indikator i ON i.id=n.indikator_id JOIN erapor_skala_nilai v ON v.id=n.skala_id WHERE n.sesi_id=? AND n.dokumen_id=?',[$sid,$ras['dokumen_id']]) as $r){$values[$r['kode']]=(int)$r['nilai'];$sourceRows[$r['kode']]=$r;}
            foreach(self::rows($db,'SELECT n.*,i.kode FROM erapor_rts_belum_dikenalkan n JOIN erapor_rubrik_indikator i ON i.id=n.indikator_id WHERE n.sesi_id=? AND n.dokumen_id=?',[$sid,$ras['dokumen_id']]) as $r){if(isset($values[$r['kode']]))throw new DomainException('Conflicting grade storage.');$values[$r['kode']]=0;$sourceRows[$r['kode']]=$r;}
            $oldSeed=EraporRasReplacementPolicy::seed($policy['source']);$newSeed=EraporRasReplacementPolicy::seed($policy['target']);
            EraporRtsSeed::assertUnchanged($db,$oldSeed);EraporRtsSeed::assertUnchanged($db,$newSeed);
            $plan=EraporRasReplacementPolicy::plan($operation,$values);
            $doc=self::one($db,"SELECT id FROM erapor_dokumen WHERE murid_id=? AND tahun_ajaran_id=? AND rubrik_id=? AND semester='TAHUNAN' FOR UPDATE",[$s['murid_id'],$s['tahun_ajaran_id'],$target['id']]);
            if(!$doc){$db->prepare("INSERT INTO erapor_dokumen(murid_id,tahun_ajaran_id,rubrik_id,semester) VALUES(?,?,?,'TAHUNAN')")->execute([$s['murid_id'],$s['tahun_ajaran_id'],$target['id']]);$doc=['id'=>(int)$db->lastInsertId()];}
            $newDocs=[];foreach($docs as $d){if($regular&&$d['jenis_dokumen']==='PPI')continue;$newDocs[]=['id'=>(int)($d['jenis_dokumen']==='RAS'?$doc['id']:$d['dokumen_id']),'rubrik_id'=>(int)($d['jenis_dokumen']==='RAS'?$target['id']:$d['rubrik_id']),'semester'=>$d['dokumen_semester'],'urutan'=>(int)$d['urutan'],'wajib'=>(int)$d['wajib']];}
            $hash=hash('sha256',json_encode(array_map(fn($r)=>[$r['id'],$r['rubrik_id'],$r['semester'],$r['urutan'],$r['wajib']],$newDocs),JSON_THROW_ON_ERROR));
            $db->prepare('UPDATE erapor_sesi SET diarsipkan_pada=NOW() WHERE id=? AND diarsipkan_pada IS NULL')->execute([$sid]);
            $db->prepare('INSERT INTO erapor_sesi(murid_id,periode_id,tahun_ajaran_id,semester,jenis,kondisi,kelas_id,guru_user_id,paket_sha256,versi,ppi_disertakan,ppi_terpisah) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$s['murid_id'],$s['periode_id'],$s['tahun_ajaran_id'],$s['semester'],$s['jenis'],$regular?'Regular':$s['kondisi'],$s['kelas_id'],$s['guru_user_id'],$hash,(int)$s['versi']+1,$regular?0:$s['ppi_disertakan'],$regular?0:$s['ppi_terpisah']]);$new=(int)$db->lastInsertId();
            foreach($newDocs as $d)$db->prepare('INSERT INTO erapor_sesi_dokumen(sesi_id,dokumen_id,murid_id,tahun_ajaran_id,semester,dokumen_semester,urutan,wajib) VALUES(?,?,?,?,?,?,?,?)')->execute([$new,$d['id'],$s['murid_id'],$s['tahun_ajaran_id'],$s['semester'],$d['semester'],$d['urutan'],$d['wajib']]);
            foreach(self::COPY_TABLES as $table){if(!empty($policy['reset_auxiliary'])||($regular&&$table==='erapor_ppi_isian'))continue;$columns=array_column($db->query('SHOW COLUMNS FROM '.$table)->fetchAll(PDO::FETCH_ASSOC),'Field');$select=array_map(fn($c)=>$c==='sesi_id'?'?':'`'.$c.'`',$columns);$db->prepare('INSERT INTO '.$table.' (`'.implode('`,`',$columns).'`) SELECT '.implode(',',$select).' FROM '.$table.' WHERE sesi_id=?')->execute([$new,$sid]);}
            if($mode==='UPGRADE_RAS'){
                $targets=[];foreach(self::rows($db,'SELECT i.id,i.kode FROM erapor_rubrik_indikator i JOIN erapor_rubrik_sub_area s ON s.id=i.sub_area_id JOIN erapor_rubrik_area a ON a.id=s.area_id WHERE a.rubrik_id=?',[$target['id']]) as $r)$targets[$r['kode']]=$r['id'];$scales=[];foreach(self::rows($db,'SELECT id,nilai FROM erapor_skala_nilai WHERE rubrik_id=?',[$target['id']]) as $r)$scales[(int)$r['nilai']]=$r['id'];
                foreach($plan['items'] as $item)if($item['state']==='copied'){
                    $source=null;foreach($item['sources'] as $code=>$v)if($v!==null){$source=$sourceRows[$code];break;}
                    $cols=['sesi_id','dokumen_id','indikator_id'];$args=[$new,$doc['id'],$targets[$item['target_code']]];$table=$item['candidate']===0?'erapor_rts_belum_dikenalkan':'erapor_rts_nilai';if($item['candidate']!==0){$cols[]='skala_id';$args[]=$scales[$item['candidate']];}foreach(['diisi_oleh','diisi_pada'] as $c){$cols[]=$c;$args[]=$source[$c];}$db->prepare('INSERT INTO '.$table.' (`'.implode('`,`',$cols).'`) VALUES('.implode(',',array_fill(0,count($args),'?')).')')->execute($args);
                }
                $db->prepare('INSERT INTO erapor_ras_narasi(sesi_id,dokumen_id,isi,diisi_oleh,diisi_pada) SELECT ?,?,isi,diisi_oleh,diisi_pada FROM erapor_ras_narasi WHERE sesi_id=? AND dokumen_id=?')->execute([$new,$doc['id'],$sid,$ras['dokumen_id']]);
            }
            if($policy['separate']&&!$regular)EraporRasReplacementPolicy::copySeparateDraft($db,$sid,$new,$actor);
            $db->prepare("UPDATE erapor_rubrik SET status='terkunci' WHERE id=?")->execute([$target['id']]);
            $db->prepare('INSERT INTO erapor_sesi_pengganti(sesi_id,sesi_sebelumnya_id,aktor_id,mode,alasan,rencana_json) VALUES(?,?,?,?,?,?)')->execute([$new,$sid,$actor,$mode,$reason,json_encode($plan,JSON_THROW_ON_ERROR)]);
            $db->prepare("INSERT INTO erapor_sesi_log(sesi_id,aktor_id,aksi,status_lama,status_baru) VALUES(?,?,?,NULL,'BELUM_DIISI')")->execute([$new,$actor,!empty($policy['clear_ras'])?'VERSI_RESET_PAKET_RAS_DIBUAT':(!empty($policy['reset_auxiliary'])?'VERSI_RESET_PENDUKUNG_DIBUAT':'VERSI_RAS_DIBUAT')]);
            $db->commit();return ['id'=>$new,'previous'=>$sid,'mode'=>$operation];
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
    }
    public const COPY_TABLES=['erapor_agama_nilai','erapor_agama_catatan','erapor_agama_belum_dikenalkan','erapor_bing_nilai','erapor_bing_isian','erapor_ummi_bacaan','erapor_ummi_catatan','erapor_ummi_periode','erapor_ummi_tes','erapor_ppi_isian'];
    public static function fingerprint(PDO $db,int $sid): string
    {
        $ppiTables=EraporPpiWorkflow::available($db)?['erapor_ppi_pengajuan','erapor_ppi_persetujuan','erapor_ppi_log','erapor_ppi_pdf']:[];
        $all=['database'=>(string)$db->query('SELECT DATABASE()')->fetchColumn(),'identity'=>self::rows($db,'SELECT m.id,m.nama_lengkap,m.kelas_id,m.status_kondisi,u.id AS pic_id,u.is_active,u.role_id,a.guru_id,a.kelas_id AS assignment_class FROM erapor_sesi s JOIN murid m ON m.id=s.murid_id JOIN users u ON u.id=s.guru_user_id LEFT JOIN kelas_guru_murid a ON a.murid_id=m.id AND a.guru_id=u.karyawan_id AND a.kelas_id=m.kelas_id WHERE s.id=?',[$sid]),'period'=>self::rows($db,'SELECT p.* FROM periode_penilaian p JOIN erapor_sesi s ON s.periode_id=p.id WHERE s.id=?',[$sid])];foreach(array_merge(['erapor_sesi','erapor_sesi_dokumen','erapor_rts_nilai','erapor_rts_belum_dikenalkan','erapor_ras_narasi','erapor_sesi_penyetuju','erapor_persetujuan_snapshot','erapor_publikasi_pdf','erapor_sesi_log'],self::COPY_TABLES,$ppiTables) as $t){$key=$t==='erapor_sesi'?'id':'sesi_id';$rows=self::rows($db,'SELECT * FROM '.$t.' WHERE '.$key.'=?',[$sid]);usort($rows,fn($a,$b)=>strcmp(serialize($a),serialize($b)));$all[$t]=$rows;}return hash('sha256',serialize($all));
    }
    private static function one(PDO $db,string $sql,array $args): ?array {return self::rows($db,$sql,$args)[0]??null;}
    private static function rows(PDO $db,string $sql,array $args): array {$q=$db->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);}
}
