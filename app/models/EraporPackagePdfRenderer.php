<?php

/** Deterministic, offline renderer for a frozen eRapor package snapshot. */
final class EraporPackagePdfRenderer
{
    private const VERSION = 'erapor-print-v13';
    /** Margin atas halaman (16mm) dalam pt; blok tanda tangan yang mulai di sini berarti pindah halaman. */
    private const PAGE_TOP_PT = 45.35;

    private static int $signatureSeq = 0;
    /** @var array<string,bool> blok tanda tangan yang pindah halaman sehingga perlu kop identitas rapor */
    private static array $signatureHeaders = [];

    public static function render(array $package): string
    {
        return self::renderArtifact($package)['bytes'];
    }

    /** Render once and expose only non-sensitive PDF metadata for the publication manifest. */
    public static function renderArtifact(array $package,?callable $observe=null): array
    {
        if ($observe) $observe('render_validation');
        if (!class_exists(\Dompdf\Dompdf::class)) throw new RuntimeException('Dompdf belum tersedia.');
        $types=array_column($package['documents'] ?? [],'jenis_dokumen');
        $expected=[($package['period']['jenis'] ?? '')==='AKHIR'?'RAS':'RTS','AGAMA','UMMI','BING'];
        if (($package['student']['status_kondisi'] ?? '')==='ABK' && empty($package['exclude_ppi'])) $expected[]='PPI';
        if (!empty($package['standalone_ppi'])) {
            if (($package['student']['status_kondisi'] ?? '')!=='ABK') throw new DomainException('PPI hanya tersedia untuk ABK.');
            $expected=['PPI'];
        }
        // Template Manajemen Template dan pratinjau koordinator (cakupan terbatas) boleh berisi sebagian rubrik;
        // paket rapor murid wajib lengkap sesuai kondisi.
        $valid=!empty($package['template']) || !empty($package['scoped']) ? ($types!==[] && array_values(array_intersect($expected,$types))===$types) : $types===$expected;
        if (!$valid) throw new DomainException('Susunan paket atau rubrik PDF belum lengkap.');
        if (!in_array($package['period']['jenis'] ?? '',['TENGAH','AKHIR'],true)) throw new DomainException('Jenis periode PDF tidak dikenal.');

        // Lintasan 1 tanpa kop di blok tanda tangan; blok yang ternyata mulai di halaman baru
        // dirender ulang (lintasan 2) dengan kop identitas rapor agar halaman itu tetap beridentitas.
        self::$signatureHeaders=[];
        $moved=[];
        [$pdf,$html]=self::renderPdf($package,$moved,$observe);
        if ($moved) {
            self::$signatureHeaders=array_fill_keys($moved,true);
            $secondPass=null;
            [$pdf,$html]=self::renderPdf($package,$secondPass,$observe);
        }
        if ($observe) $observe('render_output');
        $bytes=$pdf->output();
        if (!is_string($bytes) || !str_starts_with($bytes,'%PDF-') || strlen($bytes)>33554432) {
            throw new RuntimeException('PDF paket kosong atau melebihi batas 32 MB.');
        }
        $pages=(int)$pdf->getCanvas()->get_page_count();
        if ($pages<1 || $pages>80) throw new RuntimeException('Jumlah halaman PDF berada di luar batas yang diperiksa.');
        return ['bytes'=>$bytes,'pages'=>$pages];
    }

    /** @param array<int,string>|null $moved diisi id blok tanda tangan yang mulai di puncak halaman */
    private static function renderPdf(array $package,?array &$moved=null,?callable $observe=null): array
    {
        if ($observe) $observe('render_html');
        self::$signatureSeq=0;
        $body='';
        foreach ($package['documents'] as $document) {
            // Ummi dan Bahasa Inggris opsional: tidak dicetak bila tidak ada isian sama sekali (template tetap dicetak).
            if (empty($package['template']) && in_array($document['jenis_dokumen'],['UMMI','BING'],true) && !self::hasEntries($document)) continue;
            $body.='<section class="report report-'.strtolower(e($document['jenis_dokumen'])).'">';
            // Penanda awal/akhir RAS: footer "Laporan Perkembangan Akhir Semester" hanya dicetak pada halaman RAS.
            if ($document['jenis_dokumen']==='RAS') $body.='<div id="ras-start" class="page-marker"></div>';
            $body.=match ($document['jenis_dokumen']) {
                'RTS'=>self::rts($package,$document),
                'RAS'=>self::ras($package,$document),
                'AGAMA'=>self::agama($package,$document),
                'UMMI'=>self::ummi($package,$document),
                'BING'=>self::bing($package,$document),
                'PPI'=>self::ppi($package,$document),
                default=>throw new DomainException('Renderer PDF belum mendukung jenis dokumen ini.'),
            };
            if ($document['jenis_dokumen']==='RAS') $body.='<div id="ras-end" class="page-marker"></div>';
            $body.='</section>';
        }
        // Unfinalized drafts print cleanly. A finalized session gets a background logo, even while awaiting approval.
        $html='<!doctype html><html lang="id"><head><meta charset="UTF-8"><style>'.self::css().'</style></head><body>'.$body.'</body></html>';
        if ($observe) $observe('render_fonts');
        $pdf=new \Dompdf\Dompdf(EraporPrintFont::options());
        $callbacks=[]; $watermarkFile=null;
        try {
            if (self::watermarkEnabled($package)) {
                if ($observe) $observe('render_watermark');
                [$watermarkFile,$ratio]=self::watermarkFile($package['watermark']['data_uri'] ?? '',$pdf->getOptions()->getTempDir());
                // Canvas bypasses Dompdf's HTML image cache. Imagick must receive a local PNG,
                // not a PHP data: stream (hosting policies may reject inline image readers).
                $opacity=max(0.0,min(1.0,(float)($package['watermark']['opacity'] ?? .10)));
                $callbacks[]=['event'=>'begin_page_render','f'=>static function ($frame,$canvas) use ($watermarkFile,$ratio,$opacity,$observe): void {
                    $width=min($canvas->get_width()*.88,$canvas->get_height()*.78/$ratio);
                    $height=$width*$ratio;
                    $canvas->save();
                    try {
                        $canvas->set_opacity($opacity);
                        if ($observe) $observe('render_watermark_image');
                        $canvas->image($watermarkFile,($canvas->get_width()-$width)/2,($canvas->get_height()-$height)/2,$width,$height);
                    } finally { $canvas->restore(); }
                    if ($observe) $observe('render_layout');
                }];
            }
            $rasPages=[];
            $callbacks[]=['event'=>'begin_frame','f'=>static function ($frame) use (&$rasPages,$pdf): void {
                $node=$frame->get_node();
                if (!$node instanceof DOMElement) return;
                $id=$node->getAttribute('id');
                if ($id==='ras-start' || $id==='ras-end') $rasPages[$id]=$pdf->getCanvas()->get_page_number();
            }];
            if ($moved!==null) {
                $callbacks[]=['event'=>'begin_frame','f'=>static function ($frame) use (&$moved): void {
                    $node=$frame->get_node();
                    if (!$node instanceof DOMElement || !str_starts_with($node->getAttribute('id'),'sig-')) return;
                    if ((float)$frame->get_position('y')<=self::PAGE_TOP_PT+2) $moved[]=$node->getAttribute('id');
                }];
            }
            $pdf->setCallbacks($callbacks);
            if ($observe) $observe('render_layout');
            $pdf->loadHtml($html,'UTF-8'); $pdf->setPaper('A4','portrait'); $pdf->render();
            self::rasFooter($pdf,$package,$rasPages);
            if ($moved!==null) $moved=array_values(array_unique($moved));
            return [$pdf,$html];
        } finally {
            if ($watermarkFile!==null && is_file($watermarkFile)) @unlink($watermarkFile);
            // Dompdf clears these on success; also clear cached signature/logo files when a callback throws.
            if (!$pdf->getOptions()->getDebugKeepTemp()) \Dompdf\Image\Cache::clear();
        }
    }

