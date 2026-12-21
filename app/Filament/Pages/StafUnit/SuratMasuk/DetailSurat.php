<?php

namespace App\Filament\Pages\StafUnit\SuratMasuk;

use App\Filament\Pages\StafUnit\SuratMasuk\Concerns\HasApprovalActions;
use App\Filament\Pages\StafUnit\SuratMasuk\Concerns\HasArsipActions;
use App\Filament\Pages\StafUnit\SuratMasuk\Concerns\HasDisposisiActions;
use App\Filament\Pages\StafUnit\SuratMasuk\Concerns\HasFinalisasiActions;
use App\Filament\Pages\StafUnit\SuratMasuk\Concerns\HasInternalActions;
use App\Filament\Pages\StafUnit\SuratMasuk\Concerns\HasSuratTimeline;
use App\Filament\Pages\StafUnit\SuratMasuk\SuratMasuk;
use App\Filament\Resources\Surats\SuratResource;
use App\Models\Surat;
use App\Models\SuratUnit;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class DetailSurat extends Page implements HasForms
{
    use InteractsWithForms;
    use HasSuratTimeline;
    use HasDisposisiActions;
    use HasApprovalActions;
    use HasArsipActions;
    use HasInternalActions;
    use HasFinalisasiActions;

    public static function canAccess(): bool
    {
        return in_array(auth()->user()->tipe_entitas, ['ADMIN', 'STAF']);
    }

    protected string $view = 'filament.pages.staf-unit.surat-masuk.detail-surat';
    protected static ?string $slug = 'surat-masuk/{surat}';
    protected static bool $shouldRegisterNavigation = false;

    public Surat $surat;
    public ?SuratUnit $suratUnit = null;
    public ?string $jenisTujuanLabel = null;
    public $userUnitId = null;
    public ?string $renderedHtml = null;
    public string $scope = 'masuk';

    public ?string $previewHtml = null;
    public ?string $previewUrl = null;
    public ?string $downloadUrl = null;
    public bool $previewModal = false;
    public bool $previewIsImage = false;

    public function getBreadcrumbs(): array
    {
        return match ($this->scope) {
            'keluar' => [
                SuratResource::getUrl('index', ['scope' => 'keluar']) => 'Surat Keluar',
                '#' => $this->surat->perihal,
                'Detail',
            ],
            'arsip' => [
                SuratResource::getUrl('index', ['scope' => 'arsip']) => 'Arsip Surat',
                '#' => $this->surat->perihal,
                'Detail',
            ],
            default => [
                SuratMasuk::getUrl() => 'Surat Masuk',
                '#' => $this->surat->perihal,
                'Detail',
            ],
        };
    }

    public function getHeading(): string | \Illuminate\Contracts\Support\Htmlable
    {
        return view('filament.pages.staf-unit.surat-masuk.heading-detail', [
            'surat' => $this->surat
        ]);
    }

    public function getSubheading(): string | \Illuminate\Contracts\Support\Htmlable | null
    {
        return null;
    }

    public function mount(Surat $surat): void
    {
        $this->userUnitId = Auth::user()->unit_kerja_id;
        $this->scope = request('scope', 'masuk');

        // Verify user has unit assigned (unless admin)
        if (Auth::user()->tipe_entitas !== 'ADMIN' && !$this->userUnitId) {
            abort(403, 'Akun Anda belum memiliki penempatan Unit Kerja / Jabatan aktif. Silakan hubungi Administrator.');
        }

        // Verify letter access authorization for all scopes
        if (in_array($this->scope, ['masuk', 'persetujuan', 'arsip', 'keluar']) && $this->userUnitId) {
            $hasAccess = app(\App\Services\UnitAksesService::class)->canUserAccessSurat(
                Auth::user(),
                $surat,
                $this->userUnitId
            );

            if (!$hasAccess) {
                abort(403, 'Anda tidak memiliki hak akses untuk melihat surat ini sesuai kebijakan unit.');
            }
        }

        $this->surat = $surat->load([
            'template',
            'unitPengirim',
            'userPegawaiJabatan.pegawai',
            'userPegawaiJabatan.jabatan',
            'userPegawaiJabatan.unitKerja',
            'unitTujuan',
            'suratUnits',
            'media',
            'suratTtds.user',
            'terbitanForSurat.media',
            'disposisis.pembuat.jabatanAktif.unitKerja',
            'disposisis.unitTujuan',
            // 'disposisis.unitPembuat',
            'riwayats.unitTujuan',
            'riwayats.unitAsal',
            'riwayats.aktor',
            'komentars.user',
            'komentars.unitKerja',
            'arsipSurats.kategoriArsip',
            'arsipSurats.unitKerja',
        ]);

        // Self-Healing: Jika surat PENGAJUAN belum memiliki SuratRiwayat sama sekali
        // if ($this->surat->tipe_surat === 'PENGAJUAN' && $this->surat->riwayats->isEmpty()) {
        //     $targetUnitId = $this->surat->unitTujuan->first()?->id ?? $this->userUnitId;
        //     $unitAsalId = $this->surat->unit_pengirim_id ?? $targetUnitId;

        //     if ($targetUnitId) {
        //         \App\Models\SuratRiwayat::create([
        //             'surat_id'       => $this->surat->id,
        //             'parent_id'      => null,
        //             'unit_asal_id'   => $unitAsalId,
        //             'unit_tujuan_id' => $targetUnitId,
        //             'user_aktor_id'  => null,
        //             'status'         => 'MENUNGGU',
        //             'catatan'        => 'Inisialisasi pengajuan dari: ' . ($this->surat->pengirim_nama ?? 'Guest'),
        //             'actioned_at'    => null,
        //         ]);

        //         // Muat ulang relasi riwayats agar langsung terbaca di memori
        //         $this->surat->load('riwayats');
        //     }
        // }

        // $this->surat = $surat->load([
        //     'template',
        //     'unitPengirim',
        //     'userPegawaiJabatan.pegawai',
        //     'userPegawaiJabatan.jabatan',
        //     'userPegawaiJabatan.unitKerja',
        //     'suratUnits',
        //     'disposisis',
        //     'disposisis.pembuat.jabatanAktif.unitKerja',
        //     'disposisis.unitTujuan',
        // ]);

        $this->suratUnit = \App\Models\SuratUnit::where('surat_id', $this->surat->id)
            ->where('unit_kerja_id', $this->userUnitId)
            ->first();

        if ($this->suratUnit && $this->suratUnit->status_baca === 'BELUM') {
            $this->suratUnit->update([
                'status_baca' => 'SUDAH',
                'tanggal_terima' => now()
            ]);
        }

        // Jika surat masih berstatus TERKIRIM, upgrade menjadi DIPROSES
        // Hanya ubah status ke DIPROSES jika dibuka oleh pihak PENERIMA (bukan pengirim/pembuat surat)
        $isSender = ($this->userUnitId && (int) $this->userUnitId === (int) $this->surat->unit_pengirim_id) ||
            ((int) $this->surat->user_pembuat_id === (int) Auth::id()) ||
            ($this->scope === 'keluar');
        if ($this->surat->status_surat === 'TERKIRIM' && ! $isSender) {
            $this->surat->update(['status_surat' => 'DIPROSES']);
            $this->surat->status_surat = 'DIPROSES';
        }

        $this->jenisTujuanLabel = $this->resolveJenisTujuanLabel();
        $service = app(\App\Services\PlaceholderService::class);
        if ($this->surat->template_id && $this->surat->template) {

            $this->renderedHtml = $service->renderHtml($this->surat->template, $this->surat->content ?? [], $this->surat);
        } else {
            $this->renderedHtml = $service->renderScratchHtml($this->surat);
            // $this->renderedHtml = $this->surat->content['isi_surat'] ?? null;
        }
    }

    public function updateTtdPosition(string $key, ?int $x = null, ?int $y = null, ?int $width = null, ?int $page = null): void
    {
        $service = app(\App\Services\PlaceholderService::class);
        if (!$service->canUserAdjustSignature($this->surat, $this->surat->template, $key)) {
            Notification::make()
                ->title('Akses Dibatasi')
                ->body('Anda hanya dapat menyesuaikan posisi TTD / QR milik jabatan Anda sendiri.')
                ->warning()
                ->send();
            return;
        }

        $content = $this->surat->content ?? [];
        if ($x !== null && $y !== null) {
            $content[$key . '_posisi_x'] = max(-700, min(700, $x));
            $content[$key . '_posisi_y'] = max(-1000, min(1000, $y));
        }
        if ($width !== null) {
            $content[$key . '_width'] = max(60, min(450, $width));
        }
        if ($page !== null && $page > 0) {
            $content[$key . '_halaman'] = $page;
        }

        $this->surat->update(['content' => $content]);

        // Sinkronkan juga ke tabel surat_ttds jika record TTD sudah dibuat
        $ttdUpdate = [];
        if ($x !== null && $y !== null) {
            $ttdUpdate['posisi_x'] = $content[$key . '_posisi_x'];
            $ttdUpdate['posisi_y'] = $content[$key . '_posisi_y'];
        }
        if ($page !== null && $page > 0) {
            $ttdUpdate['halaman'] = $page;
        }
        if (!empty($ttdUpdate)) {
            $this->surat->suratTtds()
                ->where('placeholder_key', $key)
                ->update($ttdUpdate);
        }

        $this->surat->refresh();
        if ($this->surat->template_id && $this->surat->template) {
            $this->renderedHtml = $service->renderHtml($this->surat->template, $this->surat->content ?? [], $this->surat);
        } else {
            $this->renderedHtml = $service->renderScratchHtml($this->surat);
        }

        // Jika surat sudah SELESAI, perbarui PDF dokumen-final agar posisi & halaman terbaru ikut tersimpan di PDF
        if ($this->surat->status_surat === 'SELESAI') {
            app(\App\Services\SuratExportService::class)->generateAndAttachDokumenFinal($this->surat);
        }
    }
    protected function getHeaderActions(): array
    {
        $primaryActions = [];
        $secondaryActions = [];

        $unitId = Auth::user()->unit_kerja_id;

        // 1. Actions Finalisasi (Beri Nomor Surat & Unduh PDF Resmi) -> masuk ke Kelola Surat
        $finalisasiActions = $this->getFinalisasiActions();
        foreach ($finalisasiActions as $act) {
            if ($act->getName() === 'download_pdf') {
                $primaryActions[] = $act;
            } else {
                $secondaryActions[] = $act;
            }
        }

        // 2. Download Template Word (.docx)
        if ($this->surat->template_id) {
            $secondaryActions[] = Action::make('download_blank')
                ->label('Unduh Template Asli (Kosong)')
                ->icon('heroicon-o-document')
                ->action(function () {
                    $path = app(\App\Services\DocxTemplateService::class)->downloadBlankDocx($this->surat->template);
                    return response()->download($path, 'Template_Kosong_' . $this->surat->template->nama_template . '.docx');
                });

            $secondaryActions[] = Action::make('download_filled')
                ->label('Unduh Draft Surat (.docx)')
                ->icon('heroicon-o-document-text')
                ->action(function () {
                    $path = app(\App\Services\DocxTemplateService::class)->downloadFilledDocx($this->surat);
                    return response()->download($path, 'Draft_Surat_' . $this->surat->perihal . '.docx');
                });
        }

        // 3. Tombol Perbaiki (jika status REVISI dan unit pengirim pembuat)
          $isActiveRevisiTarget = $this->surat->unit_pengirim_id !== null
                    && $this->surat->status_surat === 'REVISI'
                    && (
                        $this->surat->unit_pengirim_id == $unitId
                        || $this->surat->riwayats->contains(
                            fn($r) => $r->unit_tujuan_id == $unitId
                                && $r->status === 'REVISI'
                                && $r->actioned_at === null
                        )
                    );

                if ($isActiveRevisiTarget) {
                    $primaryActions[] = Action::make('edit')
                        ->label('Perbaiki Surat')
                        ->icon('heroicon-o-pencil')
                        ->color('primary')
                        ->url(\App\Filament\Resources\Surats\Pages\EditSurat::getUrl(['record' => $this->surat]));
                }
        // if ($this->surat->status_surat === 'REVISI' && $this->surat->unit_pengirim_id == $unitId) {
        //     $primaryActions[] = Action::make('edit')
        //         ->label('Perbaiki Surat')
        //         ->icon('heroicon-o-pencil')
        //         ->color('primary')
        //         ->url(\App\Filament\Resources\Surats\Pages\EditSurat::getUrl(['record' => $this->surat]));
        // }

        // 4. Export Surat (.zip)
        $secondaryActions[] = Action::make('export')
            ->label('Export Surat (.zip)')
            ->icon('heroicon-o-arrow-down-tray')
            ->action(fn() => redirect()->route('surat.export', $this->surat));

        // 5. Arsip
        if ($this->surat->status_surat !== 'DRAFT') {
            $secondaryActions[] = $this->getActionArsipkan();
            $secondaryActions[] = $this->getActionArsipInfo();
            $secondaryActions[] = $this->getActionUbahKategoriArsip();
        }

        // 6. Grup Persetujuan & Backtrack
        $isApprovalType = in_array($this->surat->tipe_surat, ['PENGAJUAN', 'TERBITAN']) || !empty($this->surat->approval_path);
        if ($isApprovalType) {
            $hasPendingPersetujuan = $this->surat->riwayats
                ->where('status', 'MENUNGGU')
                ->where('unit_tujuan_id', $unitId)
                ->isNotEmpty();
            $persetujuan = $this->getActionPersetujuan();
            if ($hasPendingPersetujuan) {
                // Tombol Utama: Proses Surat (Setujui & Teruskan / Setujui & Selesai)
                if (isset($persetujuan['group_proses'])) {
                    $primaryActions[] = $persetujuan['group_proses'];
                }
                // Tombol Perbaiki surat untuk Peninjau Aktif / Pihak Tengah
                // HANYA muncul jika surat sedang dalam status REVISI atau pernah dikembalikan ke unit ini
                // $isRevisiOrDikembalikan = $this->surat->unit_pengirim_id !== null
                //     && $this->surat->status_surat === 'REVISI';
                // $isRevisiOrDikembalikan = $this->surat->status_surat === 'REVISI'
                //     || $this->surat->riwayats->contains(fn($r) => $r->unit_tujuan_id == $unitId && in_array($r->status, ['DIKEMBALIKAN', 'REVISI']));

                // $isActiveRevisiTarget = $this->surat->unit_pengirim_id !== null
                //     && $this->surat->status_surat === 'REVISI'
                //     && (
                //         $this->surat->unit_pengirim_id == $unitId
                //         || $this->surat->riwayats->contains(
                //             fn($r) => $r->unit_tujuan_id == $unitId
                //                 && $r->status === 'REVISI'
                //                 && $r->actioned_at === null
                //         )
                //     );

                // if ($isActiveRevisiTarget) {
                //     $primaryActions[] = Action::make('edit')
                //         ->label('Perbaiki Surat')
                //         ->icon('heroicon-o-pencil')
                //         ->color('primary')
                //         ->url(\App\Filament\Resources\Surats\Pages\EditSurat::getUrl(['record' => $this->surat]));
                // }
                // if ($isRevisiOrDikembalikan) {
                //     $primaryActions[] = Action::make('edit_draf_review')
                //         ->label('Perbaiki Surat')
                //         ->icon('heroicon-o-pencil')
                //         ->color('secondary')
                //         ->url(\App\Filament\Resources\Surats\Pages\EditSurat::getUrl(['record' => $this->surat]));
                // }

                // Tombol Sekunder/Kembalikan: Outlined Danger
                if (isset($persetujuan['group_kembalikan'])) {
                    $primaryActions[] = $persetujuan['group_kembalikan'];
                }
            }
            // Terbitkan Surat Balasan dipindahkan ke secondaryActions (Kelola Surat)
            if (isset($persetujuan['terbitan']) && $this->surat->tipe_surat === 'PENGAJUAN') {
                $secondaryActions[] = $persetujuan['terbitan'];
            }
        }

        // 7. Selesai Internal
        if ($this->surat->tipe_surat === 'INTERNAL' && $this->surat->unit_pengirim_id != $unitId) {
            $hasPendingTugas = $this->surat->riwayats
                ->where('status', 'MENUNGGU')
                ->where('unit_tujuan_id', $unitId)
                ->isNotEmpty();
            if ($hasPendingTugas) {
                $internalActions = $this->getActionSelesaiInternal();
                if (isset($internalActions[0])) {
                    $primaryActions[] = $internalActions[0];
                }
            }
        }

        // 8. Disposisi
        $disposisi = $this->getActionDisposisi();
        if (isset($disposisi[0])) {
            $secondaryActions[] = $disposisi[0];
        }
        if (isset($disposisi[1])) {
            $primaryActions[] = $disposisi[1];
        }

        // Render Actions: Primary + Dropdown Kelola Surat
        $actions = array_values(array_filter($primaryActions));

        $filteredSecondary = array_values(array_filter($secondaryActions));
        if (count($filteredSecondary) > 0) {
            $actions[] = ActionGroup::make($filteredSecondary)
                ->label('Kelola Surat')
                ->icon('heroicon-m-ellipsis-vertical')
                ->button()
                ->color('gray');
        }

        return $actions;
    }
    public function openPreview(int $mediaId): void
    {
        $media = Media::findOrFail($mediaId);
        $this->previewIsImage = str_starts_with($media->mime_type, 'image/');

        if (str_starts_with($media->mime_type, 'image/') || $media->mime_type === 'application/pdf') {
            $this->previewUrl = route('media.file', $media->id);
            $this->downloadUrl = route('media.download', $media->id);
        } elseif ($media->getCustomProperty('preview_media_id')) {
            $previewMedia = Media::find($media->getCustomProperty('preview_media_id'));
            $this->previewUrl = route('media.file', $previewMedia->id);
            $this->downloadUrl = route('media.download', $media->id);
        } else {
            $this->previewUrl = null;
            $this->downloadUrl = route('media.download', $media->id);
        }

        $this->dispatch('open-modal', id: 'preview-modal');
    }

    protected function refreshPage(string $message, ?string $body): void
    {
        $this->surat->refresh();
        $this->mount($this->surat);

        Notification::make()
            ->title($message)
            ->body($body)
            ->success()
            ->send();
    }


    protected function updateStatusSurat(): void
    {
        $allDone = $this->surat->disposisis->every(fn($d) => $d->status_disposisi === 'SELESAI');

        $this->surat->update([
            'status_surat' => $allDone ? 'SELESAI' : 'DIPROSES',
        ]);
    }

    protected function resolveJenisTujuanLabel(): string
    {
        $userUnitId = Auth::user()->unit_kerja_id;

        $disposisi = $this->surat
            ->disposisis
            ->firstWhere('unit_tujuan_id', $userUnitId);

        if ($disposisi) {
            $unitAsal = $disposisi->pembuat?->unitKerja?->nama_unit;
            return $unitAsal
                ? 'Disposisi dari ' . $unitAsal
                : 'Disposisi';
        }

        return match ($this->suratUnit?->jenis_tujuan) {
            'UTAMA' => 'Tujuan Utama',
            'TEMBUSAN' => 'Tembusan',
            default => '-',
        };
    }
}
