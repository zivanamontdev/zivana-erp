<?php
/** Temporary Superadmin tool, disabled unless a dedicated ENV token is present. */
class RasDataSyncController extends Controller
{
    public function index(): void {$this->guard();$this->render();}
    public function run(): void
    {
        $this->guard();$result=null;$error=null;
        try {
            if(!hash_equals((string)RAS_DATA_SYNC_TOKEN,(string)$this->input('token','')))throw new DomainException('Token salah. Tidak ada perubahan.');
            $mode=(string)$this->input('mode','');if(!in_array($mode,['check','apply'],true))throw new DomainException('Mode tidak valid.');
            if($mode==='apply' && (string)$this->input('confirmation','')!=='SINKRONKAN DATA')throw new DomainException('Ketik SINKRONKAN DATA untuk menjalankan.');
            $f=$_FILES['workbook']??[];
            if(($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']))throw new DomainException('Unggah ulang file Excel .xlsx.');
            if($f['size']>5*1024*1024 || strtolower(pathinfo($f['name'],PATHINFO_EXTENSION))!=='xlsx')throw new DomainException('File wajib .xlsx, maksimal 5 MB.');
            if($mode==='apply'){ignore_user_abort(true);if(function_exists('set_time_limit'))@set_time_limit(0);}
            $fingerprint=(string)$this->input('fingerprint','');
            if($mode==='apply' && (!isset($_SESSION['ras_sync_preview']) || !hash_equals($_SESSION['ras_sync_preview'],$fingerprint)))throw new DomainException('Jalankan Periksa dahulu.');
            $result=RasWorkbookSyncJob::run(Database::getInstance(),$f['tmp_name'],$mode==='apply',$fingerprint,(int)$_SESSION['user_id'],(string)$this->input('transfer_confirmation','')==='1');
            if($mode==='check')$_SESSION['ras_sync_preview']=$result['fingerprint'];else {unset($_SESSION['ras_sync_preview']);error_log('RAS workbook sync completed by user '.(int)$_SESSION['user_id']);}
        }catch(Throwable $e){$error=$e->getMessage();unset($_SESSION['ras_sync_preview']);error_log('RAS workbook sync stopped by user '.(int)$_SESSION['user_id']);}
        $this->render($result,$error);
    }
    private function guard(): void
    {
        if(!defined('RAS_DATA_SYNC_TOKEN') || strlen((string)RAS_DATA_SYNC_TOKEN)<32)$this->missing();
        $this->middleware(AuthMiddleware::class);
        $q=Database::getInstance()->prepare('SELECT r.nama FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.is_active=1');$q->execute([(int)($_SESSION['user_id']??0)]);if($q->fetchColumn()!=='Superadmin')$this->missing();
    }
    private function missing(): never {http_response_code(404);require VIEW_PATH.'/errors/404.php';exit;}
    private function render(?array $result=null,?string $error=null): void
    {
        header('Cache-Control: no-store');header('X-Robots-Tag: noindex');
        $this->view('admin.ras-data-sync.index',['pageTitle'=>'Sinkronisasi Data RAS','breadcrumb'=>breadcrumb('Sistem','Sinkronisasi Data RAS'),'activeNavItem'=>'','result'=>$result,'error'=>$error]);
    }
}