    /** Footer "Laporan Perkembangan Akhir Semester Tahun Ajaran X-Y" pada halaman RAS saja (di margin bawah, tanpa mengubah tata letak). */
    private static function rasFooter(\Dompdf\Dompdf $pdf,array $package,array $pages): void
    {
        if (!isset($pages['ras-start'],$pages['ras-end'])) return;
        $first=(int)$pages['ras-start']; $last=(int)$pages['ras-end'];
        $text='Laporan Perkembangan Akhir Semester Tahun Ajaran '.str_replace('/','-',(string)($package['period']['tahun_label'] ?? ''));
        $metrics=$pdf->getFontMetrics();
        $font=$metrics->getFont('Quicksand','normal') ?: $metrics->getFont('Helvetica','normal');
        $color=[0.45,0.45,0.45]; $size=7;
        $pdf->getCanvas()->page_script(static function ($number,$count,$canvas,$fontMetrics) use ($first,$last,$text,$font,$size,$color): void {
            if ($number<$first || $number>$last) return;
            $width=$fontMetrics->getTextWidth($text,$font,$size);
            $canvas->text(($canvas->get_width()-$width)/2,$canvas->get_height()-28,$text,$font,$size,$color);
        });
    }

    /** Materialize only the validated snapshot PNG; never accept paths or remote URLs. Caller owns cleanup. */
    private static function watermarkFile(mixed $uri,string $tempDir): array
    {
        if (!is_string($uri) || !str_starts_with($uri,'data:image/png;base64,')) throw new DomainException('Logo watermark finalisasi tidak tersedia.');
        $bytes=base64_decode(substr($uri,22),true);
        $size=is_string($bytes) && str_starts_with($bytes,"\x89PNG\r\n\x1a\n")?@getimagesizefromstring($bytes):false;
        if (!$size || $size[0]<1 || $size[1]<1 || $size[2]!==IMAGETYPE_PNG) throw new DomainException('Gambar watermark tidak valid.');
        if (!is_dir($tempDir) || !is_writable($tempDir)) throw new RuntimeException('File sementara watermark tidak dapat dibuat.');
        $file=@tempnam($tempDir,'ewm_');
        if ($file===false) throw new RuntimeException('File sementara watermark tidak dapat dibuat.');
        register_shutdown_function(static function() use ($file): void { if (is_file($file)) @unlink($file); });
        try {
            @chmod($file,0600);
            if (file_put_contents($file,$bytes,LOCK_EX)!==strlen($bytes) || !is_readable($file)) throw new RuntimeException('File sementara watermark tidak dapat dibuat.');
            return [$file,$size[1]/$size[0]];
        } catch (Throwable $error) {
            @unlink($file); throw $error;
        }
    }

    public static function version(): string { return self::VERSION; }

    public static function watermarkEnabled(array $package): bool
    {
        return empty($package['template']) && in_array($package['session']['status'] ?? '', ['MENUNGGU_TTD','SELESAI'], true);
    }

    private static function rts(array $p,array $d): string
    {
        $f=$d['form']['definitions']; $vals=$d['period_values'] ?? [];
        $scale=[]; foreach ($f['scale'] ?? [] as $s) $scale[(int)$s['nilai']]=$s;
        $subByArea=[]; foreach ($f['subareas'] ?? [] as $s) $subByArea[(int)$s['area_id']][]=$s;
        $groups=[]; foreach ($f['groups'] ?? [] as $g) $groups[(int)$g['sub_area_id']][]=$g;
        $items=[]; foreach ($f['items'] ?? [] as $i) $items[(int)$i['sub_area_id']][]=$i;
        // Logo menaungi kedua kolom nilai (TS Ganjil + TS Genap) sehingga keduanya sama lebar dan kolom logo lebih lega.
        $html='<table class="report-table fixed-cols"><thead>'.'<tr class="col-sizer"><th style="width:37%"></th><th style="width:37%"></th><th style="width:13%"></th><th style="width:13%"></th></tr>'.self::tableIdentity($p,$d,4,2).'<tr><th>Tujuan</th><th>Aparatus/Media Pendukung</th><th>TS Ganjil</th><th>TS Genap</th></tr></thead><tbody>'
            .'<tr class="legend-row"><td colspan="4">'.self::legend($f['scale'] ?? []).'</td></tr>';
        foreach ($f['areas'] ?? [] as $area) {
            $html.='<tr class="section-row"><th colspan="4">'.e($area['nama']).'</th></tr>';
            foreach ($subByArea[(int)$area['id']] ?? [] as $sub) {
                if (!(bool)$sub['implisit']) $html.='<tr class="sub-row"><th colspan="4">'.e(trim(($sub['huruf'] ?? '').'. '.($sub['nama'] ?? ''))).'</th></tr>';
                foreach ($groups[(int)$sub['id']] ?? [] as $group) $html.='<tr class="group-row"><td>'.e($group['nama']).'</td><td></td><td></td><td></td></tr>';
                foreach ($items[(int)$sub['id']] ?? [] as $item) {
                    $g=$vals['TS_GANJIL']['nilai:'.$item['id']] ?? null; $e=$vals['TS_GENAP']['nilai:'.$item['id']] ?? null;
                    $html.='<tr><td>'.e($item['tujuan']).'</td><td>'.self::text($item['aparatus'] ?? '').'</td>';
                    // null = belum diisi (kosong); 0 = Belum Dikenalkan (tanda -), jangan tertukar lewat cast (int)null.
                    $html.='<td class="grade">'.self::symbol($g===null?null:($scale[(int)$g]['simbol'] ?? null)).'</td><td class="grade">'.self::symbol($e===null?null:($scale[(int)$e]['simbol'] ?? null)).'</td></tr>';
                }
            }
        }
        $html.='</tbody></table>';
        // Satu blok pengesahan: TS Genap baru disebut bila periodenya sudah ada; tanda tangan memakai periode terakhir.
        $periods=$d['signature_periods'] ?? [];
        $semesters=array_values(array_intersect(['GANJIL','GENAP'],array_keys($periods)));
        if ($semesters===[]) $semesters=[($p['period']['semester'] ?? 'GANJIL')==='GENAP'?'GENAP':'GANJIL'];
        $label=implode(' dan ',array_map(static fn($s)=>$s==='GANJIL'?'Ganjil':'Genap',$semesters));
        return $html.self::signatureBlock($p,$d,'Pengesahan Tengah Semester '.$label,$periods[end($semesters)] ?? null);
    }

