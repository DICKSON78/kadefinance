<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Guarantor;
use App\Services\ListCards;
use App\Services\RecordKeeper;
use App\Support\Identity;
use App\Support\Pictures;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GuarantorController extends Controller
{
    public function index(): View
    {
        $guarantors = Guarantor::with('documents')->orderByDesc('id')->listing();

        return view('clients.guarantors.index', ['guarantors' => $guarantors, 'cards' => app(ListCards::class)->guarantors(), 'standing' => ListCards::standing($guarantors->pluck('id')->all())]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', ...Identity::phoneRules()],
            ...Guarantor::optionalRules(),
            'is_active' => ['nullable', 'boolean'],
            'photo' => ['nullable', ...Pictures::rules()],
            ...Document::registrationRules(),
        ]);
        $papers = Arr::pull($data, 'papers') ?? [];
        unset($data['photo']);
        if ($request->hasFile('photo')) {
            $data['photo'] = self::face($request->file('photo'));
        }

        $institution = Tenant::institution();
        $data['institution_id'] = $institution?->id;
        $data['is_active'] = $request->boolean('is_active', true);

        $guarantor = Guarantor::create($data);
        Document::attachAll($guarantor, $papers);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'Guarantor',
            'entity_id' => $guarantor->id,
            'summary' => 'Created guarantor '.$guarantor->full_name,
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('clients.guarantors')
            ->with('success', 'Guarantor '.$guarantor->full_name.' added successfully.');
    }

    public function update(Request $request, Guarantor $guarantor)
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', ...Identity::phoneRules()],
            ...Guarantor::optionalRules(),
            'is_active' => ['nullable', 'boolean'],
            'photo' => ['nullable', ...Pictures::rules()],
            ...Document::registrationRules(),
        ]);
        $papers = Arr::pull($data, 'papers') ?? [];
        unset($data['photo']);
        if ($request->hasFile('photo')) {
            $data['photo'] = self::face($request->file('photo'));
        }

        // An unticked box is not sent at all, and must still switch the guarantor off.
        $guarantor->update([...$data, 'is_active' => $request->boolean('is_active')]);
        Document::attachAll($guarantor, $papers);
        AuditLog::record('UPDATE', $guarantor, null, 'Updated guarantor '.$guarantor->full_name.AuditLog::changes($guarantor));

        return redirect()->route('clients.guarantors')
            ->with('success', 'Guarantor information updated successfully.');
    }

    public function photo(Guarantor $guarantor): StreamedResponse
    {
        abort_unless($guarantor->photoUrl() && Storage::disk('local')->exists($guarantor->photo), 404);

        return Storage::disk('local')->response($guarantor->photo, null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function face(UploadedFile $file): string
    {
        return Pictures::face($file, 'photos/'.(Tenant::currentId() ?? 'platform'), 'photo');
    }

    public function destroy(Guarantor $guarantor, RecordKeeper $keeper): RedirectResponse
    {
        $keeper->delete('guarantor', $guarantor);

        return redirect()->route('clients.guarantors')->with('success', 'Guarantor deleted.');
    }
}
