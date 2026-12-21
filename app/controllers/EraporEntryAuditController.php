<?php
/** Temporary read-only log access; independent from mutation maintenance and teacher API state. */
final class EraporEntryAuditController extends Controller
{
    public function index(): void {$this->guard();$this->render();}
    public function run(): void
    {
        $this->guard();$report=null;$error=null;$format='html';$sid='';
        try{
            foreach(['token','session_id','format']as$key)if(!is_string($this->input($key,'')))throw new DomainException('Format permintaan tidak valid.');
            $format=(string)$this->input('format','html');if(!in_array($format,['html','json'],true))throw new DomainException('Format laporan tidak valid.');
            if(!hash_equals(ERAPOR_ENTRY_AUDIT_TOKEN,(string)$this->input('token',''))){http_response_code(403);throw new DomainException('Token audit tidak sesuai.');}
            $sid=(string)$this->input('session_id','');if(!ctype_digit($sid)||filter_var($sid,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]])===false)throw new DomainException('ID sesi tidak valid.');
            $report=EraporEntryAudit::read(Database::getInstance(),(int)$sid,(int)$_SESSION['user_id']);
        }catch(Throwable $e){if(http_response_code()!==403)http_response_code(422);$error=$e instanceof DomainException?$e->getMessage():'Audit tidak dapat dibaca. Tidak ada data diubah.';error_log('eRapor entry audit: '.get_class($e));}
        if($format==='json'){
            header('Content-Type: application/json; charset=utf-8');echo json_encode($report?['ok'=>true,'report'=>$report]:['ok'=>false,'error'=>$error],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);return;
        }
        $this->render($report,$error,ctype_digit($sid)?$sid:'');
    }
    private function guard(): void
    {
        header('Cache-Control: private, no-store, max-age=0');header('X-Robots-Tag: noindex, nofollow');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');header('X-Content-Type-Options: nosniff');
        if(!defined('ERAPOR_ENTRY_AUDIT_TOKEN')||strlen(ERAPOR_ENTRY_AUDIT_TOKEN)<32)$this->missing();
        $this->middleware(AuthMiddleware::class);$q=Database::getInstance()->prepare("SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.is_active=1 AND r.nama='Superadmin'");$q->execute([(int)($_SESSION['user_id']??0)]);if(!$q->fetchColumn())$this->missing();
    }
    private function missing(): never {http_response_code(404);require VIEW_PATH.'/errors/404.php';exit;}
    private function render(?array $report=null,?string $error=null,string $sid=''): void
    {
        $this->view('admin.erapor-entry-audit.index',['pageTitle'=>'Audit Isian RAS','breadcrumb'=>breadcrumb('Sistem','Audit Isian RAS'),'activeNavItem'=>'','report'=>$report,'error'=>$error,'sid'=>$sid]);
    }
}
