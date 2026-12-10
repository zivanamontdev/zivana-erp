<?php
/** Explicitly reconcile one legacy manually-installed RAS table. Never executes DDL or edits report data. */
final class EraporRasMigrationAdoption
{
    public static function inspect(PDO $db,string $root): array
    {
        if(defined('ERAPOR_API_ENABLED') && ERAPOR_API_ENABLED)throw new DomainException('ERAPOR_API_ENABLED harus false.');
        // The regular fail-closed preflight must have exactly the known legacy collision.
        try {EraporPilotInstaller::preflight($db,$root);throw new DomainException('Rekonsiliasi tidak diperlukan. Gunakan Periksa biasa.');}
        catch(RuntimeException $e){if($e->getMessage()!=='Untracked migration target already exists: erapor_ras_narasi')throw $e;}
        $plan=EraporMigrationRunner::plan($root.'/database/migrations/20261023_erapor_ras.sql');
        if(array_keys($plan['steps'])!==['erapor_ras_narasi'])throw new RuntimeException('Target migrasi RAS berubah; perlu audit manual.');
        $q=$db->query("SELECT COLUMN_NAME,DATA_TYPE,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,COLLATION_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='erapor_ras_narasi' ORDER BY ORDINAL_POSITION");
        $cols=$q->fetchAll(PDO::FETCH_ASSOC);
        $expected=['sesi_id'=>'int','dokumen_id'=>'int','isi'=>'text','diisi_oleh'=>'int','diisi_pada'=>'timestamp'];
        if(array_column($cols,'COLUMN_NAME')!==array_keys($expected))throw new RuntimeException('Kolom tabel RAS berbeda dari spesifikasi.');
        foreach($cols as $c){
            $type=preg_replace('/\(\d+\)/','',strtolower($c['COLUMN_TYPE']));
            if($type!==$expected[$c['COLUMN_NAME']] || $c['IS_NULLABLE']!=='NO')throw new RuntimeException('Tipe/nullability kolom RAS berbeda.');
            $extra=strtolower($c['EXTRA']);if(!in_array($extra,['','default_generated'],true))throw new RuntimeException('Extra kolom RAS tidak sesuai.');
            $default=strtolower((string)$c['COLUMN_DEFAULT']);
            if($c['COLUMN_NAME']==='diisi_pada'){if(!in_array($default,['current_timestamp','current_timestamp()'],true))throw new RuntimeException('Default waktu RAS berbeda.');}
            elseif($c['COLUMN_DEFAULT']!==null)throw new RuntimeException('Default kolom RAS berbeda.');
            if($c['COLUMN_NAME']==='isi' && $c['COLLATION_NAME']!=='utf8mb4_unicode_ci')throw new RuntimeException('Collation narasi RAS berbeda.');
        }
        $table=$db->query("SELECT ENGINE,TABLE_COLLATION FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='erapor_ras_narasi'")->fetch(PDO::FETCH_ASSOC);
        if(strtolower($table['ENGINE'])!=='innodb' || $table['TABLE_COLLATION']!=='utf8mb4_unicode_ci')throw new RuntimeException('Engine/collation tabel RAS berbeda.');
        $indexes=$db->query("SELECT INDEX_NAME,NON_UNIQUE,COLUMN_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='erapor_ras_narasi' ORDER BY INDEX_NAME,SEQ_IN_INDEX")->fetchAll(PDO::FETCH_ASSOC);
        $pk=[];foreach($indexes as $i){if($i['INDEX_NAME']==='PRIMARY')$pk[]=$i['COLUMN_NAME'];elseif(!(int)$i['NON_UNIQUE'])throw new RuntimeException('Unique index RAS tambahan perlu audit.');}
        if($pk!==['sesi_id','dokumen_id'])throw new RuntimeException('Primary key RAS berbeda.');
        $fks=$db->query("SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,k.REFERENCED_TABLE_SCHEMA,r.DELETE_RULE,r.UPDATE_RULE FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME='erapor_ras_narasi' AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.CONSTRAINT_NAME,k.ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
        $database=(string)$db->query('SELECT DATABASE()')->fetchColumn();$groups=[];
        foreach($fks as $f){if($f['REFERENCED_TABLE_SCHEMA']!==$database || !in_array($f['DELETE_RULE'],['RESTRICT','NO ACTION'],true) || !in_array($f['UPDATE_RULE'],['RESTRICT','NO ACTION'],true))throw new RuntimeException('Aturan foreign key RAS berbeda.');$groups[$f['CONSTRAINT_NAME']][]=$f['COLUMN_NAME'].'>'.$f['REFERENCED_TABLE_NAME'].'.'.$f['REFERENCED_COLUMN_NAME'];}
        $groups=array_map(fn($g)=>implode(',',$g),array_values($groups));sort($groups);$want=['diisi_oleh>users.id','sesi_id>erapor_sesi_dokumen.sesi_id,dokumen_id>erapor_sesi_dokumen.dokumen_id'];sort($want);
        if($groups!==$want)throw new RuntimeException('Foreign key RAS tidak lengkap/berbeda.');
        $orphans=(int)$db->query('SELECT COUNT(*) FROM erapor_ras_narasi n LEFT JOIN erapor_sesi_dokumen d ON d.sesi_id=n.sesi_id AND d.dokumen_id=n.dokumen_id LEFT JOIN users u ON u.id=n.diisi_oleh WHERE d.sesi_id IS NULL OR u.id IS NULL')->fetchColumn();
        if($orphans)throw new RuntimeException('Ada narasi RAS dengan referensi tidak valid.');
        $triggers=(int)$db->query("SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND event_object_table='erapor_ras_narasi'")->fetchColumn();if($triggers)throw new RuntimeException('Trigger RAS perlu audit manual.');
        return ['id'=>$plan['id'],'sha256'=>$plan['sha256'],'rows'=>(int)$db->query('SELECT COUNT(*) FROM erapor_ras_narasi')->fetchColumn()];
    }
    public static function adopt(PDO $db,string $root,int $actor): array
    {
        if($db->inTransaction())throw new RuntimeException('Koneksi khusus diperlukan.');
        $database=(string)$db->query('SELECT DATABASE()')->fetchColumn();$locks=['erapor_deploy_'.substr(hash('sha256',$database),0,42),substr('erapor_migration_'.hash('sha256',$database),0,64)];$held=[];
        try {
            foreach($locks as $lock){$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Migrasi lain sedang berjalan.');$held[]=$lock;}
            $result=self::inspect($db,$root);$db->beginTransaction();
            $db->prepare("INSERT INTO erapor_migrations(id,sha256,status,completed_at) VALUES(?,?,'complete',CURRENT_TIMESTAMP)")->execute([$result['id'],$result['sha256']]);
            $db->commit();error_log('Legacy RAS migration registered after schema verification by user '.$actor);
            return $result;
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        finally{foreach(array_reverse($held) as $lock){$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}}
    }
}
