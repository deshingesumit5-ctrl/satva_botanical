<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserLoginAudit extends Model
{
    public $timestamps = false;
    protected $table = 'user_login_audits';
    protected $guarded = [];

    protected $casts = [
        'login_time'  => 'datetime',
        'logout_time' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
