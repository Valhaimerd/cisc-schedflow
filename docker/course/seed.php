<?php

use App\Scheduling\AcademicHorizon;
use App\Scheduling\ClassCatalog;
use App\Scheduling\ClassSetupWrites;
use App\Scheduling\DraftRules;
use App\Scheduling\PublishTerm;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.pgsql.host') !== 'db' || config('database.connections.pgsql.database') !== 'schedflow_course') {
    throw new RuntimeException('The sample must run in the course database.');
}
DB::transaction(function () {
    DB::select('select pg_advisory_xact_lock(851205)');
    app(AcademicHorizon::class)->ensureThrough(now());
    $term = DB::table('scheduling.terms')->where(['academic_year_start' => 2026, 'semester' => 1])->first();
    if (! $term) {
        $id = (string) Illuminate\Support\Str::uuid();
        DB::table('scheduling.terms')->insert(['id' => $id, 'academic_year_start' => 2026, 'semester' => 1, 'starts_on' => '2026-08-01', 'ends_on' => '2026-12-31', 'early_close_on' => '2026-12-01']);
        $term = DB::table('scheduling.terms')->where('id', $id)->first();
    }
    foreach (['teacher-a' => 'Ari Demo', 'teacher-b' => 'Bea Demo'] as $id => $name) {
        DB::table('scheduling.term_faculty')->insertOrIgnore(['term_id' => $term->id, 'id' => $id, 'name' => $name, 'cisc' => true, 'active' => true]);
    }
    if (! DB::table('scheduling.drafts')->where('term_id', $term->id)->exists()) {
        $state = app(ClassSetupWrites::class)->state($term);
        $state['cards'][] = ['id' => 'lecture', 'mode' => 'schedule', 'subject' => 'Research Methods for IT', 'label' => 'IT 95',
            'subjectId' => 'curriculum:it95', 'section' => 'BSIT 3A', 'sectionId' => 'bsit3a', 'instructor' => 'Ari Demo',
            'students' => null, 'parts' => [180], 'components' => ['faculty' => 'teacher-a', 'subject' => 'curriculum:it95', 'section' => 'bsit3a']];
        DB::table('scheduling.drafts')->insert(['term_id' => $term->id, 'state' => json_encode($state, JSON_THROW_ON_ERROR)]);
        DB::table('scheduling.terms')->where('id', $term->id)->update(['calendar_confirmed' => true, 'revision' => DB::raw('revision + 1')]);
    }
    $term = DB::table('scheduling.terms')->where('id', $term->id)->lockForUpdate()->first();
    $draft = DB::table('scheduling.drafts')->where('term_id', $term->id);
    $original = app(ClassSetupWrites::class)->state($term);
    if ((int) $term->revision === 1 && array_column($original['cards'], 'id') === ['lecture']
        && $original['entries'] === [] && ! PublishTerm::latestRelease($term->id)) {
        // A fictional previous teaching assignment gives guest and faculty views a published example.
        $cards = $original['cards'];
        $cards[0]['instructor'] = 'Bea Demo';
        $cards[0]['components']['faculty'] = 'teacher-b';
        $entries = [['id' => 'course-meeting', 'cardId' => 'lecture', 'part' => 0, 'roomId' => 'g1', 'day' => 1, 'start' => 13]];
        $catalog = app(ClassCatalog::class)->forTerm($term, $original['setup']);
        $published = app(DraftRules::class)->schedule(compact('cards', 'entries'), $original, $catalog, $term);
        $draft->update(['state' => json_encode($published, JSON_THROW_ON_ERROR)]);
        app(PublishTerm::class)->publish($term->id, 1, config('scheduling.registrar_id'));
        $draft->update(['state' => json_encode($original, JSON_THROW_ON_ERROR)]);
        DB::table('scheduling.terms')->where('id', $term->id)->increment('revision');
    }
});
echo "Course calendar, roster and initial draft are ready.\n";