    /** RAS: indikator di kiri, empat kolom tingkat (BD/MB/BSH/BSB) untuk tiap semester; tingkat ditandai centang. */
    private static function ras(array $p,array $d): string
    {
        $f=$d['form']['definitions']; $vals=$d['period_values'] ?? [];
        $subByArea=[]; foreach ($f['subareas'] ?? [] as $s) $subByArea[(int)$s['area_id']][]=$s;
        $items=[]; foreach ($f['items'] ?? [] as $i) $items[(int)$i['sub_area_id']][]=$i;
        $levels=[]; foreach ($f['scale'] ?? [] as $s) if ((int)$s['nilai']>=1) $levels[(int)$s['nilai']]=$s;
        ksort($levels);
        $semesters=['GANJIL'=>'AS_GANJIL','GENAP'=>'AS_GENAP'];
        // Satu kolom kompetensi lebar + 2x4 kolom tingkat; baris pengukur mengunci lebar (Dompdf mengabaikan colgroup).
        $html='<table class="report-table fixed-cols ras-table"><thead><tr class="col-sizer"><th style="width:52%"></th>'.str_repeat('<th style="width:6%"></th>',8).'</tr>'
            .self::tableIdentity($p,$d,9,3)
            .'<tr><th rowspan="2">Kompetensi</th><th colspan="4">Akhir Semester Ganjil</th><th colspan="4">Akhir Semester Genap</th></tr>'
            .'<tr>'.str_repeat(implode('',array_map(static fn($l)=>'<th class="ras-level">'.e($l['kode']).'</th>',$levels)),2).'</tr></thead><tbody>'
            .'<tr class="legend-row"><td colspan="9"><div class="ras-legend"><strong>Keterangan:</strong> '.implode(' &nbsp; ',array_map(static fn($l)=>e($l['kode']).' = '.e($l['label']),$levels)).' &nbsp; &mdash; = Belum Dikenalkan</div></td></tr>';
        foreach ($f['areas'] ?? [] as $area) {
            $html.='<tr class="section-row"><th colspan="9">'.e($area['nama']).'</th></tr>';
            foreach ($subByArea[(int)$area['id']] ?? [] as $sub) {
                if (!(bool)$sub['implisit']) $html.='<tr class="sub-row"><th colspan="9">'.e(trim(($sub['huruf'] ?? '').'. '.($sub['nama'] ?? ''))).'</th></tr>';
                foreach ($items[(int)$sub['id']] ?? [] as $item) {
                    $html.='<tr><td>'.e($item['tujuan']).'</td>';
                    foreach ($semesters as $semester=>$key) {
                        $v=$vals[$key]['nilai:'.$item['id']] ?? null;
                        if ($v===0) $html.='<td colspan="4" class="grade ras-none"><span class="skala-dash">&#8212;</span></td>'; // 0 = Belum Dikenalkan
                        else foreach ($levels as $grade=>$_) $html.='<td class="grade ras-mark">'.($v!==null && (int)$v===$grade?self::check():'').'</td>';
                    }
                    $html.='</tr>';
                }
            }
        }
        // Judul + narasi satu blok yang tidak terpotong halaman (judul tidak boleh tertinggal sendirian).
        $html.='</tbody></table><div class="ras-narratives"><h2>Perkembangan anak secara keseluruhan</h2>';
        $current=($p['period']['semester'] ?? 'GANJIL')==='GENAP'?'GENAP':'GANJIL';
        foreach ($semesters as $semester=>$key) {
            $text=trim((string)($vals[$key]['narasi'] ?? ''));
            if ($text==='' && $semester!==$current) continue; // Ganjil yang belum pernah diisi tidak dicetak.
            if ($text==='' && !empty($p['template'])) $text='{Narasi perkembangan anak}';
            $html.='<div class="ras-narrative"><strong>Akhir Semester '.($semester==='GANJIL'?'Ganjil':'Genap').':</strong><p class="narrative">'.self::text($text).'</p></div>';
        }
        $html.='</div>';
        $periods=$d['signature_periods'] ?? [];
        $present=array_values(array_intersect(['GANJIL','GENAP'],array_keys($periods)));
        if ($present===[]) $present=[$current];
        $label=implode(' dan ',array_map(static fn($s)=>$s==='GANJIL'?'Ganjil':'Genap',$present));
        return $html.self::signatureBlock($p,$d,'Pengesahan Akhir Semester '.$label,$periods[end($present)] ?? null);
    }

