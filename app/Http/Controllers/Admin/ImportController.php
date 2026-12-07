<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ImportKind;
use App\Http\Controllers\Controller;
use App\Services\DataImportService;
use App\Support\ImportFileException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor massal untuk semua jenis data: unggah file, pratinjau (tanpa menyimpan), lalu konfirmasi.
 * File sementara disimpan di disk lokal dengan nama acak dan hanya dirujuk lewat sesi admin,
 * bukan lewat input. Jenis data yang sedang diimpor ikut tersimpan di sesi.
 */
class ImportController extends Controller
{
    private const SESSION_KEY = 'import_pending';

    private const STALE_UPLOAD_HOURS = 24;

    private const MAX_STATISTIC_FILES = 20;

    private const STATISTIC_FILE_PATTERN = '/export_(scopus|google|wos)_publication_\d{4}/i';

    public function __construct(private readonly DataImportService $importer) {}

    public function index(Request $request): View
    {
        $kind = ImportKind::tryFrom((string) $request->query('jenis')) ?? ImportKind::Karya;

        return view('admin.import.index', ['kind' => $kind, 'kinds' => ImportKind::cases()]);
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $this->allowLongRun();

        $kind = ImportKind::tryFrom((string) $request->input('kind', ImportKind::Karya->value));
        abort_if($kind === null, 404);

        $uploads = $this->validatedUploads($request, $kind);

        $this->discardPending();
        $this->pruneStaleUploads();

        $relative = $kind->acceptsMultipleFiles() ? $this->storeAll($uploads) : $this->storeOne($uploads[0]);
        $extension = strtolower($uploads[0]->getClientOriginalExtension());
        $fileName = implode(', ', array_map(fn (UploadedFile $file): string => $file->getClientOriginalName(), $uploads));
        $options = $kind === ImportKind::Dosen ? ['include_excluded' => $request->boolean('include_excluded')] : [];

        try {
            $report = $this->importer->run($kind, $request->user(), Storage::disk('local')->path($relative), $extension, true, $options);
        } catch (ImportFileException $e) {
            $this->deleteStored($kind, $relative);

            return redirect($this->indexUrl($kind))->withErrors(['file' => $e->getMessage()]);
        }

        session([self::SESSION_KEY => ['kind' => $kind->value, 'path' => $relative, 'ext' => $extension, 'name' => $fileName, 'options' => $options]]);

        return view('admin.import.preview', ['kind' => $kind, 'report' => $report, 'fileName' => $fileName]);
    }

    public function commit(Request $request): View|RedirectResponse
    {
        $this->allowLongRun();

        $pending = session(self::SESSION_KEY);
        $kind = is_array($pending) ? ImportKind::tryFrom((string) ($pending['kind'] ?? '')) : null;
        if ($kind === null || ! Storage::disk('local')->exists($pending['path'])) {
            $this->discardPending();

            return redirect()->route('admin.import.index')
                ->withErrors(['file' => 'Sesi impor berakhir. Unggah file kembali untuk memulai.']);
        }

        $options = (array) ($pending['options'] ?? []);
        if ($kind === ImportKind::Dosen) {
            $options['links'] = $this->confirmedLinks($request);
        }

        try {
            $report = $this->importer->run($kind, $request->user(), Storage::disk('local')->path($pending['path']), (string) $pending['ext'], false, $options);
        } catch (ImportFileException $e) {
            $this->discardPending();

            return redirect($this->indexUrl($kind))->withErrors(['file' => $e->getMessage()]);
        }

        $fileName = (string) $pending['name'];
        $this->discardPending();

        return view('admin.import.result', ['kind' => $kind, 'report' => $report, 'fileName' => $fileName]);
    }

    public function cancel(): RedirectResponse
    {
        $pending = session(self::SESSION_KEY);
        $kind = is_array($pending) ? ImportKind::tryFrom((string) ($pending['kind'] ?? '')) : null;
        $this->discardPending();

        return redirect($this->indexUrl($kind ?? ImportKind::Karya))
            ->with('success', 'Impor dibatalkan. Tidak ada data yang disimpan.');
    }

    public function template(?string $kind = null): BinaryFileResponse
    {
        $importKind = ImportKind::tryFrom($kind ?? ImportKind::Karya->value);
        abort_if($importKind === null || $importKind->templateFile() === null, 404);

        $path = public_path('templates/'.$importKind->templateFile());
        abort_unless(is_file($path), 404);

        return response()->download($path, (string) $importKind->templateDownloadName());
    }

    /**
     * Impor ratusan baris memakai banyak query dalam satu transaksi dan bisa melewati batas 30 detik PHP
     * di production (di terminal tidak ada batas itu). Pelonggaran ini hanya berlaku untuk request impor.
     */
    private function allowLongRun(): void
    {
        set_time_limit(300);
    }

    /** Halaman impor untuk satu jenis data; Karya adalah tab bawaan sehingga URL-nya polos. */
    private function indexUrl(ImportKind $kind): string
    {
        return route('admin.import.index', $kind === ImportKind::Karya ? [] : ['jenis' => $kind->value]);
    }

