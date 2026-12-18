<?php
require_once __DIR__.'/EraporSessionVersion.php';
/** Scoped content-return workflow. Historical approval evidence is never reset or overwritten. */
final class EraporContentRevision
{
    private static ?WeakMap $availability=null;
    public static function available(PDO $db): bool
    {
        if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql')return false;
        self::$availability??=new WeakMap();
        if(isset(self::$availability[$db]))return self::$availability[$db];
        if((int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('erapor_revisi_isian','erapor_revisi_dokumen','erapor_revisi_log','erapor_migrations')")->fetchColumn()!==4)return false;
        $q=$db->prepare("SELECT 1 FROM erapor_migrations WHERE id=? AND status='complete'");$q->execute(['20261024_erapor_content_revision']);$ready=(bool)$q->fetchColumn();if($ready)self::$availability[$db]=true;return $ready;
    }
    public static function active(PDO $db,int $sid): ?array
    {
        if(!self::available($db))return null;
        $q=$db->prepare("SELECT r.*,k.nama AS peminta_nama FROM erapor_revisi_isian r JOIN users u ON u.id=r.peminta_id LEFT JOIN karyawan k ON k.id=u.karyawan_id WHERE sesi_id=? AND r.status IN ('OPEN','RETURNED') ORDER BY r.id");$q->execute([$sid]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);if(count($rows)>1)throw new DomainException('Ada konflik revisi aktif.');$r=$rows[0]??null;
        if($r){$q=$db->prepare('SELECT dokumen_id,jenis_dokumen FROM erapor_revisi_dokumen WHERE revisi_id=?');$q->execute([$r['id']]);$r['documents']=$q->fetchAll(PDO::FETCH_ASSOC);}return $r;
    }
    public static function permits(PDO $db,array $s,int $did,int $actor): bool
    {
        if(!EraporSessionVersion::isCurrent($db,(int)$s['id']))return false;
        $r=self::active($db,(int)$s['id']);return $r && $r['status']==='OPEN' && (int)$r['pic_id']===$actor && (int)$s['guru_user_id']===$actor && in_array($did,array_map('intval',array_column($r['documents'],'dokumen_id')),true);
    }
    public static function assertWritable(PDO $db,array $s,int $did,int $actor,string $deadline,string $today,?string $normalStatus=null): void
    {
        EraporSessionVersion::assertCurrent($db,(int)$s['id']);
        if(self::permits($db,$s,$did,$actor))return;
        if(self::active($db,(int)$s['id']))throw new DomainException('Dokumen terkunci: hanya bagian yang diminta revisi dapat diubah.');
        $grant=EraporSessionVersion::entryGrant($db,$s,$did);
        if($grant===true)return;
        if($grant===false)throw new DomainException('Versi pengganti hanya membuka RAS; dokumen lain dipertahankan.');
        EraporSessionPolicy::assertWritable($normalStatus??$s['status'],$deadline,$today);
    }
    public static function decisionAllowed(PDO $db,int $sid,string $kind,?int $stage,string $code,int $actor): bool
    {
        if(!EraporSessionVersion::isCurrent($db,$sid))return false;
        $r=self::active($db,$sid);return !$r || ($r['status']==='RETURNED' && $r['jenis']===$kind && (int)($r['tahap_id']??0)===(int)$stage && $r['tahap_kode']===$code && (int)$r['peminta_id']===$actor);
    }
    public static function closeWithin(PDO $db,int $sid,string $kind,?int $stage,string $code,int $actor): void
    {
        if(!$db->inTransaction())throw new RuntimeException('Penutupan revisi memerlukan transaksi persetujuan.');
        if(!self::decisionAllowed($db,$sid,$kind,$stage,$code,$actor))throw new DomainException('Revisi belum dikirim ulang atau harus ditinjau peminta revisi.');
        $r=self::active($db,$sid);if(!$r)return;
        $db->prepare("UPDATE erapor_revisi_isian SET status='CLOSED',selesai_pada=NOW() WHERE id=? AND status='RETURNED'")->execute([$r['id']]);self::log($db,(int)$r['id'],$actor,'DISETUJUI_PEMINTA');
    }
    public static function assertNoActive(PDO $db,int $sid): void {if(self::active($db,$sid))throw new DomainException('Selesaikan revisi sebelum menerbitkan atau mengubah alur.');}
    public static function history(PDO $db,int $sid): array
    {
        if(!self::available($db))return [];$q=$db->prepare('SELECT id,jenis,tahap_kode,peminta_id,catatan,status,dibuat_pada,dikirim_pada,selesai_pada FROM erapor_revisi_isian WHERE sesi_id=? ORDER BY id');$q->execute([$sid]);return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    public static function request(PDO $db,int $sid,int $actor,string $kind,?int $stage,array $ids,string $note): array
    {
        return self::transaction($db,function()use($db,$sid,$actor,$kind,$stage,$ids,$note){
            if(!self::available($db))throw new DomainException('Migrasi revisi isian belum dipasang.');
            $s=self::session($db,$sid);$previous=self::active($db,$sid);
            if($previous && !($previous['status']==='RETURNED' && (int)$previous['peminta_id']===$actor && $previous['jenis']===$kind && (int)($previous['tahap_id']??0)===(int)$stage))throw new DomainException('Satu revisi aktif per sesi.');
            $q=$db->prepare("SELECT 1 FROM murid m JOIN kelas_guru_murid a ON a.murid_id=m.id AND a.kelas_id=m.kelas_id JOIN karyawan k ON k.id=a.guru_id JOIN jabatan j ON j.id=k.jabatan_id JOIN users u ON u.karyawan_id=k.id WHERE m.id=? AND m.kelas_id=? AND u.id=? AND u.is_active=1 AND k.is_active=1 AND j.is_active=1 AND j.nama IN ('Guru Kelas','Guru Shadow')");$q->execute([$s['murid_id'],$s['kelas_id'],$s['guru_user_id']]);if(!$q->fetchColumn())throw new DomainException('PIC/kelas lama berubah atau nonaktif; rekonsiliasi penugasan dahulu.');
            $note=trim($note);if($note===''||mb_strlen($note)>5000)throw new DomainException('Catatan revisi wajib, maksimal 5000 karakter.');
            if($kind==='MAIN'){
                if($s['status']!=='MENUNGGU_TTD' || self::hasPdf($db,$sid,'erapor_publikasi_pdf'))throw new DomainException('Rapor sudah terbit/disiapkan atau bukan tahap persetujuan.');
                $review=EraporApprovalReview::within($db,$sid,(int)$stage,$actor,true,false);
                if(!$review['can_approve'])throw new DomainException('Hanya pemeriksa pada tahap aktif dapat meminta revisi.');$code=$review['approval']['kode'];$docs=$review['documents'];
                if(!empty($s['ppi_terpisah']))$docs=array_values(array_filter($docs,fn($d)=>$d['jenis_dokumen']!=='PPI'));
                $q=$db->prepare('SELECT a.id,a.kode,a.status,p.user_id,p.log_id,p.ttd_sha256 FROM erapor_sesi_penyetuju a LEFT JOIN erapor_persetujuan_snapshot p ON p.sesi_penyetuju_id=a.id WHERE a.sesi_id=? ORDER BY a.id');
            }elseif($kind==='PPI'){
                if(empty($s['ppi_terpisah'])||self::hasPdf($db,$sid,'erapor_ppi_pdf'))throw new DomainException('PPI tidak tersedia untuk revisi.');
                $review=EraporPpiWorkflow::review($db,$sid,$actor);if(!$review['can_approve'])throw new DomainException('Pemeriksa PPI aktif diperlukan.');$code=$review['approval_code'];$docs=[$review['document']];$stage=null;
                $q=$db->prepare('SELECT kode,user_id,ttd_sha256,disetujui_pada FROM erapor_ppi_persetujuan WHERE sesi_id=? ORDER BY id');
            }else throw new DomainException('Jenis pengajuan tidak valid.');
            $allowed=match($code){'KOORDINATOR_BING'=>['BING'],'KOORDINATOR_QURAN'=>['AGAMA','UMMI'],'WALI_KELAS','KEPALA_SEKOLAH'=>['RTS','RAS','PPI'],default=>[]};
            $docs=EraporOptionalApprovalScope::filter($db,$s,$docs);$docs=array_values(array_filter($docs,fn($d)=>in_array($d['jenis_dokumen'],$allowed,true)));
            $ids=array_values(array_unique(array_map('intval',$ids)));$chosen=array_values(array_filter($docs,fn($d)=>in_array((int)$d['id'],$ids,true)));if(!$ids||count($chosen)!==count($ids))throw new DomainException('Pilih dokumen yang sesuai kewenangan pemeriksa.');
            $q->execute([$sid]);$evidence=$q->fetchAll(PDO::FETCH_ASSOC);
            if($previous){$db->prepare("UPDATE erapor_revisi_isian SET status='SUPERSEDED',selesai_pada=NOW() WHERE id=? AND status='RETURNED'")->execute([$previous['id']]);self::log($db,(int)$previous['id'],$actor,'MINTA_ULANG');}
            $db->prepare('INSERT INTO erapor_revisi_isian(sesi_id,jenis,tahap_id,tahap_kode,peminta_id,pic_id,catatan,bukti_sebelum) VALUES(?,?,?,?,?,?,?,?)')->execute([$sid,$kind,$stage,$code,$actor,$s['guru_user_id'],$note,json_encode($evidence,JSON_THROW_ON_ERROR)]);$rid=(int)$db->lastInsertId();
            foreach($chosen as $d){$values=EraporTeacherForm::documentForm($db,$s,$d)['values'];$db->prepare('INSERT INTO erapor_revisi_dokumen(revisi_id,dokumen_id,jenis_dokumen,sebelum) VALUES(?,?,?,?)')->execute([$rid,$d['id'],$d['jenis_dokumen'],json_encode($values,JSON_THROW_ON_ERROR)]);}
            self::log($db,$rid,$actor,'MINTA_REVISI');return ['revision_id'=>$rid];
        });
    }
    public static function resubmit(PDO $db,int $sid,int $actor): array
    {
        return self::transaction($db,function()use($db,$sid,$actor){
            $s=self::session($db,$sid);$r=self::active($db,$sid);if(!$r||$r['status']!=='OPEN'||(int)$r['pic_id']!==$actor||(int)$s['guru_user_id']!==$actor)throw new DomainException('Revisi bukan milik guru ini atau sudah dikirim.');
            $q=$db->prepare("SELECT 1 FROM kelas_guru_murid a JOIN karyawan k ON k.id=a.guru_id JOIN users u ON u.karyawan_id=k.id WHERE a.murid_id=? AND a.kelas_id=? AND u.id=? AND u.is_active=1 AND k.is_active=1");$q->execute([$s['murid_id'],$s['kelas_id'],$actor]);if(!$q->fetchColumn())throw new DomainException('Penugasan guru tidak aktif.');
            if($r['jenis']==='MAIN'){$q=$db->prepare('SELECT * FROM erapor_sesi_penyetuju WHERE id=? AND sesi_id=?');$q->execute([$r['tahap_id'],$sid]);$target=$q->fetch(PDO::FETCH_ASSOC);}
            elseif($r['tahap_kode']==='WALI_KELAS')$target=['kode'=>'WALI_KELAS'];
            else{$q=$db->prepare("SELECT * FROM erapor_sesi_penyetuju WHERE sesi_id=? AND kode='KEPALA_SEKOLAH'");$q->execute([$sid]);$target=$q->fetch(PDO::FETCH_ASSOC);}
            if(!$target || !EraporApprovalAccess::actor($db,$target,$s,(int)$r['peminta_id'],true))throw new DomainException('Peminta revisi nonaktif/penugasannya berubah; perlu rekonsiliasi penugasan.');
            $completion=$r['jenis']==='PPI'?EraporPpiWorkflow::completion($db,$s):EraporCompleteness::inspect($db,$s);if(!$completion['complete'])throw new DomainException('Lengkapi isian wajib sebelum kirim ulang.');
            foreach($r['documents'] as $d){$q=$db->prepare('SELECT d.id,d.rubrik_id,r.jenis_dokumen FROM erapor_dokumen d JOIN erapor_rubrik r ON r.id=d.rubrik_id JOIN erapor_sesi_dokumen sd ON sd.dokumen_id=d.id AND sd.sesi_id=? WHERE d.id=?');$q->execute([$sid,$d['dokumen_id']]);$doc=$q->fetch(PDO::FETCH_ASSOC);if(!$doc)throw new DomainException('Dokumen revisi tidak tersedia.');if(!EraporOptionalApprovalScope::filter($db,$s,[$doc]))throw new DomainException('Rapor opsional yang direvisi tidak boleh dikosongkan seluruhnya.');$values=EraporTeacherForm::documentForm($db,$s,$doc)['values'];$db->prepare('UPDATE erapor_revisi_dokumen SET sesudah=? WHERE revisi_id=? AND dokumen_id=?')->execute([json_encode($values,JSON_THROW_ON_ERROR),$r['id'],$doc['id']]);}
            $db->prepare("UPDATE erapor_revisi_isian SET status='RETURNED',dikirim_pada=NOW() WHERE id=? AND status='OPEN'")->execute([$r['id']]);self::log($db,(int)$r['id'],$actor,'KIRIM_ULANG');return ['result'=>'returned'];
        });
    }
    private static function hasPdf(PDO $db,int $sid,string $table): bool {$q=$db->prepare('SELECT 1 FROM '.$table.' WHERE sesi_id=?');$q->execute([$sid]);return (bool)$q->fetchColumn();}
    private static function session(PDO $db,int $sid): array {EraporSessionVersion::assertCurrent($db,$sid);$q=$db->prepare('SELECT * FROM erapor_sesi WHERE id=? FOR UPDATE');$q->execute([$sid]);$s=$q->fetch(PDO::FETCH_ASSOC);if(!$s)throw new DomainException('Sesi tidak tersedia.');return $s;}
    private static function log(PDO $db,int $rid,int $actor,string $action): void {$db->prepare('INSERT INTO erapor_revisi_log(revisi_id,aktor_id,aksi) VALUES(?,?,?)')->execute([$rid,$actor,$action]);}
    private static function transaction(PDO $db,callable $work): array
    {
        if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'||$db->inTransaction())throw new RuntimeException('Koneksi khusus MySQL diperlukan.');$lock=substr('erapor_migration_'.hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,64);$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Proses lain sedang berjalan.');try{$db->beginTransaction();$r=$work();$db->commit();return $r;}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
    }
}