    private static function agama(array $p,array $d): string
    {
        $f=$d['form']['definitions']; $items=$d['all_items'] ?? [];
        $values=$d['period_values'] ?? []; $scopeNames=[]; $subs=[]; $names=$d['item_names'] ?? [];
        foreach ($f['scopes'] ?? [] as $s) $scopeNames[(int)$s['id']]=$s;
        foreach ($f['subscopes'] ?? [] as $s) $subs[(int)$s['id']]=$s;
        $printColumns=['-','TELADAN','TALQIN','TAHFIZH/D','TAHFIZH/J','TAHFIZH/M','TAFHIM','TADIB'];
        // Capaian Semester Genap hanya dicetak bila periode genap sudah berisi; kolom Akhir Semester hanya
        // bila Rapor Akhir Semester sudah berisi. Template mengikuti semester pratinjaunya.
        $filled=static function (array $keys) use ($values): bool {
            foreach ($keys as $key) foreach ((array)($values[$key] ?? []) as $k=>$v) if (str_starts_with((string)$k,'nilai:') && $v!==null && $v!=='') return true;
            return false;
        };
        $showGenap=!empty($p['template']) ? ($p['period']['semester'] ?? '')==='GENAP' : $filled(['TENGAH_GENAP','AKHIR_GENAP']);
        $showAkhir=empty($p['template']) && $filled(['AKHIR_GANJIL','AKHIR_GENAP']);
        $periodTypes=$showAkhir?['TENGAH','AKHIR']:['TENGAH'];
        $gradeCols=count($printColumns)*count($periodTypes); $allCols=$gradeCols+1;
        // Dompdf (table-layout:fixed) mengambil lebar kolom dari baris pertama dan mengabaikan colgroup;
        // baris pengukur tak terlihat ini mengunci lebar Ruang Lingkup dan kolom nilai (lebih lega tanpa Akhir Semester).
        $labelWidth=$showAkhir?30:37; $gradeWidth=(100-$labelWidth)/$gradeCols;
        $sizer='<tr class="col-sizer"><th style="width:'.$labelWidth.'%"></th>'.str_repeat('<th style="width:'.$gradeWidth.'%"></th>',$gradeCols).'</tr>';
        $stageRow='<th rowspan="2">-</th><th rowspan="2">TELADAN</th><th rowspan="2">TALQIN</th><th colspan="3">TAHFIZH</th><th rowspan="2">TAFHIM</th><th rowspan="2">TA\'DIB</th>';
        $html='<table class="report-table agama-table'.($showAkhir?'':' agama-wide').'"><thead>'.$sizer.self::tableIdentity($p,$d,$allCols,$showAkhir?4:3)
            .'<tr><th rowspan="3">Ruang Lingkup / Capaian</th><th colspan="8">TENGAH SEMESTER</th>'.($showAkhir?'<th colspan="8">AKHIR SEMESTER</th>':'').'</tr>'
            .'<tr class="agama-stage">'.str_repeat($stageRow,count($periodTypes)).'</tr>'
            .'<tr>'.str_repeat('<th>D</th><th>J</th><th>M</th>',count($periodTypes)).'</tr></thead><tbody>';
        $openScope=null; $openSub=null; $openSemester=null;
        foreach ($items as $item) {
            $semester=$item['semester'];
            if ($semester==='GENAP' && !$showGenap) continue;
            if ($openSemester!==$semester) {
                $html.='<tr class="section-row"><th colspan="'.$allCols.'">CAPAIAN SEMESTER '.($semester==='GANJIL'?'GANJIL':'GENAP').'</th></tr>';
                $openSemester=$semester; $openScope=null; $openSub=null;
            }
            $scopeId=(int)$item['lingkup_id']; $subId=(int)$item['sub_id'];
            if ($openScope!==$scopeId) {
                $scope=$scopeNames[$scopeId] ?? null;
                if ($scope) $html.='<tr class="section-row"><th colspan="'.$allCols.'">'.e($scope['nomor_romawi'].'. '.$scope['nama']).'</th></tr>';
                $openScope=$scopeId; $openSub=null;
            }
            if ($openSub!==$subId && isset($subs[$subId]) && !(bool)$subs[$subId]['implisit']) {
                $sub=$subs[$subId]; $html.='<tr class="sub-row"><th colspan="'.$allCols.'">'.e(trim(($sub['huruf'] ?? '').'. '.($sub['nama'] ?? ''))).'</th></tr>'; $openSub=$subId;
            }
            $label=($item['nomor'] ? $item['nomor'].'. ' : '').$item['teks'];
            // Seed Asmaul Husna menyimpan daftar nama di teks butir sekaligus di erapor_agama_item_nama; jangan dicetak dua kali.
            $joined=implode(', ',$names[(int)$item['id']] ?? []);
            if ($joined!=='' && trim((string)$item['teks'])!==$joined) $label.=' — '.$joined;
            $html.='<tr><td>'.e($label).'</td>';
            foreach ($periodTypes as $periodType) {
                $key=$periodType.'_'.$semester; $choice=$values[$key]['nilai:'.$item['id']] ?? null;
                foreach ($printColumns as $column) $html.='<td class="grade agama-grade">'.($choice===$column?self::check():'').'</td>';
            }
            $html.='</tr>';
        }
        // Narasi masuk tabel sebagai sub bagian: kolom judul + narasi yang menggabungkan 14 kolom penilaian.
        $narrative=(string)($d['narrative'] ?? '');
        if ($narrative==='' && !empty($p['template'])) $narrative='{Laporan Perkembangan Agama}';
        $html.='<tr class="sub-row"><th colspan="'.$allCols.'">Laporan Perkembangan Agama</th></tr>'
            .'<tr class="agama-narrative"><td><strong>Laporan Perkembangan Agama</strong></td><td colspan="'.$gradeCols.'" class="narrative">'.self::text($narrative).'</td></tr>';
        $html.='</tbody></table><h2>Pengertian Tahapan</h2><table class="report-table"><tbody>';
        foreach ($f['stages'] ?? [] as $stage) $html.='<tr><th>'.e($stage['label']).'</th><td>'.self::text($stage['definisi']).'</td></tr>';
        $html.='</tbody></table>';
        $html.=self::signatureBlock($p,$d,'Pengesahan Rapor Agama Islam',$d['signature_current'] ?? null);
        return $html;
    }

    private static function ummi(array $p,array $d): string
    {
        $f=$d['form']['definitions']; $items=$d['items'] ?? $f['items'] ?? []; $vals=$d['period_values'] ?? [];
        if (empty($d['show_pra_tk'])) $items=array_values(array_filter($items,static fn($item)=>empty($item['hanya_pra_tk'])));
        $html='<table class="report-table ummi-table fixed-cols"><thead>'.'<tr class="col-sizer"><th style="width:22%"></th><th style="width:42%"></th><th style="width:18%"></th><th style="width:18%"></th></tr>'.self::tableIdentity($p,$d,4,2)
            .'<tr><th rowspan="2">Jilid</th><th rowspan="2">Materi</th><th colspan="2">CAPAIAN SEMESTER '.e($p['period']['semester_label']).'</th></tr>'
            .'<tr><th>TENGAH SEMESTER</th><th>AKHIR SEMESTER</th></tr></thead><tbody>';
        $scale=[]; foreach ($f['scale'] ?? [] as $s) $scale[(string)$s['kode']]=$s['label'];
        foreach ($f['volumes'] ?? [] as $volume) {
            $volumeItems=array_values(array_filter($items,fn($i)=>(int)$i['jilid_id']===(int)$volume['id']));
            if (!$volumeItems) continue;
            foreach ($volumeItems as $index=>$item) {
                // Tanpa rowspan: Dompdf memindahkan sel rowspan ke kolom yang salah bila grup terpotong halaman.
                $html.='<tr>'.($index===0?'<th class="jilid-cell">'.e($volume['nama']).'</th>':'<th class="jilid-cell jilid-cont"></th>').'<td>'.e($item['teks']).'</td>';
                foreach (['TENGAH','AKHIR'] as $period) { $v=$vals[$period]['bacaan:'.$item['id']] ?? null; $html.='<td class="grade">'.e($scale[(string)$v] ?? '').'</td>'; }
                $html.='</tr>';
            }
        }
        $html.='</tbody></table>';
        $currentKey=$p['period']['jenis']; $note=$vals[$currentKey]['catatan'] ?? null;
        if ($note!==null) $html.='<h2>CATATAN GURU</h2><p class="narrative">'.self::text($note).'</p>';
        $tests=[];
        foreach (['TENGAH','AKHIR'] as $period) foreach ($d['tests'][$period] ?? [] as $test) $tests[]=$test;
        if ($tests) usort($tests,static fn($a,$b)=>[$a['tanggal_tes'],$a['urutan']]<=>[$b['tanggal_tes'],$b['urutan']]);
        $html.='<h2>TES KENAIKAN JILID</h2><table class="report-table"><thead><tr><th>No.</th><th>Tanggal</th><th>Jilid</th><th>Nilai</th></tr></thead><tbody>';
        foreach ($tests as $test) $html.='<tr><td>'.e((string)$test['urutan']).'</td><td>'.e($test['tanggal_tes']).'</td><td>'.e($test['jilid']).'</td><td>'.e($scale[(string)$test['nilai']] ?? $test['nilai']).'</td></tr>';
        for ($row=count($tests);$row<2;$row++) {
            $html.='<tr class="test-placeholder-row"><td>—</td><td>—</td><td>—</td><td>—</td></tr>';
        }
        $html.='</tbody></table>';
        $html.=self::signatureBlock($p,$d,'Pengesahan Rapor Al-Qur\'an Metode Ummi',$d['signature_current'] ?? null);
        return $html;
    }

