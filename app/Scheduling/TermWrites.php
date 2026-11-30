<?php

namespace App\Scheduling;

use Closure;
use Illuminate\Support\Facades\DB;

class TermWrites
{
    public function run(string $id, int $revision, Closure $operation): array
    {
        return DB::transaction(function () use ($id, $revision, $operation) {
            // Catalog revisions may affect later terms. Use one ordering for all editor commands.
            DB::select('select pg_advisory_xact_lock(2026120109)');
            $term = DB::table('scheduling.terms')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            abort_if((int) $term->revision !== $revision, 409, 'This term changed in another session. Refresh and try again.');
            abort_if(AcademicHorizon::status($term)['closed'], 422, 'This term is closed.');
            $result = $operation($term);
            DB::table('scheduling.terms')->where('id', $id)->update(['revision' => $revision + 1]);
            $result['revision'] = $revision + 1;

            return $result;
        });
    }
}
