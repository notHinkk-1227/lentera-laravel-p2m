<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\WorkExcelImportService;
use App\Support\ImportFileException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor massal karya: unggah file, pratinjau (tanpa menyimpan), lalu konfirmasi. File sementara
 * disimpan di disk lokal dengan nama acak dan hanya dirujuk lewat sesi admin, bukan lewat input.
 */
class ImportController extends Controller
{
    private const SESSION_KEY = 'import_pending';

    private const STALE_UPLOAD_HOURS = 24;

    public function __construct(private readonly WorkExcelImportService $importer) {}

    public function index(): View
    {
        return view('admin.import.index', ['pending' => session(self::SESSION_KEY)]);
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv'],
        ], [
            'file.required' => 'Pilih file .xlsx atau .csv terlebih dahulu.',
            'file.file' => 'File tidak valid.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
            'file.extensions' => 'Format file harus .xlsx atau .csv.',
        ]);

        $this->discardPending();
        $this->pruneStaleUploads();

        $upload = $request->file('file');
        $extension = strtolower($upload->getClientOriginalExtension());
        $relative = $upload->storeAs('imports', Str::uuid()->toString().'.'.$extension, 'local');

        try {
            $report = $this->importer->run($request->user(), Storage::disk('local')->path($relative), $extension, true);
        } catch (ImportFileException $e) {
            Storage::disk('local')->delete($relative);

            return redirect()->route('admin.import.index')->withErrors(['file' => $e->getMessage()]);
        }

        session([self::SESSION_KEY => ['path' => $relative, 'ext' => $extension, 'name' => $upload->getClientOriginalName()]]);

        return view('admin.import.preview', ['report' => $report, 'fileName' => $upload->getClientOriginalName()]);
    }

    public function commit(Request $request): View|RedirectResponse
    {
        $pending = session(self::SESSION_KEY);
        if (! is_array($pending) || ! Storage::disk('local')->exists($pending['path'])) {
            $this->discardPending();

            return redirect()->route('admin.import.index')
                ->withErrors(['file' => 'Sesi impor berakhir. Unggah file kembali untuk memulai.']);
        }

        try {
            $report = $this->importer->run($request->user(), Storage::disk('local')->path($pending['path']), $pending['ext'], false);
        } catch (ImportFileException $e) {
            $this->discardPending();

            return redirect()->route('admin.import.index')->withErrors(['file' => $e->getMessage()]);
        }

        $fileName = $pending['name'];
        $this->discardPending();

        return view('admin.import.result', ['report' => $report, 'fileName' => $fileName]);
    }

    public function cancel(): RedirectResponse
    {
        $this->discardPending();

        return redirect()->route('admin.import.index')->with('success', 'Impor dibatalkan. Tidak ada data yang disimpan.');
    }

    public function template(): BinaryFileResponse
    {
        $path = public_path('templates/template-data-karya.xlsx');
        abort_unless(is_file($path), 404);

        return response()->download($path, 'template-data-karya-lentera.xlsx');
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
        if (is_array($pending) && isset($pending['path'])) {
            Storage::disk('local')->delete($pending['path']);
        }
        session()->forget(self::SESSION_KEY);
    }
}
