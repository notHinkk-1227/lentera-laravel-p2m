<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Services\LecturerPhotoService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Menyajikan foto dosen yang diunggah admin dari storage. */
class LecturerPhotoController extends Controller
{
    public function __construct(private readonly LecturerPhotoService $photos) {}

    public function show(string $file): BinaryFileResponse
    {
        $path = $this->photos->path($file);
        abort_if($path === null, 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=86400']);
    }
}
