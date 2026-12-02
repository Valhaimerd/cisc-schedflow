<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\ReadTools;
use App\Scheduling\Tuki\WorkspaceContext;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TukiReadToolsTest extends TestCase
{
    public function test_scheduling_overview_matches_common_ways_to_ask(): void
    {
        $tools = app(ReadTools::class);
        foreach (['how does scheduling works?', 'How does scheduling work?', 'I’m new to scheduling. Where do I start?'] as $question) {
            $guides = $tools->findGuidance($question);
            $this->assertCount(1, $guides, $question);
            $this->assertSame('How scheduling works', $guides[0]['heading']);
            $this->assertSame('current', $guides[0]['status']);
        }
    }

    public function test_guide_headings_have_revisions_and_current_workflow_status(): void
    {
        $tools = app(ReadTools::class);
        $publish = $tools->findGuidance('What does Publish do?')[0];
        $this->assertSame('current', $publish['status']);
        $this->assertStringContainsString('approved release', $publish['excerpt']);
        $this->assertStringEndsWith('with the publication rules.', $publish['excerpt']);
        $this->assertStringContainsString('Conflict and publication rules', $publish['citation']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $publish['revision']);
        $this->assertSame('current', $tools->findGuidance('proposal')[0]['status']);
        $this->assertSame([], $tools->findGuidance('../../.env'));
    }

    public function test_finds_actual_term_records_and_the_quiz_dependency(): void
    {
        DB::statement("attach database ':memory:' as scheduling");
        DB::statement('create table scheduling.terms (id text primary key, academic_year_start integer, semester integer, revision integer, starts_on text, ends_on text)');
        DB::statement('create table scheduling.drafts (term_id text primary key, state text)');
        DB::statement('create table scheduling.term_faculty (term_id text, name text, active integer, id text, cisc integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text)');
        DB::statement('create table scheduling.releases (term_id text, working_revision integer, entries text, draft_checkpoint text)');
        $id = 'a0000000-0000-4000-8000-000000000001';
        $empty = 'a0000000-0000-4000-8000-000000000002';
        foreach ([$id, $empty] as $semester => $term) {
            DB::table('scheduling.terms')->insert(['id' => $term, 'academic_year_start' => 2026, 'semester' => $semester + 1, 'revision' => 8]);
        }
        $class = ['id' => 'lecture-a', 'mode' => 'schedule', 'subject' => 'Research Methods for IT', 'label' => 'IT 95',
            'section' => 'BSIT 3A', 'sectionId' => '3a', 'subjectId' => 'it95', 'instructor' => 'Fictional Teacher',
            'components' => ['subject' => 'it95'], 'parts' => [180]];
        $duplicate = array_replace($class, ['id' => 'lecture-b', 'sectionId' => '3b', 'section' => 'BSIT 3B', 'instructor' => '', 'standardTemplate' => true]);
        $quiz = array_replace($class, ['id' => 'quiz-a', 'mode' => 'exam', 'assessmentType' => 'Quiz', 'subject' => 'Research methods quiz']);
        $booking = ['id' => 'booking-a', 'cardId' => 'lecture-a', 'part' => 0, 'mode' => 'schedule', 'roomLabel' => 'CISC Room 3', 'day' => 0, 'start' => 10, 'end' => 13];
        DB::table('scheduling.term_faculty')->insert(['term_id' => $id, 'name' => 'Fictional Teacher', 'active' => 1]);
        DB::table('scheduling.drafts')->insert(['term_id' => $id, 'state' => json_encode(['cards' => [$class, $duplicate, $quiz], 'entries' => [$booking]])]);
        DB::table('scheduling.terms')->where('id', $id)->update(['starts_on' => '2026-09-01', 'ends_on' => '2026-12-15']);
        $context = app(WorkspaceContext::class);
        $tools = app(ReadTools::class);
        $draft = $context->snapshot($id);
        $this->assertSame('2026-09-01', $draft['startsOn']);
        $this->assertCount(2, $tools->findRecords($draft, 'IT95', ['mode' => 'schedule']));
        $this->assertSame('lecture-b', $tools->findRecords($draft, 'Research Methods', ['section' => 'BSIT 3B'])[0]['id']);
        $a = $tools->inspectCard($draft, 'lecture-a');
        $this->assertSame('quiz-a', $a['dependants'][0]['id']);
        $this->assertSame('booking-a', $a['placements'][0]['id']);
        $this->assertTrue($a['facultyActive']);
        $this->assertStringContainsString('Research methods quiz', implode(' ', $a['blockers']));
        $this->assertSame('lecture-a', $tools->inspectCard($draft, 'quiz-a')['source']['id']);
        $b = $tools->inspectCard($draft, 'lecture-b');
        $this->assertSame([], $b['dependants']);
        $this->assertFalse($b['facultyActive']);
        $this->assertTrue($b['standardTemplate']);
        $this->assertNull($tools->inspectCard($context->snapshot($empty), 'lecture-a'));
        $this->assertSame([], $tools->findRecords($context->snapshot($empty), 'IT95'));
        $catalog = $tools->findRecords($context->snapshot($empty), 'IT95', ['kind' => 'subject']);
        $this->assertSame('subject', $catalog[0]['kind']);
        $this->assertSame('Research Methods for IT', $catalog[0]['name']);
        $this->assertSame([], $tools->findRecords($context->snapshot($id, 'published'), 'IT95', ['kind' => 'subject']));
        $this->assertSame([], $tools->findRecords($context->snapshot($id, 'published'), 'IT95'));
        DB::table('scheduling.releases')->insert(['term_id' => $id, 'working_revision' => 3, 'entries' => json_encode([array_merge($booking, ['label' => 'IT 95', 'subject' => $class['subject'], 'section' => $class['section']])])]);
        $released = $context->snapshot($id, 'published');
        $this->assertNull($released['startsOn']);
        $this->assertNull($released['endsOn']);
        $public = $tools->inspectCard($released, 'booking-a');
        DB::table('scheduling.releases')->where('term_id', $id)->update(['draft_checkpoint' => json_encode(['calendar' => ['startsOn' => '2026-08-03', 'endsOn' => '2026-12-02']])]);
        $approved = $context->snapshot($id, 'published');
        $this->assertSame('2026-08-03', $approved['startsOn']);
        $this->assertSame('2026-12-02', $approved['endsOn']);
        $this->assertSame('CISC Room 3', $public['placements'][0]['roomLabel']);
        $this->assertArrayNotHasKey('facultyActive', $public);
        $this->assertArrayNotHasKey('dependants', $public);
        $this->assertSame(1, DB::table('scheduling.drafts')->count());
        $this->assertSame([8, 8], DB::table('scheduling.terms')->pluck('revision')->all());
    }
}
