<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\VicobaMember;
use App\Models\VicobaTerm;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Who holds a post in a group, since when, and who held it before. */
class VicobaLeaders
{
    /** Posts that one person holds; there can be several money counters and key holders. */
    private const ONE_ONLY = ['Chairperson', 'Secretary', 'Treasurer', 'Internal controller'];

    /** Give a member a post, or take it away with 'Member'. A post for one person moves to the new holder. */
    public function appoint(Group $group, VicobaMember $member, string $role, CarbonImmutable $day): void
    {
        DB::transaction(function () use ($group, $member, $role, $day): void {
            if ($member->role === $role) {
                return;
            }
            if (in_array($role, self::ONE_ONLY, true)) {
                foreach ($group->vicobaMembers()->where('role', $role)->whereKeyNot($member->id)->get() as $holder) {
                    $this->end($holder, $day);
                    $holder->update(['role' => 'Member']);
                }
            }

            $this->end($member, $day);
            $member->update(['role' => $role]);
            if ($role !== 'Member') {
                VicobaTerm::create(['institution_id' => $group->institution_id, 'group_id' => $group->id, 'member_id' => $member->id, 'role' => $role, 'started_on' => $day]);
            }
            AuditLog::record('UPDATE', $member, $member->member_no, $role === 'Member' ? $member->name.' left the post in '.$group->name : $member->name.' is now '.$role.' of '.$group->name);
        });
    }

    private function end(VicobaMember $member, CarbonImmutable $day): void
    {
        VicobaTerm::where('member_id', $member->id)->whereNull('ended_on')->get()->each(fn (VicobaTerm $term) => $term->update(['ended_on' => $day->max($term->started_on)]));
    }
}
