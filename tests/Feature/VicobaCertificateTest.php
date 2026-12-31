<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Institution;
use App\Models\VicobaCertificate;
use App\Models\VicobaMember;
use App\Support\QrCode;
use App\Support\Tenant;
use App\Support\VicobaRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class VicobaCertificateTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Group $group;

    private VicobaMember $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        $this->actingAs($this->createStaff($this->institution, 'Director'));
        $this->group = VicobaRules::newGroup($this->institution->id, 'Umoja', ['share_value' => 1000]);
        $this->member = VicobaRules::join($this->group, $this->createClient($this->institution));
        $this->member->update(['share_capital' => 5000]);
    }

    public function test_a_group_certificate_keeps_its_number_and_day_until_what_it_says_changes(): void
    {
        $this->get(route('vicoba.group.certificate', $this->group))->assertOk()->assertSee('RECOGNITION')->assertSee('UMOJA')->assertSee('FedhaDesk')->assertDontSee($this->institution->name);
        $this->travel(3)->days();
        $this->get(route('vicoba.group.certificate', $this->group))->assertOk();
        $first = VicobaCertificate::sole();
        $this->assertSame('GC-'.$this->group->code, $first->number);
        $this->assertTrue($first->issued_on->isSameDay(today()->subDays(3)));

        $this->group->update(['council_profile' => ['registration_no' => 'KMC/118', 'registered_at' => '2025-08-14']]);
        $this->get(route('vicoba.group.certificate', $this->group))->assertOk()->assertSee('KMC/118')->assertSee('14 August 2025')->assertSee('GC-'.$this->group->code.'-2');
        $this->assertNotNull($first->refresh()->replaced_at);
    }

    public function test_anybody_can_check_a_certificate_by_its_code(): void
    {
        $this->get(route('vicoba.certificate', $this->member))->assertOk()->assertSee('5 shares')->assertSee('TZS 5,000');
        $certificate = VicobaCertificate::sole();
        auth()->logout();

        $this->get(route('certificates.check', $certificate->code))->assertOk()->assertSee('This certificate is real')->assertSee($this->member->name)->assertDontSee($this->member->client->phone);
        $this->get(route('certificates.check', str_repeat('x', 24)))->assertNotFound()->assertSee('No such certificate');

        $this->member->update(['is_active' => false]);
        $this->get(route('certificates.check', $certificate->code))->assertOk()->assertSee('No longer in force')->assertSee('The member has left the group.');
    }

    public function test_more_shares_make_a_new_certificate_and_the_old_one_says_so(): void
    {
        $this->get(route('vicoba.certificate', $this->member))->assertOk();
        $old = VicobaCertificate::sole();
        $this->member->update(['share_capital' => 8000]);

        $this->get(route('vicoba.certificate', $this->member))->assertOk()->assertSee('8 shares');
        $this->get(route('certificates.check', $old->code))->assertSee('A newer certificate was given on');
    }

    public function test_certificates_are_closed_to_another_institution_and_to_groups_that_are_not_vicoba(): void
    {
        $plain = Group::create(['name' => 'Plain', 'code' => 'PL-1', 'institution_id' => $this->institution->id, 'is_vicoba' => false, 'is_active' => true]);
        $this->get(route('vicoba.group.certificate', $plain))->assertNotFound();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('vicoba.group.certificate', $this->group))->assertNotFound();
        $this->get(route('vicoba.certificate', $this->member))->assertNotFound();
        $this->assertSame(0, VicobaCertificate::withoutGlobalScopes()->count());
    }

    public function test_the_certificate_opens_in_the_preview_and_is_sent_as_a_file_only_when_asked(): void
    {
        $url = route('vicoba.group.certificate', [$this->group, 'view' => 'pdf']);

        $this->get(route('vicoba.show', $this->group))->assertOk()->assertSee('data-look-url="'.e($url).'"', false);
        $this->assertStringStartsWith('inline', (string) $this->get($url)->assertOk()->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', (string) $this->get($url.'&download=1')->assertOk()->headers->get('Content-Disposition'));
    }

    public function test_the_pdf_is_one_page(): void
    {
        $pdf = $this->get(route('vicoba.group.certificate', [$this->group, 'view' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(1, preg_match_all('#/Type /Page\b#', $pdf));
    }

    public function test_a_qr_code_grows_with_its_text_and_refuses_too_much(): void
    {
        $this->assertCount(21, QrCode::dots('FedhaDesk'));
        $this->assertCount(57, QrCode::dots(str_repeat('a', 205)));

        $this->expectException(\InvalidArgumentException::class);
        QrCode::dots(str_repeat('a', 300));
    }
}
