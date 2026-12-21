<?php
/** Superadmin-only RAS evidence reader. No factory, publication, synchronization, DDL or business writes. */
final class EraporEntryAudit
{
    public const MAX_EVENTS=5000;
    public static function read(PDO $db,int $sid,int $actor): array
    {
        if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'||$db->inTransaction()||min($sid,$actor)<1)throw new DomainException('Audit memerlukan koneksi MySQL khusus dan identitas valid.');
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
        try{
            $user=self::one($db,"SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.is_active=1 AND r.nama='Superadmin'",[$actor]);if(!$user)throw new DomainException('Superadmin aktif diperlukan.');
            $s=self::one($db,'SELECT s.id,s.murid_id,s.guru_user_id,s.status,s.kondisi,s.versi,s.diarsipkan_pada,m.nama_lengkap,p.nama AS periode FROM erapor_sesi s JOIN murid m ON m.id=s.murid_id JOIN periode_penilaian p ON p.id=s.periode_id WHERE s.id=?',[$sid]);if(!$s)throw new DomainException('Sesi tidak ditemukan.');
            $docs=self::rows($db,"SELECT d.id,r.kode FROM erapor_sesi_dokumen sd JOIN erapor_dokumen d ON d.id=sd.dokumen_id JOIN erapor_rubrik r ON r.id=d.rubrik_id WHERE sd.sesi_id=? AND r.jenis_dokumen='RAS'",[$sid]);if(count($docs)!==1)throw new DomainException('Audit ini hanya mendukung sesi dengan satu dokumen RAS.');$did=(int)$docs[0]['id'];
            $count=(int)self::one($db,"SELECT COUNT(*) AS n FROM erapor_isian_log WHERE sesi_id=? AND dokumen_id=? AND jenis='RAS'",[$sid,$did])['n'];if($count>self::MAX_EVENTS)throw new DomainException('Log melebihi batas audit browser; perlukan ekspor database terarah, bukan laporan parsial.');
            $time=self::one($db,'SELECT NOW() AS db_now,UTC_TIMESTAMP() AS utc_now,@@session.time_zone AS session_timezone,@@system_time_zone AS system_timezone',[]);
            $version=self::one($db,'SELECT sesi_id,sesi_sebelumnya_id,aktor_id,mode,rencana_json,dibuat_pada AS db_time,UNIX_TIMESTAMP(dibuat_pada) AS epoch FROM erapor_sesi_pengganti WHERE sesi_id=?',[$sid]);
            if($version){$plan=json_decode($version['rencana_json'],true,512,JSON_THROW_ON_ERROR);unset($version['rencana_json']);$version['operation']=$plan['operation']??$version['mode'];$version['source_rubric']=$plan['source']??null;$version['target_rubric']=$plan['target']??null;$version=self::time($version);}
            $scores=self::rows($db,"SELECT n.indikator_id AS field_id,i.kode AS field_code,n.diisi_oleh AS actor_id,n.diisi_pada AS db_time,UNIX_TIMESTAMP(n.diisi_pada) AS epoch,'SCALE' AS storage FROM erapor_rts_nilai n JOIN erapor_rubrik_indikator i ON i.id=n.indikator_id WHERE n.sesi_id=? AND n.dokumen_id=? UNION ALL SELECT n.indikator_id,i.kode,n.diisi_oleh,n.diisi_pada,UNIX_TIMESTAMP(n.diisi_pada),'ZERO' FROM erapor_rts_belum_dikenalkan n JOIN erapor_rubrik_indikator i ON i.id=n.indikator_id WHERE n.sesi_id=? AND n.dokumen_id=? ORDER BY field_id",[$sid,$did,$sid,$did]);
            $narrative=self::one($db,'SELECT CHAR_LENGTH(isi) AS characters,diisi_oleh AS actor_id,diisi_pada AS db_time,UNIX_TIMESTAMP(diisi_pada) AS epoch FROM erapor_ras_narasi WHERE sesi_id=? AND dokumen_id=?',[$sid,$did]);
            // Intentionally do not return paragraph contents or raw before/after JSON values.
            $events=self::rows($db,"SELECT id,kunci AS field_key,aktor_id AS actor_id,status_sesi AS session_status,created_at AS db_time,UNIX_TIMESTAMP(created_at) AS epoch,(nilai_lama IS NULL) AS old_is_null,(nilai_baru IS NULL) AS new_is_null,CHAR_LENGTH(JSON_UNQUOTE(nilai_lama)) AS old_characters,CHAR_LENGTH(JSON_UNQUOTE(nilai_baru)) AS new_characters FROM erapor_isian_log WHERE sesi_id=? AND dokumen_id=? AND jenis='RAS' ORDER BY id LIMIT ".self::MAX_EVENTS,[$sid,$did]);
            $sessionEvents=self::rows($db,'SELECT id,aktor_id AS actor_id,aksi,status_lama,status_baru,created_at AS db_time,UNIX_TIMESTAMP(created_at) AS epoch FROM erapor_sesi_log WHERE sesi_id=? ORDER BY id LIMIT 1001',[$sid]);if(count($sessionEvents)>1000)throw new DomainException('Log sesi melebihi batas audit browser.');
            $actors=[(int)$s['guru_user_id'],(int)$actor];if($version)$actors[]=(int)$version['aktor_id'];foreach(array_merge($scores,$events,$sessionEvents,$narrative?[$narrative]:[])as$row)$actors[]=(int)$row['actor_id'];$actors=array_values(array_unique($actors));$marks=implode(',',array_fill(0,count($actors),'?'));
            $people=self::rows($db,'SELECT u.id,COALESCE(k.nama,u.email) AS name_current,r.nama AS role_current,u.is_active AS active_now FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN karyawan k ON k.id=u.karyawan_id WHERE u.id IN ('.$marks.') ORDER BY u.id',$actors);
            $byActor=[];$groups=[];$after=0;$fromEmpty=0;
            foreach($events as&$event){$event=self::time($event);$event['old_is_null']=(bool)$event['old_is_null'];$event['new_is_null']=(bool)$event['new_is_null'];$id=(int)$event['actor_id'];$byActor[$id]??=['actor_id'=>$id,'events'=>0,'first_epoch'=>$event['epoch'],'last_epoch'=>$event['epoch'],'empty_to_filled'=>0];$a=&$byActor[$id];$a['events']++;$a['first_epoch']=min($a['first_epoch'],$event['epoch']);$a['last_epoch']=max($a['last_epoch'],$event['epoch']);if($event['old_is_null']&&!$event['new_is_null']){$a['empty_to_filled']++;$fromEmpty++;}unset($a);
                if($version&&$event['epoch']>=$version['epoch'])$after++;
                $key=$id.':'.substr($event['wita'],0,16);$groups[$key]??=['actor_id'=>$id,'minute_wita'=>substr($event['wita'],0,16),'events'=>0,'narrative_events'=>0];$groups[$key]['events']++;if($event['field_key']==='narasi')$groups[$key]['narrative_events']++;
            }unset($event);
            foreach($scores as&$row)$row=self::time($row);unset($row);foreach($sessionEvents as&$row)$row=self::time($row);unset($row);if($narrative)$narrative=self::time($narrative);
            foreach($byActor as&$row){$row['first_wita']=self::wita($row['first_epoch']);$row['last_wita']=self::wita($row['last_epoch']);}unset($row);
            $report=['generated_at_utc'=>gmdate('c'),'database_clock'=>$time,'session'=>$s,'ras_document'=>$docs[0],'incoming_version'=>$version,'actors'=>array_values($people),'current'=>['score_count'=>count($scores),'scores_metadata'=>$scores,'narrative_metadata'=>$narrative],'summary'=>['entry_events'=>$count,'events_at_or_after_version_creation'=>$after,'empty_to_filled_events'=>$fromEmpty,'by_actor'=>array_values($byActor),'by_minute'=>array_values($groups)],'entry_events'=>$events,'session_events'=>$sessionEvents,'limitations'=>['Akun pencatat bukan bukti siapa manusia yang memakai akun. Nama/role akun adalah kondisi saat audit, bukan snapshot nama saat kejadian.','Log lama tidak mencatat IP, perangkat, request-id atau asal interaksi. Waktu/pola saja tidak membuktikan klik manual, autofill browser, atau testing terprogram.','Timestamp memiliki resolusi detik. Teks narasi dan nilai before/after mentah tidak diekspor. Audit ini tidak mengubah data.']];
            $db->commit();return $report;
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    private static function time(array $row): array {$row['epoch']=(int)$row['epoch'];$row['wita']=self::wita($row['epoch']);return $row;}
    private static function wita(int $epoch): string {return (new DateTimeImmutable('@'.$epoch))->setTimezone(new DateTimeZone('Asia/Makassar'))->format('Y-m-d H:i:s P');}
    private static function rows(PDO $db,string $sql,array $args): array {$q=$db->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);}
    private static function one(PDO $db,string $sql,array $args): ?array {return self::rows($db,$sql,$args)[0]??null;}
}
