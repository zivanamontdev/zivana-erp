<?php
/** Reviewed initial package composition, not an activation flag.
 * Future session creation must snapshot this into session-document rows.
 * Sesi RAS baru terikat ke RAS_MONTESSORI_V2; paket sesi lama tidak ditimpa. kode null akan memblokir paket akhir semester.
 */
return [
    ['jenis'=>'RTS','kode'=>'RTS_MONTESSORI_V1','periode'=>'TENGAH','cakupan'=>'TAHUNAN','khusus_abk'=>false],
    // kode_level: rubrik pengganti menurut level kelas murid saat sesi dibuat (Pucuk memakai daftar indikator sendiri).
    ['jenis'=>'RAS','kode'=>'RAS_MONTESSORI_V2','kode_level'=>['Pucuk'=>'RAS_PUCUK_V1'],'periode'=>'AKHIR','cakupan'=>'TAHUNAN','khusus_abk'=>false],
    ['jenis'=>'AGAMA','kode'=>'AGAMA_V1','periode'=>null,'cakupan'=>'TAHUNAN','khusus_abk'=>false],
    ['jenis'=>'UMMI','kode'=>'UMMI_V1','periode'=>null,'cakupan'=>'SEMESTER','khusus_abk'=>false],
    ['jenis'=>'BING','kode'=>'BING_V1','periode'=>null,'cakupan'=>'SEMESTER','khusus_abk'=>false],
    ['jenis'=>'PPI','kode'=>'PPI_V1','periode'=>null,'cakupan'=>'SEMESTER','khusus_abk'=>true],
];