    /**
     * Validasi unggahan sesuai jenis data. Statistik menerima beberapa file ekspor SINTA sekaligus.
     *
     * @return array<int, UploadedFile>
     */
    private function validatedUploads(Request $request, ImportKind $kind): array
    {
        $extensions = implode(',', $kind->extensions());
        $readable = implode(' atau ', array_map(fn (string $extension): string => '.'.$extension, $kind->extensions()));
        $megabytes = intdiv($kind->maxKilobytes(), 1024);
        $rule = ['file', 'max:'.$kind->maxKilobytes(), 'extensions:'.$extensions];

        if (! $kind->acceptsMultipleFiles()) {
            $request->validate(['file' => ['required', ...$rule]], [
                'file.required' => "Pilih file {$readable} terlebih dahulu.",
                'file.file' => 'File tidak valid.',
                'file.max' => "Ukuran file maksimal {$megabytes} MB.",
                'file.extensions' => "Format file harus {$readable}.",
            ]);

            return [$request->file('file')];
        }

        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.self::MAX_STATISTIC_FILES],
            'files.*' => ['required', ...$rule],
        ], [
            'files.required' => "Pilih file ekspor {$readable} terlebih dahulu.",
            'files.max' => 'Maksimal '.self::MAX_STATISTIC_FILES.' file per impor.',
            'files.*.file' => 'Ada file yang tidak valid.',
            'files.*.max' => "Ukuran tiap file maksimal {$megabytes} MB.",
            'files.*.extensions' => "Semua file harus berformat {$readable}.",
        ]);

        $uploads = array_values($request->file('files'));
        $unrecognized = array_values(array_filter(
            array_map(fn (UploadedFile $file): string => $file->getClientOriginalName(), $uploads),
            fn (string $name): bool => preg_match(self::STATISTIC_FILE_PATTERN, $name) !== 1,
        ));
        if ($unrecognized !== []) {
            abort(redirect($this->indexUrl($kind))->withErrors([
                'files' => 'Nama file harus berpola export_{scopus|google|wos}_publication_{tahun}_...xlsx. Tidak dikenali: '.implode(', ', $unrecognized).'.',
            ]));
        }

        return $uploads;
    }

    private function storeOne(UploadedFile $upload): string
    {
        return $upload->storeAs('imports', Str::uuid()->toString().'.'.strtolower($upload->getClientOriginalExtension()), 'local');
    }

    /**
     * Statistik dibaca dari folder dan jenis serta tahunnya diambil dari nama file, jadi nama asli
     * dipertahankan (dibersihkan dari karakter selain huruf, angka, titik, garis).
     *
     * @param  array<int, UploadedFile>  $uploads
     */
    private function storeAll(array $uploads): string
    {
        $directory = 'imports/'.Str::uuid()->toString();
        foreach ($uploads as $upload) {
            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $upload->getClientOriginalName());
            $upload->storeAs($directory, (string) $safeName, 'local');
        }

        return $directory;
    }

    /**
     * Pasangan SINTA ID dan ID penulis yang dicentang admin di pratinjau (nama mirip yang ternyata orang yang sama).
     *
     * @return array<string, int>
     */
    private function confirmedLinks(Request $request): array
    {
        $validated = $request->validate([
            'links' => ['nullable', 'array', 'max:1000'],
            'links.*' => ['integer', 'min:1'],
        ]);

        $links = [];
        foreach ((array) ($validated['links'] ?? []) as $sintaId => $authorId) {
            $links[(string) $sintaId] = (int) $authorId;
        }

        return $links;
    }

    /** File yang pratinjaunya tidak pernah dikonfirmasi atau dibatalkan, mis. karena sesinya berakhir. */
    private function pruneStaleUploads(): void
    {
        $disk = Storage::disk('local');
        $threshold = now()->subHours(self::STALE_UPLOAD_HOURS)->getTimestamp();

        foreach ($disk->allFiles('imports') as $path) {
            if ($disk->lastModified($path) < $threshold) {
                $disk->delete($path);
            }
        }
        foreach ($disk->directories('imports') as $directory) {
            if ($disk->allFiles($directory) === []) {
                $disk->deleteDirectory($directory);
            }
        }
    }

    private function discardPending(): void
    {
        $pending = session(self::SESSION_KEY);
        if (is_array($pending) && isset($pending['path'])) {
            $kind = ImportKind::tryFrom((string) ($pending['kind'] ?? ''));
            $this->deleteStored($kind ?? ImportKind::Karya, (string) $pending['path']);
        }
        session()->forget(self::SESSION_KEY);
    }

    private function deleteStored(ImportKind $kind, string $relative): void
    {
        $disk = Storage::disk('local');
        if ($kind->acceptsMultipleFiles()) {
            $disk->deleteDirectory($relative);
        } else {
            $disk->delete($relative);
        }
    }
}
