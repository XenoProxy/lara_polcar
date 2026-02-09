<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LaraPolcarItem extends Model
{
    protected $table = 'lara_polcar_items';
    public $timestamps = false;

    protected $fillable = [
        'oem',
    ];
}
