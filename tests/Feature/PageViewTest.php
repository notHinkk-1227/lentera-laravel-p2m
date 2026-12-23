<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PageViewSubject;
use App\Enums\Role;
use App\Enums\WorkType;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\PageView;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\AuthorRepository;
use App\Repositories\MaestroRepository;
use App\Repositories\PageViewRepository;
use App\Repositories\WorkRepository;
use App\Services\PageViewService;
use Database\Seeders\SdgSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Pencatatan kunjungan harian, peringkat karya dan dosen, klasifikasi fakultas, dan komponen beranda. */
class PageViewTest extends TestCase
{
    use RefreshDatabase;

    private Faculty $teknik;

    private Faculty $ekonomi;

    private StudyProgram $program;

    private User $admin;

    private Author $andi;

    private Author $farah;

    private PageViewRepository $views;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SdgSeeder::class);
        $this->views = new PageViewRepository;
        $this->teknik = Faculty::create(['name' => 'Teknik']);
        $this->ekonomi = Faculty::create(['name' => 'Ekonomi']);
        $this->program = StudyProgram::create(['faculty_id' => $this->teknik->id, 'name' => 'Teknik Informatika']);
        $this->admin = User::create(['name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin]);

        $this->andi = $this->makeDosen('Andi Wijaya', 'andi-wijaya', $this->teknik, hIndex: 12, citations: 300);
        $this->farah = $this->makeDosen('Farah Amelia', 'farah-amelia', $this->ekonomi, hIndex: 20, citations: 150);
    }

    private function makeDosen(string $name, string $slug, Faculty $faculty, int $hIndex = 0, int $citations = 0, bool $public = true): Author
    {
        return Fixtures::lecturer($name, $slug, $public, $faculty, ['scopus_h_index' => $hIndex, 'scopus_citations' => $citations]);
    }

    private function makeArticle(string $title, WorkType $type, Faculty $faculty, Author $author): Work
    {
        return (new WorkRepository)->create([
            'title' => $title, 'year' => 2025, 'type' => $type->value, 'created_by' => $this->admin->id,
            'study_program_id' => Fixtures::program($faculty)->id,
            'authors' => [['author_id' => $author->id, 'corresponding' => true]],
        ]);
    }

    private function viewsOf(PageViewSubject $subject, int $id): int
    {
        return $this->views->total($subject, $id);
    }

    // ---- Pencatatan ---------------------------------------------------------------

    public function test_increment_menjumlahkan_per_hari_dan_memisahkan_hari_berbeda(): void
    {
        $this->views->increment(PageViewSubject::Work, 7);
        $this->views->increment(PageViewSubject::Work, 7);
        $this->views->increment(PageViewSubject::Work, 7, now()->subDays(3));

        $this->assertSame(2, PageView::query()->count());
        $this->assertSame(3, $this->views->total(PageViewSubject::Work, 7));
        $this->assertSame(2, $this->views->total(PageViewSubject::Work, 7, now()->subDay()));
        $this->assertSame(0, $this->views->total(PageViewSubject::Author, 7));
    }

    public function test_membuka_halaman_karya_mencatat_satu_kunjungan(): void
    {
        $article = $this->makeArticle('Karya Dilihat', WorkType::Research, $this->teknik, $this->andi);

        $this->get(route('articles.show', $article->id))->assertOk();

        $this->assertSame(1, $this->viewsOf(PageViewSubject::Work, $article->id));
    }

    public function test_membuka_profil_dosen_mencatat_kunjungan_dosen(): void
    {
        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk();

        $this->assertSame(1, $this->viewsOf(PageViewSubject::Author, $this->andi->id));
    }

    public function test_muat_ulang_dalam_jendela_sesi_tidak_menambah_tetapi_setelahnya_dihitung_lagi(): void
    {
        $article = $this->makeArticle('Karya Dilihat', WorkType::Research, $this->teknik, $this->andi);
        $key = PageViewSubject::Work->value.':'.$article->id;

        $this->withSession(['page_views' => [$key => time() - 60]])->get(route('articles.show', $article->id))->assertOk();
        $this->assertSame(0, $this->viewsOf(PageViewSubject::Work, $article->id));

        $this->withSession(['page_views' => [$key => time() - PageViewService::DEDUPE_SECONDS - 5]])
            ->get(route('articles.show', $article->id))->assertOk();
        $this->assertSame(1, $this->viewsOf(PageViewSubject::Work, $article->id));
    }

    public function test_bot_prefetch_admin_dan_halaman_404_tidak_dihitung(): void
    {
        $article = $this->makeArticle('Karya Dilihat', WorkType::Research, $this->teknik, $this->andi);

        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->get(route('articles.show', $article->id))->assertOk();
        $this->withHeader('Purpose', 'prefetch')->get(route('articles.show', $article->id))->assertOk();
        $this->actingAs($this->admin)->get(route('articles.show', $article->id))->assertOk();
        $this->get(route('articles.show', 99999))->assertNotFound();
        $this->get(route('maestro.show', 'tidak-ada'))->assertNotFound();

        $this->assertSame(0, PageView::query()->count());
    }

    public function test_profil_dosen_privat_tidak_bisa_dibuka_dan_tidak_dihitung(): void
    {
        $privat = $this->makeDosen('Dosen Privat', 'dosen-privat', $this->teknik, public: false);

        $this->get(route('maestro.show', 'dosen-privat'))->assertNotFound();

        $this->assertSame(0, $this->viewsOf(PageViewSubject::Author, $privat->id));
    }

    public function test_menghapus_karya_dan_penulis_membersihkan_catatan_kunjungannya(): void
    {
        $article = $this->makeArticle('Karya Dihapus', WorkType::Pkm, $this->teknik, $this->andi);
        $this->views->increment(PageViewSubject::Work, $article->id);
        $this->views->increment(PageViewSubject::Author, $this->farah->id);

        (new WorkRepository)->delete($article);
        (new AuthorRepository)->delete($this->farah->id);

        $this->assertSame(0, PageView::query()->count());
    }

    // ---- Kunjungan situs ----------------------------------------------------------

    private function siteViews(): int
    {
        return $this->views->total(PageViewSubject::Site, PageViewSubject::SITE_ID);
    }

    public function test_sesi_baru_membuka_beranda_langsung_melihat_kunjungannya_terhitung(): void
    {
        $response = $this->get(route('home'))->assertOk()
            ->assertSee('Statistik kunjungan')
            ->assertSee('Dihitung sejak');

        $response->assertViewHas('siteVisits', fn (array $visits): bool => [$visits['today'], $visits['month'], $visits['total']] === [1, 1, 1]);
    }

    public function test_pindah_halaman_dalam_jendela_sesi_dihitung_sekali_dan_setelahnya_dihitung_lagi(): void
    {
        $article = $this->makeArticle('Karya Dilihat', WorkType::Research, $this->teknik, $this->andi);
        $key = PageViewSubject::Site->value.':'.PageViewSubject::SITE_ID;

        $this->get(route('home'))->assertOk();
        $this->get(route('home'))->assertOk();
        $this->get(route('lentera.index'))->assertOk();
        $this->get(route('articles.show', $article->id))->assertOk();
        $this->get(route('maestro.index'))->assertOk();
        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk();
        $this->get(route('riset-match'))->assertOk();
        $this->assertSame(1, $this->siteViews());

        $this->withSession(['page_views' => [$key => time() - PageViewService::DEDUPE_SECONDS - 5]])
            ->get(route('maestro.index'))->assertOk();
        $this->assertSame(2, $this->siteViews());
    }

    public function test_setiap_halaman_utama_mencatat_kunjungan_situs(): void
    {
        $article = $this->makeArticle('Karya Dilihat', WorkType::Research, $this->teknik, $this->andi);
        $pages = [route('lentera.index'), route('articles.show', $article->id), route('maestro.index'), route('maestro.show', 'andi-wijaya'), route('riset-match')];

        foreach ($pages as $i => $page) {
            $this->flushSession();
            $this->get($page)->assertOk();
            $this->assertSame($i + 1, $this->siteViews(), $page);
        }
    }

    public function test_admin_bot_prefetch_404_dan_rute_lain_tidak_menambah_kunjungan_situs(): void
    {
        $article = $this->makeArticle('Karya Dilihat', WorkType::Research, $this->teknik, $this->andi);

        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->get(route('home'))->assertOk();
        $this->withHeader('User-Agent', 'Mozilla/5.0')->withHeader('Purpose', 'prefetch')->get(route('lentera.index'))->assertOk();
        $this->withHeader('Purpose', '')->actingAs($this->admin)->get(route('home'))->assertOk();
        $this->post(route('logout'));
        $this->flushSession();

        $this->get(route('articles.show', 99999))->assertNotFound();
        $this->get(route('maestro.show', 'tidak-ada'))->assertNotFound();
        $this->get('/search?q=uji')->assertRedirect();
        $this->get(route('locale.switch', 'en'))->assertRedirect();
        $this->getJson(route('riset-match.cari'))->assertOk();
        $this->getJson(route('maestro.match', 'andi-wijaya'))->assertOk();
        $this->get(route('articles.download', $article->id));
        $this->get(route('login'))->assertOk();

        $this->assertSame(0, $this->siteViews());
    }

    public function test_batas_hari_kunjungan_situs_memakai_waktu_indonesia(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 23:30', 'Asia/Jakarta'));
        $this->get(route('home'))->assertOk();

        $this->flushSession();
        $this->travelTo(Carbon::parse('2026-12-23 00:30', 'Asia/Jakarta'));
        $this->get(route('home'))->assertOk();

        $dates = PageView::query()->where('subject_type', PageViewSubject::Site->value)->orderBy('view_date')->pluck('view_date')
            ->map(fn ($date): string => substr((string) $date, 0, 10))->all();
        $this->assertSame(['2026-12-22', '2026-12-23'], $dates);
    }

    public function test_ringkasan_menjumlahkan_hari_ini_bulan_berjalan_dan_total(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 10:00', 'Asia/Jakarta'));
        $site = fn (string $date, int $times) => array_map(
            fn () => $this->views->increment(PageViewSubject::Site, PageViewSubject::SITE_ID, Carbon::parse($date)),
            range(1, $times),
        );
        $site('2026-12-15', 2);
        $site('2026-12-14', 3);
        $site('2026-11-30', 4);
        $this->views->increment(PageViewSubject::Work, 7);

        $summary = app(PageViewService::class)->siteSummary();

        $this->assertSame([2, 5, 9], [$summary['today'], $summary['month'], $summary['total']]);
        $this->assertSame('2026-11-30', $summary['since']?->toDateString());
    }

    public function test_beranda_tanpa_kunjungan_tercatat_tetap_terbuka_dengan_angka_nol(): void
    {
        $summary = app(PageViewService::class)->siteSummary();

        $this->assertSame(['today' => 0, 'month' => 0, 'total' => 0, 'since' => null], $summary);
    }

    public function test_kunjungan_situs_tidak_mengubah_statistik_karya_dan_dosen(): void
    {
        $article = $this->makeArticle('Karya Dilihat', WorkType::Research, $this->teknik, $this->andi);

        $this->get(route('articles.show', $article->id))->assertOk();
        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk();

        $this->assertSame(1, $this->viewsOf(PageViewSubject::Work, $article->id));
        $this->assertSame(1, $this->viewsOf(PageViewSubject::Author, $this->andi->id));
        $this->assertSame(1, $this->siteViews());
        $this->assertSame([$article->id], (new WorkRepository)->mostViewed(null, null, 10)->pluck('id')->all());
    }

    // ---- Peringkat ----------------------------------------------------------------

    public function test_karya_terbanyak_dilihat_menurut_periode_dan_jenis(): void
    {
        $riset = $this->makeArticle('Riset Populer', WorkType::Research, $this->teknik, $this->andi);
        $pkm = $this->makeArticle('PkM Populer', WorkType::Pkm, $this->ekonomi, $this->farah);
        $sepi = $this->makeArticle('Karya Sepi', WorkType::Research, $this->teknik, $this->andi);
        $lama = $this->makeArticle('Karya Lama', WorkType::Research, $this->teknik, $this->andi);

        foreach (range(1, 3) as $_) {
            $this->views->increment(PageViewSubject::Work, $riset->id);
        }
        foreach (range(1, 5) as $_) {
            $this->views->increment(PageViewSubject::Work, $pkm->id);
        }
        foreach (range(1, 9) as $_) {
            $this->views->increment(PageViewSubject::Work, $lama->id, now()->subDays(90));
        }

        $since = now()->subDays(30)->startOfDay();
        $articles = new WorkRepository;

        $semua = $articles->mostViewed(null, $since, 10);
        $this->assertSame(['PkM Populer', 'Riset Populer'], $semua->pluck('title')->all());
        $this->assertSame([5, 3], $semua->map(fn ($a): int => (int) $a->total_views)->all());
        $this->assertNotContains($sepi->id, $semua->pluck('id')->all());

        $this->assertSame(['Riset Populer'], $articles->mostViewed(WorkType::Research, $since, 10)->pluck('title')->all());
        $this->assertSame('Karya Lama', $articles->mostViewed(null, null, 1)->first()->title);
    }

    public function test_klasifikasi_fakultas_menghitung_karya_dan_kunjungan(): void
    {
        $riset = $this->makeArticle('Riset Teknik', WorkType::Research, $this->teknik, $this->andi);
        $this->makeArticle('Riset Teknik Dua', WorkType::Research, $this->teknik, $this->andi);
        $pkm = $this->makeArticle('PkM Ekonomi', WorkType::Pkm, $this->ekonomi, $this->farah);
        $this->views->increment(PageViewSubject::Work, $riset->id);
        $this->views->increment(PageViewSubject::Work, $pkm->id);
        $this->views->increment(PageViewSubject::Work, $pkm->id);

        $rows = (new WorkRepository)->classificationByFaculty(null, now()->subDays(30)->startOfDay());

        $this->assertSame(['Ekonomi', 'Teknik'], $rows->pluck('name')->all());
        $this->assertSame([1, 2], $rows->pluck('works')->all());
        $this->assertSame([2, 1], $rows->pluck('views')->all());

        $riset = (new WorkRepository)->classificationByFaculty(WorkType::Research, null);
        $this->assertSame(['Teknik'], $riset->pluck('name')->all());
        $this->assertSame(2, $riset->first()->works);
    }

    public function test_dosen_teratas_menurut_hindex_sitasi_dan_kunjungan(): void
    {
        $this->makeDosen('Tanpa Indeks', 'tanpa-indeks', $this->teknik);
        $this->makeDosen('Privat Tinggi', 'privat-tinggi', $this->teknik, hIndex: 99, citations: 999, public: false);
        $this->views->increment(PageViewSubject::Author, $this->andi->id);
        $this->views->increment(PageViewSubject::Author, $this->andi->id);
        $this->views->increment(PageViewSubject::Author, $this->farah->id);

        $maestro = new MaestroRepository;
        $since = now()->subDays(30)->startOfDay();

        $this->assertSame(['Farah Amelia', 'Andi Wijaya'], $maestro->top('hindex', 5)->pluck('name')->all());
        $this->assertSame(['Andi Wijaya', 'Farah Amelia'], $maestro->top('citations', 5)->pluck('name')->all());

        $byViews = $maestro->top('views', 5, $since);
        $this->assertSame(['Andi Wijaya', 'Farah Amelia'], $byViews->pluck('name')->all());
        $this->assertSame([2, 1], $byViews->map(fn ($a): int => (int) $a->total_views)->all());
        $this->assertEquals(0, $byViews->first()->works_count);
    }

    // ---- Beranda ------------------------------------------------------------------

    public function test_beranda_menampilkan_karya_dan_dosen_menurut_kunjungan(): void
    {
        $riset = $this->makeArticle('Riset Paling Ramai', WorkType::Research, $this->teknik, $this->andi);
        $pkm = $this->makeArticle('PkM Kurang Ramai', WorkType::Pkm, $this->ekonomi, $this->farah);
        foreach (range(1, 4) as $_) {
            $this->views->increment(PageViewSubject::Work, $riset->id);
        }
        $this->views->increment(PageViewSubject::Work, $pkm->id);
        $this->views->increment(PageViewSubject::Author, $this->farah->id);

        $response = $this->get(route('home'))->assertOk()
            ->assertSee('Sedang banyak dilihat')
            ->assertSee('Klasifikasi per fakultas')
            ->assertSee('Dosen unggulan')
            ->assertSeeInOrder(['Riset Paling Ramai', 'PkM Kurang Ramai'])
            ->assertDontSee('Belum ada data kunjungan pada periode ini')
            ->assertSee(route('maestro.show', 'farah-amelia'), false)
            ->assertSee('H-Index 20')
            ->assertSee('1 dilihat');

        $response->assertViewHas('popular', fn (array $popular): bool => $popular['semua']['fallback'] === false
            && $popular['penelitian']['works']->pluck('title')->all() === ['Riset Paling Ramai']
            && $popular['pkm']['works']->pluck('title')->all() === ['PkM Kurang Ramai']);
        $response->assertViewHas('topLecturers', fn (array $top): bool => $top['hindex']['lecturers']->first()->name === 'Farah Amelia'
            && $top['views']['lecturers']->pluck('name')->all() === ['Farah Amelia']);
    }

    public function test_beranda_tanpa_data_kunjungan_menampilkan_karya_terbaru_dan_tidak_error(): void
    {
        $this->makeArticle('Karya Terbaru Uji', WorkType::Pkm, $this->teknik, $this->andi);

        $this->get(route('home'))->assertOk()
            ->assertSee('Belum ada data kunjungan pada periode ini')
            ->assertSee('Karya Terbaru Uji')
            ->assertSee('Belum ada data kunjungan profil dosen pada periode ini');
    }

    public function test_beranda_kosong_tanpa_karya_dan_dosen_tetap_terbuka(): void
    {
        Author::query()->delete();

        $this->get(route('home'))->assertOk()
            ->assertSee('Belum ada karya di kategori ini')
            ->assertSee('Belum ada data indeks dosen');
    }
}
