<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;

/** Jumlah publikasi universitas per sumber, tahun, dan kategori (tampilan angka saja). */
class PublicationStat extends Model
{
    use HasAudit;

    public const SOURCES = ['SCOPUS' => 'Scopus', 'GOOGLE' => 'Google Scholar', 'WOS' => 'Web of Science'];

    protected $fillable = ['source', 'year', 'category', 'documents', 'rows_exported', 'citations', 'exported_on'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'documents' => 'integer',
            'rows_exported' => 'integer',
            'citations' => 'integer',
            'exported_on' => 'date',
        ];
    }
}
