<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Aturan validasi bentuk data karya, dipakai bersama oleh form admin dan impor massal supaya
 * keduanya selalu seragam. Aturan yang butuh database (prodi sesuai fakultas, topik sesuai jenis,
 * dan seterusnya) ada di WorkService.
 */
final class WorkRules
{
    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:5', 'max:500'],
            'abstract' => ['nullable', 'string', 'max:10000'],
            'year' => ['required', 'integer', 'between:1990,'.((int) date('Y') + 1)],
            'type' => ['required', 'in:RESEARCH,PKM'],
<<<<<<< HEAD
            'faculty_id' => ['required', 'integer', 'exists:faculties,id'],
            'study_program_id' => ['required', 'integer', 'exists:study_programs,id'],
=======
            'faculty_id' => ['required_if:type,RESEARCH,PKM', 'nullable', 'integer', 'exists:faculties,id'],
            // Prodi wajib untuk penelitian dan PkM, satu-satunya jenis karya yang diinput admin.
            'study_program_id' => ['required_if:type,RESEARCH,PKM', 'nullable', 'integer', 'exists:study_programs,id'],
>>>>>>> c99af6e9db0da06727ab7edb3b881f599c8e753d
            'detail' => ['nullable', 'string', 'max:2000'],
            'venue' => ['nullable', 'string', 'max:255'],
            'venue_classification' => ['nullable', 'string', 'max:120'],

            'keywords' => ['nullable', 'array', 'max:15'],
            'keywords.*' => ['string', 'min:1', 'max:100'],
            'sdg_numbers' => ['nullable', 'array'],
            'sdg_numbers.*' => ['integer', 'between:1,17'],

            'roadmap_topic_id' => ['nullable', 'integer'],
            'theme_ids' => ['exclude_unless:type,RESEARCH', 'nullable', 'array'],
            'theme_ids.*' => ['integer'],
            'pkm_focus_area_ids' => ['exclude_unless:type,PKM', 'nullable', 'array'],
            'pkm_focus_area_ids.*' => ['integer'],
            'region' => ['exclude_unless:type,PKM', 'nullable', 'in:LOKAL,REGIONAL,NASIONAL,INTERNASIONAL'],
            'partner' => ['exclude_unless:type,PKM', 'nullable', 'string', 'max:255'],
            'source_research_id' => ['exclude_unless:type,PKM', 'nullable', 'integer'],

            'download_url' => ['nullable', 'url:http,https', 'max:2000'],
            'scholar_url' => ['nullable', 'url:http,https', 'max:2000'],
            'scopus_url' => ['nullable', 'url:http,https', 'max:2000'],
            'sinta_url' => ['nullable', 'url:http,https', 'max:2000'],
            'doi' => ['nullable', 'string', 'max:190', 'regex:/^10\.\d{4,9}\/\S+$/'],

            'authors' => ['required', 'array', 'min:1', 'max:30'],
            'authors.*.author_id' => ['nullable', 'integer'],
            'authors.*.name' => ['nullable', 'string', 'max:150'],
            'authors.*.type' => ['nullable', 'in:DOSEN,MAHASISWA,EKSTERNAL'],
            'authors.*.affiliation' => ['nullable', 'string', 'max:190'],
            'corresponding' => ['nullable'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'min.string' => ':attribute minimal :min karakter.',
            'max.string' => ':attribute maksimal :max karakter.',
            'min.array' => 'Isi minimal :min untuk :attribute.',
            'max.array' => ':attribute maksimal :max isian.',
            'between.numeric' => ':attribute harus di antara :min dan :max.',
            'integer' => ':attribute tidak valid.',
            'exists' => ':attribute yang dipilih tidak ditemukan.',
            'in' => ':attribute yang dipilih tidak valid.',
            'url' => ':attribute harus berupa URL http(s) yang valid.',
            'regex' => 'Format :attribute tidak valid (contoh: 10.1234/contoh).',
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'title' => 'Judul', 'abstract' => 'Abstrak', 'year' => 'Tahun', 'type' => 'Tipe karya',
            'faculty_id' => 'Fakultas', 'study_program_id' => 'Program studi',
            'venue' => 'Nama jurnal', 'venue_classification' => 'Klasifikasi jurnal',
            'keywords' => 'Kata kunci', 'sdg_numbers' => 'SDG',
            'roadmap_topic_id' => 'Topik roadmap', 'theme_ids' => 'Tema penelitian',
            'pkm_focus_area_ids' => 'Bidang fokus PkM', 'region' => 'Wilayah', 'partner' => 'Mitra',
            'download_url' => 'Tautan sumber', 'detail' => 'Keterangan', 'scholar_url' => 'Tautan Google Scholar',
            'scopus_url' => 'Tautan Scopus', 'sinta_url' => 'Tautan SINTA', 'doi' => 'DOI',
            'authors' => 'Penulis', 'authors.*.name' => 'Nama penulis', 'authors.*.type' => 'Tipe penulis',
        ];
    }
}
