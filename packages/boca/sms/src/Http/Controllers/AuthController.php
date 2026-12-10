<?php

namespace Boca\Sms\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Demo login for trying the module outside the PMP (SMS_DEMO_LOGIN=true).
 * Inside the PMP, staff use the PMP's own login and this is switched off.
 */
class AuthController extends Controller
{
    public function show()
    {
        return view('sms::pages.login');
    }

    public function login(Request $request)
    {
        $request->validate(['username' => 'required|string', 'password' => 'required|string']);
        $model = config('auth.providers.users.model');
        $login = trim($request->input('username'));
        $user = $model::query()->where('email', $login)->first()
            ?? $model::query()->whereRaw('lower(name) = ?', [mb_strtolower($login)])->first();

        if (! $user || ! Hash::check($request->input('password'), $user->getAuthPassword())) {
            return back()->withInput($request->only('username'))->with('sms_error', "That username and password didn't match.");
        }
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('sms.inbox'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route(config('sms.demo_login') ? 'sms.login' : 'sms.inbox');
    }

    /** Serves the module's CSS, JS, font and logo straight from the package (no publish step). */
    public function asset(string $file)
    {
        $types = [
            'sms.css' => 'text/css', 'sms.js' => 'application/javascript', 'boca-logo.svg' => 'image/svg+xml',
            'boca-icon.svg' => 'image/svg+xml', 'ibm-plex-sans.woff2' => 'font/woff2',
        ];
        abort_unless(isset($types[$file]), 404);

        return response()->file(dirname(__DIR__, 3).'/resources/assets/'.$file, [
            'Content-Type' => $types[$file], 'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
