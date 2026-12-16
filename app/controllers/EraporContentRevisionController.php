<?php
class EraporContentRevisionController extends Controller
{
    public function main(string $sid,string $stage): void {$this->request((int)$sid,'MAIN',(int)$stage);}
    public function ppi(string $sid): void {$this->request((int)$sid,'PPI',null);}
    private function request(int $sid,string $kind,?int $stage): void
    {
        if(!defined('ERAPOR_API_ENABLED')||!ERAPOR_API_ENABLED){http_response_code(404);require VIEW_PATH.'/errors/404.php';return;}
        $this->middleware(AuthMiddleware::class);$this->middleware(RoleMiddleware::class,'eRapor','Persetujuan','edit');
        try{$ids=$this->input('documents',[]);$note=$this->input('note','');if(!is_string($note))throw new DomainException('Catatan revisi harus berupa teks.');if(!is_array($ids)||!array_is_list($ids)||count($ids)>6||array_filter($ids,fn($id)=>!is_string($id)||!ctype_digit($id)))throw new DomainException('Pilihan dokumen tidak valid.');EraporContentRevision::request(Database::getInstance(),$sid,(int)$_SESSION['user_id'],$kind,$stage,$ids,$note);flashToast('Permintaan revisi dikirim ke guru PIC.');}
        catch(DomainException $e){flashToast($e->getMessage(),'error');}
        catch(Throwable $e){error_log('Content revision request failed: '.get_class($e));flashToast('Permintaan gagal. Tidak ada perubahan disimpan.','error');}
        $this->redirect($kind==='PPI'?'/erapor/ppi/'.$sid:'/erapor/persetujuan/'.$sid.'/'.$stage);
    }
}
