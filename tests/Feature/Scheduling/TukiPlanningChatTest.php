<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\ClassSetupWrites;
use App\Scheduling\Tuki\BookingOperations;
use App\Scheduling\Tuki\CardOperations;
use App\Scheduling\Tuki\IntakeJobs;
use App\Scheduling\Tuki\PilotAgent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TukiPlanningChatTest extends TukiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installIntakeFixture();
        $this->travelTo(now()->setDate(2026, 11, 15));
        DB::connection()->getPdo()->sqliteCreateFunction('pg_advisory_xact_lock', fn ($id) => null, 1);
        foreach (['starts_on', 'ends_on', 'early_close_on', 'finalized_at'] as $column) {
            DB::statement("alter table scheduling.terms add column $column text");
        }
        DB::table('scheduling.terms')->update([
            'starts_on' => '2026-08-01', 'ends_on' => '2027-05-31', 'early_close_on' => '2026-12-01',
        ]);
        DB::statement('create table scheduling.term_non_teaching_dates (term_id text, date text)');
        DB::statement('create table scheduling.term_faculty (term_id text, name text, active integer, id text, cisc integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text)');
        DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => 'teacher', 'name' => 'Fictional Teacher',
            'active' => true, 'cisc' => true]);
    }

    public function test_section_options_in_chat_are_versioned_private_and_replayable(): void
    {
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $cards = app(CardOperations::class);
        $baseline = app(ClassSetupWrites::class)->state($term);
        $baseline = $cards->apply($term, $baseline, 'build_class', [
            'id' => 'placed', 'subjectId' => 'curriculum:it95', 'sectionId' => 'bsit3a', 'facultyId' => 'teacher',
        ]);
        $baseline = $cards->apply($term, $baseline, 'build_class', [
            'id' => 'unplaced', 'subjectId' => 'curriculum:it95', 'sectionId' => 'bsit3b', 'facultyId' => 'teacher',
        ]);
        $baseline = app(BookingOperations::class)->apply($term, $baseline, 'place_part',
            ['cardId' => 'placed', 'part' => 0, 'roomId' => 'g3', 'day' => 0, 'start' => 10]);
        $draft = json_encode($baseline, JSON_THROW_ON_ERROR);
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => $draft]);

        PilotAgent::fake()->preventStrayPrompts();
        $chat = (string) Str::uuid();
        $path = $this->base()."/chats/$chat";
        $this->actor()->postJson($this->base().'/chats', ['id' => $chat])->assertOk();
        $input = ['text' => 'Can you suggest timetable options for BSIT 3B?', 'requestId' => (string) Str::uuid(),
            'view' => 'draft', 'editorRevision' => 8];
        $reply = $this->postJson("$path/messages", $input)->assertOk()
            ->assertJsonPath('reply.metadata.planning.section', 'BSIT 3B')
            ->assertJsonPath('reply.metadata.planning.version', ['termId' => self::TERM, 'revision' => 8, 'generation' => 0,
                'awaitingDecision' => false, 'pending' => null])
            ->assertJsonPath('reply.metadata.planning.options.0.newlyPlaced', 1)
            ->assertJsonMissingPath('reply.metadata.proposal')->json('reply');
        $this->assertCount(1, $reply['metadata']['planning']['options'][0]['placements']);
        $this->assertSame($reply, $this->postJson("$path/messages", $input)->assertOk()->json('reply'));
        $this->getJson($path)->assertJsonPath('messages.1.metadata.planning.options.0.id', $reply['metadata']['planning']['options'][0]['id']);
        $this->postJson("$path/messages", array_replace($input, ['requestId' => (string) Str::uuid(), 'view' => 'published']))
            ->assertOk()->assertJsonMissingPath('reply.metadata.planning');
        $this->postJson("$path/messages", array_replace($input, ['requestId' => (string) Str::uuid(), 'text' => 'Plan BSIT 9Z']))
            ->assertOk()->assertJsonMissingPath('reply.metadata.planning');
        $this->actor('20000000-0000-4000-8000-000000000009')->getJson($path)->assertNotFound();
        PilotAgent::assertNeverPrompted();
        $this->assertSame($draft, DB::table('scheduling.drafts')->where('term_id', self::TERM)->value('state'));
        $this->assertEquals(8, DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
        $this->assertSame(0, DB::table('scheduling.tuki_proposals')->count());
        $this->assertSame(0, DB::table('scheduling.releases')->count());

        $select = ['requestId' => (string) Str::uuid(), 'sourceRequestId' => $input['requestId'],
            'optionId' => $reply['metadata']['planning']['options'][0]['id'], 'editorRevision' => 8];
        $this->postJson("$path/plan-selection", $select)->assertNotFound();
        $this->actor()->postJson("$path/plan-selection", $select)->assertOk()->assertJsonPath('proposal.operations', ['place_part']);
        $this->getJson($this->base().'/proposals')->assertOk()->assertJsonPath('pending.plan.section', 'BSIT 3B')
            ->assertJsonPath('pending.plan.scheduled', 1)->assertJsonPath('pending.plan.newlyPlaced', 1);
        $this->assertSame($draft, DB::table('scheduling.drafts')->where('term_id', self::TERM)->value('state'));
    }

    public function test_picking_a_real_semester_option_reconciles_three_moves_after_the_registrar_restores_one(): void
    {
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $draft = app(ClassSetupWrites::class)->state($term);
        DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => 'lab-teacher', 'name' => 'Fictional Lab Teacher',
            'active' => true, 'cisc' => true]);
        $operations = app(CardOperations::class);
        foreach ([['itcc41', 'bsit1a'], ['it53', 'bsit2a']] as $index => [$code, $section]) {
            $draft = $operations->apply($term, $draft, 'build_class', [
                'id' => "lecture-$index", 'subjectId' => "curriculum:$code", 'sectionId' => $section, 'facultyId' => 'teacher',
                'labs' => [['id' => "lab-$index", 'subjectId' => "curriculum:{$code}a", 'facultyId' => 'lab-teacher']],
            ]);
        }
        $draft = $operations->apply($term, $draft, 'build_class',
            ['id' => 'lecture-2', 'subjectId' => 'curriculum:it95', 'sectionId' => 'bsit3a', 'facultyId' => 'teacher']);
        $draft['earlierDraftEdit'] = 'Preserved before and after review';
        foreach (range(1, 15) as $index) {
            $draft['cards'][] = ['id' => "loaded-$index", 'mode' => 'schedule', 'subject' => "Fictional course $index",
                'label' => "F $index", 'section' => $index % 2 ? 'BSIT 2B' : 'BSIT 3B',
                'instructor' => 'Fictional Teacher', 'students' => null, 'parts' => [60]];
        }
        foreach (range(0, 2) as $index) {
            $draft = app(BookingOperations::class)->apply($term, $draft, 'place_part',
                ['cardId' => "lecture-$index", 'part' => 0, 'roomId' => 'g2', 'day' => $index + 4, 'start' => 15]);
        }
        DB::table('scheduling.term_faculty')->where('id', 'lab-teacher')->update(['active' => false]);
        $saved = json_encode($draft, JSON_THROW_ON_ERROR);
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => $saved]);
        DB::table('scheduling.releases')->insert(['id' => (string) Str::uuid(), 'term_id' => self::TERM, 'working_revision' => 5,
            'entries' => json_encode([$draft['entries'][0]], JSON_THROW_ON_ERROR), 'draft_checkpoint' => '{}']);
        $release = DB::table('scheduling.releases')->first();
        PilotAgent::fake()->preventStrayPrompts();
        $chat = (string) Str::uuid();
        $path = $this->base()."/chats/$chat";
        $this->actor()->postJson($this->base().'/chats', ['id' => $chat])->assertOk();
        $ask = fn (string $text) => ['text' => $text, 'requestId' => (string) Str::uuid(), 'view' => 'draft', 'editorRevision' => 8];
        $input = $ask('Plan the semester allowing moves for ITCC41 in BSIT 1A, IT53 in BSIT 2A, IT 95 in BSIT 3A');
        $job = $this->postJson("$path/messages", $input)->assertOk()->assertJsonPath('reply.metadata.intakeJob.kind', 'semester')
            ->json('reply.metadata.intakeJob.id');
        $this->assertTrue(app(IntakeJobs::class)->workOnce());
        $plan = $this->getJson("$path/intake-jobs/$job")->assertOk()->assertJsonPath('job.status', 'ready')->json('job.result');
        $option = collect($plan['options'])->first(fn ($choice) => count($choice['moves']) === 3);
        $this->assertNotNull($option);
        $this->assertSame([18, 3, 15], [$option['placed'], $option['alreadyPlaced'], $option['newlyPlaced']]);
        $this->assertEqualsCanonicalizing(['lab-0', 'lab-1'], array_column($option['outstanding'], 'cardId'));
        $this->assertSame($saved, DB::table('scheduling.drafts')->value('state'));
        $this->assertDatabaseCount('scheduling.tuki_proposals', 0);

        $select = ['requestId' => (string) Str::uuid(), 'sourceRequestId' => $input['requestId'], 'optionId' => $option['id'], 'editorRevision' => 8];
        $this->postJson("$path/plan-selection", array_replace($select, ['optionId' => str_repeat('a', 64)]))->assertNotFound();
        $this->postJson("$path/plan-selection", array_replace($select, ['editorRevision' => 7]))->assertConflict();
        $anotherChat = (string) Str::uuid();
        $this->postJson($this->base().'/chats', ['id' => $anotherChat])->assertOk();
        $this->postJson($this->base()."/chats/$anotherChat/plan-selection", $select)->assertNotFound();
        $receipt = $this->postJson("$path/plan-selection", $select)->assertOk()->assertJsonPath('proposal.baseRevision', 8)->json('proposal');
        $this->postJson("$path/plan-selection", $select)->assertOk()->assertJsonPath('proposal.id', $receipt['id']);
        $this->postJson("$path/plan-selection", array_replace($select, ['optionId' => $plan['options'][0]['id']]))->assertConflict();
        $reviewPath = $this->base().'/proposals';
        $review = $this->getJson($reviewPath)->assertOk()->assertJsonPath('pending.plan.requested', 20)
            ->assertJsonPath('pending.plan.scheduled', 18)->assertJsonPath('pending.plan.alreadyPlaced', 3)
            ->assertJsonPath('pending.plan.newlyPlaced', 15)->assertJsonCount(2, 'pending.plan.outstanding')
            ->assertJsonCount(3, 'pending.plan.movedBookingIds')->json('pending');
        $this->assertSame($option['moves'][0]['before']['id'], $review['changes'][0]['before']['id']);

        $editorPath = '/schedules/terms/'.self::TERM;
        $editor = $this->getJson("$editorPath/editor")->assertOk()->json();
        $restored = collect($option['moves'])->last();
        $original = $restored['before'];
        $edited = array_map(fn (array $entry) => $entry['id'] === $original['id'] ? $original : $entry, $editor['entries']);
        $this->postJson("$editorPath/commands", ['expectedRevision' => 8, 'proposal' => $editor['proposal'], 'action' => 'schedule',
            'input' => ['cards' => $editor['cards'], 'entries' => $edited]])->assertOk()->assertJsonPath('proposal.version', 2);
        $after = $this->getJson($reviewPath)->assertOk()->assertJsonPath('pending.plan.scheduled', 18)
            ->assertJsonCount(2, 'pending.plan.outstanding')->assertJsonCount(2, 'pending.plan.movedBookingIds')
            ->assertJsonPath('pending.adjustments.0.actor', 'registrar')->json('pending');
        $change = collect($after['changes'])->first(fn ($row) => ($row['before']['id'] ?? null) === $original['id']);
        $this->assertEquals($original, $change['current']);
        $this->assertEquals($restored['after'], $change['tuki']);
        $this->assertDatabaseCount('scheduling.tuki_proposals', 1);

        $alternativeInput = $ask('Plan the semester');
        $alternativeId = $this->postJson("$path/messages", $alternativeInput)->assertOk()->json('reply.metadata.intakeJob.id');
        $this->assertTrue(app(IntakeJobs::class)->workOnce());
        $alternative = $this->getJson("$path/intake-jobs/$alternativeId")->assertOk()->assertJsonPath('job.awaitingDecision', true)
            ->assertJsonPath('job.status', 'ready')->json('job.result.options.0.id');
        $attempt = ['requestId' => (string) Str::uuid(), 'sourceRequestId' => $alternativeInput['requestId'], 'optionId' => $alternative, 'editorRevision' => 8];
        $this->postJson("$path/plan-selection", $attempt)->assertConflict();
        $this->postJson("$reviewPath/{$receipt['id']}/decision", ['requestId' => (string) Str::uuid(), 'version' => 2, 'decision' => 'decline'])
            ->assertOk()->assertJsonPath('receipt.status', 'declined');
        $this->postJson("$path/plan-selection", $attempt)->assertConflict();
        $this->postJson("$path/plan-selection", array_replace($select, ['requestId' => (string) Str::uuid()]))->assertConflict();
        $this->assertSame($saved, DB::table('scheduling.drafts')->value('state'));
        $this->assertEquals($release, DB::table('scheduling.releases')->first());
        $this->assertEquals(8, DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
        PilotAgent::assertNeverPrompted();
    }
}
