<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemConfig extends Model
{
    protected $table = 'system_configs';

    protected $fillable = [
        'key',
        'value',
        'description',
    ];

    public $timestamps = true;

    /**
     * 获取配置值（自动解析JSON）
     */
    public function getValueAttribute($value)
    {
        return json_decode($value, true);
    }

    /**
     * 设置配置值（自动转换为JSON）
     */
    public function setValueAttribute($value)
    {
        $this->attributes['value'] = is_string($value) ? $value : json_encode($value);
    }
}
