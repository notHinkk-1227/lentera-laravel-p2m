<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Lang;

/** Bilangan bulat dengan pemisah ribuan sesuai bahasa situs: 1.234 (Indonesia) atau 1,234 (Inggris). */
class LocalNumber
{
    public static function format(int|float|string|null $number): string
    {
        $separator = App::getLocale() === 'en' ? ',' : '.';

        return number_format((float) $number, 0, '', $separator);
    }

    /**
     * Kalimat berjumlah yang memilih bentuk tunggal/jamak (mis. ":count karya" menjadi "1 work" atau "2 works")
     * dengan angka berpemisah ribuan. Kunci terjemahan sudah berbahasa Indonesia (tanpa bentuk jamak), jadi bentuk
     * jamak hanya dipilih bila ada terjemahannya; trans_choice sendiri akan beralih ke bahasa cadangan (Inggris).
     */
    public static function choice(string $key, int|float|string|null $number): string
    {
        $replace = ['count' => self::format($number)];

        if (! Lang::hasForLocale($key)) {
            return __($key, $replace);
        }

        return trans_choice($key, (float) $number, $replace);
    }
}
