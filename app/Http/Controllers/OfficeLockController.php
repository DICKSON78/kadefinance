<?php

namespace App\Http\Controllers;

use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\OfficePaper;
use App\Services\OfficeLocks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Puts a code number on a cabinet, a file or a paper, asks for it, and takes it off. */
class OfficeLockController extends Controller
{
    public function __construct(private readonly OfficeLocks $locks) {}

    public function open(Request $request, string $kind, int $id): RedirectResponse|JsonResponse
    {
        $holder = $this->find($request, $kind, $id);
        $code = $request->validate(['code' => ['required', 'string', 'max:12']], ['code.required' => 'Write the code.'])['code'];
        if ($holder->lock_code) {
            try {
                $this->locks->open($holder, $request->user(), $code);
            } catch (\DomainException $e) {
                return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->withErrors(['code' => $e->getMessage()]);
            }
        }

        return $request->expectsJson() ? response()->json(['open' => true]) : back();
    }

    public function set(Request $request, string $kind, int $id): RedirectResponse|JsonResponse
    {
        $holder = $this->find($request, $kind, $id);
        $this->mustHold($request, $holder);
        $code = $request->validate(['code' => ['required', 'digits_between:4,8', 'not_regex:/^(\d)\1+$/', 'not_in:1234,12345,123456,1234567,12345678,4321,54321,654321'], 'again' => ['required', 'same:code']], [
            'code.digits_between' => 'The code is 4 to 8 numbers.', 'code.not_regex' => 'Choose numbers that are harder to guess.', 'code.not_in' => 'Choose numbers that are harder to guess.', 'again.same' => 'The two codes are not the same.',
        ])['code'];
        $this->locks->set($holder, $request->user(), $code);

        if ($request->expectsJson()) {
            return response()->json(['open' => true]);
        }

        return back()->with('success', 'It is closed with your code. Keep the number: only a director can put a new one.');
    }

    public function remove(Request $request, string $kind, int $id): RedirectResponse
    {
        $holder = $this->find($request, $kind, $id);
        $this->mustHold($request, $holder);
        if ($holder->lock_code && ! $this->locks->isOpen($holder)) {
            throw new \DomainException('Write the code first, then it can be taken off.');
        }
        $this->locks->remove($holder);

        return back()->with('success', 'No code is asked any more.');
    }

    /** Whoever leaves the desk closes everything again. */
    public function closeAll(): RedirectResponse
    {
        $this->locks->closeAll();

        return redirect()->route('files.index')->with('success', 'Everything with a code is closed again.');
    }

    private function find(Request $request, string $kind, int $id): OfficeCabinet|OfficeFile|OfficePaper
    {
        $holder = match ($kind) {
            'cabinet' => OfficeCabinet::findOrFail($id), 'file' => OfficeFile::findOrFail($id), default => OfficePaper::findOrFail($id)
        };
        abort_unless($holder->opensFor($request->user()), 404);

        return $holder;
    }

    private function mustHold(Request $request, OfficeCabinet|OfficeFile|OfficePaper $holder): void
    {
        $user = $request->user();
        $may = match (true) {
            $user->isAuditor() => false, $user->can('files.manage') => true, $holder instanceof OfficeCabinet => false, $holder instanceof OfficeFile => $holder->mayChange($user), default => $holder->author_id === $user->id
        };
        abort_unless($may, 403, 'Only whoever it belongs to, or a director, puts a code on it.');
        // Whoever does not know the code cannot put their own, unless they look after the cabinets.
        if ($holder->lock_code && ! $user->can('files.manage') && ! $this->locks->isOpen($holder)) {
            throw new \DomainException('Write the present code first.');
        }
    }
}
