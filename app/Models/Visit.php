<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Visit extends Model
{
    use HasFactory;

    protected $fillable = [
        'deoris_user_id',
        'user_name',
        'user_email',
        'visit_date',
        'time_in',
        'time_out',
        'purpose',
    ];

    protected $casts = [
        'visit_date' => 'date',
        'time_in' => 'datetime',
        'time_out' => 'datetime',
    ];

}
