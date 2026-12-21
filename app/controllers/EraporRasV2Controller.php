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
            $policy=EraporRasReplacementPolicy::operation($mode);
            if(!in_array($action,['check','apply'],true)||$sid<1||$reason===''||mb_strlen($reason)>5000)throw new DomainException('Sesi, mode, dan alasan wajib diisi.');
            $db=Database::getInstance();if(!EraporSessionVersion::available($db))throw new DomainException('Jalankan migrasi versi sesi dan seed V2 lebih dahulu.');
            if($action==='apply'){
                $p=$_SESSION['ras_v2_preview']??null;unset($_SESSION['ras_v2_preview']);
                if(!$p || $p['actor']!==(int)$_SESSION['user_id'] || $p['sid']!==$sid || $p['mode']!==$mode || $p['reason']!==$reason || $p['expires']<time() || (string)$this->input('confirmation','')!=='BUAT VERSI RAS')throw new DomainException('Periksa ulang dan ketik BUAT VERSI RAS.');
                $result=EraporSessionVersion::replace($db,$sid,(int)$_SESSION['user_id'],$mode,$reason,$p['fingerprint']);$result['applied']=true;
            }else{
                $q=$db->prepare('SELECT s.*,m.nama_lengkap,m.status_kondisi AS master_kondisi,k.level_kelas,k.nama_kelas,p.nama AS periode_nama FROM erapor_sesi s JOIN murid m ON m.id=s.murid_id JOIN kelas k ON k.id=m.kelas_id JOIN periode_penilaian p ON p.id=s.periode_id WHERE s.id=?');$q->execute([$sid]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new DomainException('Sesi tidak ditemukan.');EraporSessionVersion::assertCurrent($db,$sid);
                EraporRasReplacementPolicy::assertContext($policy,$row,$row['level_kelas'],$row['master_kondisi']);
                if(!empty($policy['reset_auxiliary']))EraporRasReplacementPolicy::assertAuxiliaryDraftEvidence($db,$sid);
                if(!empty($policy['regular']))EraporRasReplacementPolicy::assertRegularPpiEmpty($db,$sid);
                elseif($policy['separate'])EraporRasReplacementPolicy::assertSeparateDraft($db,$sid);
                EraporContentRevision::assertNoActive($db,$sid);
                $form=EraporTeacherForm::read($db,$sid,(int)$row['guru_user_id']);
                if(empty($policy['reset_auxiliary'])&&($policy['mode']==='RESET_RAS'||$row['status']==='MENUNGGU_TTD'))foreach($form['completion']['documents'] as $progress)if($progress['jenis']!=='RAS' && $progress['required']>0 && $progress['filled']!==$progress['required'])throw new DomainException('Dokumen wajib selain RAS belum lengkap; reset RAS saja akan menguncinya. Selesaikan/rekonsiliasi dahulu.');
                $ras=array_values(array_filter($form['documents'],fn($d)=>$d['jenis_dokumen']==='RAS'));if(count($ras)!==1||$ras[0]['kode']!==$policy['source'])throw new DomainException('Rubrik sumber tidak sesuai operasi eksplisit.');$ras=$ras[0];$values=[];foreach($ras['form']['definitions']['items'] as $i)$values[$i['kode']]=$ras['form']['values']['nilai:'.$i['id']]??null;
                $oldSeed=EraporRasReplacementPolicy::seed($policy['source']);$newSeed=EraporRasReplacementPolicy::seed($policy['target']);EraporRtsSeed::assertUnchanged($db,$oldSeed);EraporRtsSeed::assertUnchanged($db,$newSeed);
                $plan=EraporRasReplacementPolicy::plan($mode,$values);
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
        if(EraporSessionVersion::available($db))$sessions=$db->query("SELECT s.id,s.status,s.ppi_terpisah,m.nama_lengkap,k.level_kelas,k.nama_kelas,p.nama AS periode FROM erapor_sesi s JOIN murid m ON m.id=s.murid_id JOIN kelas k ON k.id=m.kelas_id AND k.id=s.kelas_id JOIN periode_penilaian p ON p.id=s.periode_id JOIN erapor_sesi_dokumen sd ON sd.sesi_id=s.id JOIN erapor_dokumen d ON d.id=sd.dokumen_id JOIN erapor_rubrik r ON r.id=d.rubrik_id WHERE r.kode='RAS_MONTESSORI_V1' AND k.level_kelas IN ('Ranting','Pucuk') AND s.diarsipkan_pada IS NULL AND s.semester='GANJIL' AND s.jenis='AKHIR' ORDER BY p.awal_periode DESC,m.nama_lengkap LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);
        $this->view('admin.erapor-ras-v2.index',['pageTitle'=>'Perbaikan Rubrik / Versi RAS','breadcrumb'=>breadcrumb('Sistem','Perbaikan Versi RAS'),'activeNavItem'=>'','result'=>$result,'error'=>$error,'sessions'=>$sessions]);
    }
}
