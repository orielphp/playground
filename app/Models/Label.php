<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A plain label, attachable to more than one morph type through `labelables`. */
class Label extends Model
{
    protected $fillable = ['name'];

    public $timestamps = false;
}
