<?php

namespace Tests\Feature\Scheduling;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicScheduleTest extends TestCase
{
    public function test_guest_reads_published_meetings_only_and_future_terms_are_hidden(): void
    {
        config(['scheduling.enabled' => true]);
        $this->travelTo(now('Asia/Manila')->setDate(2026, 11, 30));
        DB::statement("attach database ':memory:' as scheduling");
        DB::statement('create table scheduling.terms (id text, academic_year_start integer, semester integer, starts_on text, ends_on text, early_close_on text, finalized_at text, calendar_confirmed integer, revision integer default 4)');
        DB::statement('create table scheduling.releases (id text, term_id text, entries text, working_revision integer)');
        $term = 'a6731091-5853-44f0-95dc-ad570dae3eb1';
        $future = 'a6731091-5853-44f0-95dc-ad570dae3eb2';
        DB::table('scheduling.terms')->insert([
            ['id' => $term, 'academic_year_start' => 2026, 'semester' => 1, 'starts_on' => '2026-08-01', 'ends_on' => '2026-12-31', 'early_close_on' => '2026-12-01', 'calendar_confirmed' => 1],
            ['id' => $future, 'academic_year_start' => 2027, 'semester' => 1, 'starts_on' => '2027-08-01', 'ends_on' => '2027-12-31', 'early_close_on' => '2027-12-01', 'calendar_confirmed' => 0],
        ]);
        $this->getJson("/schedules/terms/$term/weekly")->assertOk()->assertJsonPath('entries', []);
        $this->getJson("/schedules/terms/$term/versions")->assertOk()
            ->assertJsonPath('publicAvailable', true)->assertJsonPath('releaseId', null)->assertJsonMissingPath('editor');
        DB::table('scheduling.releases')->insert(['id' => 'release-1', 'term_id' => $term, 'working_revision' => 1, 'entries' => json_encode([[
            'id' => 'pe', 'mode' => 'schedule', 'subject' => 'Physical Education', 'roomId' => 'tennis-yard',
            'roomLabel' => 'Tennis Yard', 'section' => 'BSIT 1A', 'day' => 2, 'start' => 15, 'end' => 16,
            'instructor' => 'Private Instructor', 'students' => 34, 'cardId' => 'draft-id',
        ], [
            'id' => 'exam-1', 'mode' => 'exam', 'subject' => 'Exam', 'date' => '2026-11-30', 'day' => 0,
            'roomId' => 'g3', 'start' => 9, 'end' => 10, 'proctor' => 'Private Proctor',
        ], [
            'id' => 'exam-2', 'mode' => 'exam', 'subject' => 'Exam next week', 'date' => '2026-12-07', 'day' => 0,
            'roomId' => 'g3', 'start' => 9, 'end' => 10,
        ]])]);

        $this->getJson('/schedules/terms')->assertOk()->assertJsonCount(1, 'terms');
        $this->getJson("/schedules/terms/$term/weekly")->assertOk()
            ->assertJsonPath('entries.0.subject', 'Physical Education')->assertJsonPath('entries.0.roomLabel', 'Tennis Yard')
            ->assertJsonMissingPath('entries.0.cardId')->assertJsonMissingPath('entries.0.instructor');
        $this->getJson("/schedules/terms/$future/weekly")->assertNotFound();
        $this->getJson("/schedules/terms/$term/weekly?mode=exam&week=2026-11-30")->assertOk()
            ->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.id', 'exam-1')->assertJsonMissingPath('entries.0.proctor');
        $this->getJson("/schedules/terms/$term/weekly?mode=exam&week=2026-12-01")->assertUnprocessable();
        $this->getJson("/schedules/terms/$term/weekly?mode=all")->assertOk()
            ->assertJsonCount(3, 'entries')->assertJsonPath('releaseId', 'release-1')
            ->assertJsonMissingPath('entries.0.instructor')->assertJsonMissingPath('entries.1.proctor');
        $this->getJson("/schedules/terms/$term/weekly?mode=all&week=2026-11-30")->assertUnprocessable();
        $versions = $this->getJson("/schedules/terms/$term/versions")->assertOk()
            ->assertJsonPath('releaseId', 'release-1')->assertJsonMissingPath('editor');
        $this->assertStringContainsString('no-store', $versions->headers->get('Cache-Control', ''));
        $this->getJson("/schedules/terms/$future/versions")->assertNotFound();

        config(['scheduling.registrar_id' => $term]);
        $this->withSession(['schedule_registrar' => [
            'id' => $term, 'email' => config('scheduling.registrar_email'), 'expires' => now()->addDays(2)->timestamp,
        ]]);
        $this->getJson("/schedules/terms/$future/versions")->assertOk()
            ->assertJsonPath('publicAvailable', false)->assertJsonPath('releaseId', null)
            ->assertJsonPath('editor.revision', 4)->assertJsonPath('editor.term.id', $future);
        $this->getJson("/schedules/terms/$term/versions")->assertOk()->assertJsonPath('editor.term.canFinalize', false);
        $this->travelTo(now('Asia/Manila')->addDay());
        $this->getJson("/schedules/terms/$term/versions")->assertOk()
            ->assertJsonPath('editor.revision', 4)->assertJsonPath('editor.term.canFinalize', true);
    }
}
