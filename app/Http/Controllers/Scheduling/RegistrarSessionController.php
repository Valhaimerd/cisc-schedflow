<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\FacultyAccess;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RegistrarSessionController
{
    public static function authorized(Request $request): bool
    {
        $actor = $request->session()->get('schedule_registrar', []);
        $configuredId = config('scheduling.registrar_id');

        return config('scheduling.enabled') && ($actor['email'] ?? null) === config('scheduling.registrar_email')
            && Str::isUuid($actor['id'] ?? '') && (! $configuredId || $actor['id'] === $configuredId)
            && ($actor['expires'] ?? 0) > now()->timestamp;
    }

    public static function requireRegistrar(Request $request): string
    {
        abort_unless(config('scheduling.enabled'), 404);
        abort_unless(self::authorized($request), 401, 'Sign in with the registrar account.');

        return $request->session()->get('schedule_registrar.id');
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(config('scheduling.enabled'), 404);
        $input = $request->validate(['email' => 'required|email|max:254', 'password' => 'required|string|max:1024']);
        $email = strtolower($input['email']);
        $registrar = $email === config('scheduling.registrar_email');
        $faculty = ! $registrar && FacultyAccess::enabled()
            ? DB::table('scheduling.faculty_accounts')->where('email', $email)->first() : null;
        abort_unless($registrar || $faculty, 401, 'Sign-in failed. Check your account email and password.');
        $url = rtrim((string) config('scheduling.supabase_url'), '/');
        $key = config('scheduling.supabase_key');
        abort_unless($url && $key, 503, 'Sign-in is not configured.');

        try {
            $response = Http::withHeaders(['apikey' => $key])->acceptJson()->timeout(8)
                ->post($url.'/auth/v1/token?grant_type=password', ['email' => $email, 'password' => $input['password']]);
        } catch (ConnectionException) {
            abort(503, 'Sign-in is temporarily unavailable.');
        }

        $user = $response->json('user');
        $id = $user['id'] ?? '';
        $requiredId = $registrar ? config('scheduling.registrar_id') : $faculty->auth_id;
        $lifetime = min(3600, (int) $response->json('expires_in'));
        abort_unless($response->successful() && Str::isUuid($id) && strtolower($user['email'] ?? '') === $email
            && ! empty($user['email_confirmed_at']) && (! $requiredId || $id === $requiredId) && $lifetime > 0,
            401, 'Sign-in failed. Check your account email and password.');

        $request->session()->regenerate(true);
        $request->session()->forget(['schedule_registrar', 'schedule_faculty']);
        $request->session()->put($registrar ? 'schedule_registrar' : 'schedule_faculty', [
            'id' => $id, 'email' => $email,
            'expires' => now()->timestamp + $lifetime,
        ]);

        return response()->json(['registrar' => $registrar, 'faculty' => FacultyAccess::publicActor($faculty), 'csrfToken' => csrf_token()]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['registrar' => false, 'faculty' => null, 'csrfToken' => csrf_token()]);
    }
}
