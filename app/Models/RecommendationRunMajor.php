<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One major in a recommendation run: its rank, why it was suggested, and the course evidence shown. */
class RecommendationRunMajor extends Model
{
    protected $table = 'recommendation_run_major';

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['evidence_snapshot' => 'array'];
    }

    public function major()
    {
        return $this->belongsTo(Major::class);
    }
}
