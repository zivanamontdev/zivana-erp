<?php
/** Read-only comparison. A profile edit must never silently rewrite an assessed session. */
final class EraporConditionSnapshot
{
    public static function mismatch(string $snapshot,string $profile,bool $archived=false): ?array
    {
        $current=EraporPackagePlan::normalizeCondition($profile);
        if($archived||$current===$snapshot)return null;
        return ['profile'=>$current??'Tidak valid','session'=>$snapshot,'requires_reconciliation'=>true];
    }
}
