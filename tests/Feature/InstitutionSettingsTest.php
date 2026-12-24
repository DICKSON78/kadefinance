<?php

namespace Tests\Feature;

use App\Models\InstitutionSetting;
use App\Models\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class InstitutionSettingsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    public function test_saving_settings_leaves_other_institutions_and_the_platform_unchanged(): void
    {
        $own = $this->createInstitution('AAA');
        $other = $this->createInstitution('BBB');
        InstitutionSetting::setValue($other->id, 'smtp_host', 'smtp.other.example');
        SystemSetting::setValue('smtp_host', 'smtp.platform.example');

        $this->actingAs($this->createStaff($own, 'Director'))
            ->post('/settings', ['smtp_host' => 'smtp.own.example'])->assertSessionHasNoErrors();

        $this->assertSame('smtp.own.example', InstitutionSetting::getValue($own->id, 'smtp_host'));
        $this->assertSame('smtp.other.example', InstitutionSetting::getValue($other->id, 'smtp_host'));
        $this->assertSame('smtp.platform.example', SystemSetting::getValue('smtp_host'));
    }

    public function test_settings_page_shows_neither_secrets_nor_another_institutions_values(): void
    {
        $own = $this->createInstitution('AAA');
        $other = $this->createInstitution('BBB');
        InstitutionSetting::setValue($own->id, 'smtp_password', 'own-secret-value');
        InstitutionSetting::setValue($other->id, 'smtp_host', 'smtp.other.example');
        SystemSetting::setValue('sms_api_key', 'platform-secret-value');

        $this->actingAs($this->createStaff($own, 'Director'))->get('/settings')->assertOk()
            ->assertDontSee('own-secret-value')
            ->assertDontSee('smtp.other.example')
            ->assertDontSee('platform-secret-value');
    }

    public function test_blank_secret_keeps_the_stored_one(): void
    {
        $institution = $this->createInstitution();
        InstitutionSetting::setValue($institution->id, 'smtp_password', 'stored');

        $this->actingAs($this->createStaff($institution, 'Director'))
            ->post('/settings', ['smtp_host' => 'smtp.example', 'smtp_password' => ''])->assertSessionHasNoErrors();

        $this->assertSame('stored', InstitutionSetting::getValue($institution->id, 'smtp_password'));
    }

    public function test_setting_group_never_mixes_institution_and_platform_values(): void
    {
        $configured = $this->createInstitution('AAA');
        $unconfigured = $this->createInstitution('BBB');
        SystemSetting::setValue('smtp_host', 'smtp.platform.example');
        SystemSetting::setValue('smtp_password', 'platform-password');
        InstitutionSetting::setValue($configured->id, 'smtp_host', 'smtp.own.example');

        $this->assertSame(
            ['smtp_host' => 'smtp.own.example', 'smtp_password' => null],
            InstitutionSetting::group($configured->id, 'smtp_host', ['smtp_password'])
        );
        $this->assertSame(
            ['smtp_host' => 'smtp.platform.example', 'smtp_password' => 'platform-password'],
            InstitutionSetting::group($unconfigured->id, 'smtp_host', ['smtp_password'])
        );
    }
}
