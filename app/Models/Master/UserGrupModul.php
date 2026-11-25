<?php

namespace App\Models\Master;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserGrupModul extends Model
{
    use SoftDeletes;

    protected $table = 'user_grup_modul';
    protected $connection = 'master_sys';
    protected $hidden = [
        'grup_modul',
    ];
    
    protected $fillable = [
        'id_user',
        'id_grup_modul',
        'created_by',
        'updated_by',
        'deleted_by'
    ];

    protected $appends = [
        'grup_modul_nama',
        'level'
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    public function grup_modul()
    {
        return $this->belongsTo(GrupModul::class, 'id_grup_modul');
    }

    public function getGrupModulNamaAttribute()
    {
        return $this->grup_modul?->nama;
    }

    public function getLevelAttribute()
    {
        return $this->grup_modul?->level;
    }
}
