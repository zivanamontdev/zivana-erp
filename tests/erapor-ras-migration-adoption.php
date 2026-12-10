<?php
$root=dirname(__DIR__);$src=file_get_contents($root.'/app/models/EraporRasMigrationAdoption.php');$controller=file_get_contents($root.'/app/controllers/EraporMigrationController.php');$view=file_get_contents($root.'/app/views/admin/erapor-migration/index.php');
$n=0;$check=function($ok)use(&$n){if(!$ok)throw new RuntimeException('RAS adoption safety contract failed');$n++;};
foreach(['Untracked migration target already exists: erapor_ras_narasi','20261023_erapor_ras.sql','COLUMN_DEFAULT','PRIMARY','REFERENCED_TABLE_SCHEMA','DELETE_RULE','UPDATE_RULE','information_schema.triggers','GET_LOCK','RELEASE_LOCK','rollBack','INSERT INTO erapor_migrations'] as $s)$check(str_contains($src,$s));
$check(!preg_match('/\b(CREATE TABLE|DROP TABLE|ALTER TABLE|DELETE FROM|UPDATE erapor_)\b/',$src));
foreach(['check-ras','adopt-ras','DAFTARKAN MIGRASI RAS'] as $s){$check(str_contains($controller,$s));$check(str_contains($view,$s));}
echo "PASS: $n legacy RAS adoption safety contracts (schema verification, explicit confirmation, ledger-only write).\n";
