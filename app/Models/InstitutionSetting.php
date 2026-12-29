<?php

namespace App\Models;

use App\Models\Concerns\KeepsSecrets;
use Illuminate\Database\Eloquent\Model;

/**
 * Per-institution gateway / app settings (backed by the institution_settings table).
 */
class InstitutionSetting extends Model
{
    use KeepsSecrets;

    protected $table = 'institution_settings';

    protected $fillable = ['institution_id', 'setting_key', 'setting_value'];

    public static function getValue(int $institutionId, string $key, $default = null)
    {
        $setting = self::where('institution_id', $institutionId)->where('setting_key', $key)->first();

        return $setting ? $setting->setting_value : $default;
    }

    /**
     * Settings that only work together (gateway credentials, SMTP account). When the
     * institution configured its own, use only its values; otherwise the platform's.
     * Never mixes the two, so one party's credentials are not sent with the other's.
     *
     * @param  string  $anchor  Key whose presence means the institution configured the group.
     * @param  list<string>  $keys
     * @return array<string, ?string>
     */
    public static function group(?int $institutionId, string $anchor, array $keys): array
    {
        $own = $institutionId
            ? self::where('institution_id', $institutionId)->whereIn('setting_key', [$anchor, ...$keys])->pluck('setting_value', 'setting_key')
            : collect();

        $values = filled($own->get($anchor))
            ? $own
            : SystemSetting::whereIn('setting_key', [$anchor, ...$keys])->pluck('setting_value', 'setting_key');

        return collect([$anchor, ...$keys])->mapWithKeys(fn (string $key) => [$key => $values->get($key)])->all();
    }

    public static function setValue(int $institutionId, string $key, $value): void
    {
        self::updateOrCreate(
            ['institution_id' => $institutionId, 'setting_key' => $key],
            ['setting_value' => self::sealed($key, $value)]
        );
    }
}
