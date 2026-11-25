<?php

namespace App\Models\Master;

use Illuminate\Database\Eloquent\Model;

class UserLog extends Model
{
    protected $table = 'user_log';

    protected $connection = 'master_sys';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'activity',
        'description',
        'module',
        'reference_type',
        'reference_id',
        'ip_address',
        'user_agent',
        'method',
        'url',
        'status_code',
        'old_values',
        'new_values',
        'login_identifier',
        'created_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