    private static function bing(array $p,array $d): string
    {
        $f=$d['form']['definitions']; $vals=$d['period_values']['CURRENT'] ?? ($d['form']['values'] ?? []); $labels=[];
        foreach ($f['scale'] ?? [] as $scale) $labels[(string)$scale['kode']]=$scale['label'];
        $html=self::bingHeader($p,$d).'<h2>A. LEARNING ACHIEVEMENT</h2><table class="report-table bing-achievement"><thead><tr><th>Progress Indicators</th><th>In Figures<br><span>(Excellent, Outstanding, Good, Fair)</span></th></tr></thead><tbody>';
        $openGroup=null;
        foreach ($f['items'] ?? [] as $item) {
            $group=trim((string)($item['grup'] ?? ''));
            if ($group!=='' && $group!==$openGroup) $html.='<tr class="section-row bing-group"><th>'.e($group).'</th><th></th></tr>';
            $openGroup=$group!==''?$group:null;
            $html.='<tr><td>'.e(trim(($item['penanda_cetak'] ?? '').' '.$item['label_cetak'])).'</td><td class="grade">'.e($labels[(string)($vals['nilai:'.$item['id']] ?? '')] ?? '').'</td></tr>';
        }
        $html.='</tbody></table><h2>B. TEACHER COMMENTS</h2><table class="report-table bing-comments"><tbody>';
        foreach ($f['comments'] ?? [] as $comment) $html.='<tr><th>'.e($comment['label_cetak']).':</th><td>'.self::bullets($vals['komentar:'.$comment['id']] ?? '').'</td></tr>';
        $html.='</tbody></table><div class="page-break"></div>'.self::bingHeader($p,$d).'<h2>REMARKS</h2><table class="report-table bing-remarks"><tbody>';
        foreach ($f['scale'] ?? [] as $scale) $html.='<tr><th>'.e($scale['label']).'</th><td>'.self::text($scale['definisi'] ?? '').'</td></tr>';
        $html.='</tbody></table>'.self::signatureBlock($p,$d,'English Report Endorsement',$d['signature_current'] ?? null);
        return $html;
    }

    private static function bingHeader(array $p,array $d): string
    {
        $s=$p['student']; $school=$p['school']['snapshot']; $logo=$p['school']['logo_data_uri'] ?? '';
        $birth='-';
        if (!empty($s['tanggal_lahir'])) {
            try { $birth=(new DateTimeImmutable($s['tanggal_lahir']))->format('d/m/Y'); } catch (Throwable) { $birth=(string)$s['tanggal_lahir']; }
        }
        return '<table class="bing-header"><tr><td class="bing-logo"><img src="'.e($logo).'" alt=""></td><td><strong>STATEMENT OF RESULT</strong><br>ENGLISH CLASS<br>'.e($school['nama_komersial']).'<br>ACADEMIC YEAR '.e($p['period']['tahun_label']).'</td></tr></table>'
            .'<table class="report-table bing-student"><tbody>'
            .'<tr><th>Student\'s Name</th><td>'.e($s['nama_lengkap']).'</td></tr>'
            .'<tr><th>Date of Birth</th><td>'.e($birth).'</td></tr>'
            .'<tr><th>Class</th><td>'.e($s['nama_kelas'] ?? '-').'</td></tr>'
            .'<tr><th>Term / Semester</th><td>'.e($p['period']['label']).'</td></tr>'
            .'</tbody></table>';
    }

