<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\VicobaCertificate;
use App\Models\VicobaMember;
use App\Services\VicobaCertificates;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class VicobaCertificateController extends Controller
{
    public function __construct(private readonly VicobaCertificates $certificates) {}

    public function group(Request $request, Group $group): Response
    {
        abort_unless($group->is_vicoba, 404);

        return $this->show($request, $this->certificates->ofGroup($group), 'GroupCertificate_'.$group->code);
    }

    public function shares(Request $request, VicobaMember $member): Response
    {
        // The membership row carries no institution of its own to be kept by; its group does.
        abort_unless($member->group && $member->client, 404);

        return $this->show($request, $this->certificates->ofShares($member), 'ShareCertificate_'.$member->member_no);
    }

    /** Open to anybody who holds the paper: is it real, and does it still stand? */
    public function check(string $code): Response
    {
        $certificate = VicobaCertificate::withoutGlobalScopes()->with([
            'group' => fn ($query) => $query->withoutGlobalScopes(), 'member',
        ])->firstWhere('code', $code);

        return response()->view('vicoba.certificate_check', ['certificate' => $certificate, 'fault' => $certificate?->fault()], $certificate ? 200 : 404)->header('X-Robots-Tag', 'noindex');
    }

    private function show(Request $request, VicobaCertificate $certificate, string $file): Response
    {
        if ($request->query('view') === 'pdf') {
            return response($this->certificates->pdf($certificate), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^\w-]+/', '_', $file).'.pdf"']);
        }

        return response()->view('vicoba.certificate', $this->certificates->sheet($certificate));
    }
}
