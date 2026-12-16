<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\PatientAccount;
use App\Models\PatientInvitation;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function home(Request $request)
    {
        return $request->user()->isPatient() ? redirect()->route('me.today') : redirect()->route('pro.home');
    }

    public function showLogin()
    {
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = 'login:'.mb_strtolower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Troppi tentativi. Riprova tra '.RateLimiter::availableIn($key).' secondi.']);
        }
        if (! Auth::attempt($data, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Credenziali non valide.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        Audit::log('auth.login', $request->user());

        return redirect()->intended('/');
    }

    public function logout(Request $request)
    {
        Audit::log('auth.logout', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    // --- MFA (TOTP) ---------------------------------------------------------

    public function mfaChallenge()
    {
        return Inertia::render('Auth/MfaChallenge');
    }

    public function mfaVerify(Request $request)
    {
        $request->validate(['code' => 'required|string']);
        $key = 'mfa:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Troppi tentativi.']);
        }
        if (! Totp::verify($request->user()->mfa_secret, $request->input('code'))) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['code' => 'Codice non valido.']);
        }
        RateLimiter::clear($key);
        $request->session()->put('mfa_passed', true);

        return redirect()->intended('/');
    }

    public function mfaSetup(Request $request)
    {
        $secret = $request->session()->get('mfa_pending') ?? Totp::generateSecret();
        $request->session()->put('mfa_pending', $secret);

        return Inertia::render('Auth/MfaSetup', [
            'secret' => $secret,
            'uri' => Totp::uri($secret, $request->user()->email, config('app.name')),
            'enabled' => (bool) $request->user()->mfa_enabled_at,
        ]);
    }

    public function mfaEnable(Request $request)
    {
        $request->validate(['code' => 'required|string']);
        $secret = $request->session()->get('mfa_pending');
        if (! $secret || ! Totp::verify($secret, $request->input('code'))) {
            throw ValidationException::withMessages(['code' => 'Codice non valido.']);
        }
        $request->user()->forceFill(['mfa_secret' => $secret, 'mfa_enabled_at' => now()])->save();
        $request->session()->forget('mfa_pending');
        $request->session()->put('mfa_passed', true);
        Audit::log('auth.mfa_enabled', $request->user());

        return redirect()->route('pro.home')->with('success', 'Autenticazione a due fattori attivata.');
    }

    // --- Invito paziente (monouso, a scadenza) ------------------------------

    public function showInvitation(string $token)
    {
        $inv = $this->validInvitation($token);

        return Inertia::render('Auth/AcceptInvitation', ['token' => $token, 'first_name' => $inv->patient->first_name]);
    }

    public function acceptInvitation(Request $request, string $token)
    {
        $data = $request->validate([
            'email' => 'required|email|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);

        DB::transaction(function () use ($token, $data, $request) {
            $inv = $this->validInvitation($token, lock: true);
            if (PatientAccount::where('patient_id', $inv->patient_id)->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['email' => 'Questa scheda ha già un accesso attivo.']);
            }
            $user = User::create([
                'name' => $inv->patient->first_name.' '.$inv->patient->last_name,
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => User::ROLE_PATIENT,
            ]);
            // NB: la verifica dell'indirizzo email va aggiunta quando sarà configurato l'invio mail.
            PatientAccount::updateOrCreate(['patient_id' => $inv->patient_id], ['user_id' => $user->id, 'status' => 'active']);
            $inv->update(['used_at' => now()]);
            Auth::login($user);
            $request->session()->regenerate();
            Audit::log('portal.invitation_accepted', $inv);
        });

        return redirect()->route('me.today');
    }

    private function validInvitation(string $token, bool $lock = false): PatientInvitation
    {
        $q = PatientInvitation::where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now());
        $inv = ($lock ? $q->lockForUpdate() : $q)->first();
        abort_unless($inv, 404, 'Invito non valido o scaduto.');

        return $inv;
    }
}
