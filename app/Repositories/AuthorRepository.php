<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\AuthorType;
use App\Enums\PageViewSubject;
use App\Models\Author;
use App\Models\AuthorAlias;
use App\Models\LecturerProfile;
use App\Models\PageView;
use App\Repositories\Concerns\EscapesLike;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Akses data penulis. Memutuskan "nama ini siapa" bukan tugas kelas ini, melainkan AuthorResolver.
 */
class AuthorRepository
{
    use EscapesLike;

    public function getAll(): Collection
    {
        return Author::query()->orderBy('name')->get();
    }

    public function findById(int $id): ?Author
    {
        return Author::query()->with('lecturerProfile.studyProgram.faculty')->find($id);
    }

    /**
     * Cari penulis yang sudah terdaftar menurut nama atau salah satu aliasnya (untuk memilih penulis
     * di form input admin). Hasil dibatasi agar dropdown tetap ringan.
     */
    public function searchByName(string $term, int $limit = 10): Collection
    {
        $like = $this->likeContains(trim($term));

        return Author::query()->with('lecturerProfile')
            ->where(function ($query) use ($like): void {
                $query->whereRaw("authors.name LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereIn('authors.id', AuthorAlias::query()->select('author_id')->whereRaw("alias LIKE ? ESCAPE '\\'", [$like]));
            })
            ->orderBy('name')->limit($limit)->get();
    }

    /**
     * Daftar penulis untuk halaman kelola penulis, dengan jumlah karyanya.
     *
     * @param  array{type?:?string}  $filters
     */
    public function paginateForAdmin(?string $query = null, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return Author::query()->with(['lecturerProfile.studyProgram', 'lecturerProfile.faculty'])->withCount(['works', 'aliases'])
            ->when(filled($query), fn ($q) => $q->whereRaw("authors.name LIKE ? ESCAPE '\\'", [$this->likeContains(trim((string) $query))]))
            ->when(filled($filters['type'] ?? null), fn ($q) => $q->where('authors.type', (string) $filters['type']))
            ->orderBy('authors.name')->paginate($perPage);
    }

    /**
     * Simpan penulis. Untuk DOSEN, profil dosennya (prodi, gelar, tampil publik) disimpan bersama;
     * profil dibuat bila belum ada.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Author
    {
        return DB::transaction(function () use ($data): Author {
            $author = Author::create([
                'name' => $data['name'], 'type' => $data['type'],
                'affiliation' => $data['affiliation'] ?? null, 'orcid' => $data['orcid'] ?? null,
            ]);
            if (($data['type'] ?? null) === AuthorType::Dosen->value) {
                $this->saveProfile($author, $data);
            }

            return $author;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Author $author, array $data): Author
    {
        return DB::transaction(function () use ($author, $data): Author {
            $author->update([
                'name' => $data['name'] ?? $author->name,
                'type' => $data['type'] ?? $author->type->value,
                'affiliation' => array_key_exists('affiliation', $data) ? $data['affiliation'] : $author->affiliation,
            ]);
            if ($author->type === AuthorType::Dosen || $author->lecturerProfile !== null) {
                $this->saveProfile($author, $data);
            }

            return $author->refresh();
        });
    }

    /** Jumlah karya yang memakai penulis ini; penulis yang dipakai tidak boleh dihapus. */
    /**
     * Ringkasan profil dosen untuk dasbor admin: berapa yang tampil di MAESTRO, dan dari yang tampil
     * berapa yang sudah punya foto dan bio.
     *
     * @return array{total: int, public: int, with_photo: int, with_bio: int}
     */
    public function lecturerOverview(): array
    {
        $public = LecturerProfile::query()->where('is_public', true);

        return [
            'total' => LecturerProfile::query()->count(),
            'public' => (clone $public)->count(),
            'with_photo' => (clone $public)->whereNotNull('photo_url')->where('photo_url', '!=', '')->count(),
            'with_bio' => (clone $public)->whereNotNull('bio')->where('bio', '!=', '')->count(),
        ];
    }

    public function usageCount(int $id): int
    {
        return (int) DB::table('work_authors')->where('author_id', $id)->count();
    }

    /** @return array<string, int> sinta_id => id penulis */
    public function mapSintaToId(): array
    {
        return LecturerProfile::query()->whereNotNull('sinta_id')->pluck('author_id', 'sinta_id')
            ->map(fn ($id): int => (int) $id)->all();
    }

    public function delete(int $id): void
    {
        Author::query()->whereKey($id)->delete();
        PageView::forgetSubject(PageViewSubject::Author, $id);
    }

    /**
     * Gabungkan penulis ganda: semua karya $from dipindah ke $into, nama $from (dan aliasnya)
     * menjadi alias $into, lalu baris $from dihapus. Bila hanya $from yang punya profil dosen,
     * profilnya ikut dipindah; bila keduanya punya profil, penggabungan ditolak.
     */
    public function merge(Author $from, Author $into): Author
    {
        if ($from->is($into)) {
            throw new InvalidArgumentException('Tidak bisa menggabungkan penulis dengan dirinya sendiri.');
        }
        $from->loadMissing('lecturerProfile');
        $into->loadMissing('lecturerProfile');
        if ($from->lecturerProfile !== null && $into->lecturerProfile !== null) {
            throw new InvalidArgumentException('Kedua penulis sama-sama punya profil dosen; tentukan satu yang dipertahankan lewat data dosen.');
        }

        return DB::transaction(function () use ($from, $into): Author {
            $onSameWork = DB::table('work_authors')->where('author_id', $into->id)->pluck('work_id');
            DB::table('work_authors')->where('author_id', $from->id)->whereIn('work_id', $onSameWork)->delete();
            DB::table('work_authors')->where('author_id', $from->id)->update(['author_id' => $into->id]);

            if ($from->lecturerProfile !== null) {
                DB::table('lecturer_profiles')->where('author_id', $from->id)->update(['author_id' => $into->id]);
                DB::table('page_views')->where('subject_type', PageViewSubject::Author->value)->where('subject_id', $from->id)->delete();
            }

            DB::table('author_aliases')->where('author_id', $from->id)->update(['author_id' => $into->id]);
            $fromKey = $from->name_key;
            $fromName = $from->name;
            $orcid = $from->orcid;
            $affiliation = $from->affiliation;
            Author::query()->whereKey($from->id)->delete();
            PageView::forgetSubject(PageViewSubject::Author, $from->id);

            if ($fromKey !== '' && $fromKey !== $into->name_key && ! AuthorAlias::query()->where('alias_key', $fromKey)->exists()) {
                AuthorAlias::create(['author_id' => $into->id, 'alias' => mb_substr($fromName, 0, 150), 'origin' => 'MANUAL']);
            }
            if ($into->orcid === null && $orcid !== null) {
                $into->update(['orcid' => $orcid]);
            }
            if ($into->affiliation === null && $affiliation !== null) {
                $into->update(['affiliation' => $affiliation]);
            }

            return $into->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    private function saveProfile(Author $author, array $data): void
    {
        $profile = $author->lecturerProfile ?? new LecturerProfile(['author_id' => $author->id]);
        $fields = array_intersect_key($data, array_flip([
            'study_program_id', 'title_prefix', 'title_suffix',
            'sinta_id', 'scholar_id', 'scopus_author_id', 'academic_rank', 'education',
            'bio', 'photo_url',
            'sinta_score_overall', 'sinta_score_3yr', 'scopus_docs', 'scopus_citations', 'scopus_h_index',
            'gs_docs', 'gs_citations', 'gs_h_index', 'wos_docs', 'wos_citations', 'wos_h_index', 'garuda_docs',
        ]));
        if (! $profile->exists) {
            $profile->slug = $this->uniqueSlug($author->name);
            $profile->is_public = false;
        }
        if (array_key_exists('is_public', $data) && $profile->exists) {
            $profile->is_public = (bool) $data['is_public'];
        }
        $profile->fill($fields)->save();
        $author->unsetRelation('lecturerProfile');
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'dosen';
        $slug = $base;
        $i = 2;
        while (LecturerProfile::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
