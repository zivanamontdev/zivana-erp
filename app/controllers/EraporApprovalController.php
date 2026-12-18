<?php

/** HTTP surface for the opt-in, assignment-scoped eRapor approval flow. */
final class EraporApprovalController extends Controller
{
    public function index(): void
    {
        if (!$this->enabled()) return;
        $this->middleware(AuthMiddleware::class);
        $this->middleware(RoleMiddleware::class, 'eRapor', 'Persetujuan', 'lihat');

        $actorId = (int) $_SESSION['user_id'];
        $monitor = EraporApprovalAccess::monitor($actorId);
        $done = (string) $this->input('status', '') === 'selesai';
        $inbox = EraporApprovalInbox::read(Database::getInstance(), $actorId, $monitor, $done);
        $this->view('admin.erapor-approval.index', [
            'pageTitle' => 'Antrean Persetujuan',
            'breadcrumb' => breadcrumb(['Persetujuan eRapor', '/erapor/persetujuan'], 'Antrean'),
            'activeNavItem' => 'erapor-approval',
            'tasks' => $inbox['tasks'],
            'done' => $done,
            'monitor' => $monitor,
            'ppiAvailable' => EraporPpiWorkflow::available(Database::getInstance()),
            'notice' => $this->takeNotice(),
        ]);
    }

    public function review(string $sessionId, string $approvalId): void
    {
        if (!$this->enabled()) return;
        $this->middleware(AuthMiddleware::class);
        $this->middleware(RoleMiddleware::class, 'eRapor', 'Persetujuan', 'lihat');
        if (!$this->validId($sessionId) || !$this->validId($approvalId)) {
            $this->notFound();
            return;
        }

        try {
            $monitor = EraporApprovalAccess::monitor((int) $_SESSION['user_id']);
            $review = EraporApprovalReview::read(Database::getInstance(), (int) $sessionId, (int) $approvalId, (int) $_SESSION['user_id'], $monitor);
        } catch (DomainException $exception) {
            // Assigned-user and document-scope failures must not disclose whether another task exists.
            $this->notFound();
            return;
        }

        $canApprove = (new RoleMiddleware())->check('eRapor', 'Persetujuan', 'edit');
        $canApprove = $canApprove && $review['can_approve'];
        // Terbitkan: Kepala Sekolah, setelah seluruh persetujuan tercatat dan rapor belum terbit.
        $canPublish = !$monitor && (new RoleMiddleware())->check('eRapor', 'Persetujuan', 'edit')
            && empty($review['archived']) && empty($review['revision']) && $review['approval']['kode'] === 'KEPALA_SEKOLAH' && $review['all_approved'] && $review['session']['status'] === 'MENUNGGU_TTD';
        $this->view('admin.erapor-approval.review', [
            'pageTitle' => 'Tinjau Persetujuan',
            'breadcrumb' => breadcrumb(['Persetujuan eRapor', '/erapor/persetujuan'], 'Tinjau'),
            'activeNavItem' => 'erapor-approval',
            'review' => $review,
            'canApprove' => $canApprove,
            'canPublish' => $canPublish,
            // PDF memuat seluruh paket: hanya penyetuju bercakupan SEMUA (Kepala Sekolah) atau Superadmin.
            'canPdf' => EraporPdfAccess::canView(Database::getInstance(), (int) $sessionId, (int) $_SESSION['user_id'])
                || EraporPdfAccess::scopedDocumentIds(Database::getInstance(), (int) $sessionId, (int) $_SESSION['user_id']) !== [],
            'notice' => $this->takeNotice(),
        ]);
    }

    public function approve(string $sessionId, string $approvalId): void
    {
        if (!$this->enabled()) return;
        $this->middleware(AuthMiddleware::class);
        $this->middleware(RoleMiddleware::class, 'eRapor', 'Persetujuan', 'edit');
        if (!$this->validId($sessionId) || !$this->validId($approvalId)) {
            $this->notFound();
            return;
        }

        try {
            $includePpi=null;
            if ($this->input('ppi_choice_present')==='1') {
                $value=$this->input('include_ppi','0');
                if (!in_array($value,['0','1'],true)) throw new DomainException('Pilihan PPI tidak valid.');
                $includePpi=$value==='1';
            }
            $result = EraporApprove::approve(Database::getInstance(), (int) $sessionId, (int) $approvalId, (int) $_SESSION['user_id'], $includePpi);
            $_SESSION['erapor_approval_notice'] = [
                'type' => 'success',
                'message' => $result['all_approved']
                    ? 'Seluruh persetujuan tercatat dan paket PDF privat telah disiapkan. Rapor masih menunggu pengiriman, jadi belum berstatus Selesai.'
                    : 'Persetujuan Anda berhasil dicatat.',
            ];
        } catch (DomainException $exception) {
            $_SESSION['erapor_approval_notice'] = [
                'type' => 'error',
                'message' => 'Persetujuan tidak dapat diproses. Periksa urutan, penugasan, dan status rapor.',
            ];
        } catch (Throwable $exception) {
            error_log('eRapor approval/publication preparation failed: '.$exception->getMessage());
            $_SESSION['erapor_approval_notice'] = [
                'type' => 'error',
                'message' => 'Persetujuan dan persiapan PDF gagal. Tidak ada perubahan yang disimpan; coba kembali atau hubungi administrator.',
            ];
        }

        $this->redirect('/erapor/persetujuan/' . (int) $sessionId . '/' . (int) $approvalId);
    }

    public function publish(string $sessionId, string $approvalId): void
    {
        if (!$this->enabled()) return;
        $this->middleware(AuthMiddleware::class);
        $this->middleware(RoleMiddleware::class, 'eRapor', 'Persetujuan', 'edit');
        if (!$this->validId($sessionId) || !$this->validId($approvalId)) {
            $this->notFound();
            return;
        }
        try {
            EraporDistribution::publish(Database::getInstance(), (int) $sessionId, (int) $approvalId, (int) $_SESSION['user_id']);
            $_SESSION['erapor_approval_notice'] = ['type' => 'success', 'message' => 'Rapor diterbitkan. Guru PIC kini dapat membagikan tautan unduh kepada orang tua.'];
        } catch (DomainException $exception) {
            $_SESSION['erapor_approval_notice'] = ['type' => 'error', 'message' => $exception->getMessage()];
        } catch (Throwable $exception) {
            error_log('eRapor publish failed: ' . $exception->getMessage());
            $_SESSION['erapor_approval_notice'] = ['type' => 'error', 'message' => 'Rapor gagal diterbitkan (unggah atau penyimpanan gagal). Tidak ada perubahan; coba lagi.'];
        }
        $this->redirect('/erapor/persetujuan/' . (int) $sessionId . '/' . (int) $approvalId);
    }

    private function enabled(): bool
    {
        if (defined('ERAPOR_API_ENABLED') && ERAPOR_API_ENABLED) return true;
        $this->notFound();
        return false;
    }

    private function validId(string $id): bool
    {
        return preg_match('/^[1-9][0-9]*$/D', $id) === 1 && filter_var($id, FILTER_VALIDATE_INT) !== false;
    }

    private function takeNotice(): ?array
    {
        $notice = $_SESSION['erapor_approval_notice'] ?? null;
        unset($_SESSION['erapor_approval_notice']);
        return is_array($notice) && isset($notice['type'], $notice['message']) ? $notice : null;
    }

    private function notFound(): void
    {
        http_response_code(404);
        require VIEW_PATH . '/errors/404.php';
    }
}
