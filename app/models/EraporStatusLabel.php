<?php

/** Satu sumber label status sesi untuk guru (dashboard + halaman sesi) dan ringkasan Superadmin, agar tidak saling bertentangan.
 * MENUNGGU_TTD mencakup dua keadaan: tahap persetujuan masih berjalan, atau semua tahap sudah disetujui tetapi Kepala Sekolah
 * belum menerbitkan (status baru menjadi SELESAI saat diterbitkan).
 */
final class EraporStatusLabel
{
    public const READY = 'Disetujui · Menunggu Terbit';

    /** @return array{0:string,1:string} [label, tone] tone: brand|pending|success */
    public static function teacher(string $status,int $approved,int $total): array
    {
        return match ($status) {
            'BELUM_DIISI' => ['Belum diisi','brand'],
            'TELAH_DIISI' => ['Telah diisi','brand'],
            'MENUNGGU_TTD' => self::waiting($approved,$total),
            'SELESAI' => ['Rapor telah terbit','success'],
            default => ['Perlu pemeriksaan','pending'],
        };
    }

    /** @return array{0:string,1:string} */
    public static function waiting(int $approved,int $total): array
    {
        if ($total>0 && $approved>=$total) return [self::READY,'success'];
        return ['Menunggu Persetujuan'.($total>0?' ('.max(0,$approved).'/'.$total.')':''),'pending'];
    }
}
