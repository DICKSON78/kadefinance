<?php

namespace App\Services;

use App\Models\Group;
use App\Models\VicobaCertificate;
use App\Models\VicobaMember;
use App\Support\GoldBadge;
use App\Support\QrCode;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Certificates of groups and of shares. What is printed is kept, so the day and the number stay the same each time
 * it is opened; when a thing the certificate vouches for changes, a new one is given and the old one says so.
 */
class VicobaCertificates
{
    public function ofGroup(Group $group): VicobaCertificate
    {
        $profile = $group->council_profile ?? [];
        $leaders = $group->vicobaMembers()->with('client')->where('is_active', true)->whereIn('role', GroupReadiness::LEADERS)->get()->mapWithKeys(fn (VicobaMember $member) => [$member->role => $member->name]);

        return $this->give($group, null, 'GC-'.$group->code, [
            'name' => $group->name,
            'registration_no' => $profile['registration_no'] ?? null,
            'registered_at' => $profile['registered_at'] ?? null,
            'place' => implode(', ', array_filter([$profile['ward'] ?? null, $profile['council'] ?? null])) ?: null,
            'leaders' => collect(GroupReadiness::LEADERS)->mapWithKeys(fn (string $role) => [$role => $leaders[$role] ?? null])->all(),
        ], [
            'members' => $group->vicobaMembers()->where('is_active', true)->count(),
            'cycle' => (int) $group->cycle_number,
            'meets' => $group->config['meeting_day'] ?? null,
            'share_value' => (float) $group->config['share_value'],
        ]);
    }

    public function ofShares(VicobaMember $member): VicobaCertificate
    {
        $value = (float) $member->group->config['share_value'];

        return $this->give($member->group, $member, 'SC-'.$member->group->code.'-'.str_pad((string) $member->id, 3, '0', STR_PAD_LEFT), [
            'name' => $member->name,
            'member_no' => $member->member_no,
            'group' => $member->group->name,
            'share_capital' => (float) $member->share_capital,
            'shares' => $value > 0 ? (int) floor((float) $member->share_capital / $value) : 0,
            'share_value' => $value,
        ], [
            'cycle' => (int) $member->group->cycle_number,
            'joined' => $member->joined_at?->toDateString(),
            'leaders' => collect(['Chairperson', 'Treasurer'])->mapWithKeys(fn (string $role) => [$role => $member->group->vicobaMembers()->with('client')->where('is_active', true)->firstWhere('role', $role)?->name])->all(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $vouched  A change here makes a new certificate.
     * @param  array<string, mixed>  $known  As it was on the day of issue.
     */
    private function give(Group $group, ?VicobaMember $member, string $number, array $vouched, array $known): VicobaCertificate
    {
        return DB::transaction(function () use ($group, $member, $number, $vouched, $known): VicobaCertificate {
            // Two people who open it at once must not give two certificates.
            Group::whereKey($group->id)->lockForUpdate()->first();
            $given = VicobaCertificate::where('group_id', $group->id)->where('member_id', $member?->id)->orderBy('id')->get();
            $last = $given->last();
            // Read back from JSON, 5000.0 is 5000 and the order of keys may differ, so both are compared loosely.
            if ($last && $last->replaced_at === null && array_intersect_key($last->details, $vouched) == json_decode((string) json_encode($vouched), true)) {
                return $last;
            }
            $last?->update(['replaced_at' => $last->replaced_at ?? now()]);

            return VicobaCertificate::create([
                'institution_id' => $group->institution_id, 'group_id' => $group->id, 'member_id' => $member?->id,
                'number' => $number.($given->isEmpty() ? '' : '-'.($given->count() + 1)), 'code' => Str::random(24),
                'details' => $vouched + $known, 'issued_on' => today(), 'issued_by' => auth()->id(),
            ]);
        });
    }

    /** @return array<string, mixed> What the page and the PDF are drawn from. */
    public function sheet(VicobaCertificate $certificate, bool $isPdf = false): array
    {
        $group = $certificate->details['group'] ?? $certificate->details['name'];
        $art = fn (string $name, string $type = 'png'): string => "data:image/{$type};base64,".base64_encode((string) file_get_contents(resource_path('certificates/'.$name.'.'.($type === 'jpeg' ? 'jpg' : $type))));

        return [
            'certificate' => $certificate, 'about' => $certificate->details, 'isPdf' => $isPdf,
            // A JPEG goes into the PDF as it is; a large PNG would be taken apart first, which takes seconds.
            'paper' => $art('paper', 'jpeg'), 'mark' => $art('mark'),
            'badge' => GoldBadge::picture('FedhaDesk', $group, $certificate->member_id ? 'SHARES' : 'VICOBA'),
            'qr' => QrCode::picture(route('certificates.check', $certificate->code)),
        ];
    }

    public function pdf(VicobaCertificate $certificate): string
    {
        // The library writes what it read from the font files here; its own folder is not ours to write in.
        $folder = storage_path('framework/cache/fonts');
        File::ensureDirectoryExists($folder);
        // Poppins stands tall in its box; the ratio makes a line as high here as it is in the browser.
        $pdf = new Dompdf(['defaultFont' => 'dejavu sans', 'fontDir' => $folder, 'fontCache' => $folder, 'chroot' => [resource_path('fonts')], 'isRemoteEnabled' => false, 'fontHeightRatio' => 0.667]);
        $pdf->loadHtml(view('vicoba.certificate', $this->sheet($certificate, true))->render());
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return (string) $pdf->output();
    }
}
