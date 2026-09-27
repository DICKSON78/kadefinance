<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Per-institution gateway / app settings (backed by the institution_settings table).
 */
class InstitutionSetting extends Model
{
    protected $table = 'institution_settings';

    protected $fillable = ['institution_id', 'setting_key', 'setting_value'];

    public static function getValue(int $institutionId, string $key, $default = null)
    {
        $setting = self::where('institution_id', $institutionId)->where('setting_key', $key)->first();

        return $setting ? $setting->setting_value : $default;
    }

    public static function setValue(int $institutionId, string $key, $value): void
    {
        self::updateOrCreate(
            ['institution_id' => $institutionId, 'setting_key' => $key],
            ['setting_value' => $value]
        );
    }
}