<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The ADR-0047 MorphToMany demo's related model: a plain label, attachable to
 * more than one morph type through `labelables`.
 */
class Label extends Model
{
    protected $fillable = ['name'];

    public $timestamps = false;
}
