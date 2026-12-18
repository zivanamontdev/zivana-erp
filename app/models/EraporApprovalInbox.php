<?php
require_once __DIR__.'/EraporSessionVersion.php';

/** Approvals (pending or already approved history) are visible only through current explicit user assignments. */
final class EraporApprovalInbox
{
    /** Pending includes head-approved artifacts still awaiting publication; history remains approval history. */
    public static function read(PDO $db,int $actorId,bool $monitor=false,bool $done=false): array
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql' || $db->inTransaction()) throw new RuntimeException('Dedicated MySQL connection required.');
        if ($actorId<1) throw new DomainException('Identitas penyetuju tidak valid.');
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->exec('SET TRANSACTION READ ONLY'); $db->beginTransaction();
        try {
            if (!$monitor) {
                $actor=self::one($db,"SELECT u.id FROM users u JOIN karyawan k ON k.id=u.karyawan_id JOIN jabatan j ON j.id=k.jabatan_id
                    WHERE u.id=? AND u.is_active=1 AND k.is_active=1 AND j.is_active=1",[$actorId]);
                if (!$actor) throw new DomainException('Akun penyetuju tidak aktif.');
            }
            $statusFilter=$done?"a.status='DISETUJUI' AND s.status IN ('MENUNGGU_TTD','SELESAI')"
                :"s.status='MENUNGGU_TTD' AND (a.status='MENUNGGU' OR
                    (a.kode='KEPALA_SEKOLAH' AND a.status='DISETUJUI'
                        AND EXISTS (SELECT 1 FROM erapor_publikasi_pdf pdf WHERE pdf.sesi_id=s.id)
                        AND NOT EXISTS (SELECT 1 FROM erapor_sesi_penyetuju pending WHERE pending.sesi_id=s.id AND pending.status<>'DISETUJUI')))";
            $candidates=self::all($db,"SELECT a.id AS approval_id,a.sesi_id,a.kode,a.label,a.urutan,m.nama_lengkap,p.nama AS periode_nama,
                    CONCAT(t.tahun_awal,'/',t.tahun_akhir) AS tahun_label,ps.disetujui_pada,
                    EXISTS (SELECT 1 FROM erapor_publikasi_pdf pdf WHERE pdf.sesi_id=s.id) AS has_official_pdf
                FROM erapor_sesi_penyetuju a
                JOIN erapor_sesi s ON s.id=a.sesi_id JOIN murid m ON m.id=s.murid_id
                JOIN periode_penilaian p ON p.id=s.periode_id JOIN tahun_ajaran t ON t.id=p.tahun_ajaran_id
                LEFT JOIN erapor_persetujuan_snapshot ps ON ps.sesi_penyetuju_id=a.id AND ps.sesi_id=a.sesi_id
                WHERE $statusFilter".EraporSessionVersion::activeSql($db)." AND (? OR
                    (a.kode<>'WALI_KELAS' AND EXISTS (SELECT 1 FROM erapor_penyetuju_user au WHERE au.penyetuju_id=a.penyetuju_id AND au.user_id=? AND au.aktif=1))
                    OR (a.kode='WALI_KELAS' AND EXISTS (SELECT 1 FROM erapor_wali_kelas w WHERE w.kelas_id=s.kelas_id AND w.user_id=?)))
                ORDER BY ".($done?'ps.disetujui_pada DESC,':'')."p.awal_periode DESC,m.nama_lengkap,a.urutan,a.id",[$monitor?1:0,$actorId,$actorId]);
            $tasks=[];
            foreach ($candidates as $candidate) {
                try {
                    $review=EraporApprovalReview::within($db,(int)$candidate['sesi_id'],(int)$candidate['approval_id'],$actorId,false,$monitor);
                    $tasks[]=['approval_id'=>(int)$candidate['approval_id'],'session_id'=>(int)$candidate['sesi_id'],
                        'label'=>$review['approval']['label'],'code'=>$review['approval']['kode'],
                        'student'=>$review['student']['nama_lengkap'],'period'=>$review['period']['nama'].' · '.$review['period']['tahun_label'],
                        'documents'=>array_column($review['documents'],'nama'),'can_approve'=>$review['can_approve'],
                        'revision_status'=>$review['revision']['status']??null,'revision_mine'=>isset($review['revision']) && $review['revision']['jenis']==='MAIN' && (int)$review['revision']['tahap_id']===(int)$candidate['approval_id'],
                        'waiting_for'=>$review['waiting_for'],'integrity_error'=>false,
                        'approved_at'=>$candidate['disetujui_pada'],'all_approved'=>$review['all_approved'],
                        'ready_to_publish'=>$review['approval']['kode']==='KEPALA_SEKOLAH' && $review['all_approved']
                            && $review['session']['status']==='MENUNGGU_TTD' && (bool)$candidate['has_official_pdf']];
                } catch (DomainException $e) {
                    // Keep assigned work visible but non-actionable when its snapshot is inconsistent.
                    $tasks[]=['approval_id'=>(int)$candidate['approval_id'],'session_id'=>(int)$candidate['sesi_id'],
                        'label'=>$candidate['label'],'code'=>$candidate['kode'],'student'=>$candidate['nama_lengkap'],
                        'period'=>$candidate['periode_nama'].' · '.$candidate['tahun_label'],'documents'=>[],
                        'can_approve'=>false,'waiting_for'=>[],'integrity_error'=>true,
                        'approved_at'=>$candidate['disetujui_pada'],'all_approved'=>false,'ready_to_publish'=>false];
                }
            }
            $db->commit(); return ['tasks'=>$tasks];
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }
    private static function one(PDO $db,string $sql,array $args): array|false { $q=$db->prepare($sql); $q->execute($args); return $q->fetch(PDO::FETCH_ASSOC); }
    private static function all(PDO $db,string $sql,array $args): array { $q=$db->prepare($sql); $q->execute($args); return $q->fetchAll(PDO::FETCH_ASSOC); }
}
