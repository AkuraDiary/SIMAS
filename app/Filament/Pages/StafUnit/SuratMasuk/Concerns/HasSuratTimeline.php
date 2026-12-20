<?php

namespace App\Filament\Pages\StafUnit\SuratMasuk\Concerns;

use Illuminate\Support\Facades\Auth;

trait HasSuratTimeline
{

    protected ?array $memoizedTimeline = null;
    public function getTimelineDataProperty(): array
    {

        if ($this->memoizedTimeline !== null) {
            return $this->memoizedTimeline;
        }

        // Cegah N+1 Query: Tarik seluruh relasi linimasa sekaligus
        $this->surat->loadMissing([
            'unitPengirim',
            'userPegawaiJabatan.pegawai',
            'unitTujuan',
            'riwayats.unitTujuan',
            'riwayats.unitAsal',
            'riwayats.aktor',
            'disposisis.unitTujuan',
            'disposisis.pembuat',
            // 'disposisis.unitPembuat',
            'komentars.user',
            'komentars.unitKerja',
            'arsipSurats.kategoriArsip',
            'arsipSurats.unitKerja',
        ]);


        $timeline = [];


        // 1. Surat Dibuat
        $timeline[] = [
            'title' => 'Surat Dibuat',
            'actor' => $this->surat->userPegawaiJabatan?->pegawai->nama_lengkap ?? $this->surat->pengirim_nama ?? 'Sistem',
            'unit' => $this->surat->unitPengirim?->nama_unit ?? 'Eksternal',
            'catatan' => null,
            'date' => $this->surat->created_at,
            'color' => 'bg-gray-500 ring-gray-100 dark:ring-gray-900',
            'icon' => 'heroicon-m-document-plus',
        ];

        // dd($this->surat->unitTujuan);

        // 1.B. Surat Dikirim ke Banyak Tujuan (Tujuan Utama & Tembusan)
        $hasApprovalPath = !empty($this->surat->approval_path) && is_array($this->surat->approval_path) && count($this->surat->approval_path) > 0;
        $isFinishedApproval = in_array($this->surat->status_surat, ['SELESAI', 'TERBIT']);

        $shouldShowDeliveryMilestone = false;
        $deliveryDate = $this->surat->tanggal_kirim ?? $this->surat->created_at;

        if ($this->surat->unitTujuan->isNotEmpty() && $this->surat->status_surat !== 'DRAFT') {
            if ($hasApprovalPath) {
                if ($isFinishedApproval) {
                    $shouldShowDeliveryMilestone = true;
                    // Tampilkan pada akhir waktu approval
                    $lastApproval = $this->surat->riwayats->where('status', 'DISETUJUI')->sortByDesc('actioned_at')->first();
                    $deliveryDate = $lastApproval ? $lastApproval->actioned_at : $this->surat->updated_at;
                }
            } else {
                $shouldShowDeliveryMilestone = true;
            }
        }

        if ($shouldShowDeliveryMilestone) {
            $tujuanUtama = [];
            $tembusan = [];

            foreach ($this->surat->unitTujuan as $unit) {
                $isUtama = strtoupper($unit->pivot->jenis_tujuan ?? '') === 'UTAMA';
                $item = [
                    'nama' => $unit->nama_unit,
                    'status_baca' => $unit->pivot->status_baca ?? 'BELUM',
                    'tanggal_terima' => $unit->pivot->tanggal_terima,
                ];

                if ($isUtama) {
                    $tujuanUtama[] = $item;
                } else {
                    $tembusan[] = $item;
                }
            }

            // dd($tujuanUtama);
            $totalTujuan = count($tujuanUtama) + count($tembusan);
            $timeline[] = [
                'title' => 'Surat Dikirim ke ' . $totalTujuan . ' Unit Penerima',
                'actor' => $this->surat->userPegawaiJabatan?->pegawai->nama_lengkap ?? $this->surat->pengirim_nama ?? 'Pengirim',
                'unit' => $this->surat->unitPengirim?->nama_unit ?? $this->surat->pembuat->tipe_entitas ?? 'Eksternal',
                'catatan' => null,
                'date' => $deliveryDate,
                'color' => 'bg-blue-600 ring-blue-100 dark:ring-blue-900',
                'icon' => 'heroicon-m-paper-airplane',
                'tujuan_utama' => $tujuanUtama,
                'tembusan' => $tembusan,
            ];
        }

        // 2. Riwayat Persetujuan (Includes DISETUJUI, DITOLAK, DIKEMBALIKAN, DITERUSKAN)
        foreach ($this->surat->riwayats as $riwayat) {


            $isPenomoran = str_contains($riwayat->catatan ?? '', 'Nomor surat ditetapkan');
            $targetKembali = (!$this->surat->unit_pengirim_id && ($riwayat->parent_id === null || $riwayat->unit_asal_id === $riwayat->unit_tujuan_id))
                ? ($this->surat->pengirim_nim ? 'Mahasiswa' : 'Pemohon')
                : ($riwayat->unitAsal?->nama_unit ?? '-');

            $title = match ($riwayat->status) {
                'DISETUJUI' => ($this->surat->tipe_surat === 'INTERNAL' ? 'Telah Ditanggapi oleh: ' : 'Disetujui oleh: ') . ($riwayat->unitTujuan?->nama_unit ?? '-'),
                'DITERUSKAN' => 'Diteruskan ke: ' . ($riwayat->unitTujuan?->nama_unit ?? '-'),
                'DIKEMBALIKAN' => 'Dikembalikan ke ' . $targetKembali,
                'MENUNGGU' => 'Menunggu tindakan oleh ' . ($riwayat->unitTujuan?->nama_unit ?? '-'),
                'DITOLAK' => 'Ditolak permanen oleh: ' . ($riwayat->unitAsal?->nama_unit ?? '-'),
                'DIPERBARUI'   => $isPenomoran ? 'Penetapan Nomor Surat' : 'Dokumen Diperbarui oleh Pemohon',
                'REVISI' => 'Menunggu Revisi oleh ' . $targetKembali,
                default => $riwayat->status,
            };

            $icon = match ($riwayat->status) {
                'DISETUJUI' => 'heroicon-m-check-circle',
                'DITERUSKAN' => 'heroicon-m-arrow-right-circle',
                'DITOLAK' => 'heroicon-m-x-circle',
                'REVISI' => 'heroicon-m-pencil-square',
                'DIPERBARUI' => 'heroicon-m-arrow-up-tray',
                'DIKEMBALIKAN' => 'heroicon-m-arrow-path',
                default => 'heroicon-m-clock',
            };

            $bgColor = match ($riwayat->status) {
                'DISETUJUI' => 'bg-emerald-500 ring-emerald-100 dark:ring-emerald-900',
                'DITERUSKAN' => 'bg-blue-500 ring-blue-100 dark:ring-blue-900',
                'DITOLAK' => 'bg-red-500 ring-red-100 dark:ring-red-900',
                'REVISI' => 'bg-amber-500 ring-amber-100 dark:ring-amber-900',
                'DIKEMBALIKAN' => 'bg-amber-500 ring-amber-100 dark:ring-amber-900',
                'DIPERBARUI' => 'bg-blue-500 ring-blue-100 dark:ring-blue-900',
                default => 'bg-gray-400 ring-gray-100 dark:ring-gray-900',
            };

            $actor = $riwayat->aktor?->nama_lengkap ?? '';
            $unit  = $riwayat->unitTujuan?->nama_unit;
            if ($riwayat->status === 'DIPERBARUI') {
                $actor = $actor ?: ($this->surat->pengirim_nama ?? 'Pemohon');
                $unit  = $this->surat->unitPengirim?->nama_unit
                    ?? ($this->surat->pengirim_metadata['instansi'] ?? null)
                    ?? ($this->surat->pengirim_nim ? 'Mahasiswa' : 'Eksternal');
            }

            $timeline[] = [
                'title' =>  $title,
                'actor' => $riwayat->aktor?->nama_lengkap ?? '',
                'unit' => $riwayat->unitTujuan?->nama_unit, // Siapa yang mengambil aksi ini
                'catatan' => $riwayat->catatan,
                'date' => $riwayat->actioned_at ?? $riwayat->created_at,
                'color' => $bgColor,
                'icon' => $icon,
            ];
        }

        // 3. Disposisi
        // 3. Disposisi
        foreach ($this->surat->disposisis as $disposisi) {
            $isInternal = $disposisi->user_pegawai_jabatan_id !== null;
            $targetLabel = $isInternal
                ? 'Disposisi Internal ke: ' . ($disposisi->userPegawaiJabatan?->pegawai?->nama_lengkap ?? 'Staf') . ' (' . ($disposisi->userPegawaiJabatan?->jabatan?->nama_jabatan ?? 'Jabatan') . ')'
                : 'Disposisi ke: ' . ($disposisi->unitTujuan?->nama_unit ?? '');

            $timeline[] = [
                'title' => $targetLabel,
                'instruksi' => Auth::check()
                    ? ($disposisi->formatted_instruksi ?? (is_array($disposisi->jenis_instruksi) ? implode(', ', $disposisi->jenis_instruksi) : $disposisi->jenis_instruksi))
                    : null,
                'actor' => $disposisi->pembuat?->nama_lengkap ?? 'Sistem',
                'unit' => $disposisi->pembuat?->getActiveJabatan()?->unitKerja?->nama_unit ?? $disposisi->pembuat?->unitKerja?->nama_unit ?? '',
                'catatan' => Auth::check() ? $disposisi->catatan : null,
                'date' => $disposisi->tanggal_disposisi ?? $disposisi->created_at,
                'color' => 'bg-blue-500 ring-blue-100 dark:ring-blue-900',
                'icon' => 'heroicon-m-paper-airplane',
            ];
            // $timeline[] = [
            //     'title' => $targetLabel,
            //     'instruksi' => $disposisi->formatted_instruksi ?? (is_array($disposisi->jenis_instruksi) ? implode(', ', $disposisi->jenis_instruksi) : $disposisi->jenis_instruksi),
            //     'actor' => $disposisi->pembuat?->nama_lengkap ?? 'Sistem',
            //     'unit' => $disposisi->pembuat?->getActiveJabatan()?->unitKerja?->nama_unit ?? $disposisi->pembuat?->unitKerja?->nama_unit ?? '',
            //     'catatan' => $disposisi->catatan,
            //     'date' => $disposisi->tanggal_disposisi ?? $disposisi->created_at,
            //     'color' => 'bg-blue-500 ring-blue-100 dark:ring-blue-900',
            //     'icon' => 'heroicon-m-paper-airplane',
            // ];
        }

        // 4. Komentar (Hanya tampil bagi staf internal yang login)
        if (Auth::check()) {
            foreach ($this->surat->komentars as $komentar) {
                $timeline[] = [
                    'title' => 'Komentar',
                    'actor' => $komentar->user?->nama_lengkap ?? '',
                    'unit' => $komentar->unitKerja?->nama_unit ?? '',
                    'catatan' => $komentar->pesan,
                    'date' => $komentar->created_at,
                    'color' => 'bg-purple-500 ring-purple-100 dark:ring-purple-900',
                    'icon' => 'heroicon-m-chat-bubble-left-ellipsis',
                ];
            }
        }

        // 5. Arsip Surat (Hanya Tampil Jika Unit Kerja User = Unit Kerja Pengarsip)
        $userUnitId = Auth::user()?->unit_kerja_id;
        if ($userUnitId) {
            foreach ($this->surat->arsipSurats as $arsip) {
                if ($arsip->unit_kerja_id === $userUnitId) {
                    $timeline[] = [
                        'title' => 'Surat Diarsipkan (' . ($arsip->kategoriArsip?->nama ?? 'Tanpa Kategori') . ')',
                        'actor' => 'Sistem',
                        'unit' => $arsip->unitKerja?->nama_unit ?? '',
                        'catatan' => $arsip->catatan,
                        'date' => $arsip->tanggal_arsip ?? $arsip->created_at,
                        'color' => 'bg-indigo-500 ring-indigo-100 dark:ring-indigo-900',
                        'icon' => 'heroicon-m-archive-box',
                    ];
                }
            }
        }


        // Sort secara kronologis (dari yang terlama sampai terbaru)
        usort($timeline, fn($a, $b) => $a['date'] <=> $b['date']);
        return $this->memoizedTimeline = $timeline;
        // return $timeline;
    }
}
