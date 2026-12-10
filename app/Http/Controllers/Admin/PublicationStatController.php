<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PublicationStat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Kelola angka publikasi universitas per sumber, tahun, dan kategori satu per satu. Untuk banyak
 * sekaligus dari file ekspor SINTA, pakai impor massal.
 */
class PublicationStatController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'source' => ['nullable', 'in:'.implode(',', array_keys(PublicationStat::SOURCES))],
            'year' => ['nullable', 'integer', 'between:1990,2100'],
        ]);

        $stats = PublicationStat::query()
            ->when(filled($filters['source'] ?? null), fn ($q) => $q->where('source', $filters['source']))
            ->when(filled($filters['year'] ?? null), fn ($q) => $q->where('year', (int) $filters['year']))
            ->orderByDesc('year')->orderBy('source')->orderBy('category')
            ->paginate(30)->withQueryString();

        return view('admin.publication-stats.index', compact('stats', 'filters'));
    }

    public function create(): View
    {
        return view('admin.publication-stats.form', ['stat' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        PublicationStat::create($this->validated($request, null));

        return redirect()->route('admin.publication-stats.index')->with('success', 'Angka statistik ditambahkan.');
    }

    public function edit(int $id): View
    {
        return view('admin.publication-stats.form', ['stat' => PublicationStat::query()->findOrFail($id)]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        PublicationStat::query()->findOrFail($id)->update($this->validated($request, $id));

        return redirect()->route('admin.publication-stats.index')->with('success', 'Angka statistik diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        PublicationStat::query()->findOrFail($id)->delete();

        return redirect()->route('admin.publication-stats.index')->with('success', 'Angka statistik dihapus.');
    }

    /**
     * Kategori ditulis huruf besar (ALL, Q1, S2, CORE, "-"); kosong berarti ALL. Jumlah baris di file ekspor,
     * bila dikosongkan, dianggap sama dengan jumlah karya.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?int $ignoreId): array
    {
        $request->merge(['category' => mb_strtoupper(trim((string) $request->input('category'))) ?: 'ALL']);

        $data = $request->validate([
            'source' => ['required', 'in:'.implode(',', array_keys(PublicationStat::SOURCES))],
            'year' => ['required', 'integer', 'between:1990,'.((int) date('Y') + 1)],
            'category' => [
                'required', 'string', 'max:20',
                Rule::unique('publication_stats', 'category')
                    ->where(fn ($query) => $query->where('source', $request->input('source'))->where('year', (int) $request->input('year')))
                    ->ignore($ignoreId),
            ],
            'documents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'rows_exported' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'citations' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ], [
            'source.required' => 'Sumber wajib dipilih.',
            'source.in' => 'Sumber tidak valid.',
            'year.required' => 'Tahun wajib diisi.',
            'year.integer' => 'Tahun tidak valid.',
            'year.between' => 'Tahun harus di antara :min dan :max.',
            'category.unique' => 'Angka untuk sumber, tahun, dan kategori ini sudah ada. Ubah yang sudah ada.',
            'category.max' => 'Kategori maksimal :max karakter.',
            'documents.required' => 'Jumlah karya wajib diisi.',
            'documents.integer' => 'Jumlah karya harus berupa angka.',
            'documents.min' => 'Jumlah karya tidak boleh negatif.',
        ]);

        return [
            ...$data,
            'rows_exported' => $data['rows_exported'] ?? $data['documents'],
            'citations' => $data['citations'] ?? 0,
            'exported_on' => now()->toDateString(),
        ];
    }
}
