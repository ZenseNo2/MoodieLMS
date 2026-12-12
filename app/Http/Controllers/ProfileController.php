<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * FR-04: users edit their own name, email, photo, language and password.
 * NRP/NIP and role can only be changed by an admin.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'locale' => ['required', Rule::in(array_keys(config('moodie.locales')))],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('moodie.avatar_max_kb')],
        ]);

        if ($request->hasFile('avatar')) {
            if ($user->avatar_path) {
                Storage::disk('public')->delete($user->avatar_path);
            }
            $user->avatar_path = $request->file('avatar')->store('avatars', 'public');
        }

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'locale' => $data['locale'],
        ])->save();

        $request->session()->put('locale', $user->locale);
        activity('profile.updated', $user, $user->name.' updated their profile');

        return redirect()->route('profile.edit')->with('status', __('Profile saved.'));
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $request->user()->forceFill(['password' => $data['password']])->save();
        activity('profile.password_changed', $request->user(), $request->user()->name.' changed their password');

        return redirect()->route('profile.edit')->with('status', __('Password changed.'));
    }

    public function destroyAvatar(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
        }

        return redirect()->route('profile.edit')->with('status', __('Photo removed.'));
    }
}
