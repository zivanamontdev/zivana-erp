<?php

/**
 * Pendaftaran route. $router disiapkan oleh public/index.php sebelum
 * file ini di-require. Lihat cookbook/architecture.md bagian 2.
 *
 * @var Router $router
 */

// --- Auth ---
$router->get('/', [AuthController::class, 'showLogin']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->get('/akses-terbatas', [AuthController::class, 'noAccess']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/logout', [AuthController::class, 'logout']);
$router->get('/lupa-kata-sandi', [AuthController::class, 'showForgotPassword']);
$router->post('/lupa-kata-sandi', [AuthController::class, 'sendResetLink']);
$router->get('/reset-kata-sandi/{token}', [AuthController::class, 'showResetForm']);
$router->post('/reset-kata-sandi/{token}', [AuthController::class, 'resetPassword']);

// --- Sistem / RBAC ---
$router->get('/rbac', [RbacController::class, 'index']);
$router->post('/rbac', [RbacController::class, 'update']);

// --- Sekolah ---
$router->get('/sekolah', [SekolahController::class, 'index']);
$router->post('/sekolah', [SekolahController::class, 'update']);
$router->post('/sekolah/tahun-ajaran', [SekolahController::class, 'updateTahunAjaran']);

// --- Human Capital: Jabatan ---
$router->get('/jabatan', [JabatanController::class, 'index']);
$router->post('/jabatan', [JabatanController::class, 'store']);
$router->post('/jabatan/{id}', [JabatanController::class, 'update']);
$router->post('/jabatan/{id}/hapus', [JabatanController::class, 'destroy']);
$router->post('/jabatan/{id}/nonaktifkan', [JabatanController::class, 'deactivate']);
$router->post('/jabatan/{id}/aktifkan', [JabatanController::class, 'activate']);

// --- Human Capital: Daftar Karyawan ---
$router->get('/karyawan', [KaryawanController::class, 'index']);
$router->post('/karyawan', [KaryawanController::class, 'store']);
$router->post('/karyawan/{id}', [KaryawanController::class, 'update']);
$router->post('/karyawan/{id}/kata-sandi', [KaryawanController::class, 'updatePassword']);
$router->post('/karyawan/{id}/hapus', [KaryawanController::class, 'destroy']);
$router->post('/karyawan/{id}/nonaktifkan', [KaryawanController::class, 'deactivate']);
$router->post('/karyawan/{id}/aktifkan', [KaryawanController::class, 'activate']);

// --- Murid: Manajemen Kelas ---
$router->get('/kelas', [KelasController::class, 'index']);
$router->post('/kelas', [KelasController::class, 'store']);
$router->get('/kelas/{id}', [KelasController::class, 'show']);
$router->post('/kelas/{id}', [KelasController::class, 'update']);
$router->post('/kelas/{id}/hapus', [KelasController::class, 'destroy']);
$router->post('/kelas/{id}/guru-murid', [KelasController::class, 'saveGuruMurid']);
$router->post('/kelas/{id}/guru/{guruId}/hapus', [KelasController::class, 'removeGuru']);

// --- Murid: Manajemen Murid ---
// Urutan penting: /murid/tambah harus terdaftar SEBELUM /murid/{id}
// supaya tidak ke-tangkap sebagai {id}="tambah" oleh Router.
$router->get('/murid', [MuridController::class, 'index']);
$router->get('/murid/tambah', [MuridController::class, 'create']);
$router->post('/murid', [MuridController::class, 'store']);
$router->get('/murid/{id}/ubah', [MuridController::class, 'edit']);
$router->post('/murid/{id}', [MuridController::class, 'update']);
$router->get('/murid/{id}', [MuridController::class, 'show']);

// --- Human Capital: Manajemen Guru ---
$router->get('/manajemen-guru', [ManajemenGuruController::class, 'index']);
$router->post('/manajemen-guru/{guruId}/murid', [ManajemenGuruController::class, 'saveMurid']);

// --- Sekolah: Kurikulum > Periode Penilaian ---
$router->get('/kurikulum/periode-penilaian', [PeriodePenilaianController::class, 'index']);
$router->post('/kurikulum/periode-penilaian', [PeriodePenilaianController::class, 'store']);
$router->post('/kurikulum/periode-penilaian/{id}', [PeriodePenilaianController::class, 'update']);
$router->post('/kurikulum/periode-penilaian/{id}/hapus', [PeriodePenilaianController::class, 'destroy']);

// --- Sekolah: Kurikulum > Manajemen Template ---
$router->get('/kurikulum/manajemen-template', [TemplateRaporController::class, 'index']);
$router->get('/kurikulum/manajemen-template/pratinjau/{semester}', [TemplateRaporController::class, 'previewSemester']);
$router->get('/kurikulum/manajemen-template/erapor/{jenis}', [TemplateRaporController::class, 'eraporPreview']);
$router->get('/kurikulum/manajemen-template/erapor/{jenis}/pdf', [TemplateRaporController::class, 'eraporPdf']);
$router->get('/kurikulum/manajemen-template/{id}', [TemplateRaporController::class, 'show']);
$router->get('/kurikulum/manajemen-template/{id}/pdf', [TemplateRaporController::class, 'downloadPdf']);

// --- Murid: Rapor Murid (Admin) ---
$router->get('/rapor-murid', [RaporMuridController::class, 'index']);
$router->post('/rapor-murid/{id}/setujui', [RaporMuridController::class, 'approve']);
$router->get('/rapor-murid/{id}/pdf', [RaporMuridController::class, 'downloadPdf']);
$router->get('/rapor-murid/{id}', [RaporMuridController::class, 'show']);

// --- eRapor: explicit multi-stage approval (opt-in; never mixed with legacy rapor IDs) ---
$router->get('/erapor/persetujuan', [EraporApprovalController::class, 'index']);
$router->get('/erapor/persetujuan/{sessionId}/{approvalId}', [EraporApprovalController::class, 'review']);
$router->post('/erapor/persetujuan/{sessionId}/{approvalId}/revisi', [EraporContentRevisionController::class, 'main']);
$router->post('/erapor/persetujuan/{sessionId}/{approvalId}/setujui', [EraporApprovalController::class, 'approve']);
$router->post('/erapor/persetujuan/{sessionId}/{approvalId}/terbitkan', [EraporApprovalController::class, 'publish']);
// Link unduh rapor untuk orang tua (publik, bertoken): diteruskan ke URL R2 private bertanda tangan.
$router->get('/rapor/unduh/{token}', [EraporDownloadController::class, 'show']);
$router->get('/erapor/persetujuan/penugasan', [EraporApprovalSetupController::class, 'index']);
$router->post('/erapor/persetujuan/penugasan', [EraporApprovalSetupController::class, 'update']);
$router->get('/erapor/profil-penandatangan', [EraporSignerProfileController::class, 'index']);
$router->post('/erapor/profil-penandatangan', [EraporSignerProfileController::class, 'update']);
$router->post('/erapor/profil-penandatangan/cabut', [EraporSignerProfileController::class, 'revoke']);
$router->get('/erapor/profil-penandatangan/tanda-tangan', [EraporSignerProfileController::class, 'signature']);
// PDF paket per sesi: artefak resmi bila sudah disetujui, draf bila belum (EraporPdfAccess).
$router->get('/erapor/sesi/{id}/pdf', [EraporPdfController::class, 'show']);
$router->get('/erapor/ppi', [EraporPpiController::class, 'index']);
$router->get('/erapor/ppi/{id}', [EraporPpiController::class, 'review']);
$router->get('/erapor/ppi/{id}/pdf', [EraporPpiController::class, 'pdf']);
$router->post('/erapor/ppi/{id}/revisi', [EraporContentRevisionController::class, 'ppi']);
$router->post('/erapor/ppi/{id}/setujui/{stage}', [EraporPpiController::class, 'approve']);
$router->post('/erapor/ppi/{id}/terbitkan', [EraporPpiController::class, 'publish']);
$router->post('/portal-guru/sesi/{id}/ppi/bagikan', [EraporPpiController::class, 'share']);
$router->get('/rapor/ppi/unduh/{token}', [EraporDownloadController::class, 'ppi']);
// Migrasi skema pilot via browser (hosting tanpa SSH). 404 kecuali ERAPOR_MIGRATION_TOKEN diisi di .env.
$router->get('/sistem/revisi-pdf', [EraporPdfRevisionController::class, 'index']);
$router->post('/sistem/revisi-pdf', [EraporPdfRevisionController::class, 'run']);
$router->get('/sistem/revisi-pdf/{id}/{kind}/pdf', [EraporPdfRevisionController::class, 'pdf']);
$router->get('/sistem/diagnosis-pdf', [EraporPdfDiagnosticController::class, 'index']);
$router->post('/sistem/diagnosis-pdf', [EraporPdfDiagnosticController::class, 'run']);
$router->post('/sistem/diagnosis-pdf/unduh', [EraporPdfDiagnosticController::class, 'download']);
$router->get('/sistem/migrasi-erapor', [EraporMigrationController::class, 'index']);
$router->post('/sistem/migrasi-erapor', [EraporMigrationController::class, 'run']);
// Kosongkan data operasional + seed uji coba. 404 kecuali DATA_RESET_TOKEN diisi di .env.
$router->get('/sistem/ras-v2', [EraporRasV2Controller::class, 'index']);
$router->post('/sistem/ras-v2', [EraporRasV2Controller::class, 'run']);
// Temporary read-only entry-log audit; independent token, never a reset/apply endpoint.
$router->get('/sistem/audit-isian-erapor', [EraporEntryAuditController::class, 'index']);
$router->post('/sistem/audit-isian-erapor', [EraporEntryAuditController::class, 'run']);
$router->get('/sistem/rapor-opsional', [EraporOptionalScopeController::class, 'index']);
$router->post('/sistem/rapor-opsional', [EraporOptionalScopeController::class, 'run']);
$router->get('/sistem/sinkronisasi-ras', [RasDataSyncController::class, 'index']);
$router->post('/sistem/sinkronisasi-ras', [RasDataSyncController::class, 'run']);
$router->get('/sistem/reset-data', [DataResetController::class, 'index']);
$router->post('/sistem/reset-data', [DataResetController::class, 'run']);

// --- Portal Guru ---
// New session IDs are NOT legacy rapor IDs. Disabled by default in config.
$router->get('/api/erapor/sesi/{id}', [EraporTeacherApiController::class, 'show']);
$router->post('/api/erapor/sesi/{id}/dokumen/{documentId}/simpan', [EraporTeacherApiController::class, 'save']);
$router->post('/api/erapor/sesi/{id}/konfirmasi-isi', [EraporTeacherApiController::class, 'confirmFilled']);
$router->post('/api/erapor/sesi/{id}/revisi/kirim', [EraporTeacherApiController::class, 'resubmitRevision']);
$router->post('/api/erapor/sesi/{id}/draft', [EraporTeacherApiController::class, 'saveDraft']);
$router->post('/api/erapor/sesi/{id}/ppi-pilihan', [EraporTeacherApiController::class, 'choosePpi']);
$router->post('/api/erapor/sesi/{id}/ppi/ajukan', [EraporTeacherApiController::class, 'submitPpi']);
$router->post('/api/erapor/sesi/{id}/konfirmasi-penerimaan', [EraporTeacherApiController::class, 'confirmReception']);
$router->post('/portal-guru/sesi/siapkan', [PortalGuruController::class, 'prepareEraporSession']);
$router->get('/portal-guru/sesi/{id}', [PortalGuruController::class, 'showEraporSession']);
$router->post('/portal-guru/sesi/{id}/bagikan', [PortalGuruController::class, 'shareEraporSession']);
$router->get('/portal-guru/dashboard', [PortalGuruController::class, 'dashboard']);
$router->get('/portal-guru/profil', [ProfileController::class, 'index']);
$router->post('/portal-guru/profil', [ProfileController::class, 'update']);
$router->get('/portal-guru/murid', [PortalGuruController::class, 'daftarMurid']);
$router->get('/portal-guru/murid/{id}', [PortalGuruController::class, 'showMurid']);
$router->get('/portal-guru/rapor/{id}/pdf', [PengisianRaporController::class, 'downloadPdf']);
$router->get('/portal-guru/rapor/{id}', [PengisianRaporController::class, 'show']);
$router->post('/portal-guru/rapor/{id}/simpan', [PengisianRaporController::class, 'simpan']);
$router->post('/portal-guru/rapor/{id}/arsipkan', [PengisianRaporController::class, 'arsipkan']);
$router->post('/portal-guru/rapor/{id}/selesaikan', [PengisianRaporController::class, 'selesaikan']);
$router->get('/portal-guru/rapor/{id}/pratinjau', [PengisianRaporController::class, 'pratinjau']);
