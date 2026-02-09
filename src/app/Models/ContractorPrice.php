<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractorPrice extends Model
{
    protected $table = 'contractor_prices';

    protected $fillable = [
        'contractor_id',
        'article_id',
        'price',
        'amount',
        'delivery_date',
    ];
}
