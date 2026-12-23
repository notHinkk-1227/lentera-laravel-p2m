<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AuthorController as AdminAuthorController;
use App\Http\Controllers\Admin\AuthorSearchController as AdminAuthorSearchController;
use App\Http\Controllers\Admin\BookHkiController as AdminBookHkiController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FacultyController as AdminFacultyController;
use App\Http\Controllers\Admin\ImportController as AdminImportController;
use App\Http\Controllers\Admin\PublicationStatController as AdminPublicationStatController;
use App\Http\Controllers\Admin\StudyProgramController as AdminStudyProgramController;
use App\Http\Controllers\Admin\WorkController as AdminWorkController;
use App\Http\Controllers\Publik\HomeController;
use App\Http\Controllers\Publik\LecturerPhotoController;
use App\Http\Controllers\Publik\LenteraController;
use App\Http\Controllers\Publik\LocaleController;
use App\Http\Controllers\Publik\MaestroController;
use App\Http\Controllers\Publik\WorkController;
use App\Http\Middleware\RecordSiteVisit;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// ---- Publik (tanpa login) -------------------------------------------------------
// Situs publik tersedia dalam bahasa Indonesia dan Inggris; panel admin tetap berbahasa Indonesia.
// RecordSiteVisit menghitung kunjungan situs hanya di halaman utama; beranda mencatat di controller.
Route::middleware(SetLocale::class)->group(function (): void {
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::get('/bahasa/{locale}', LocaleController::class)->whereIn('locale', SetLocale::SUPPORTED)->name('locale.switch');
    Route::get('/foto-dosen/{file}', [LecturerPhotoController::class, 'show'])->where('file', '[A-Za-z0-9.-]+')->name('foto-dosen');
    Route::get('/lentera', [LenteraController::class, 'index'])->middleware(RecordSiteVisit::class)->name('lentera.index');
    // Tautan /search lama (sebelum pencarian digabung ke LENTERA) tetap bekerja: dialihkan beserta filternya.
    Route::get('/search', fn (Request $request) => redirect()->route('lentera.index', $request->query(), 301));
    Route::get('/articles/{id}', [WorkController::class, 'show'])->whereNumber('id')->middleware(RecordSiteVisit::class)->name('articles.show');
    Route::get('/articles/{id}/download', [WorkController::class, 'download'])->whereNumber('id')->name('articles.download');
    Route::get('/maestro', [MaestroController::class, 'index'])->middleware(RecordSiteVisit::class)->name('maestro.index');
    Route::get('/maestro/{slug}', [MaestroController::class, 'show'])->middleware(RecordSiteVisit::class)->name('maestro.show');
    Route::get('/maestro/{slug}/match', [MaestroController::class, 'match'])->middleware('throttle:60,1')->name('maestro.match');
    Route::get('/riset-match', [MaestroController::class, 'matchPage'])->middleware(RecordSiteVisit::class)->name('riset-match');
    Route::get('/riset-match/cari', [MaestroController::class, 'matchSearch'])->middleware('throttle:60,1')->name('riset-match.cari');
});

require __DIR__.'/auth.php';

