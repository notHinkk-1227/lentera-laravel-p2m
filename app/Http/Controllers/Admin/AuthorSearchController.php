<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Repositories\AuthorRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pencarian penulis terdaftar untuk form karya. Hanya nama, tipe, dan afiliasi yang dibuka. */
class AuthorSearchController extends Controller
{
    public function __construct(private readonly AuthorRepository $authorRepository) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);

        $result = $this->authorRepository->searchByName($validated['q'])
            ->map(fn ($author): array => [
                'id' => $author->id,
                'name' => $author->name,
                'type' => $author->type->value,
                'type_label' => $author->type->label(),
                'affiliation' => $author->affiliation,
            ])->values();

        return response()->json($result);
    }
}
