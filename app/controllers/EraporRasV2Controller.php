<?php
/** Explicit one-session-at-a-time maintenance. Never runs on page GET. */
final class EraporRasV2Controller extends Controller
{
    public function index(): void {$this->guard();unset($_SESSION['ras_v2_preview']);$this->render();}
    public function run(): void
    {
        $this->guard();$result=null;$error=null;
        try{
            foreach(['token','action','session_id','mode','reason','confirmation'] as $field)if(!is_string($this->input($field,'')))throw new DomainException('Format formulir tidak valid.');
            if(!ctype_digit((string)$this->input('session_id','')))throw new DomainException('ID sesi tidak valid.');
            if(!hash_equals(ERAPOR_RAS_V2_TOKEN,(string)$this->input('token','')))throw new DomainException('Token salah.');
            $action=(string)$this->input('action','');$sid=(int)$this->input('session_id',0);$mode=(string)$this->input('mode','');$reason=trim((string)$this->input('reason',''));
            if(!in_array($action,['check','apply'],true)||!in_array($mode,['UPGRADE_RAS','RESET_RAS'],true)||$sid<1||$reason===''||mb_strlen($reason)>5000)throw new DomainException('Sesi, mode, dan alasan wajib diisi.');
            $db=Database::getInstance();if(!EraporSessionVersion::available($db))throw new DomainException('Jalankan migrasi versi sesi dan seed V2 lebih dahulu.');
            if($action==='apply'){
                $p=$_SESSION['ras_v2_preview']??null;unset($_SESSION['ras_v2_preview']);
                if(!$p || $p['actor']!==(int)$_SESSION['user_id'] || $p['sid']!==$sid || $p['mode']!==$mode || $p['reason']!==$reason || $p['expires']<time() || (string)$this->input('confirmation','')!=='BUAT VERSI RAS')throw new DomainException('Periksa ulang dan ketik BUAT VERSI RAS.');
                $result=EraporSessionVersion::replace($db,$sid,(int)$_SESSION['user_id'],$mode,$reason,$p['fingerprint']);$result['applied']=true;
            }else{
                $q=$db->prepare('SELECT s.*,m.nama_lengkap,k.level_kelas,k.nama_kelas FROM erapor_sesi s JOIN murid m ON m.id=s.murid_id JOIN kelas k ON k.id=m.kelas_id WHERE s.id=?');$q->execute([$sid]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new DomainException('Sesi tidak ditemukan.');EraporSessionVersion::assertCurrent($db,$sid);
                if($row['level_kelas']!=='Ranting'||$row['jenis']!=='AKHIR'||$row['semester']!=='GANJIL'||!empty($row['ppi_terpisah']))throw new DomainException('Hanya RAS Ganjil Ranting dengan paket gabungan. Pucuk tidak diubah.');
                if($mode==='UPGRADE_RAS'&&$row['status']==='SELESAI')throw new DomainException('Rapor terbit memerlukan penggantian/reset RAS eksplisit.');
                EraporContentRevision::assertNoActive($db,$sid);
                $form=EraporTeacherForm::read($db,$sid,(int)$row['guru_user_id']);
                if($mode==='RESET_RAS'||$row['status']==='MENUNGGU_TTD')foreach($form['completion']['documents'] as $progress)if($progress['jenis']!=='RAS' && $progress['required']>0 && $progress['filled']!==$progress['required'])throw new DomainException('Dokumen wajib selain RAS belum lengkap; reset RAS saja akan menguncinya. Selesaikan/rekonsiliasi dahulu.');
                $ras=array_values(array_filter($form['documents'],fn($d)=>$d['jenis_dokumen']==='RAS'));if(count($ras)!==1||$ras[0]['kode']!=='RAS_MONTESSORI_V1')throw new DomainException('Hanya perpindahan RAS V1 ke V2.');$ras=$ras[0];$values=[];foreach($ras['form']['definitions']['items'] as $i)$values[$i['kode']]=$ras['form']['values']['nilai:'.$i['id']]??null;
                $oldSeed=EraporRasSeed::load(ROOT_PATH.'/database/seeds/rubrik_ras_seed.json');$newSeed=EraporRasSeed::load(ROOT_PATH.'/database/seeds/rubrik_ras_v2_seed.json');EraporRtsSeed::assertUnchanged($db,$oldSeed);EraporRtsSeed::assertUnchanged($db,$newSeed);
                $plan=EraporRasV2Plan::build($oldSeed,$newSeed,$values,'Ranting');
                $fingerprint=EraporSessionVersion::fingerprint($db,$sid);$_SESSION['ras_v2_preview']=['actor'=>(int)$_SESSION['user_id'],'sid'=>$sid,'mode'=>$mode,'reason'=>$reason,'fingerprint'=>$fingerprint,'expires'=>time()+900];$result=['row'=>$row,'plan'=>$plan,'applied'=>false];
            }
        }catch(Throwable $e){$error=$e instanceof DomainException?$e->getMessage():'Operasi gagal dan dibatalkan; simpan detail untuk audit.';error_log('RAS V2 maintenance: '.get_class($e));unset($_SESSION['ras_v2_preview']);}
        $this->render($result,$error);
    }
    private function guard(): void
    {
        if(!defined('ERAPOR_RAS_V2_TOKEN')||strlen(ERAPOR_RAS_V2_TOKEN)<32||ERAPOR_API_ENABLED)$this->missing();
        $this->middleware(AuthMiddleware::class);$q=Database::getInstance()->prepare("SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.is_active=1 AND r.nama='Superadmin'");$q->execute([(int)($_SESSION['user_id']??0)]);if(!$q->fetchColumn())$this->missing();
    }
    private function missing(): never {http_response_code(404);require VIEW_PATH.'/errors/404.php';exit;}
    private function render(?array $result=null,?string $error=null): void
    {
        header('Cache-Control: no-store');header('X-Robots-Tag: noindex');$db=Database::getInstance();$sessions=[];
        if(EraporSessionVersion::available($db))$sessions=$db->query("SELECT s.id,s.status,m.nama_lengkap,k.nama_kelas,p.nama AS periode FROM erapor_sesi s JOIN murid m ON m.id=s.murid_id JOIN kelas k ON k.id=m.kelas_id AND k.id=s.kelas_id JOIN periode_penilaian p ON p.id=s.periode_id JOIN erapor_sesi_dokumen sd ON sd.sesi_id=s.id JOIN erapor_dokumen d ON d.id=sd.dokumen_id JOIN erapor_rubrik r ON r.id=d.rubrik_id WHERE r.kode='RAS_MONTESSORI_V1' AND k.level_kelas='Ranting' AND s.diarsipkan_pada IS NULL AND s.semester='GANJIL' AND s.jenis='AKHIR' ORDER BY p.awal_periode DESC,m.nama_lengkap LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);
        $this->view('admin.erapor-ras-v2.index',['pageTitle'=>'Pembaruan RAS V2','breadcrumb'=>breadcrumb('Sistem','Pembaruan RAS V2'),'activeNavItem'=>'','result'=>$result,'error'=>$error,'sessions'=>$sessions]);
    }
}
