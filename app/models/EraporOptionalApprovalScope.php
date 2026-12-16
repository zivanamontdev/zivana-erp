<?php
/** Optional report inclusion is based on persisted answers, never tab clicks/empty row creation. */
final class EraporOptionalApprovalScope
{
    public const EVENT='CAKUPAN_OPSIONAL_V1';
    public static function marked(PDO $db,int $sid): bool
    {
        $q=$db->prepare('SELECT 1 FROM erapor_sesi_log WHERE sesi_id=? AND aksi=? LIMIT 1');$q->execute([$sid,self::EVENT]);return (bool)$q->fetchColumn();
    }
    public static function filter(PDO $db,array $session,array $documents): array
    {
        return array_values(array_filter($documents,static function($d)use($db,$session){
            if(!in_array($d['jenis_dokumen'],['BING','UMMI'],true))return true;
            $f=EraporTeacherForm::documentForm($db,$session,$d);
            foreach($f['values'] as $key=>$value){
                // Merely setting the Ummi start-level switch is not an assessment.
                if(in_array($key,['mulai_pra_tk'],true))continue;
                if(is_array($value)){foreach(['tanggal_tes','jilid','nilai'] as $field)if(isset($value[$field]) && trim((string)$value[$field])!=='')return true;}
                elseif($value!==null && trim((string)$value)!=='')return true;
            }
            return false;
        }));
    }
}
