<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Pictures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What people change about themselves: their picture, name, phone and email. */
class ProfileController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            // The email opens the account, so an open computer alone must not be enough to change it.
            'current_password' => [Rule::requiredIf($request->input('email') !== $user->email), 'nullable', Rule::when($request->input('email') !== $user->email, 'current_password')],
        ], ['current_password.required' => 'Write your password to change the email.', 'current_password.current_password' => 'The password is not right.']);
        unset($data['current_password']);

        $user->fill($data);
        $changed = array_keys($user->getDirty());
        if ($changed === []) {
            return back()->with('success', 'Your details are as they were.');
        }
        $before = $user->getOriginal('name');
        $user->save();
        AuditLog::record('UPDATE', $user, $user->username, 'Own details changed: '.implode(', ', $changed).(in_array('name', $changed, true) ? " (from {$before} to {$user->name})" : ''));

        return back()->with('success', 'Your details are saved.');
    }

    public function photo(Request $request, User $user): StreamedResponse
    {
        $viewer = $request->user();
        // Colleagues see each other, and everybody sees the platform owners who help them.
        abort_unless($viewer->isSuperAdmin() || $user->institution_id === null || $user->institution_id === $viewer->institution_id, 404);
        abort_unless($user->photoUrl() && Storage::disk('local')->exists($user->photo), 404);

        return Storage::disk('local')->response($user->photo, null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function storePhoto(Request $request): RedirectResponse
    {
        $request->validate(['photo' => ['required', ...Pictures::rules()]], ['photo.required' => 'Choose a picture or take one first.']);
        $user = $request->user();
        $this->change($user, Pictures::face($request->file('photo'), 'photos/users/'.$user->id, 'photo'));
        AuditLog::record('UPDATE', $user, $user->username, 'Own picture changed');

        return back()->with('success', 'Your picture is saved.');
    }

    public function destroyPhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->change($user, null);
        AuditLog::record('UPDATE', $user, $user->username, 'Own picture taken away');

        return back()->with('success', 'Your picture is taken away.');
    }

    /** The folder belongs to one person, so the picture that was there before can go. */
    private function change(User $user, ?string $photo): void
    {
        $before = $user->photo;
        $user->forceFill(['photo' => $photo])->save();
        if ($before && $before !== $photo) {
            Storage::disk('local')->delete($before);
        }
    }
}
