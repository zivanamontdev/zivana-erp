<?php

/** Internal BING/PPI autosave. No public route.
 * Server supplies authenticated actor and optional test clock.
 * Changes: key, value, expected. BING keys nilai:<id>/komentar:<id>;
 * PPI keys <aspek_id>:<kolom_id>. All keys are matched to DB definitions.
 */
final class EraporStructuredEntry
{
    public static function save(PDO $db,string $type,int $sessionId,int $documentId,int $actorId,array $changes,?DateTimeImmutable $clock=null): array
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql' || $db->inTransaction()) throw new RuntimeException('Dedicated MySQL connection required.');
        if (!in_array($type,['BING','PPI'],true) || min($sessionId,$documentId,$actorId)<1 || !$changes || count($changes)>30) throw new DomainException('Permintaan isian tidak valid.');
        $seen=[];
        foreach ($changes as $c) {
            if (!is_array($c) || !is_string($c['key'] ?? null) || isset($seen[$c['key']])) throw new DomainException('Kunci isian duplikat/tidak valid.');
            $seen[$c['key']]=true;
            foreach (['value','expected'] as $key) if (!array_key_exists($key,$c) || ($c[$key]!==null && !is_string($c[$key]))) throw new DomainException('Nilai harus teks atau NULL.');
        }
        $today=($clock ?? new DateTimeImmutable('now',new DateTimeZone('Asia/Makassar')))->setTimezone(new DateTimeZone('Asia/Makassar'))->format('Y-m-d');
        $lock=substr('erapor_migration_'.hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,64);
        $q=$db->prepare('SELECT GET_LOCK(?,0)'); $q->execute([$lock]);
        if ((int)$q->fetchColumn()!==1) throw new RuntimeException('Another migration or assessment write is running.');
        try {
            $db->beginTransaction();
            $session=self::one($db,'SELECT * FROM erapor_sesi WHERE id=? FOR UPDATE',[$sessionId]);
            if (!$session || (int)$session['guru_user_id']!==$actorId) throw new DomainException('Sesi bukan milik guru ini.');
            EraporSessionFactory::assertPackage($db,$session);
            $assigned=self::one($db,"SELECT m.id FROM murid m JOIN kelas_guru_murid a ON a.murid_id=m.id AND a.kelas_id=m.kelas_id
                JOIN karyawan k ON k.id=a.guru_id JOIN jabatan j ON j.id=k.jabatan_id JOIN users u ON u.karyawan_id=k.id
                WHERE m.id=? AND m.kelas_id=? AND u.id=? AND u.is_active=1 AND k.is_active=1 AND j.is_active=1
                AND j.nama IN ('Guru Kelas','Guru Shadow') FOR UPDATE",[$session['murid_id'],$session['kelas_id'],$actorId]);
            if (!$assigned) throw new DomainException('Penugasan guru tidak aktif atau berubah.');
            $period=self::one($db,'SELECT * FROM periode_penilaian WHERE id=? FOR UPDATE',[$session['periode_id']]);
            if (!$period) throw new DomainException('Periode tidak tersedia.');
            $p=EraporCalendar::normalize($period);
            if ($p['tahun_ajaran_id']!==(int)$session['tahun_ajaran_id'] || $p['semester']!==$session['semester'] || $p['jenis']!==$session['jenis']) throw new DomainException('Identitas periode berubah.');
            $writableStatus=$session['status'];
            if ($type==='PPI' && !empty($session['ppi_terpisah'])) {
                if(!EraporContentRevision::permits($db,$session,$documentId,$actorId))EraporPpiWorkflow::assertWritable($db,$session);
                $writableStatus='BELUM_DIISI'; // Only this detached document is writable, never the main reports.
            }
            EraporContentRevision::assertWritable($db,$session,$documentId,$actorId,$p['akhir_periode'],$today,$writableStatus);
            if ($type==='PPI' && $session['kondisi']!=='ABK') throw new DomainException('PPI hanya tersedia untuk sesi ABK.');
            $doc=self::one($db,"SELECT d.rubrik_id FROM erapor_sesi_dokumen sd JOIN erapor_dokumen d ON d.id=sd.dokumen_id
                JOIN erapor_rubrik r ON r.id=d.rubrik_id WHERE sd.sesi_id=? AND d.id=? AND r.jenis_dokumen=?
                AND r.cakupan='SEMESTER' AND r.jenis_periode IS NULL AND r.status='terkunci'
                AND d.semester=? AND r.khusus_abk=? FOR UPDATE",[$sessionId,$documentId,$type,$session['semester'],$type==='PPI'?1:0]);
            if (!$doc) throw new DomainException('Dokumen tidak tersedia dalam sesi.');
            $rubricId=(int)$doc['rubrik_id'];
            $fields=self::fields($db,$type,$rubricId);
            $q=$db->prepare('SELECT kode FROM erapor_bing_skala WHERE rubrik_id=?'); $q->execute([$rubricId]);
            $grades=$q->fetchAll(PDO::FETCH_COLUMN); $updated=0;
            foreach ($changes as $change) {
                $field=$fields[$change['key']] ?? null;
                if (!$field) throw new DomainException('Isian bukan milik rubrik/sesi; Hasil Capaian tidak diisi di sini.');
                $value=$change['value']; $expected=$change['expected'];
                if ($field['column']==='isi') {
                    $value=EraporSessionPolicy::textForStorage($value);
                    $expected=EraporSessionPolicy::textForStorage($expected);
                    if (($value!==null && strlen($value)>65535) || ($expected!==null && strlen($expected)>65535)) throw new DomainException('Teks melebihi kapasitas penyimpanan.');
                } else {
                    foreach ([$value,$expected] as $grade) if ($grade!==null && !in_array($grade,$grades,true)) throw new DomainException('Skala BING tidak valid.');
                }
                // All identifiers below come from fields(), never directly from request keys.
                $keys=['sesi_id'=>$sessionId,'dokumen_id'=>$documentId,'rubrik_id'=>$rubricId]+$field['ids'];
                $where=implode(' AND ',array_map(fn($k)=>$k.'=?',array_keys($keys)));
                $old=self::one($db,'SELECT '.$field['column'].' AS value FROM '.$field['table'].' WHERE '.$where.' FOR UPDATE',array_values($keys));
                $oldValue=$old?$old['value']:null;
                if ($oldValue!==$expected) {
                    if ($oldValue===$value) continue;
                    throw new DomainException('Isian telah berubah; muat ulang sebelum menyimpan.');
                }
                if ($oldValue===$value) continue;
                if ($value===null) {
                    $db->prepare('DELETE FROM '.$field['table'].' WHERE '.$where)->execute(array_values($keys));
                } elseif ($old) {
                    $db->prepare('UPDATE '.$field['table'].' SET '.$field['column'].'=?,diisi_oleh=?,diisi_pada=CURRENT_TIMESTAMP WHERE '.$where)->execute([$value,$actorId,...array_values($keys)]);
                } else {
                    $row=$keys+[$field['column']=>$value,'diisi_oleh'=>$actorId];
                    $db->prepare('INSERT INTO '.$field['table'].' ('.implode(',',array_keys($row)).') VALUES ('.implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row));
                }
                $db->prepare('INSERT INTO erapor_isian_log(sesi_id,dokumen_id,jenis,kunci,nilai_lama,nilai_baru,aktor_id,status_sesi) VALUES(?,?,?,?,?,?,?,?)')
                    ->execute([$sessionId,$documentId,$type,$change['key'],$oldValue===null?null:json_encode($oldValue,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                        $value===null?null:json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$actorId,$session['status']]);
                $updated++;
            }
            $filled=0; $required=0;
            foreach ($fields as $field) {
                if (!$field['required']) continue;
                $required++;
                $keys=['sesi_id'=>$sessionId,'dokumen_id'=>$documentId,'rubrik_id'=>$rubricId]+$field['ids'];
                $where=implode(' AND ',array_map(fn($k)=>$k.'=?',array_keys($keys)));
                $row=self::one($db,'SELECT '.$field['column'].' AS value FROM '.$field['table'].' WHERE '.$where,array_values($keys));
                if ($row && ($field['column']==='isi'?!EraporSessionPolicy::isBlank($row['value']):in_array($row['value'],$grades,true))) $filled++;
            }
            $db->commit(); return ['changed'=>$updated,'filled'=>$filled,'required'=>$required,'complete'=>$required>0 && $filled===$required];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        } finally { $q=$db->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$lock]); }
    }

    private static function fields(PDO $db,string $type,int $rubricId): array
    {
        $fields=[];
        if ($type==='BING') {
            foreach ([
                ['erapor_bing_indikator','nilai','erapor_bing_nilai','pilihan_kode','indikator_id'],
                ['erapor_bing_komentar','komentar','erapor_bing_isian','isi','komentar_id'],
            ] as [$definition,$prefix,$table,$column,$idColumn]) {
                $q=$db->prepare('SELECT id,wajib FROM '.$definition.' WHERE rubrik_id=? ORDER BY urutan'); $q->execute([$rubricId]);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $fields[$prefix.':'.$row['id']]=[
                    'table'=>$table,'column'=>$column,'ids'=>[$idColumn=>(int)$row['id']],'required'=>(bool)$row['wajib']];
            }
        } else {
            $q=$db->prepare('SELECT a.id AS aspek_id,c.id AS kolom_id,c.wajib FROM erapor_ppi_aspek a JOIN erapor_ppi_kolom c ON c.rubrik_id=a.rubrik_id WHERE a.rubrik_id=? AND a.aktif=1 AND c.diisi_di_sesi=1 ORDER BY a.urutan,c.bagian,c.urutan'); $q->execute([$rubricId]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $fields[$row['aspek_id'].':'.$row['kolom_id']]=[
                'table'=>'erapor_ppi_isian','column'=>'isi','ids'=>['aspek_id'=>(int)$row['aspek_id'],'kolom_id'=>(int)$row['kolom_id']],'required'=>(bool)$row['wajib']];
        }
        if (!$fields) throw new DomainException('Definisi isian tidak tersedia.');
        return $fields;
    }
    private static function one(PDO $db,string $sql,array $args): array|false
    {
        $q=$db->prepare($sql); $q->execute($args); return $q->fetch(PDO::FETCH_ASSOC);
    }
}
