<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class PasswordController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/password');
    }

    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();

        $user->update(['password' => $request->password]);

        // Changing a password is what someone does when they believe a session
        // was stolen, so it has to actually evict one. Without this the thief's
        // session stayed valid for the rolling lifetime, and their remember-me
        // cookie indefinitely — the change gave assurance it did not deliver.
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        Auth::logoutOtherDevices($request->string('password')->value());

        $request->session()->regenerate();

        Toast::success('Password updated. Any other sessions have been signed out.');

        return back();
    }
}
