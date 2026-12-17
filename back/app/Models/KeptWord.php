<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un mot (ou un nom) que la traduction automatique garde tel quel, partout sur le site. */
class KeptWord extends Model
{
    protected $fillable = ['word'];

    /**
     * Les mots, les plus longs d'abord (« Mont Passot » avant « Passot »).
     *
     * @return list<string>
     */
    public static function words(): array
    {
        return self::query()->pluck('word')->sortByDesc(fn (string $word): int => mb_strlen($word))->values()->all();
    }
}
