<?php
class EraporOptionalScopeController extends Controller
{
    public function index(): void {$this->guard();$this->render();}
    public function run(): void
    {
        $this->guard();$result=null;$error=null;
        try{
            if(!hash_equals(ERAPOR_OPTIONAL_SCOPE_TOKEN,(string)$this->input('token','')))throw new DomainException('Token salah.');
            $mode=(string)$this->input('mode','');if(!in_array($mode,['check','apply'],true))throw new DomainException('Mode tidak valid.');
            $fingerprint=(string)$this->input('fingerprint','');
            if($mode==='apply' && ((string)$this->input('confirmation','')!=='PERBAIKI CAKUPAN' || !hash_equals((string)($_SESSION['optional_scope_preview']??''),$fingerprint) || $fingerprint===''))throw new DomainException('Periksa dahulu dan ketik PERBAIKI CAKUPAN.');
            $result=EraporOptionalScopeRepair::run(Database::getInstance(),(int)$this->input('session_id',0),(int)$_SESSION['user_id'],$mode==='apply',$fingerprint);
            if($mode==='check')$_SESSION['optional_scope_preview']=$result['fingerprint'];else unset($_SESSION['optional_scope_preview']);
        }catch(Throwable $e){$error=$e->getMessage();unset($_SESSION['optional_scope_preview']);}
        $this->render($result,$error);
    }
    private function guard(): void
    {
        if(!defined('ERAPOR_OPTIONAL_SCOPE_TOKEN') || strlen(ERAPOR_OPTIONAL_SCOPE_TOKEN)<32)$this->missing();
        $this->middleware(AuthMiddleware::class);$q=Database::getInstance()->prepare("SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.is_active=1 AND r.nama='Superadmin'");$q->execute([(int)($_SESSION['user_id']??0)]);if(!$q->fetchColumn())$this->missing();
    }
    private function missing(): never {http_response_code(404);require VIEW_PATH.'/errors/404.php';exit;}
    private function render(?array $result=null,?string $error=null): void {header('Cache-Control: no-store');header('X-Robots-Tag: noindex');$this->view('admin.erapor-optional-scope.index',['pageTitle'=>'Rekonsiliasi Rapor Opsional','breadcrumb'=>breadcrumb('Sistem','Rekonsiliasi Rapor Opsional'),'activeNavItem'=>'','result'=>$result,'error'=>$error]);}
}
