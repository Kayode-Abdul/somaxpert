<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LedgerEntry extends Model
{
    protected $fillable = [
        'table_name',
        'record_id',
        'action',
        'record_hash',
        'previous_hash',
        'signature',
    ];
}
