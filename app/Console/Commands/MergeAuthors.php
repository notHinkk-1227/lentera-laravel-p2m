<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Author;
use App\Repositories\AuthorRepository;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('lentera:gabung-penulis
    {dari : ID penulis ganda yang akan dihapus}
    {ke : ID penulis yang dipertahankan}')]
#[Description('Gabungkan dua penulis yang sebenarnya orang yang sama (karya dipindah, nama lama menjadi alias)')]
class MergeAuthors extends Command
{
    public function handle(AuthorRepository $authors): int
    {
        $from = Author::query()->find((int) $this->argument('dari'));
        $into = Author::query()->find((int) $this->argument('ke'));
        if ($from === null || $into === null) {
            $this->error('Penulis tidak ditemukan.');

            return self::FAILURE;
        }

        try {
            $authors->merge($from, $into);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('"'.$from->name.'" digabung ke "'.$into->name.'".');

        return self::SUCCESS;
    }
}