    private static function ppi(array $p,array $d): string
    {
        $f=$d['form']['definitions']; $values=$d['form']['values'] ?? []; $columns=$d['all_columns'] ?? $f['columns'] ?? [];
        $student=$p['student'];
        $identity=[['Nama',$student['nama_lengkap']],['Usia',$student['usia'] ?? '-'],['Kelas',$student['nama_kelas'] ?? '-'],['Diagnosa','-'],['Sekolah',$p['school']['snapshot']['nama_komersial']]];
        $html='<table class="report-table ppi-identity"><thead>'.self::tableIdentity($p,$d,4).'</thead></table>'
            .'<h2>A. IDENTITAS</h2><table class="report-table ppi-identity-fields"><tbody>';
        foreach ($identity as [$label,$value]) $html.='<tr><th>'.e($label).'</th><td>'.e((string)$value).'</td></tr>';
        $html.='</tbody></table><h2>B. KARAKTERISTIK ANAK BERDASARKAN HASIL OBSERVASI</h2>'
            .'<table class="report-table ppi-table ppi-observation fixed-cols"><colgroup><col style="width:1cm"><col style="width:3cm"><col style="width:7cm"><col style="width:6cm"></colgroup><thead>'
            .'<tr class="col-sizer"><th style="width:5.882%"></th><th style="width:17.647%"></th><th style="width:41.176%"></th><th style="width:35.294%"></th></tr>'
            .self::tableIdentity($p,$d,4).'<tr><th>No</th><th>Aspek Perkembangan</th><th>Kekuatan</th><th>Tantangan</th></tr></thead><tbody>';
        foreach ($f['aspects'] ?? [] as $i=>$aspect) {
            $by=[]; foreach ($f['columns'] ?? [] as $column) $by[$column['kode']]=$values[$aspect['id'].':'.$column['id']] ?? '';
            $html.='<tr><td>'.($i+1).'</td><td>'.e($aspect['nama']).'</td><td>'.self::bullets($by['kekuatan'] ?? '').'</td><td>'.self::bullets($by['tantangan'] ?? '').'</td></tr>';
        }
        $html.='</tbody></table><h2 class="ppi-program-title">C. PROGRAM PEMBELAJARAN INDIVIDU</h2><p class="ppi-implementer">Pelaksana: Guru dan Orangtua</p>'
            .'<table class="report-table ppi-table ppi-program"><colgroup><col style="width:.8cm"><col style="width:2.4cm">';
        foreach ($columns as $column) $html.='<col style="width:'.e((string)$column['lebar_cetak_cm']).'cm">';
        // Dompdf mengabaikan colgroup: kunci lebar lewat baris pengukur; logo menaungi Guru + Orangtua.
        $widths=[.8,2.4]; foreach ($columns as $column) $widths[]=(float)$column['lebar_cetak_cm'];
        $sizer='<tr class="col-sizer">'; foreach ($widths as $w) $sizer.='<th style="width:'.round($w/array_sum($widths)*100,3).'%"></th>';
        $html.='</colgroup><thead>'.$sizer.'</tr>'.self::tableIdentity($p,$d,8,2).'<tr><th rowspan="2">No</th><th rowspan="2">Aspek Perkembangan</th><th colspan="2">Tujuan</th><th rowspan="2">Strategi</th><th rowspan="2">Media</th><th colspan="2">Hasil Capaian</th></tr><tr>';
        // Baris kedua hanya sub-kolom Tujuan dan Hasil Capaian; Strategi/Media sudah rowspan=2 di baris pertama.
        foreach ($columns as $column) {
            if (!preg_match('/^(tujuan_|hasil_capaian_)/',(string)$column['kode'])) continue;
            $html.='<th>'.nl2br(e($column['label_cetak']),false).'</th>';
        }
        $html.='</tr></thead><tbody>';
        foreach ($f['aspects'] ?? [] as $i=>$aspect) {
            $html.='<tr><td>'.($i+1).'</td><td>'.e($aspect['nama']).'</td>';
            foreach ($columns as $column) {
                $value=!empty($column['diisi_di_sesi'])?($values[$aspect['id'].':'.$column['id']] ?? ''):'';
                $html.='<td>'.self::bullets($value).'</td>';
            }
            $html.='</tr>';
        }
        $html.='</tbody></table>'.self::signatureBlock($p,$d,'Pengesahan Program Pembelajaran Individu',$d['signature_current'] ?? null);
        return $html;
    }

    private static function tableIdentity(array $p,array $d,int $columns,int $logoSpan=1): string
    {
        $s=$p['student']; $school=$p['school']['snapshot']; $logo=$p['school']['logo_data_uri'] ?? '';
        $title=$d['judul_cetak'] ?? $d['nama'];
        if ($d['jenis_dokumen']==='UMMI') $title=str_replace('{SEMESTER}',$p['period']['semester_label'],$title);
        if ($d['jenis_dokumen']==='PPI') $title='PROGRAM PEMBELAJARAN INDIVIDU';
        $identity='Nama: '.e($s['nama_lengkap']).' &nbsp; Kelas: '.e($s['nama_kelas'] ?? '-').' &nbsp; NISN: '.e($s['nisn'] ?? '-');
        if ($d['jenis_dokumen']==='UMMI') $identity='Unit Sekolah: '.e($school['nama_komersial']).' &nbsp; Nama: '.e($s['nama_lengkap']).' &nbsp; NISN: '.e($s['nisn'] ?? '-').' &nbsp; Kelas: '.e($s['nama_kelas'] ?? '-');
        if ($d['jenis_dokumen']==='PPI') $identity.='<br>Tempat, tanggal lahir: '.e(trim(($s['tempat_lahir'] ?? '').', '.($s['tanggal_lahir'] ?? ''))).' &nbsp; Usia: '.e($s['usia'] ?? '-');
        $periodLine=in_array($d['jenis_dokumen'],['RTS','RAS'],true)?'T.A '.$p['period']['tahun_label']:$p['period']['label'].' · Tahun Pelajaran '.$p['period']['tahun_label'];
        return '<tr class="identity-head"><th colspan="'.($columns-$logoSpan).'"><strong>'.e($title).'</strong><br>'.e($periodLine).'<br>'.e($school['nama_komersial']).'<br>'.$identity.'</th><th class="logo-cell"'.($logoSpan>1?' colspan="'.$logoSpan.'"':'').'><img src="'.e($logo).'" alt=""></th></tr>';
    }

    private static function legend(array $scales): string
    {
        // Tabel satu baris: simbol dan label sejajar tengah, tidak terpotong ke baris baru secara acak.
        $html='<table class="legend"><tr><th>Keterangan</th>';
        foreach ($scales as $scale) $html.='<td class="legend-symbol">'.self::symbol($scale['simbol'] ?? null).'</td><td>'.e($scale['label']).'</td>';
        return $html.'</tr></table>';
    }

