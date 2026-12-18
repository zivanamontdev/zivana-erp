<?php
/** Explicit, token-gated repair of pending approval scopes only. No grades/signatures/artifacts are changed. */
final class EraporOptionalScopeRepair
{
    public static function run(PDO $db,int $sid,int $actor,bool $apply=false,string $expected=''): array
    {
        if($db->inTransaction() || $db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql')throw new RuntimeException('Koneksi khusus MySQL diperlukan.');
        if(defined('ERAPOR_API_ENABLED') && ERAPOR_API_ENABLED)throw new DomainException('Atur ERAPOR_API_ENABLED=false selama rekonsiliasi.');
        $q=$db->prepare("SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.is_active=1 AND r.nama='Superadmin'");$q->execute([$actor]);if(!$q->fetchColumn())throw new DomainException('Superadmin aktif diperlukan.');
        $lock=substr('erapor_migration_'.hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,64);$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Proses lain sedang berjalan.');
        try{
            $db->beginTransaction();$q=$db->prepare('SELECT * FROM erapor_sesi WHERE id=? FOR UPDATE');$q->execute([$sid]);$s=$q->fetch(PDO::FETCH_ASSOC);
            EraporSessionVersion::assertCurrent($db,$sid);EraporContentRevision::assertNoActive($db,$sid);
            if(!$s || $s['status']!=='MENUNGGU_TTD')throw new DomainException('Hanya sesi menunggu persetujuan; bukan rapor terbit.');
            foreach(['erapor_publikasi_pdf','erapor_persetujuan_snapshot'] as $table){$q=$db->prepare('SELECT COUNT(*) FROM '.$table.' WHERE sesi_id=?');$q->execute([$sid]);if((int)$q->fetchColumn())throw new DomainException('Sesi sudah memiliki bukti persetujuan/PDF. Tidak boleh direkonsiliasi otomatis.');}
            $q=$db->prepare('SELECT * FROM erapor_sesi_penyetuju WHERE sesi_id=? ORDER BY urutan,id FOR UPDATE');$q->execute([$sid]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);EraporApprove::assertSnapshotScope($db,$s,$rows);
            if(!EraporCompleteness::inspect($db,$s)['complete'])throw new DomainException('Paket wajib belum lengkap; perlu audit, bukan mengubah isian.');
            $q=$db->prepare('SELECT d.id,d.rubrik_id,r.jenis_dokumen FROM erapor_sesi_dokumen sd JOIN erapor_dokumen d ON d.id=sd.dokumen_id JOIN erapor_rubrik r ON r.id=d.rubrik_id WHERE sd.sesi_id=? ORDER BY sd.urutan');$q->execute([$sid]);$docs=$q->fetchAll(PDO::FETCH_ASSOC);
            if(array_key_exists('ppi_disertakan',$s) && !$s['ppi_disertakan'])$docs=array_values(array_filter($docs,fn($d)=>$d['jenis_dokumen']!=='PPI'));
            $selected=EraporOptionalApprovalScope::filter($db,$s,$docs);$ids=array_column($selected,'id');$removed=array_values(array_filter($docs,fn($d)=>!in_array($d['id'],$ids)));
            $q=$db->prepare('SELECT * FROM erapor_sesi_penyetuju_dokumen WHERE sesi_id=? ORDER BY sesi_penyetuju_id,dokumen_id');$q->execute([$sid]);$links=$q->fetchAll(PDO::FETCH_ASSOC);
            $flows=[];$scopes=[];foreach($rows as $r){$flows[]=['id'=>$r['penyetuju_id'],'kode'=>$r['kode'],'label'=>$r['label'],'urutan'=>$r['urutan'],'cakupan'=>$r['cakupan'],'aktif'=>1];if($r['status']!=='MENUNGGU')throw new DomainException('Tahap sudah disetujui; perlu peninjauan manual.');if($r['cakupan']==='TERBATAS')foreach($links as $l)if((int)$l['sesi_penyetuju_id']===(int)$r['id'])foreach($docs as $d)if((int)$d['id']===(int)$l['dokumen_id'])$scopes[]=['penyetuju_id'=>$r['penyetuju_id'],'rubrik_id'=>$d['rubrik_id']];}
            $plan=EraporApprovalPlan::build($selected,$flows,$scopes);$byId=array_column($plan,null,'penyetuju_id');
            $q=$db->prepare('SELECT nama_lengkap FROM murid WHERE id=?');$q->execute([$s['murid_id']]);$student=(string)$q->fetchColumn();
            $fingerprint=hash('sha256',serialize([$s,$rows,$links,$ids]));$result=['fingerprint'=>$fingerprint,'session'=>$sid,'student'=>$student,'excluded'=>array_column($removed,'jenis_dokumen'),'before_stages'=>array_column($rows,'label'),'stages'=>array_column($plan,'label'),'applied'=>false];
            if($apply){
                if(!hash_equals($fingerprint,$expected))throw new DomainException('Data berubah; Periksa ulang.');
                $log=$db->prepare('INSERT INTO erapor_sesi_log(sesi_id,aktor_id,aksi,status_lama,status_baru) VALUES(?,?,?,?,?)');
                foreach($rows as $r){$keep=$byId[$r['penyetuju_id']]['dokumen_ids']??[];foreach($links as $l)if((int)$l['sesi_penyetuju_id']===(int)$r['id'] && !in_array((int)$l['dokumen_id'],$keep,true)){$db->prepare('DELETE FROM erapor_sesi_penyetuju_dokumen WHERE sesi_penyetuju_id=? AND dokumen_id=?')->execute([$r['id'],$l['dokumen_id']]);$log->execute([$sid,$actor,'SCOPE_DROP_DOC:'.$r['id'].':'.$l['dokumen_id'],$s['status'],$s['status']]);}if(!$keep){$db->prepare('DELETE FROM erapor_sesi_penyetuju WHERE id=? AND sesi_id=? AND status=\'MENUNGGU\'')->execute([$r['id'],$sid]);$log->execute([$sid,$actor,'SCOPE_DROP_STAGE:'.$r['id'].':'.$r['kode'],$s['status'],$s['status']]);}}
                if(!EraporOptionalApprovalScope::marked($db,$sid))$log->execute([$sid,$actor,EraporOptionalApprovalScope::EVENT,$s['status'],$s['status']]);
                $q=$db->prepare('SELECT * FROM erapor_sesi_penyetuju WHERE sesi_id=? ORDER BY urutan,id');$q->execute([$sid]);EraporApprove::assertSnapshotScope($db,$s,$q->fetchAll(PDO::FETCH_ASSOC));$db->commit();$result['applied']=true;
            }else $db->rollBack();return $result;
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
    }
}
