<?php

namespace App\Models;

use App\Models\Concerns\KeepsSecrets;
use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    use KeepsSecrets;

    protected $fillable = ['setting_key', 'setting_value'];

    public static function getValue(string $key, $default = null)
    {
        $setting = self::where('setting_key', $key)->first();

        return $setting ? $setting->setting_value : $default;
    }

    public static function setValue(string $key, $value): void
    {
        self::updateOrCreate(['setting_key' => $key], ['setting_value' => self::sealed($key, $value)]);
    }
}
