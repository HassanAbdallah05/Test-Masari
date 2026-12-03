<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A saved calculation: the latest admission result for one student and one major. It keeps the
 * values that were used, the result that was shown, and the exact rule versions it was checked against.
 */
class CalculatorResult extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['input_snapshot' => 'array', 'output_snapshot' => 'array', 'saved_at' => 'datetime'];
    }

    public function major()
    {
        return $this->belongsTo(Major::class, 'target_major_id');
    }

    public function rules()
    {
        return $this->belongsToMany(KuRule::class, 'calculator_result_ku_rule', 'calculator_result_id', 'rule_id');
    }
}
