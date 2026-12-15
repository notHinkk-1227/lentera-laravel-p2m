<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Matching words untuk 17 SDG: kata (Indonesia dan Inggris) yang menandakan sebuah karya terkait
 * SDG tertentu. Dipakai Riset Match dan perkiraan SDG di profil dosen.
 *
 * Kata dicocokkan dari awal kata di teks, jadi "pendidik" mengenai "pendidikan" tetapi "daya"
 * tidak mengenai "pemberdayaan". Kata sampai 3 huruf (mis. "ai", "sme") harus berdiri sendiri.
 * Hasilnya perkiraan dari teks, bukan klasifikasi resmi.
 */
final class SdgKeywords
{
    /** @var array<int, array<int, string>> */
    public const WORDS = [
        1 => [
            'kemiskinan', 'miskin', 'prasejahtera', 'dhuafa', 'mustahik', 'zakat', 'bantuan sosial',
            'kesejahteraan sosial', 'pemberdayaan ekonomi', 'ekonomi keluarga', 'usaha mikro', 'wirausaha pemula',
            'poverty', 'poor',
        ],
        2 => [
            'pangan', 'pertanian', 'petani', 'tani', 'agribisnis', 'gizi', 'stunting', 'panen', 'beras', 'padi',
            'ternak', 'peternak', 'budidaya', 'pupuk', 'hortikultura', 'makanan', 'olahan', 'singkong', 'sapi', 'domba',
            'agriculture', 'agricultural', 'farm', 'food', 'nutrition', 'hunger',
        ],
        3 => [
            'kesehatan', 'sehat', 'medis', 'penyakit', 'antibiotik', 'klinis', 'rumah sakit', 'pasien', 'perawat',
            'posyandu', 'stunting', 'gizi', 'psikologis', 'farmasi', 'obat',
            'health', 'healthcare', 'medical', 'disease', 'nurse', 'hospital', 'patient', 'well-being', 'wellbeing',
        ],
        4 => [
            'pendidikan', 'pendidik', 'pembelajaran', 'belajar', 'mengajar', 'pengajaran', 'siswa', 'sekolah',
            'mahasiswa', 'guru', 'kurikulum', 'literasi', 'pesantren', 'santri', 'paud', 'kuliah', 'perkuliahan',
            'perpustakaan', 'pustaka', 'toefl', 'vokasi', 'keterampilan', 'kompetensi', 'sd', 'sdn', 'smp', 'smpn',
            'sma', 'sman', 'smk',
            'education', 'educational', 'teaching', 'teacher', 'student', 'school', 'learner', 'literacy',
            'curriculum', 'e-learning', 'elearning', 'online learning', 'distance learning', 'library', 'vocational',
            'skill', 'competenc',
        ],
        5 => [
            'gender', 'perempuan', 'wanita', 'ibu rumah tangga', 'kelompok ibu', 'pkk', 'up2k', 'kesetaraan gender',
            'women', 'woman', 'female', 'housewive', 'work-family',
        ],
        6 => [
            'air bersih', 'air minum', 'kualitas air', 'distribusi air', 'sanitasi', 'irigasi', 'filtrasi', 'drainase',
            'hidrologi', 'limbah cair', 'desalinasi', 'pmpa',
            'clean water', 'sanitation', 'water',
        ],
        7 => [
            'energi', 'listrik', 'surya', 'terbarukan', 'pikohidro', 'mikrohidro', 'turbin', 'biogas', 'pembangkit',
            'pltph', 'pltu',
            'energy', 'renewable', 'solar', 'electric', 'power plant', 'cooling load',
        ],
        8 => [
            'umkm', 'ukm', 'usaha', 'pelaku usaha', 'wirausaha', 'kewirausahaan', 'berwirausaha', 'ekonomi',
            'perekonomian', 'keuangan', 'bisnis', 'pemasaran', 'tenaga kerja', 'pekerja', 'karyawan', 'pegawai',
            'pekerjaan', 'kerja', 'pariwisata', 'wisata', 'koperasi', 'bumdes', 'pendapatan', 'investasi', 'saham',
            'akuntansi', 'daya saing', 'perusahaan', 'ekonomi kreatif', 'produktivitas', 'harga pokok', 'laba',
            'dividen', 'pedagang', 'perbankan', 'bank', 'hotel', 'perhotelan', 'branding',
            'msme', 'msmes', 'sme', 'smes', 'entrepreneur', 'technopreneur', 'economic', 'financial', 'finance',
            'business', 'marketing', 'employee', 'job', 'employment', 'tourism', 'tourist', 'cooperative',
            'investment', 'stock', 'accounting', 'competitive', 'company', 'firm', 'profit', 'dividend',
            'hospitality',
        ],
        9 => [
            'teknologi', 'digital', 'digitalisasi', 'inovasi', 'industri', 'infrastruktur', 'sistem informasi',
            'aplikasi', 'website', 'web', 'kecerdasan buatan', 'siber', 'konstruksi', 'jalan', 'jembatan', 'pelabuhan',
            'mesin', 'teknologi tepat guna', 'manufaktur', 'rekayasa', 'robot', 'otomatis',
            'sistem pendukung keputusan', 'startup', 'design thinking',
            'technology', 'technological', 'innovation', 'innovative', 'industry', 'industrial', 'infrastructure',
            'information system', 'software', 'artificial intelligence', 'ai', 'iot', 'internet of things',
            'blockchain', 'machine learning', 'deep learning', 'data mining', 'big data', 'cloud', 'cyber', 'chatbot',
            'e-commerce', 'ecommerce', 'marketplace', 'construction', 'manufacturing', 'engineering',
            'decision support', 'fintech', 'financial technology',
        ],
        10 => [
            'kesenjangan', 'ketimpangan', 'inklusi', 'inklusif', 'disabilitas', 'difabel', 'tunarungu', 'tunawicara',
            'tunanetra', 'netra', 'penyandang', 'migran', 'imigran', 'diaspora',
            'impairment', 'impaired', 'disabilit', 'inclusive', 'inclusion', 'inequalit', 'migrant',
        ],
        11 => [
            'perkotaan', 'kota berkelanjutan', 'permukiman', 'perumahan', 'transportasi', 'ruang terbuka hijau', 'rth',
            'bangunan', 'gedung', 'infrastruktur hijau', 'bencana', 'mitigasi', 'banjir', 'gempa', 'pelestarian',
            'warisan budaya', 'kebudayaan', 'tradisional', 'adat', 'batik', 'wayang', 'seni tari', 'desa wisata',
            'grafis lingkungan',
            'smart city', 'transportation', 'green building', 'building', 'disaster', 'flood', 'earthquake', 'urban',
            'housing', 'heritage', 'cultural',
        ],
        12 => [
            'limbah', 'sampah', 'daur ulang', 'kompos', 'komposter', 'takakura', 'ekonomi sirkular', 'berkelanjutan',
            'keberlanjutan', 'kemasan', 'konsumsi', 'organik', 'boikot', 'pasca panen', 'penyimpanan',
            'recycle', 'recycling', 'circular', 'sustainab', 'packaging', 'consumption', 'green accounting', 'esg',
            'csr', 'waste', 'boycott',
        ],
        13 => [
            'iklim', 'perubahan iklim', 'karbon', 'emisi', 'pemanasan global', 'biopori', 'penghijauan', 'reboisasi',
            'hijau',
            'climate', 'carbon', 'emission', 'co2', 'global warming', 'green', 'solar cell', 'environmental',
        ],
        14 => [
            'laut', 'lautan', 'kelautan', 'pesisir', 'perikanan', 'nelayan', 'maritim', 'udang', 'mangrove', 'terumbu',
            'marine', 'ocean', 'coastal', 'fisheries', 'fishery', 'blue economy',
        ],
        15 => [
            'hutan', 'kehutanan', 'biodiversitas', 'keanekaragaman hayati', 'konservasi', 'satwa', 'reboisasi',
            'lahan kritis', 'pohon',
            'forest', 'deforest', 'biodiversity',
        ],
        16 => [
            'tata kelola', 'pemerintah', 'pemerintahan', 'hukum', 'badan hukum', 'keadilan', 'transparansi',
            'akuntabilitas', 'korupsi', 'kecurangan', 'audit', 'auditor', 'kebijakan publik', 'pelayanan publik',
            'sektor publik', 'birokrasi', 'perdamaian', 'kekerasan', 'kelembagaan', 'perlindungan data',
            'data pribadi', 'privasi', 'ujaran kebencian', 'politik', 'pemilu', 'pemilih', 'aparatur',
            'administrasi desa', 'kearsipan', 'arsip', 'pengendalian internal', 'etika', 'polri', 'militer', 'negara',
            'perlindungan konsumen',
            'governance', 'government', 'e-government', 'transparency', 'accountability', 'corruption', 'fraud',
            'public policy', 'public service', 'public sector', 'law', 'legal', 'justice', 'institution', 'privacy',
            'hate speech', 'political', 'election', 'voter', 'internal control', 'ethic', 'consumer protection',
        ],
        17 => [
            'kemitraan', 'kerja sama', 'kerjasama', 'kolaborasi', 'pajak', 'perpajakan', 'coretax', 'cortax', 'ekspor',
            'impor', 'perdagangan internasional', 'pasar internasional', 'internasional', 'bea cukai', 'investasi asing',
            'sdgs',
            'partnership', 'collaboration', 'tax', 'taxpayer', 'export', 'import', 'international trade', 'trade',
            'international', 'foreign',
        ],
    ];

