<?php
require __DIR__.'/../app/models/PilotDataImport.php';
require __DIR__.'/../app/models/RasStudentWorkbook.php';
$path=tempnam(sys_get_temp_dir(),'ras-xlsx-');
try {
    $zip=new ZipArchive();$zip->open($path,ZipArchive::OVERWRITE);
    $xml='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    for($i=1;$i<=123;$i++){
        $values=['A'=>$i,'B'=>$i%2?'ABK+S1':'REG','C'=>$i===1?'3.1944100878E10':'3.210765994E9','D'=>'Synthetic Child '.$i,'E'=>$i===1?'Ranting Flamboyan':'Pucuk Zaitun','F'=>'Synthetic Wali','G'=>'Synthetic PIC','H'=>'L','I'=>'Synthetic City','J'=>'44334.0','K'=>'Islam','L'=>'1','M'=>'0','N'=>'Anak Kandung','O'=>'Synthetic Father','P'=>'Synthetic Mother','Q'=>'Synthetic Address','R'=>'Synthetic Job','S'=>'Synthetic Job'];
        $xml.='<row r="'.$i.'">';foreach($values as $col=>$value)$xml.='<c r="'.$col.$i.'" t="inlineStr"><is><t>'.htmlspecialchars((string)$value,ENT_XML1).'</t></is></c>';$xml.='</row>';
    }
    $zip->addFromString('xl/worksheets/sheet2.xml',$xml.'</sheetData></worksheet>');$zip->close();
    $r=RasStudentWorkbook::rows($path);
    $check=function($ok){if(!$ok)throw new RuntimeException('Workbook assertion failed');};
    $check(count($r['students'])===123);
    $a=$r['students'][0]['data'];$b=$r['students'][1]['data'];
    $check($a['status_kondisi']==='ABK' && $b['status_kondisi']==='Reguler');
    $check(!isset($a['nisn'],$a['nama_ibu'],$a['pekerjaan_ayah']));
    $check($b['nisn']==='3210765994' && $b['tanggal_lahir']==='2021-05-18');
    $check($b['jumlah_saudara']===0 && count($r['warnings'])===2);
    $check(RasStudentWorkbook::key('  TEST  Name ')==='test name');
    echo "PASS: workbook rows, scientific NISN, date, ABK normalization, ambiguous columns, zero siblings.\n";
} finally {unlink($path);}
