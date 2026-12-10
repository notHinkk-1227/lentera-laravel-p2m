<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AuthorType;
use App\Enums\WorkSource;
use App\Models\User;
use App\Models\Work;
use App\Repositories\WorkRepository;
use App\Support\AuthorMatch;

/**
 * Input manual buku dan HKI oleh admin. Dosen penulis dicocokkan lewat nama dengan aturan yang ketat:
 * hanya nama yang sama persis (atau alias yang sudah dikenal) yang diterima, supaya salah ketik tidak
 * diam-diam menautkan karya ke dosen lain atau membuat penulis baru.
 */
class BookHkiService
{
    public function __construct(
        private readonly WorkRepository $works,
        private readonly AuthorResolver $resolver,
    ) {}

    /**
     * Cocokkan daftar nama dosen (satu per baris) dengan data penulis.
     *
     * @return array{ids: array<int, int>, errors: array<int, string>}
     */
    public function resolveLecturers(?string $names): array
    {
        $ids = [];
        $errors = [];

        foreach (array_filter(array_map('trim', preg_split('/\R/u', (string) $names) ?: [])) as $name) {
            $match = $this->resolver->resolve($name, AuthorType::Dosen, create: false, learn: false);

            if ($match->author === null && $match->isAmbiguous()) {
                $errors[] = $match->candidates === []
                    ? "Nama \"{$name}\" tidak valid."
                    : "Nama \"{$name}\" cocok dengan lebih dari satu dosen: ".implode(', ', $match->candidates).'. Tulis lebih lengkap.';
            } elseif ($match->author === null) {
                $errors[] = "Dosen \"{$name}\" belum ada di data penulis. Tambahkan dulu di menu Penulis.";
            } elseif ($match->how === AuthorMatch::FUZZY) {
                $errors[] = "Nama \"{$name}\" mirip dengan \"{$match->author->name}\", tetapi tidak sama persis. Tulis persis seperti di data penulis.";
            } elseif (! in_array($match->author->id, $ids, true)) {
                $ids[] = $match->author->id;
            }
        }

        return ['ids' => $ids, 'errors' => $errors];
    }

    /**
     * @param  array{type: string, title: string, year: int|string, detail?: ?string, authors_text?: ?string}  $data
     * @param  array<int, int>  $authorIds
     */
    public function create(User $admin, array $data, array $authorIds): Work
    {
        return $this->works->create($this->attributes($data, $authorIds) + [
            'source' => WorkSource::Manual->value,
            'created_by' => $admin->id,
        ]);
    }

    /**
     * @param  array{type: string, title: string, year: int|string, detail?: ?string, authors_text?: ?string}  $data
     * @param  array<int, int>  $authorIds
     */
    public function update(Work $work, array $data, array $authorIds): Work
    {
        return $this->works->update($work, $this->attributes($data, $authorIds));
    }

    public function delete(Work $work): void
    {
        $this->works->delete($work);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $authorIds
     * @return array<string, mixed>
     */
    private function attributes(array $data, array $authorIds): array
    {
        return [
            'type' => $data['type'],
            'title' => $data['title'],
            'year' => (int) $data['year'],
            'detail' => $data['detail'] ?? null,
            'authors_text' => $data['authors_text'] ?? null,
            'authors' => array_map(fn (int $id): array => ['author_id' => $id], $authorIds),
        ];
    }
}
