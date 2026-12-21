<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    protected $fillable = [
        'user_id',
        'reporter_name',
        'type',
        'severity',
        'subject',
        'reported_url',
        'details',
        'admin_notes',
        'status',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