// ---- Admin (satu-satunya yang login) --------------------------------------------
Route::middleware(['auth', 'role:ADMIN'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

    // Karya
    Route::get('articles', [AdminWorkController::class, 'index'])->name('articles.index');
    Route::get('articles/create', [AdminWorkController::class, 'create'])->name('articles.create');
    Route::post('articles', [AdminWorkController::class, 'store'])->name('articles.store');
    Route::get('articles/{id}/edit', [AdminWorkController::class, 'edit'])->whereNumber('id')->name('articles.edit');
    Route::put('articles/{id}', [AdminWorkController::class, 'update'])->whereNumber('id')->name('articles.update');
    Route::delete('articles/{id}', [AdminWorkController::class, 'destroy'])->whereNumber('id')->name('articles.destroy');

    // Buku dan HKI (input manual satu per satu; banyak sekaligus lewat impor massal)
    Route::get('book-hki', [AdminBookHkiController::class, 'index'])->name('book-hki.index');
    Route::get('book-hki/create', [AdminBookHkiController::class, 'create'])->name('book-hki.create');
    Route::post('book-hki', [AdminBookHkiController::class, 'store'])->name('book-hki.store');
    Route::get('book-hki/{id}/edit', [AdminBookHkiController::class, 'edit'])->whereNumber('id')->name('book-hki.edit');
    Route::put('book-hki/{id}', [AdminBookHkiController::class, 'update'])->whereNumber('id')->name('book-hki.update');
    Route::delete('book-hki/{id}', [AdminBookHkiController::class, 'destroy'])->whereNumber('id')->name('book-hki.destroy');

    // Statistik publikasi universitas
    Route::get('publication-stats', [AdminPublicationStatController::class, 'index'])->name('publication-stats.index');
    Route::get('publication-stats/create', [AdminPublicationStatController::class, 'create'])->name('publication-stats.create');
    Route::post('publication-stats', [AdminPublicationStatController::class, 'store'])->name('publication-stats.store');
    Route::get('publication-stats/{id}/edit', [AdminPublicationStatController::class, 'edit'])->whereNumber('id')->name('publication-stats.edit');
    Route::put('publication-stats/{id}', [AdminPublicationStatController::class, 'update'])->whereNumber('id')->name('publication-stats.update');
    Route::delete('publication-stats/{id}', [AdminPublicationStatController::class, 'destroy'])->whereNumber('id')->name('publication-stats.destroy');

    // Impor massal dari Excel/CSV (karya, buku & HKI, dosen, statistik, ID Scholar)
    Route::get('import', [AdminImportController::class, 'index'])->name('import.index');
    Route::get('import/template/{kind?}', [AdminImportController::class, 'template'])->name('import.template');
    Route::post('import/preview', [AdminImportController::class, 'preview'])->name('import.preview');
    Route::post('import/commit', [AdminImportController::class, 'commit'])->name('import.commit');
    Route::post('import/cancel', [AdminImportController::class, 'cancel'])->name('import.cancel');

    // Data master: penulis, fakultas, prodi
    Route::get('authors/search', AdminAuthorSearchController::class)->name('authors.search');
    Route::get('authors', [AdminAuthorController::class, 'index'])->name('authors.index');
    Route::get('authors/create', [AdminAuthorController::class, 'create'])->name('authors.create');
    Route::post('authors', [AdminAuthorController::class, 'store'])->name('authors.store');
    Route::get('authors/{id}/edit', [AdminAuthorController::class, 'edit'])->whereNumber('id')->name('authors.edit');
    Route::put('authors/{id}', [AdminAuthorController::class, 'update'])->whereNumber('id')->name('authors.update');
    Route::delete('authors/{id}', [AdminAuthorController::class, 'destroy'])->whereNumber('id')->name('authors.destroy');

    Route::get('faculties', [AdminFacultyController::class, 'index'])->name('faculties.index');
    Route::post('faculties', [AdminFacultyController::class, 'store'])->name('faculties.store');
    Route::get('faculties/{id}/edit', [AdminFacultyController::class, 'edit'])->whereNumber('id')->name('faculties.edit');
    Route::put('faculties/{id}', [AdminFacultyController::class, 'update'])->whereNumber('id')->name('faculties.update');
    Route::delete('faculties/{id}', [AdminFacultyController::class, 'destroy'])->whereNumber('id')->name('faculties.destroy');

    Route::get('programs', [AdminStudyProgramController::class, 'index'])->name('programs.index');
    Route::post('programs', [AdminStudyProgramController::class, 'store'])->name('programs.store');
    Route::get('programs/{id}/edit', [AdminStudyProgramController::class, 'edit'])->whereNumber('id')->name('programs.edit');
    Route::put('programs/{id}', [AdminStudyProgramController::class, 'update'])->whereNumber('id')->name('programs.update');
    Route::delete('programs/{id}', [AdminStudyProgramController::class, 'destroy'])->whereNumber('id')->name('programs.destroy');
});
