<?php

namespace App\Scheduling;

use Closure;
use Illuminate\Support\Facades\DB;

class TermWrites
{
    public function run(string $id, int $revision, Closure $operation): array
    {
        return $this->locked($id, function (object $term) use ($revision, $operation) {
            abort_if((int) $term->revision !== $revision, 409, 'This term changed in another session. Refresh and try again.');
            abort_if(AcademicHorizon::status($term)['closed'], 422, 'This term is closed.');
            $result = $operation($term);
            DB::table('scheduling.terms')->where('id', $term->id)->update(['revision' => $revision + 1]);
            $result['revision'] = $revision + 1;

            return $result;
        });
    }

    public function locked(string $id, Closure $operation): array
    {
        return DB::transaction(function () use ($id, $operation) {
            // Catalog revisions may affect later terms. Use one lock order for edits and releases.
            DB::select('select pg_advisory_xact_lock(2026120109)');
            $term = DB::table('scheduling.terms')->where('id', $id)->lockForUpdate()->first() ?? abort(404);

            return $operation($term);
        });
    }
}