    private static function signatureBlock(array $p,array $d,string $title,?array $block): string
    {
        $definitions=$d['signers'] ?? [];
        // Keep role-based slots distinct: a coordinator who is also wali kelas signs twice after both approvals.
        // Parent receipt is inserted separately.
        $definitions=array_values(array_filter($definitions,static fn($row)=>($row['peran'] ?? '')!=='ORANG_TUA'));
        if ($definitions===[]) throw new DomainException('Rubrik tidak memiliki definisi penandatangan.');
        // Slot kanan SELALU Guru Wali Kelas di semua jenis rapor (RTS, RAS, Agama, Ummi, BING, PPI), apa pun jabatan_cetak di rubrik
        // (mis. "English Teacher"/"Guru Kelas"). Rubrik terkunci tidak diubah; penyeragaman dilakukan saat cetak. Rubrik tanpa
        // slot wali (Ummi) mendapat slot itu; yang tampil adalah snapshot persetujuan Wali Kelas kelas murid.
        $hasWali=false;
        foreach ($definitions as &$definition) {
            $role=$definition['peran'] ?? '';
            if ($role==='GURU_KELAS') { $definition['jabatan_cetak']='Guru Wali Kelas'; $definition['posisi_cetak']='kanan'; $hasWali=true; }
            elseif ($role==='KEPALA_SEKOLAH' && empty($definition['posisi_cetak'])) $definition['posisi_cetak']='tengah';
            elseif (in_array($role,['KOORDINATOR_QURAN','KOORDINATOR_BING'],true) && empty($definition['posisi_cetak'])) $definition['posisi_cetak']='kiri';
        }
        unset($definition);
        if (!$hasWali) $definitions[]=['urutan'=>99,'peran'=>'GURU_KELAS','jabatan_cetak'=>'Guru Wali Kelas','prefiks'=>null,'cetak_nuptk'=>true,'posisi_cetak'=>'kanan'];
        $positionRank=['kiri'=>0,'tengah'=>1,'kanan'=>2];
        usort($definitions,static fn($a,$b)=>(($positionRank[$a['posisi_cetak'] ?? ''] ?? 3)<=>($positionRank[$b['posisi_cetak'] ?? ''] ?? 3))?:((int)$a['urutan']<=>(int)$b['urutan']));
        // Ummi/Bahasa Inggris hanya pengesahan sekolah; tanda terima orang tua tetap pada RTS/Agama/PPI.
        $withParent=!in_array($d['jenis_dokumen'] ?? '',['UMMI','BING'],true);
        $count=count($definitions)+(int)$withParent;
        $width='width:'.round(100/$count,3).'%';
        $date=$block && !empty($block['tanggal'])?e(self::signatureCity((string)($block['tempat']??''))).', '.e($block['tanggal']):'&nbsp;';
        // Blok tidak dipotong ke halaman berikutnya. Judul pengesahan rata tengah; kop identitas rapor hanya
        // dicetak bila blok pindah ke halaman baru (lihat renderArtifact). Kop berada di tabel terpisah agar
        // kolom logo tidak ikut menentukan lebar kolom tanda tangan.
        $id='sig-'.(++self::$signatureSeq);
        $html='<div class="signature-block" id="'.$id.'">';
        if (isset(self::$signatureHeaders[$id])) $html.='<table class="report-table signature-identity"><thead>'.self::tableIdentity($p,$d,2).'</thead></table>';
        if ($title!=='') $html.='<p class="signature-title">'.e($title).'</p>';
        // Empat kolom terlalu sempit untuk tanggal satu baris; tanggal lalu memakai dua kolom kanan, rata kanan.
        $dateSpan=$count>=4?2:1;
        $html.='<table class="signatures"><tbody><tr>'.str_repeat('<td style="'.$width.'"></td>',$count-$dateSpan)
            .'<td class="place-date"'.($dateSpan>1?' colspan="2" style="text-align:right;padding-right:10pt"':' style="'.$width.'"').'>'.$date.'</td></tr><tr>';
        if ($withParent) $html.='<td style="'.$width.'"><div class="sign-job">Mengetahui,<br>Orang Tua Siswa</div><div class="sign-image"></div><div class="sign-line">&nbsp;</div></td>';
        foreach ($definitions as $definition) {
            $role=(string)$definition['peran'];
            $signer=$block['signers'][$role] ?? null;
            $job=str_replace('{nama_kelas}',(string)($p['student']['nama_kelas'] ?? ''),(string)$definition['jabatan_cetak']);
            // Tinggi area jabatan tetap (maks. 3 baris) agar gambar dan garis nama ketiga kolom sejajar.
            $html.='<td style="'.$width.'"><div class="sign-job">'.(!empty($definition['prefiks'])?e($definition['prefiks']).'<br>':'').e($job).'</div>';
            // PPI has narrower paper margins. Compute BOTH dimensions: Dompdf's width + max-height
            // can stretch tall/square images instead of preserving their aspect ratio.
            $paperWidth=($d['jenis_dokumen'] ?? '')==='PPI'?481.89:521.57;
            $imageWidth=round(min(180,$paperWidth/$count-12),2);
            $imageHeight=$role==='KEPALA_SEKOLAH'?108:90;
            $imageStyle='width:'.$imageWidth.'pt;max-height:'.$imageHeight.'pt';
            if ($signer && !empty($signer['ttd_data_uri'])) {
                $uri=$signer['ttd_data_uri'];
                $bytes=str_starts_with($uri,'data:image/png;base64,')?base64_decode(substr($uri,22),true):false;
                $size=$bytes!==false?@getimagesizefromstring($bytes):false;
                if ($size && $size[0]>0 && $size[1]>0) {
                    $scale=min($imageWidth/$size[0],$imageHeight/$size[1]);
                    $imageStyle='width:'.round($size[0]*$scale,2).'pt;height:'.round($size[1]*$scale,2).'pt';
                }
                $html.='<div class="sign-image"><img src="'.e($uri).'" style="'.$imageStyle.'" alt=""></div>';
            }
            else $html.='<div class="sign-image"></div>';
            $html.=($signer['nama'] ?? '')!==''?'<div class="sign-name">'.e($signer['nama']).'</div>':'<div class="sign-line">&nbsp;</div>';
            if (!empty($definition['cetak_nuptk']) && !empty($signer['nuptk'])) $html.='<div class="sign-nuptk">NUPTK: '.e($signer['nuptk']).'</div>';
            $html.='</td>';
        }
        return $html.'</tr></tbody></table></div>';
    }

    /** Centang Agama sebagai SVG: glyph ✓ DejaVu punya kaki kiri sangat pendek sehingga tampak seperti satu garis. */
    private static function check(): string
    {
        static $uri=null;
        $uri ??= 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M3 12.5 9 18.5 21 5.5" fill="none" stroke="#1f1f1f" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/></svg>');
        return '<img src="'.$uri.'" alt="✓">';
    }

    /** Apakah dokumen opsional punya isian apa pun (nilai, catatan, atau tes) pada periode mana pun. */
    private static function hasEntries(array $d): bool
    {
        $sets=array_merge([$d['form']['values'] ?? []],array_values($d['period_values'] ?? []));
        foreach ($sets as $values) foreach ((array)$values as $key=>$value) {
            if (!preg_match('/^(nilai|komentar|bacaan|tes|catatan)(:|$)/',(string)$key)) continue;
            if (is_array($value) ? $value!==[] : ($value!==null && trim((string)$value)!=='')) return true;
        }
        return false;
    }

