<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AuthorController as AdminAuthorController;
use App\Http\Controllers\Admin\AuthorSearchController as AdminAuthorSearchController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FacultyController as AdminFacultyController;
use App\Http\Controllers\Admin\HkiBukuImportController as AdminHkiBukuImportController;
use App\Http\Controllers\Admin\ImportController as AdminImportController;
use App\Http\Controllers\Admin\StudyProgramController as AdminStudyProgramController;
use App\Http\Controllers\Admin\WorkController as AdminWorkController;
use App\Http\Controllers\Publik\HomeController;
use App\Http\Controllers\Publik\LenteraController;
use App\Http\Controllers\Publik\MaestroController;
use App\Http\Controllers\Publik\SearchController;
use App\Http\Controllers\Publik\WorkController;
use Illuminate\Support\Facades\Route;

// ---- Publik (tanpa login) -------------------------------------------------------
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/lentera', [LenteraController::class, 'index'])->name('lentera.index');
Route::get('/search', [SearchController::class, 'index'])->name('search');
Route::get('/articles/{id}', [WorkController::class, 'show'])->whereNumber('id')->name('articles.show');
Route::get('/articles/{id}/download', [WorkController::class, 'download'])->whereNumber('id')->name('articles.download');
Route::get('/maestro', [MaestroController::class, 'index'])->name('maestro.index');
Route::get('/maestro/{slug}', [MaestroController::class, 'show'])->name('maestro.show');
Route::get('/maestro/{slug}/match', [MaestroController::class, 'match'])->middleware('throttle:60,1')->name('maestro.match');
Route::get('/riset-match', [MaestroController::class, 'matchPage'])->name('riset-match');
Route::get('/riset-match/cari', [MaestroController::class, 'matchSearch'])->middleware('throttle:60,1')->name('riset-match.cari');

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

    // Impor massal dari Excel/CSV
    Route::get('import', [AdminImportController::class, 'index'])->name('import.index');
    Route::get('import/template', [AdminImportController::class, 'template'])->name('import.template');
    Route::post('import/preview', [AdminImportController::class, 'preview'])->name('import.preview');
    Route::post('import/commit', [AdminImportController::class, 'commit'])->name('import.commit');
    Route::post('import/cancel', [AdminImportController::class, 'cancel'])->name('import.cancel');

    // Impor HKI dan buku dari ekspor SINTA (Book dan IPR)
    Route::get('hki-buku', [AdminHkiBukuImportController::class, 'index'])->name('hki-buku.index');
    Route::post('hki-buku/preview', [AdminHkiBukuImportController::class, 'preview'])->name('hki-buku.preview');
    Route::post('hki-buku/commit', [AdminHkiBukuImportController::class, 'commit'])->name('hki-buku.commit');
    Route::post('hki-buku/cancel', [AdminHkiBukuImportController::class, 'cancel'])->name('hki-buku.cancel');
    Route::get('hki-buku/template/{jenis}', [AdminHkiBukuImportController::class, 'template'])->whereIn('jenis', ['buku', 'hki'])->name('hki-buku.template');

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
