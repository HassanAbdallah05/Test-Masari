<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;

class RiasecMapping extends Model
{
    use Localized;

    protected $guarded = ['id'];

    public const DIMS = ['r', 'i', 'a', 's', 'e', 'c'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'regeneration_requested_at' => 'datetime'];
    }

    public function major()
    {
        return $this->belongsTo(Major::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return array<string,int> weights keyed R, I, A, S, E, C */
    public function weights(): array
    {
        $out = [];
        foreach (self::DIMS as $d) {
            $out[strtoupper($d)] = (int) $this->{$d};
        }

        return $out;
    }
}
