<?php
/** Master-data only. Never deletes pupils, resets passwords, imports signatures or alters report snapshots. */
final class RasStudentWorkbook
{
    public static function rows(string $path): array
    {
        [$rows]=PilotDataImport::readRows($path,2);
        $result=[];$warnings=[];$seen=[];
        foreach($rows as $r){
            $r=array_pad($r,19,'');
            if(!is_numeric($r[0]) || trim($r[3])==='')continue;
            $name=trim(preg_replace('/\s+/u',' ',$r[3]));
            $key=self::key($name);
            if(isset($seen[$key]))throw new DomainException('Nama murid duplikat: '.$name);
            $seen[$key]=true;
            if(!preg_match('/^(Ranting|Pucuk)\s+(.+)$/u',trim($r[4]),$class))throw new DomainException('Kelas tidak valid: '.$name);
            $condition=strtoupper(trim($r[1]));
            if(!in_array($condition,['REG','REGULER','ABK','ABK+S1','ABK+S2'],true))throw new DomainException('Kondisi tidak valid: '.$name);
            $sex=strtoupper(trim($r[7]));if(!in_array($sex,['L','P'],true))throw new DomainException('Jenis kelamin tidak valid: '.$name);
            $data=['nama_lengkap'=>$name,'jenis_kelamin'=>$sex,'status_kondisi'=>str_starts_with($condition,'ABK')?'ABK':'Reguler'];
            foreach([8=>'tempat_lahir',10=>'agama',14=>'nama_ayah',15=>'nama_ibu',16=>'alamat',17=>'pekerjaan_ayah',18=>'pekerjaan_ibu'] as $i=>$column){
                $v=trim($r[$i]);if($v!=='' && $v!=='-')$data[$column]=$v;
            }
            // Six Flamboyan rows have mother-name and father's-job columns reversed.
            // Do not guess: skip both ambiguous fields, retain existing values and report for verification.
            if($class[2]==='Flamboyan'){
                unset($data['nama_ibu'],$data['pekerjaan_ayah']);
                $warnings[]=$name.': nama ibu/pekerjaan ayah ambigu pada sheet RAS; dua kolom dilewati.';
            }
            $nisn=trim($r[2]);
            if($nisn!=='' && $nisn!=='-'){
                if(is_numeric($nisn))$nisn=sprintf('%.0f',(float)$nisn);
                if(preg_match('/^\d{10}$/D',$nisn))$data['nisn']=$nisn;
                else $warnings[]=$name.': NISN bukan 10 digit; dilewati.';
            }
            $date=trim($r[9]);
            if($date!==''){
                if(!is_numeric($date) || (float)$date<20000 || (float)$date>60000)throw new DomainException('Tanggal Excel tidak valid: '.$name);
                $data['tanggal_lahir']=(new DateTimeImmutable('1899-12-30'))->modify('+'.(int)(float)$date.' days')->format('Y-m-d');
            }
            foreach([11=>'anak_ke',12=>'jumlah_saudara'] as $i=>$col){
                if(trim($r[$i])!==''){
                    if(!is_numeric($r[$i]) || (float)$r[$i]<0 || floor((float)$r[$i])!=(float)$r[$i])throw new DomainException('Jumlah tidak valid: '.$name);
                    $data[$col]=(int)(float)$r[$i];
                }
            }
            $result[]=['data'=>$data,'level'=>$class[1],'kelas'=>trim($class[2]),'wali'=>trim($r[5]),'pic'=>trim($r[6])];
        }
        if(count($result)!==123)throw new DomainException('Diharapkan 123 murid pada sheet DAFTAR MURID RAS.');
        return ['students'=>$result,'warnings'=>$warnings];
    }
    public static function key(string $v): string {return mb_strtolower(trim(preg_replace('/\s+/u',' ',$v)));}
}