    /** @var array<int, string>|null */
    private static ?array $patterns = null;

    /**
     * SDG yang cocok dengan teks, beserta kata kamus yang ditemukan.
     *
     * @return array<int, array<int, string>> nomor SDG => kata yang cocok, urut nomor SDG
     */
    public static function match(string $text): array
    {
        $text = mb_strtolower($text);
        $found = [];

        foreach (self::patterns() as $number => $pattern) {
            if (preg_match_all($pattern, $text, $matches) > 0) {
                $found[$number] = array_values(array_unique($matches[0]));
            }
        }

        return $found;
    }

    /** @return array<int, string> */
    private static function patterns(): array
    {
        if (self::$patterns !== null) {
            return self::$patterns;
        }

        $patterns = [];
        foreach (self::WORDS as $number => $words) {
            // Kata panjang dulu supaya "ekonomi kreatif" menang atas "ekonomi".
            usort($words, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
            $alternatives = array_map(
                fn (string $word): string => preg_quote($word, '/').(mb_strlen($word) <= 3 ? '(?![\p{L}\p{N}])' : ''),
                array_unique($words),
            );
            $patterns[$number] = '/(?<![\p{L}\p{N}])(?:'.implode('|', $alternatives).')/u';
        }

        return self::$patterns = $patterns;
    }
}
