<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Links a rule version to a major it applies to. */
class KuRuleMajor extends Model
{
    protected $table = 'ku_rule_major';

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
