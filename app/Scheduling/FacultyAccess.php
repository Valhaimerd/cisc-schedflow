<?php

namespace App\Scheduling;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FacultyAccess
{
    public static function enabled(): bool
    {
        return config('scheduling.enabled') && config('scheduling.faculty_enabled');
    }

    public static function actor(Request $request): ?object
    {
        $session = $request->session()->get('schedule_faculty', []);
        if (! self::enabled() || ! Str::isUuid($session['id'] ?? '') || ($session['expires'] ?? 0) <= now()->timestamp) {
            return null;
        }

        return DB::table('scheduling.faculty_accounts')->where('auth_id', $session['id'])->first();
    }

    public static function publicActor(?object $actor): ?array
    {
        return $actor ? ['id' => $actor->faculty_id] : null;
    }

    public static function member(string $term, string $faculty): ?object
    {
        return DB::table('scheduling.term_faculty')->where([
            'term_id' => $term, 'id' => $faculty, 'active' => true, 'cisc' => true,
        ])->first();
    }
}
