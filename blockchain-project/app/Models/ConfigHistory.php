<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConfigHistory extends Model
{
    protected $table = 'config_histories';

    protected $fillable = [
        'key',
        'old_value',
        'new_value',
        'admin_id',
        'reason',
    ];

    public $timestamps = false;

    /**
     * 关联管理员
     */
    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    /**
     * 获取旧值（自动解析JSON）
     */
    public function getOldValueAttribute($value)
    {
        return $value ? json_decode($value, true) : null;
    }

    /**
     * 获取新值（自动解析JSON）
     */
    public function getNewValueAttribute($value)
    {
        return $value ? json_decode($value, true) : null;
    }
}
