<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An official document a rule was verified against. */
class KuSource extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['publication_date' => 'date'];
    }
}
