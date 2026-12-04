<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\HkiBukuImportService;
use App\Support\ImportFileException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor HKI dan buku dari ekspor SINTA (Export Book dan Export IPR): unggah, pratinjau tanpa
 * menyimpan, lalu konfirmasi. File sementara disimpan di disk lokal dengan nama acak dan hanya
 * dirujuk lewat sesi admin, bukan lewat input.
 */
class HkiBukuImportController extends Controller
{
    private const SESSION_KEY = 'hki_buku_import_pending';

    private const STALE_UPLOAD_HOURS = 24;

    public function __construct(private readonly HkiBukuImportService $importer) {}

    public function index(): View
    {
        return view('admin.hki-buku.index');
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:6'],
            'files.*' => ['file', 'max:5120', 'extensions:xlsx,csv'],
        ], [
            'files.required' => 'Pilih file ekspor SINTA (.xlsx) terlebih dahulu.',
            'files.min' => 'Pilih file ekspor SINTA (.xlsx) terlebih dahulu.',
            'files.max' => 'Maksimal 6 file sekaligus.',
            'files.*.file' => 'File tidak valid.',
            'files.*.max' => 'Ukuran tiap file maksimal 5 MB.',
            'files.*.extensions' => 'Format file harus .xlsx atau .csv.',
        ]);

        $this->discardPending();
        $this->pruneStaleUploads();

        $stored = [];
        foreach ((array) $request->file('files') as $upload) {
            $extension = strtolower($upload->getClientOriginalExtension());
            $relative = $upload->storeAs('imports', Str::uuid()->toString().'.'.$extension, 'local');
            $stored[] = ['path' => (string) $relative, 'ext' => $extension, 'name' => $upload->getClientOriginalName()];
        }

        try {
            $result = $this->importer->plan($this->absolute($stored));
        } catch (ImportFileException $e) {
            $this->deleteFiles($stored);

            return redirect()->route('admin.hki-buku.index')->withErrors(['files' => $e->getMessage()]);
        }

        session([self::SESSION_KEY => $stored]);

        return view('admin.hki-buku.preview', ['result' => $result]);
    }

    public function commit(): View|RedirectResponse
    {
        $pending = session(self::SESSION_KEY);
        if (! is_array($pending) || $pending === [] || ! $this->allExist($pending)) {
            $this->discardPending();

            return redirect()->route('admin.hki-buku.index')
                ->withErrors(['files' => 'Sesi impor berakhir. Unggah file kembali untuk memulai.']);
        }

        try {
            $result = $this->importer->commit($this->absolute($pending));
        } catch (ImportFileException $e) {
            $this->discardPending();

            return redirect()->route('admin.hki-buku.index')->withErrors(['files' => $e->getMessage()]);
        }

        $this->discardPending();

        return view('admin.hki-buku.result', ['result' => $result]);
    }

    public function cancel(): RedirectResponse
    {
        $this->discardPending();

        return redirect()->route('admin.hki-buku.index')->with('success', 'Impor dibatalkan. Tidak ada data yang disimpan.');
    }

    /** Template kosong (buku atau hki) berformat sama dengan ekspor SINTA. */
    public function template(string $jenis): BinaryFileResponse
    {
        abort_unless(in_array($jenis, ['buku', 'hki'], true), 404);

        $path = public_path("templates/template-impor-{$jenis}.xlsx");
        abort_unless(is_file($path), 404);

        return response()->download($path, "template-impor-{$jenis}-lentera.xlsx");
    }

    /**
     * @param  array<int, array{path: string, ext: string, name: string}>  $stored
     * @return array<int, array{path: string, ext: string, name: string}>
     */
    private function absolute(array $stored): array
    {
        return array_map(fn (array $file): array => [
            'path' => Storage::disk('local')->path($file['path']),
            'ext' => $file['ext'],
            'name' => $file['name'],
        ], $stored);
    }

    /** @param  array<int, array{path: string}>  $stored */
    private function allExist(array $stored): bool
    {
        foreach ($stored as $file) {
            if (! isset($file['path']) || ! Storage::disk('local')->exists($file['path'])) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<int, array{path: string}>  $stored */
    private function deleteFiles(array $stored): void
    {
        foreach ($stored as $file) {
            Storage::disk('local')->delete($file['path']);
        }
    }

    /** File yang pratinjaunya tidak pernah dikonfirmasi atau dibatalkan, mis. karena sesinya berakhir. */
    private function pruneStaleUploads(): void
    {
        $disk = Storage::disk('local');
        $threshold = now()->subHours(self::STALE_UPLOAD_HOURS)->getTimestamp();

        foreach ($disk->files('imports') as $path) {
            if ($disk->lastModified($path) < $threshold) {
                $disk->delete($path);
            }
        }
    }

    private function discardPending(): void
    {
        $pending = session(self::SESSION_KEY);
        if (is_array($pending)) {
            $this->deleteFiles(array_filter($pending, fn ($file): bool => is_array($file) && isset($file['path'])));
        }
        session()->forget(self::SESSION_KEY);
    }
}
