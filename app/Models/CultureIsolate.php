<?php

namespace App\Models;

use App\Traits\HasLab;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CultureIsolate extends Model
{
    use HasFactory, SoftDeletes, HasLab, \App\Traits\Syncable;

    protected $fillable = [
        'lab_id',
        'name',
        'parasite_name',
    ];
}
