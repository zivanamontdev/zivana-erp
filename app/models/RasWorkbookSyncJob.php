<?php
/** Transactional browser adapter. Does not reset grades, approvals, PDFs, signatures or old passwords. */
final class RasWorkbookSyncJob
{
    private const TABLES=['tahun_ajaran','kelas','murid','jabatan','users','karyawan','kelas_guru_murid','erapor_wali_kelas','erapor_sesi'];
    public static function run(PDO $db,string $file,bool $apply,string $expected=''): array
    {
        if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql' || $db->inTransaction())throw new RuntimeException('Koneksi MySQL khusus diperlukan.');
        if(defined('ERAPOR_API_ENABLED') && ERAPOR_API_ENABLED)throw new DomainException('Ubah ERAPOR_API_ENABLED=false selama sinkronisasi.');
        $lock='erapor_migration_'.hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn());$lock=substr($lock,0,64);
        $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Proses lain sedang berjalan.');
        try {
            $db->beginTransaction();
            $state=[];
            foreach(self::TABLES as $table)$state[$table]=$db->query('SELECT * FROM `'.$table.'` ORDER BY '.($table==='erapor_wali_kelas'?'kelas_id':'id').($apply?' FOR UPDATE':''))->fetchAll(PDO::FETCH_ASSOC);
            $fingerprint=hash('sha256',hash_file('sha256',$file).json_encode($state,JSON_THROW_ON_ERROR));
            if($apply && ($expected==='' || !hash_equals($fingerprint,$expected)))throw new DomainException('File atau data berubah sejak pratinjau. Jalankan Periksa ulang.');
            if(count(array_filter($state['tahun_ajaran'],fn($r)=>(int)$r['is_active']===1))!==1)throw new DomainException('Harus tepat satu tahun ajaran aktif.');
            $students=RasWorkbookSync::students($db,$file);
            $teachers=RasWorkbookSync::teachers($db,$file);
            // Reject email collisions before any write. Existing accounts keep their password.
            foreach($teachers['accounts'] as $a){$q=$db->prepare('SELECT COUNT(*) FROM users WHERE email=?');$q->execute([$a['email']]);if((int)$q->fetchColumn())throw new DomainException('Email akun baru sudah dipakai: '.$a['email']);}
            $result=['fingerprint'=>$fingerprint,'students'=>$students['report'],'teachers'=>$teachers['report'],'applied'=>false,'accounts'=>[]];
            if($apply){
                foreach(array_merge($students['sql'],$teachers['sql']) as $sql)$db->exec($sql);
                $post=RasWorkbookSync::teachers($db,$file);
                $postStudents=RasWorkbookSync::students($db,$file);
                if($postStudents['report']['new'] || $postStudents['report']['updated'])throw new RuntimeException('Verifikasi data murid gagal; perubahan dibatalkan.');
                if($post['report']['accounts_created'] || $post['report']['mapping_changes'] || $post['report']['class_changes'] || $post['report']['wali_changes'])throw new RuntimeException('Verifikasi pascaimpor gagal; perubahan dibatalkan.');
                $result['accounts']=$teachers['accounts'];$result['applied']=true;
                $db->commit();
            }else $db->rollBack();
            return $result;
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
    }
}
