<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ProjectRole;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

final class InvitationController
{
    private function pending(Vendor $vendor): object
    {
        $invite = DB::table('vendor_invitations')->where('vendor_id', $vendor->id)->whereNull('accepted_at')->first();
        abort_unless($invite, 404);

        return $invite;
    }

    private function recipient(object $invite): User
    {
        $user = User::query()->where('vendor_id', $invite->vendor_id)->findOrFail($invite->user_id);
        abort_unless($user->hasRole(ProjectRole::VendorAdmin->value) && $user->isAccountActive()
            && $user->vendorAllowsSignIn() && hash_equals($invite->fingerprint, \App\Support\Billing\Billing::invitationFingerprint($user)), 404);

        return $user;
    }

    public function show(Vendor $vendor): View
    {
        $user = $this->recipient($this->pending($vendor));

        return view('invite-admin', compact('vendor', 'user'));
    }

    public function issue(Request $request, Vendor $vendor): Response
    {
        $invite = $this->pending($vendor);
        $user = $this->recipient($invite);
        $token = Str::random(64);
        $url = route('invitation.show', $token);
        $updated = DB::table('vendor_invitations')->where('id', $invite->id)->whereNull('accepted_at')
            ->where('digest', $invite->digest)->update([
                'digest' => hash('sha256', $token),
                'expires_at' => now()->addDay(),
                'updated_at' => now(),
            ]);
        abort_unless($updated, 409);
        $sent = null;
        if ($request->boolean('email')) {
            try {
                $sent = Mail::raw("Set up your account for {$vendor->name} within 24 hours.\n\n{$url}",
                    fn ($message) => $message->to($user->email)->subject('Set up your Cue Zone account')) !== null;
            } catch (Throwable) {
                $sent = false;
            }
        }

        return response()->view('invite-admin', compact('vendor', 'user', 'url', 'sent'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function valid(string $token): object
    {
        $invite = DB::table('vendor_invitations')->where('digest', hash('sha256', $token))
            ->whereNull('accepted_at')->where('expires_at', '>', now())->first();
        abort_unless($invite, 404);

        return $invite;
    }

    public function form(string $token): View
    {
        $user = $this->recipient($this->valid($token));

        return view('accept-invite', ['name' => $user->vendor->name, 'token' => $token]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'confirmed', 'string', Password::default()]]);
        DB::transaction(function () use ($token, $data): void {
            $invite = $this->valid($token);
            User::query()->lockForUpdate()->findOrFail($invite->user_id);
            $user = $this->recipient($invite);
            $updated = DB::table('vendor_invitations')->where('id', $invite->id)
                ->where('digest', $invite->digest)->whereNull('accepted_at')->where('expires_at', '>', now())
                ->update(['accepted_at' => now(), 'digest' => null, 'updated_at' => now()]);
            abort_unless($updated, 409);
            $user->forceFill([
                'password' => Hash::make($data['password']),
                'remember_token' => Str::random(60),
                'email_verified_at' => now(),
            ])->save();
        });

        return to_route('login')->with('status', 'Password saved. You can now sign in.');
    }
}