    private static function symbol(?string $code): string
    {
        if ($code==='-') return '<span class="skala-dash">&#8212;</span>';
        return $code!==null ? renderSkalaSimbol($code) : '';
    }
    /** Presentation only: never rewrite source/signer snapshots or historical manifest hashes. */
    private static function signatureCity(string $place): string
    {
        $place=trim(preg_replace('/\s+/u',' ',$place)??'');
        if(preg_match('/\b(?:Kota|Kabupaten|Kab\.)\s+([^,;]+)/iu',$place,$m))$place=trim($m[1]);
        else $place=trim(explode(',',$place,2)[0]);
        $place=preg_split('/\s+(?:Provinsi|Prov\.|Sulawesi|Jawa|Sumatera|Kalimantan|Papua|Kode Pos)\b/iu',$place,2)[0];
        $place=trim(preg_replace('/\s+\d{5,6}\s*$/u','',$place)??'');
        if($place===''||mb_strlen($place)>60||preg_match('/\b(?:Jl|Jalan|Komp|Kompleks|Komplek|Perum|Perumahan|Blok|No|Nomor|Kec|Kecamatan|Kelurahan)\b/iu',$place)||!preg_match('/^[\p{L} .\'-]+$/u',$place))return 'Makassar';
        return $place;
    }
    private static function text(mixed $value): string
    {
        $text=is_scalar($value)?(string)$value:'';
        // Ignore paste artifacts unsupported by print fonts; retain newlines, Arabic marks and joiners.
        $text=str_replace(["\r\n","\r","\t","\u{00A0}","\u{202F}"],["\n","\n",' ',' ',' '],$text);
        $text=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{FEFF}\x{200B}]/u','',$text)??$text;
        return nl2br(e(trim($text)),false);
    }
    private static function bullets(mixed $value): string
    {
        if (!is_scalar($value) || (string)$value==='') return '';
        $html='';
        foreach (preg_split('/\R/u',(string)$value) ?: [] as $line) {
            if (trim($line)==='') continue;
            $html.='<div class="bullet-line">• '.e(trim($line)).'</div>';
        }
        return $html;
    }
    private static function css(): string
    {
        $ink=colorToken('neutral-900'); $muted=colorToken('neutral-500'); $line=colorToken('neutral-150');
        $surface=colorToken('neutral-50'); $section=colorToken('neutral-75'); $white=colorToken('neutral-white');
        return '@page{size:A4 portrait;margin:16mm 13mm 14mm}body{font-family:Quicksand,sans-serif;font-size:9pt;color:'.$ink.'}.report{page-break-after:always}.report:last-child{page-break-after:auto}h2{font-size:11pt;margin:12pt 0 5pt}.report-table{width:100%;border-collapse:collapse;margin:0 0 10pt}.report-table th,.report-table td{border:.5pt solid '.$line.';padding:4pt;vertical-align:top}.report-table th{background:'.$surface.';font-weight:bold}.report-table thead{display:table-header-group}.report-table tr{page-break-inside:avoid}.section-row th{background:'.$section.';text-align:left}.sub-row th{background:'.$surface.';text-align:left}.group-row td:first-child{font-weight:bold}.grade{text-align:center;width:9%}.identity-head th{background:'.$white.';text-align:left;line-height:1.5}.identity-head .logo-cell{width:18%;text-align:center;vertical-align:middle}.logo-cell img{width:92pt}.legend{width:100%;border-collapse:collapse;margin:4pt 0}.legend th,.legend td{border:0;padding:3pt 4pt;vertical-align:middle;font-size:8pt;text-align:left}.legend th{width:12%;background:none}.legend td.legend-symbol{width:4%;padding-right:0;text-align:center}.skala-simbol{width:12pt;height:12pt;vertical-align:middle}.narrative{line-height:1.5;text-align:justify}.signature-block{page-break-inside:avoid;margin-top:6pt}.signature-identity{margin-bottom:4pt}.signature-heading{text-align:center!important}.signatures{width:100%;border-collapse:collapse;table-layout:fixed}.signatures td{border:0;text-align:center;vertical-align:top;padding:4pt}.signatures .place-date{padding-bottom:6pt}.sign-line{width:70%;margin:0 auto;border-bottom:.5pt solid '.$ink.';line-height:1}.skala-dash{font-weight:bold;font-size:10pt;line-height:1}.agama-table td{height:14pt}.agama-grade img{width:11pt;height:11pt;vertical-align:middle}.agama-table .agama-narrative td{font-size:8pt;padding:5pt}.agama-table .agama-narrative td.narrative{text-align:justify;line-height:1.5}.sign-job{height:34pt;overflow:hidden}.sign-image{height:116pt;margin:2pt auto}.sign-image img{max-width:100%;margin-top:4pt}.sign-name{font-weight:bold;text-decoration:underline}.sign-nuptk,.muted{font-size:8pt;color:'.$muted.'}.ppi-table{font-size:7pt}.ppi-table th,.ppi-table td{padding:3pt;word-wrap:break-word}.report-ppi{margin-left:7mm;margin-right:7mm}.ppi-program-title,.page-break{page-break-before:always}.ppi-identity-fields th{width:25%;text-align:left}.ppi-identity-fields td{width:75%}.ppi-implementer{margin:0 0 6pt}.ppi-program{width:17cm;table-layout:fixed}.ppi-program th,.ppi-program td{overflow-wrap:break-word}.agama-table{table-layout:fixed;font-size:6pt}.agama-table th,.agama-table td{padding:2pt}.agama-table th:first-child,.agama-table td:first-child{width:30%;text-align:left}.agama-stage th{font-size:4.5pt;padding:2pt 0!important;text-align:center;vertical-align:middle}.agama-grade{width:5%;padding:2pt 0!important;text-align:center;vertical-align:middle!important}.bing-header{width:100%;border-collapse:collapse;margin:0 0 10pt}.bing-header td{border:0;background:'.$white.';text-align:center;line-height:1.4}.bing-logo{width:24%;text-align:left!important}.bing-logo img{width:100pt}.bing-header strong{font-size:15pt}.bing-student th{width:32%;text-align:left}.bing-comments th{text-align:left;width:37%}.bing-group th{background:'.$section.'}.bing-remarks th{width:22%}.bullet-line{margin:0 0 3pt}.report-table .jilid-cell{border-bottom:0!important}.report-table .jilid-cont{border-top:0!important}.report-table tr:last-child .jilid-cell{border-bottom:.5pt solid '.$line.'!important}.fixed-cols{table-layout:fixed}.fixed-cols .grade{width:auto}.col-sizer th{height:0;padding:0!important;border:0!important;background:none!important;line-height:0;font-size:0}.signature-block h2:empty{display:none}.signature-title{margin:10pt 0 4pt;text-align:center;font-size:10pt;font-weight:bold}.agama-wide{font-size:8pt}.agama-wide th,.agama-wide td{padding:3pt}.agama-wide .agama-stage th{font-size:6.5pt}.agama-wide .agama-grade img{width:12pt;height:12pt}.agama-wide .agama-narrative td{font-size:8.5pt}.ras-table .ras-level{font-size:7pt;padding:3pt 1pt;text-align:center}.ras-table .ras-mark{padding:3pt 0;text-align:center;vertical-align:middle}.ras-table .ras-mark img{width:10pt;height:10pt}.ras-table .ras-none{vertical-align:middle}.ras-legend{font-size:7.5pt;line-height:1.5}.page-marker{height:0;line-height:0;font-size:0}.ras-narratives{page-break-inside:avoid}.ras-narrative{margin:0 0 8pt}.ras-narrative p{margin:3pt 0 0}';
    }
}
