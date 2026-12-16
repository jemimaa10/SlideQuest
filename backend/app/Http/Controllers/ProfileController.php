<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Support\Achievements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** The account (users table) and its profile (profiles table, one-to-one). */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();

        return view('profile.edit', ['user' => $user, 'profile' => $user->profileOrNew(), 'badges' => Achievements::for($user)]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->only('name', 'username', 'email'));
        if ($user->isDirty('email')) {
            // nobody has checked the new address yet (Google login relies on this)
            $user->forceFill(['email_verified_at' => null]);
        }
        $user->save();
        $user->profile()->updateOrCreate([], $request->only('institution', 'major', 'bio', 'locale'));
        $request->session()->put('locale', $request->input('locale'));

        return redirect()->route('profile.edit')->with('status', __('app.profile.saved'));
    }

    public function password(Request $request): RedirectResponse
    {
        // an account made with Google has no password yet: it can set one without the old one
        $data = $request->validateWithBag('password', [
            'current_password' => $request->user()->hasPassword() ? ['required', 'current_password'] : ['nullable'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [], [
            'current_password' => __('app.profile.current_password'),
            'password' => __('app.profile.new_password'),
        ]);

        $request->user()->update(['password' => $data['password']]);

        return redirect()->route('profile.edit')->with('status', __('app.profile.password_saved'));
    }
}
