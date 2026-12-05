<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An official document a rule was verified against. */
class KuSource extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /** The admission rules that cite this document. */
    public function rules()
    {
        return $this->belongsToMany(KuRule::class, 'ku_rule_source', 'source_id', 'rule_id');
    }

    protected function casts(): array
    {
        return ['publication_date' => 'date', 'last_checked_at' => 'datetime', 'last_check_ok' => 'boolean'];
    }
}
