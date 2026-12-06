<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuizQuestion extends Model
{
    protected $fillable = ['quiz_id', 'question', 'options', 'correct_option', 'order'];

    protected function casts(): array
    {
        // correct_option as an integer: some MySQL setups return it as the
        // string "2", and the grader's strict check then marked every answer
        // wrong (score 0, 6 Dec 2026).
        return ['options' => 'array', 'correct_option' => 'integer'];
    }

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }
}
