<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    protected $guarded = [];

    /**
     * The date cast carries the explicit Y-m-d format so attributesToArray()
     * hands Form::fill() the ISO shape the DatePicker wire expects, and tags
     * round-trip as the plain array the TagsInput wire carries (ADR-0029 R4).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'tags' => 'array',
        ];
    }
}
