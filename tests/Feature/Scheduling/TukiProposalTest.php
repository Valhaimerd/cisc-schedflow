<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\ClassSetupWrites;
use App\Scheduling\Tuki\BookingOperations;
use App\Scheduling\Tuki\CardOperations;
use App\Scheduling\Tuki\ClassPlacement;
use App\Scheduling\Tuki\Conversations;
use App\Scheduling\Tuki\GuideAgent;
use App\Scheduling\Tuki\Proposals;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TukiProposalTest extends TukiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 15));
        DB::connection()->getPdo()->sqliteCreateFunction('pg_advisory_xact_lock', fn ($id) => null, 1);
        foreach (['starts_on', 'ends_on', 'early_close_on', 'finalized_at'] as $column) {
            DB::statement("alter table scheduling.terms add column $column text");
        }
        DB::table('scheduling.terms')->update(['starts_on' => '2026-08-01', 'ends_on' => '2027-05-31', 'early_close_on' => '2026-12-01']);
        DB::statement('alter table scheduling.drafts add column updated_at text');
        DB::statement('alter table scheduling.drafts add column updated_by text');
        DB::statement('create table scheduling.term_non_teaching_dates (term_id text, date text)');
        DB::statement('create table scheduling.term_faculty (term_id text, name text, active integer, id text, cisc integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text)');
        DB::statement("create table scheduling.tuki_proposals (
            generation integer primary key autoincrement, id text unique, owner_id text, term_id text, chat_id text,
            stage_request text, request_hash text, base_revision integer, version integer default 1,
            baseline text, initial text, candidate text, command text, stage_receipt text, adjustments text default '[]',
            status text default 'pending', created_at text, decision_request text, decision_receipt text, decision_version integer, decided_at text,
            unique(owner_id, stage_request))");
        DB::statement("create unique index scheduling.one_pending_tuki on tuki_proposals(owner_id) where status = 'pending'");
        foreach ([self::TERM, self::OTHER] as $term) {
            $row = DB::table('scheduling.terms')->where('id', $term)->first();
            $state = app(ClassSetupWrites::class)->state($row);
            $state['cards'][] = ['id' => 'class-a', 'mode' => 'schedule', 'subject' => 'Research Methods', 'label' => 'IT 95',
                'section' => 'BSIT 3A', 'sectionId' => 'bsit3a', 'instructor' => 'Fictional instructor', 'students' => null, 'parts' => [90]];
            $state['earlierDraftEdit'] = 'Keep this';
            DB::table('scheduling.drafts')->insert(['term_id' => $row->id, 'state' => json_encode($state, JSON_THROW_ON_ERROR)]);
        }
    }

    protected function chat(string $term = self::TERM, string $owner = self::OWNER): string
    {
        $id = (string) Str::uuid();
        app(Conversations::class)->create($owner, $term, $id);

        return $id;
    }

    protected function placement(): array
    {
        return ['cardId' => 'class-a', 'part' => 0, 'roomId' => 'g3', 'day' => 0, 'start' => 10];
    }

    protected function draft(string $term = self::TERM): array
    {
        return json_decode(DB::table('scheduling.drafts')->where('term_id', $term)->value('state'), true, flags: JSON_THROW_ON_ERROR);
    }

    protected function reject(int $status, callable $operation): void
    {
        try {
            $operation();
            $this->fail("Expected HTTP $status.");
        } catch (HttpExceptionInterface $error) {
            $this->assertSame($status, $error->getStatusCode(), $error->getMessage());
        }
    }

    public function test_small_talk_during_a_pending_proposal_leaves_the_schedule_and_review_untouched(): void
    {
        $chat = $this->chat();
        $service = app(Proposals::class);
        $service->stage(self::OWNER, self::TERM, $chat, (string) Str::uuid(), 8, 0, $this->placement());
        $pending = $service->pending(self::OWNER);
        $draft = $this->draft();

        $this->actor()->postJson($this->base()."/chats/$chat/messages", [
            'requestId' => (string) Str::uuid(), 'text' => 'Hello!', 'view' => 'draft', 'editorRevision' => 8,
        ])->assertOk()->assertSee('Want a hand lining up your classes?')->assertJsonMissingPath('reply.metadata.proposal');

        $this->assertEquals($pending, $service->pending(self::OWNER));
        $this->assertSame($draft, $this->draft());
        $this->assertSame(8, (int) DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
        $this->assertDatabaseCount('scheduling.releases', 0);
    }

    public function test_stage_saves_one_private_candidate_with_a_stable_receipt(): void
    {
        $service = app(Proposals::class);
        $before = $this->draft();
        $first = $this->chat();
        $second = $this->chat(self::OTHER);
        $request = (string) Str::uuid();
        $receipt = $service->stage(self::OWNER, self::TERM, $first, $request, 8, 0, $this->placement());
        $this->assertSame($receipt, $service->stage(self::OWNER, self::TERM, $first, $request, 8, 0, $this->placement()));
        $this->reject(409, fn () => $service->stage(self::OWNER, self::TERM, $first, $request, 8, 0, array_replace($this->placement(), ['start' => 11])));
        $this->reject(409, fn () => $service->stage(self::OWNER, self::OTHER, $second, (string) Str::uuid(), 8, 0, $this->placement()));
        $record = $service->pending(self::OWNER);
        $this->assertSame($record->id, $receipt['id']);
        $this->assertSame($before, $this->draft());
        $this->assertSame(8, (int) DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
        $this->assertSame(1, DB::table('scheduling.tuki_proposals')->count());
        $this->assertEquals(10, json_decode($record->candidate, true)['entries'][0]['start']);
        $this->assertSame($before, json_decode($record->baseline, true));
        $this->assertSame(0, DB::table('scheduling.releases')->count());

        DB::table('scheduling.tuki_proposals')->where('id', $record->id)->update(['status' => 'declined']);
        $this->reject(409, fn () => $service->stage(self::OWNER, self::OTHER, $second, (string) Str::uuid(), 8, 0, $this->placement()));
        $this->assertNull($service->pending(self::OWNER));
        $this->assertSame($receipt, $service->stage(self::OWNER, self::TERM, $first, $request, 8, 0, $this->placement()));
    }

    public function test_approve_keeps_the_manual_adjustment_and_replays_one_decision(): void
    {
        $this->decisionScenario('approve', 'approved');
    }

    public function test_decline_restores_the_private_baseline_and_replays_one_decision(): void
    {
        $this->decisionScenario('decline', 'declined');
    }

    public function test_plan_review_counts_each_requested_part_and_updates_after_unplacing_it(): void
    {
        $this->actor();
        $proposals = app(Proposals::class);
        $receipt = $proposals->stage(self::OWNER, self::TERM, $this->chat(), (string) Str::uuid(), 8, 0, $this->placement());
        $pending = $proposals->pending(self::OWNER);
        $part = ['cardId' => 'class-a', 'part' => 0, 'label' => 'IT 95', 'section' => 'BSIT 3A'];
        DB::table(Proposals::TABLE)->where('id', $pending->id)->update(['command' => json_encode(['plan' => [
            'optionId' => 'shown-option', 'section' => 'BSIT 3A', 'requested' => [$part, $part], 'outstanding' => [],
        ]], JSON_THROW_ON_ERROR)]);

        $this->getJson($this->base().'/proposals')->assertOk()
            ->assertJsonPath('pending.plan.optionId', 'shown-option')->assertJsonPath('pending.plan.requested', 1)
            ->assertJsonPath('pending.plan.scheduled', 1)->assertJsonPath('pending.plan.alreadyPlaced', 0)
            ->assertJsonPath('pending.plan.newlyPlaced', 1)->assertJsonCount(0, 'pending.plan.outstanding');

        $proposals->adjustLocked($proposals->pending(self::OWNER), $this->draft());
        $this->getJson($this->base().'/proposals')->assertOk()
            ->assertJsonPath('pending.plan.requested', 1)->assertJsonPath('pending.plan.scheduled', 0)
            ->assertJsonPath('pending.plan.newlyPlaced', 0)->assertJsonCount(1, 'pending.plan.outstanding')
            ->assertJsonPath('pending.plan.outstanding.0.reason', 'This part was unplaced during review.')
            ->assertJsonPath('pending.changes.0.tuki.id', $receipt['after']['id'])
            ->assertJsonPath('pending.changes.0.current', null)
            ->assertJsonPath('pending.adjustments.0.actor', 'registrar');

        DB::table('scheduling.terms')->where('id', self::TERM)->update(['revision' => 9]);
        $this->getJson($this->base().'/proposals')->assertOk()
            ->assertJsonPath('pending.stale', true)->assertJsonPath('pending.canRefresh', false);
        $this->postJson($this->base().'/proposals/'.$pending->id.'/refresh', ['version' => 2])->assertConflict();
        $this->assertSame(8, (int) $proposals->pending(self::OWNER)->base_revision);
    }

    private function decisionScenario(string $decision, string $status): void
    {
        $this->actor();
        config(['tuki.ai.enabled' => false]);
        GuideAgent::fake()->preventStrayPrompts();
        $baseline = $this->draft();
        DB::table('scheduling.releases')->insert(['id' => 'fictional-release', 'term_id' => self::TERM, 'working_revision' => 7, 'entries' => '[]']);
        $releases = DB::table('scheduling.releases')->get()->all();
        $staged = $this->manuallyAdjustedProposal();
        $proposal = $staged['id'];
        $url = $this->base()."/proposals/$proposal/decision";
        $review = $this->getJson($this->base().'/proposals')->assertOk()->json('pending');
        $this->assertSame(2, $review['version']);
        $this->assertNull($review['changes'][0]['before']);
        $this->assertEquals(10, $review['changes'][0]['tuki']['start']);
        $this->assertEquals(11, $review['changes'][0]['current']['start']);
        $this->assertSame('registrar', $review['adjustments'][0]['actor']);

        $request = ['requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => $decision];
        $this->postJson($url, $request)->assertConflict();
        $request['version'] = 2;
        $receipt = $this->postJson($url, $request)->assertOk()->assertJsonPath('receipt.status', $status)->json();
        $this->assertSame($receipt, $this->postJson($url, $request)->assertOk()->json());
        $this->postJson($url, array_replace($request, ['decision' => $decision === 'approve' ? 'decline' : 'approve']))->assertConflict();
        $this->assertNull(app(Proposals::class)->pending(self::OWNER));
        $this->assertEquals($releases, DB::table('scheduling.releases')->get()->all());
        $this->assertSame('Keep this', $this->draft()['earlierDraftEdit']);
        if ($decision === 'approve') {
            $this->assertEquals(11, $this->draft()['entries'][0]['start']);
            $this->assertSame(9, $receipt['receipt']['revision']);
        } else {
            $this->assertSame($baseline, $this->draft());
            $this->assertSame(8, $receipt['receipt']['revision']);
        }
        $this->getJson($this->base().'/proposals')->assertOk()
            ->assertJsonPath('history.0.id', $proposal)->assertJsonPath('history.0.status', $status);
    }

    private function manuallyAdjustedProposal(): array
    {
        $proposals = app(Proposals::class);
        $staged = $proposals->stage(self::OWNER, self::TERM, $this->chat(), (string) Str::uuid(), 8, 0, $this->placement());
        $row = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $pending = $proposals->pending(self::OWNER);
        $edit = app(ClassPlacement::class)->simulate($row, Proposals::decode($pending->candidate),
            array_replace($this->placement(), ['bookingId' => $staged['after']['id'], 'start' => 11]));
        $proposals->adjustLocked($pending, $edit['state']);

        return $staged;
    }

    public function test_stale_base_can_be_declined_without_overwriting_independent_work(): void
    {
        $this->actor();
        $staged = $this->manuallyAdjustedProposal();
        $url = $this->base()."/proposals/{$staged['id']}";
        $newDraft = array_replace($this->draft(), ['independentChange' => true]);
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($newDraft, JSON_THROW_ON_ERROR)]);
        DB::table('scheduling.terms')->where('id', self::TERM)->increment('revision');

        $this->getJson($this->base().'/proposals')->assertOk()->assertJsonPath('pending.stale', true)
            ->assertJsonPath('pending.changes.0.current.start', 11);
        $request = ['requestId' => (string) Str::uuid(), 'version' => 2, 'decision' => 'approve'];
        $this->postJson($url.'/decision', $request)->assertConflict();
        $this->postJson($url.'/decision', array_replace($request, ['decision' => 'decline']))->assertOk()->assertJsonPath('receipt.revision', 9);
        $this->assertSame($newDraft, $this->draft());
    }

    public function test_refresh_rebases_onto_independent_work_and_requires_the_new_version(): void
    {
        $this->actor();
        $staged = $this->manuallyAdjustedProposal();
        $url = $this->base()."/proposals/{$staged['id']}";
        $newDraft = array_replace($this->draft(), ['independentChange' => true]);
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($newDraft, JSON_THROW_ON_ERROR)]);
        DB::table('scheduling.terms')->where('id', self::TERM)->increment('revision');

        $this->postJson($url.'/refresh', ['version' => 2])->assertOk()
            ->assertJsonPath('pending.version', 3)->assertJsonPath('pending.baseRevision', 9)->assertJsonPath('pending.stale', false)
            ->assertJsonPath('pending.changes.0.tuki.start', 10)->assertJsonPath('pending.changes.0.current.start', 11);
        $this->assertSame($newDraft, $this->draft());
        $request = ['requestId' => (string) Str::uuid(), 'version' => 2, 'decision' => 'approve'];
        $this->postJson($url.'/decision', $request)->assertConflict();
        $this->postJson($url.'/decision', array_replace($request, ['version' => 3]))->assertOk()->assertJsonPath('receipt.revision', 10);
        $this->assertTrue($this->draft()['independentChange']);
        $this->assertEquals(11, $this->draft()['entries'][0]['start']);
    }

    public function test_refresh_keeps_the_stale_comparison_when_another_session_moved_the_same_booking(): void
    {
        $this->actor();
        $staged = $this->manuallyAdjustedProposal();
        $url = $this->base()."/proposals/{$staged['id']}";
        $row = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $newDraft = app(ClassPlacement::class)->simulate($row, $this->draft(), array_replace($this->placement(), ['start' => 12]))['state'];
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($newDraft, JSON_THROW_ON_ERROR)]);
        DB::table('scheduling.terms')->where('id', self::TERM)->increment('revision');

        $this->postJson($url.'/refresh', ['version' => 2])->assertConflict();
        $this->getJson($this->base().'/proposals')->assertOk()
            ->assertJsonPath('pending.version', 2)->assertJsonPath('pending.stale', true)->assertJsonPath('pending.changes.0.current.start', 11);
        $this->assertEquals(12, $this->draft()['entries'][0]['start']);
    }

    public function test_closed_term_blocks_approval_and_other_registrars_cannot_review_or_decide(): void
    {
        $staged = $this->manuallyAdjustedProposal();
        $url = $this->base()."/proposals/{$staged['id']}";
        $request = ['requestId' => (string) Str::uuid(), 'version' => 2, 'decision' => 'approve'];
        $this->getJson($this->base().'/proposals')->assertUnauthorized();
        $this->actor('30000000-0000-4000-8000-000000000001');
        $this->getJson($this->base().'/proposals')->assertOk()->assertJsonPath('pending', null);
        $this->postJson($url.'/decision', $request)->assertNotFound();

        $this->actor();
        $this->getJson($this->base(self::OTHER).'/proposals')->assertOk()
            ->assertJsonPath('pending.termId', self::TERM)->assertJsonMissingPath('pending.changes');
        DB::table('scheduling.terms')->where('id', self::TERM)->update(['finalized_at' => now()]);

        $this->getJson($this->base().'/proposals')->assertOk()->assertJsonPath('pending.closed', true);
        $this->postJson($url.'/decision', $request)->assertUnprocessable();
        $this->postJson($url.'/decision', array_replace($request, ['decision' => 'decline']))->assertOk();
        $this->assertEmpty($this->draft()['entries']);
    }

    public function test_chat_checks_first_then_stages_one_exact_move_and_never_executes_a_blocked_turn_later(): void
    {
        $this->actor();
        $chat = $this->chat();
        $send = $this->base()."/chats/$chat/messages";
        $common = ['editorRevision' => 8, 'view' => 'draft', 'selection' => 'class-a'];
        $question = ['requestId' => (string) Str::uuid(), 'text' => 'Would this class fit in CISC Room 1 on Tuesday at 10 AM?'] + $common;
        $before = $this->draft();
        $this->postJson($send, $question)->assertOk()->assertJsonMissingPath('reply.metadata.proposal.id');
        $this->assertSame(0, DB::table(Proposals::TABLE)->count());
        $instruction = ['requestId' => (string) Str::uuid(), 'text' => 'Put it there.', 'replyTo' => $question['requestId']] + $common;
        $reply = $this->postJson($send, $instruction)->assertOk()->assertJsonPath('reply.metadata.proposal.after.start', 10)->json();
        $this->postJson($send, $instruction)->assertOk()->assertExactJson($reply);

        $id = $reply['reply']['metadata']['proposal']['id'];
        $blocked = ['requestId' => (string) Str::uuid(), 'text' => 'Thursday pala.'] + $common;
        $blockedReply = $this->postJson($send, $blocked)->assertOk()
            ->assertJsonPath('reply.metadata.interpretation.reason', 'review-pending')->json();
        $this->postJson($this->base()."/proposals/$id/decision", [
            'requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'decline',
        ])->assertOk();
        $this->postJson($send, $blocked)->assertOk()->assertExactJson($blockedReply);
        $this->assertSame($before, $this->draft());
        $this->assertSame(1, DB::table(Proposals::TABLE)->count());
    }

    public function test_chat_builds_only_the_complete_class_group_and_the_normal_editor_can_adjust_it(): void
    {
        $this->actor();
        foreach (['a', 'b', 'c'] as $letter) {
            DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => "teacher-$letter",
                'name' => "Teacher $letter", 'active' => true, 'cisc' => true]);
        }
        $chat = $this->chat();
        $send = $this->base()."/chats/$chat/messages";
        $build = ['name' => 'build_class', 'input' => ['id' => 'lecture', 'subjectId' => 'curriculum:it51', 'sectionId' => 'bsit2a',
            'facultyId' => 'teacher-a', 'labs' => [['id' => 'lab-a', 'subjectId' => 'curriculum:it51a', 'facultyId' => 'teacher-b'],
                ['id' => 'lab-b', 'subjectId' => 'curriculum:it51a', 'facultyId' => 'teacher-b']]]];
        $request = fn (array $operations) => [
            'requestId' => (string) Str::uuid(), 'view' => 'draft', 'editorRevision' => 8, 'text' => 'Plan: '.json_encode(compact('operations')),
        ];
        $before = $this->draft();
        $this->postJson($send, ['requestId' => (string) Str::uuid(), 'view' => 'draft',
            'text' => 'Build class IT51 for BSIT 2A with Teacher a and labs by Teacher b, Teacher c'])->assertOk()
            ->assertJsonPath('reply.metadata.interpretation.operationCommand.operations.0.input.labs.1.facultyId', 'teacher-c')
            ->assertJsonMissingPath('reply.metadata.proposal.id');
        $this->postJson($send, $request([$build, ['name' => 'unknown_action', 'input' => []]]))->assertOk()
            ->assertJsonPath('reply.metadata.interpretation.reason', 'blocked');
        $this->assertSame(0, DB::table(Proposals::TABLE)->count());
        $this->assertSame($before, $this->draft());

        $staged = $this->postJson($send, $request([$build]))->assertOk()->assertJsonPath('reply.metadata.proposal.operations.0', 'build_class')
            ->json('reply.metadata.proposal');
        $path = '/schedules/terms/'.self::TERM;
        $editor = $this->getJson($path.'/editor')->assertOk()->json();
        $this->assertSame(['class-a', 'lecture', 'lab-a', 'lab-b'], array_column($editor['cards'], 'id'));
        foreach ($editor['cards'] as &$card) {
            if ($card['id'] === 'lab-b') {
                $card['instructor'] = 'Teacher c';
                $card['components']['faculty'] = 'teacher-c';
            }
        }
        unset($card);
        $this->postJson($path.'/commands', ['expectedRevision' => 8, 'proposal' => $editor['proposal'], 'action' => 'schedule',
            'input' => ['cards' => $editor['cards'], 'entries' => $editor['entries']]])->assertOk()
            ->assertJsonPath('proposal.version', 2);
        $this->getJson($this->base().'/proposals')->assertOk()->assertJsonCount(3, 'pending.cardChanges')
            ->assertJsonPath('pending.adjustments.0.cards.0.after.instructor', 'Teacher c');
        $this->assertSame($before, $this->draft());
        $this->postJson($this->base().'/proposals/'.$staged['id'].'/decision', [
            'requestId' => (string) Str::uuid(), 'version' => 2, 'decision' => 'approve',
        ])->assertOk();
        $saved = array_column($this->draft()['cards'], null, 'id');
        $this->assertSame('Teacher c', $saved['lab-b']['instructor']);
        $this->assertSame('Teacher b', $saved['lab-a']['instructor']);
        $this->assertSame(0, DB::table('scheduling.releases')->count());
    }

    public static function labScopeCases(): iterable
    {
        $forms = [
            'en' => 'Move the IT 51A lab for %s to Thursday at 1 PM.',
            'fil' => 'Ilipat ang laboratoryo ng IT 51A para sa %s sa Huwebes nang ala-una ng hapon.',
            'mix' => 'I-move ang IT 51A lab ng %s sa Thursday at 1 PM.',
        ];
        foreach ($forms as $language => $form) {
            foreach (['original' => false, 'reversed' => true] as $order => $reverse) {
                yield "$language.$order.exact" => [$language, $reverse, sprintf($form, 'BSIT 2Ax'), null, null];
                yield "$language.$order.selected" => [$language, $reverse, sprintf($form, 'BSIT 2A'), 'lab-a2', null];
                yield "$language.$order.ambiguous" => [$language, $reverse, sprintf($form, 'BSIT 2A'), null, 'select_booking'];
                yield "$language.$order.mismatch" => [$language, $reverse, sprintf($form, 'BSIT 2A'), 'lab-b1', 'selection_mismatch'];
            }
        }
    }

    #[DataProvider('labScopeCases')]
    public function test_same_subject_lab_groups_require_the_exact_target(
        string $language, bool $reverse, string $text, ?string $selection, ?string $clarification,
    ): void {
        $before = $this->labScopeFixture(['a' => ['lab-a1', 'lab-a2'], 'b' => ['lab-b1']], $reverse);
        $input = ['requestId' => (string) Str::uuid(), 'text' => $text, 'view' => 'draft', 'editorRevision' => 8, 'selection' => $selection];
        $response = $this->postJson($this->base().'/chats/'.$this->chat().'/messages', $input)->assertOk()
            ->assertJsonPath('reply.metadata.interpretation.language', $language)
            ->assertJsonPath('reply.metadata.usage.inputTokens', 0)
            ->assertJsonPath('reply.metadata.usage.outputTokens', 0);
        if ($clarification) {
            $this->assertNull($response->json('reply.metadata.proposal.id'), 'Unexpected proposal targeted '.$response->json('reply.metadata.proposal.after.cardId').'.');
            $response->assertJsonPath('reply.metadata.interpretation.reason', $clarification)
                ->assertJsonPath('reply.metadata.interpretation.arguments', []);
            $this->assertEqualsCanonicalizing(['placement-lab-a1-0', 'placement-lab-a2-0'],
                array_column($response->json('reply.metadata.interpretation.options'), 'bookingId'));
            $this->assertDatabaseCount(Proposals::TABLE, 0);
        } else {
            $response->assertJsonPath('reply.metadata.proposal.after.cardId', 'lab-a2')
                ->assertJsonPath('reply.metadata.proposal.after.day', 3)
                ->assertJsonPath('reply.metadata.proposal.after.start', 13)
                ->assertJsonPath('reply.metadata.citations', [self::TERM.'/draft/8/placement-lab-a2-0']);
            $this->getJson($this->base().'/proposals')->assertOk()->assertJsonCount(1, 'pending.changes')
                ->assertJsonPath('pending.changes.0.current.id', 'placement-lab-a2-0');
        }
        GuideAgent::assertNeverPrompted();
        $this->assertSame($before, $this->draft());
        $this->assertDatabaseCount('scheduling.releases', 0);
        $this->assertDatabaseHas('scheduling.terms', ['id' => self::TERM, 'revision' => 8]);
    }

    public static function labSuffixCases(): iterable
    {
        $all = ['a' => ['lab-a1', 'lab-a2', 'lab-a3'], 'b' => ['lab-b1']];
        $partial = ['b' => ['lab-b1']];
        yield 'third section' => [$all, 'Move IT 51A lab for BSIT 2Ay to Thursday at 1 PM.', null, 'lab-a3'];
        yield 'compact third section' => [$all, 'Move IT 51A lab for BSIT2Ay to Thursday at 1 PM.', null, 'lab-a3'];
        yield 'third label' => [$all, 'Move IT 51A Laby to Thursday at 1 PM.', null, 'lab-a3'];
        yield 'second label' => [$all, 'Move IT 51A Labx to Thursday at 1 PM.', null, 'lab-a2'];
        yield 'missing section group' => [$partial, 'Move IT 51A lab for BSIT 2Ay to Thursday at 1 PM.', null, null];
        yield 'unknown section group' => [$partial, 'Move IT 51A lab for BSIT 2Az to Thursday at 1 PM.', null, null];
        yield 'missing group label' => [$partial, 'Move IT 51A Laby to Thursday at 1 PM.', null, null];
        yield 'unknown group label' => [$partial, 'Move IT 51A Labz to Thursday at 1 PM.', null, null];
        yield 'conflicting section and label' => [$all, 'Move IT 51A Laby for BSIT 2Ax to Thursday at 1 PM.', null, null];
        yield 'conflicting selection and label' => [$all, 'Move IT 51A Laby to Thursday at 1 PM.', 'lab-a2', null];
    }

    #[DataProvider('labSuffixCases')]
    public function test_explicit_lab_suffix_cannot_fall_back_to_a_different_booking(array $groups, string $text, ?string $selection, ?string $target): void
    {
        $before = $this->labScopeFixture($groups);
        $response = $this->postJson($this->base().'/chats/'.$this->chat().'/messages', [
            'requestId' => (string) Str::uuid(), 'text' => $text, 'view' => 'draft', 'editorRevision' => 8, 'selection' => $selection,
        ])->assertOk();
        if ($target === null) {
            $this->assertNull($response->json('reply.metadata.proposal.id'), 'Unexpected proposal targeted '.$response->json('reply.metadata.proposal.after.cardId').'.');
            $response->assertJsonPath('reply.metadata.interpretation.status', 'clarify')
                ->assertJsonPath('reply.metadata.interpretation.arguments', []);
            $this->assertDatabaseCount(Proposals::TABLE, 0);
        } else {
            $response->assertJsonPath('reply.metadata.proposal.after.cardId', $target);
            $this->getJson($this->base().'/proposals')->assertOk()->assertJsonCount(1, 'pending.changes')
                ->assertJsonPath('pending.changes.0.current.id', "placement-$target-0");
        }
        GuideAgent::assertNeverPrompted();
        $this->assertSame($before, $this->draft());
        $this->assertDatabaseCount('scheduling.releases', 0);
    }

    public function test_lab_scope_survives_chat_corrections_without_reusing_another_groups_booking(): void
    {
        $before = $this->labScopeFixture(['a' => ['lab-a1', 'lab-a2', 'lab-a3']]);
        $ask = function (string $chat, string $text, ?string $replyTo = null) {
            return $this->postJson($this->base()."/chats/$chat/messages", [
                'requestId' => (string) Str::uuid(), 'text' => $text, 'view' => 'draft', 'editorRevision' => 8, 'replyTo' => $replyTo,
            ])->assertOk();
        };
        $chat = $this->chat();
        $missingTime = $ask($chat, 'Move IT 51A Laby to Thursday at 1.')->assertJsonPath('reply.metadata.interpretation.reason', 'missing_time');
        $ask($chat, '1 PM', $missingTime->json('reply.requestId'))
            ->assertJsonPath('reply.metadata.interpretation.arguments.bookingId', 'placement-lab-a3-0');

        $other = $this->chat();
        $preview = $ask($other, 'Would IT 51A Labx fit on Thursday at 1 PM?')
            ->assertJsonPath('reply.metadata.interpretation.arguments.bookingId', 'placement-lab-a2-0');
        $revised = $ask($other, 'Laby pala.', $preview->json('reply.requestId'))
            ->assertJsonPath('reply.metadata.interpretation.status', 'clarify')
            ->assertJsonPath('reply.metadata.interpretation.arguments', []);
        $ask($other, 'Put it there.', $revised->json('reply.requestId'))->assertJsonMissingPath('reply.metadata.proposal.id');
        $this->assertDatabaseCount(Proposals::TABLE, 0);
        $this->assertSame($before, $this->draft());
    }

    public function test_a_saved_placement_option_cannot_override_a_different_stated_lab(): void
    {
        $state = $this->labScopeFixture(['a' => ['lab-a1', 'lab-a2', 'lab-a3']]);
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $state = app(BookingOperations::class)->apply($term, $state, 'move_placement', [
            'bookingId' => 'placement-lab-a1-0', 'day' => 3, 'start' => 13,
        ]);
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($state, JSON_THROW_ON_ERROR)]);
        $before = $this->draft();
        $url = $this->base().'/chats/'.$this->chat().'/messages';
        $ask = fn (string $text, ?string $replyTo = null) => $this->postJson($url, [
            'requestId' => (string) Str::uuid(), 'text' => $text, 'view' => 'draft', 'editorRevision' => 8, 'replyTo' => $replyTo,
        ])->assertOk();
        $options = $ask('Would IT 51A Labx fit on Thursday at 1 PM?')
            ->assertJsonPath('reply.metadata.interpretation.placementOptions.0.command.cardId', 'lab-a2');
        $mismatch = $ask('Use option 1 for Laby.', $options->json('reply.requestId'))
            ->assertJsonPath('reply.metadata.interpretation.status', 'clarify')
            ->assertJsonMissingPath('reply.metadata.interpretation.placementCommand');
        $ask('Put it there.', $mismatch->json('reply.requestId'))->assertJsonMissingPath('reply.metadata.proposal.id');
        $this->assertDatabaseCount(Proposals::TABLE, 0);
        $this->assertSame($before, $this->draft());
    }

    private function labScopeFixture(array $groups, bool $reverse = false): array
    {
        $this->actor();
        GuideAgent::fake()->preventStrayPrompts();
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => 'teacher-group',
            'name' => 'Fictional Lab Instructor', 'active' => true, 'cisc' => true]);
        $state = $this->draft();
        foreach ($groups as $section => $group) {
            $state = app(CardOperations::class)->apply($term, $state, 'build_class', [
                'id' => "lecture-$section", 'subjectId' => 'curriculum:it51', 'sectionId' => "bsit2$section", 'facultyId' => 'teacher-group',
                'labs' => array_map(fn ($id) => ['id' => $id, 'subjectId' => 'curriculum:it51a', 'facultyId' => 'teacher-group'], $group),
            ]);
        }
        foreach (array_merge(...array_values($groups)) as $day => $cardId) {
            $state = app(BookingOperations::class)->apply($term, $state, 'place_part', [
                'cardId' => $cardId, 'part' => 0, 'roomId' => 'g4', 'day' => $day, 'start' => 8,
            ]);
        }
        if ($reverse) {
            $state['cards'] = array_reverse($state['cards']);
            $state['entries'] = array_reverse($state['entries']);
        }
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($state, JSON_THROW_ON_ERROR)]);

        return $this->draft();
    }

    public function test_quiz_chat_and_normal_card_editor_share_candidate_source_rules(): void
    {
        $this->actor();
        DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => 'teacher-a', 'name' => 'Fictional instructor',
            'active' => true, 'cisc' => true]);
        $baseline = $this->draft();
        $baseline['cards'][0] += ['subjectId' => 'curriculum:it95',
            'components' => ['subject' => 'curriculum:it95', 'section' => 'bsit3a', 'faculty' => 'teacher-a']];
        $row = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $placement = app(ClassPlacement::class)->simulate($row, $baseline, $this->placement());
        $baseline = $placement['state'];
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($baseline, JSON_THROW_ON_ERROR)]);
        $chat = $this->chat();
        $send = $this->base()."/chats/$chat/messages";
        $request = fn () => ['requestId' => (string) Str::uuid(), 'view' => 'draft', 'editorRevision' => 8,
            'selection' => 'class-a', 'text' => 'Build a 90-minute quiz from this class'];
        $this->postJson($send, array_replace($request(), ['text' => 'Unplace this quiz']))->assertOk()
            ->assertJsonPath('reply.metadata.interpretation.reason', 'clarify');
        DB::table('scheduling.term_faculty')->update(['active' => false]);
        $this->postJson($send, $request())->assertOk()->assertJsonPath('reply.metadata.interpretation.reason', 'blocked');
        $this->assertSame(0, DB::table(Proposals::TABLE)->count());
        DB::table('scheduling.term_faculty')->update(['active' => true]);
        $staged = $this->postJson($send, $request())->assertOk()->assertJsonPath('reply.metadata.proposal.operations.0', 'build_assessment')
            ->json('reply.metadata.proposal');
        $path = '/schedules/terms/'.self::TERM;
        $editor = $this->getJson($path.'/editor')->assertOk()->json();
        $this->assertSame('Quiz', $editor['cards'][1]['assessmentType']);
        $this->assertSame('bsit3a', $editor['cards'][1]['sectionId']);
        $editor['cards'][1]['parts'] = [120];
        $body = ['expectedRevision' => 8, 'proposal' => $editor['proposal'], 'action' => 'schedule'];
        $this->postJson($path.'/commands', $body + ['input' => ['cards' => $editor['cards'], 'entries' => []]])->assertUnprocessable();
        $this->postJson($path.'/commands', $body + ['input' => ['cards' => $editor['cards'], 'entries' => $editor['entries']]])->assertOk()
            ->assertJsonPath('cards.1.parts.0', 120)->assertJsonPath('proposal.version', 2);
        $this->postJson($this->base().'/proposals/'.$staged['id'].'/decision', [
            'requestId' => (string) Str::uuid(), 'version' => 2, 'decision' => 'decline',
        ])->assertOk();
        $this->assertEquals($baseline, $this->draft());
    }

    public function test_dated_assessment_places_from_chat_and_both_builder_venues_work_with_the_same_candidate(): void
    {
        $this->actor();
        DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => 'teacher-a', 'name' => 'Fictional instructor',
            'active' => true, 'cisc' => true]);
        $baseline = $this->draft();
        $baseline['cards'][0] += ['subjectId' => 'curriculum:it95',
            'components' => ['subject' => 'curriculum:it95', 'section' => 'bsit3a', 'faculty' => 'teacher-a']];
        $row = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $baseline = app(ClassPlacement::class)->simulate($row, $baseline, $this->placement())['state'];
        $baseline = app(CardOperations::class)->apply($row, $baseline, 'build_assessment', [
            'id' => 'outside-quiz', 'sourceCardId' => 'class-a', 'assessmentType' => 'Quiz', 'venue' => 'Library Annex',
        ]);
        $baseline = app(CardOperations::class)->apply($row, $baseline, 'build_assessment', [
            'id' => 'inside-exam', 'sourceCardId' => 'class-a', 'assessmentType' => 'Exam',
        ]);
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($baseline, JSON_THROW_ON_ERROR)]);
        $chat = $this->chat();
        $send = $this->base()."/chats/$chat/messages";
        $question = fn (string $text) => ['requestId' => (string) Str::uuid(), 'view' => 'draft', 'editorRevision' => 8,
            'selection' => 'outside-quiz', 'text' => $text];
        $this->postJson($send, $question('Place this quiz on 2027-07-11 at 1 PM.'))->assertOk()
            ->assertJsonPath('reply.metadata.interpretation.reason', 'outside_term');
        $proposal = $this->postJson($send, $question('Place this quiz on 2026-11-23 at 1 PM.'))->assertOk()
            ->assertJsonPath('reply.metadata.proposal.operations.0', 'place_part')->json('reply.metadata.proposal');
        $path = '/schedules/terms/'.self::TERM;
        $editor = $this->getJson($path.'/editor')->assertOk()->assertJsonPath('entries.1.date', '2026-11-23')
            ->assertJsonPath('entries.1.roomLabel', 'Library Annex')->json();
        $entries = $editor['entries'];
        $entries[1]['start'] = 14;
        $save = fn (array $entries) => $this->postJson($path.'/commands', ['expectedRevision' => 8, 'proposal' => $editor['proposal'],
            'action' => 'schedule-builder', 'input' => ['changes' => [['action' => 'schedule', 'input' => ['cards' => $editor['cards'], 'entries' => $entries]]]]]);
        $invalid = $entries;
        $invalid[1]['roomId'] = 'g3';
        $save($invalid)->assertUnprocessable();
        $entries[] = ['id' => 'inside-booking', 'cardId' => 'inside-exam', 'part' => 0, 'roomId' => 'g3',
            'day' => 1, 'start' => 15, 'date' => '2026-11-24'];
        $save($entries)->assertOk()->assertJsonPath('proposal.version', 2)->assertJsonPath('entries.1.start', 14)
            ->assertJsonPath('entries.2.date', '2026-11-24');
        $this->getJson($this->base().'/proposals')->assertOk()->assertJsonCount(2, 'pending.changes');
        $this->assertEquals($baseline, $this->draft());
        $this->postJson($this->base().'/proposals/'.$proposal['id'].'/decision', [
            'requestId' => (string) Str::uuid(), 'version' => 2, 'decision' => 'approve',
        ])->assertOk();
        $this->assertEquals(14, $this->draft()['entries'][1]['start']);
        $this->assertSame('inside-booking', $this->draft()['entries'][2]['id']);
    }

    public function test_chat_compares_published_saved_and_pending_times_without_a_write(): void
    {
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $placement = app(ClassPlacement::class);
        $draft = $placement->simulate($term, $this->draft(), array_replace($this->placement(), ['start' => 9]))['state'];
        $published = $placement->simulate($term, $draft, array_replace($this->placement(), ['start' => 8]))['state'];
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($draft, JSON_THROW_ON_ERROR)]);
        DB::table('scheduling.releases')->insert(['id' => (string) Str::uuid(), 'term_id' => self::TERM,
            'working_revision' => 7, 'entries' => json_encode($published['entries'], JSON_THROW_ON_ERROR)]);
        $chat = $this->chat();
        $proposals = app(Proposals::class);
        $staged = $proposals->stage(self::OWNER, self::TERM, $chat, (string) Str::uuid(), 8, 0, $this->placement());
        $candidate = $proposals->pending(self::OWNER)->candidate;
        $reply = $this->actor()->postJson($this->base()."/chats/$chat/messages", [
            'requestId' => (string) Str::uuid(), 'view' => 'draft', 'editorRevision' => 8,
            'text' => 'Compare the published, saved draft, and pending timetables.',
        ])->assertOk()->assertJsonPath('reply.metadata.publishedRevision', 7)->json('reply.content');

        $this->assertStringContainsString('Published Mon 08:00', $reply);
        $this->assertStringContainsString('Draft Mon 09:00', $reply);
        $this->assertStringContainsString('Pending Mon 10:00', $reply);
        $this->assertStringContainsString('Approve or decline the pending Tuki proposal before publishing', $reply);
        $this->assertEquals($draft, $this->draft());
        $this->assertSame($candidate, $proposals->pending(self::OWNER)->candidate);
        $this->assertDatabaseCount('scheduling.releases', 1);

        $this->postJson($this->base().'/proposals/'.$staged['id'].'/decision', [
            'requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'decline',
        ])->assertOk();
        DB::table('scheduling.releases')->where('term_id', self::TERM)->update([
            'working_revision' => 8, 'entries' => json_encode($draft['entries'], JSON_THROW_ON_ERROR),
        ]);
        $reply = $this->actor()->postJson($this->base()."/chats/$chat/messages", [
            'requestId' => (string) Str::uuid(), 'view' => 'draft', 'editorRevision' => 8, 'text' => 'Is this ready to publish?',
        ])->assertOk()->json('reply.content');
        $this->assertStringContainsString('The saved draft is already published.', $reply);
    }

    public function test_completed_read_reply_cannot_be_reinterpreted_as_a_write(): void
    {
        $chats = app(Conversations::class);
        $chat = $this->chat();
        $request = (string) Str::uuid();
        $context = ['view' => 'draft', 'selection' => 'class-a', 'editorRevision' => 8];
        $turn = $chats->begin(self::OWNER, self::TERM, $chat, $request, 'Would this class fit?', $context);
        $chats->finish(self::OWNER, self::TERM, $chat, $request, 'The slot is open.', []);
        $service = app(Proposals::class);
        $this->reject(409, fn () => $service->stage(self::OWNER, self::TERM, $chat, $request, 8, 0,
            $this->placement(), $turn['ordinal']));
        $this->assertNull($service->pending(self::OWNER));
    }

    public function test_late_chat_worker_cannot_stage_a_superseded_turn(): void
    {
        $chats = app(Conversations::class);
        $chat = $this->chat();
        $request = (string) Str::uuid();
        $context = ['view' => 'draft', 'selection' => 'class-a', 'editorRevision' => 8];
        $old = $chats->begin(self::OWNER, self::TERM, $chat, $request, 'Place this class on Monday at 10 AM.', $context);
        $chats->begin(self::OWNER, self::TERM, $chat, (string) Str::uuid(), 'Cancel it.', $context);

        $service = app(Proposals::class);
        $before = $this->draft();
        $this->reject(409, fn () => $service->stage(self::OWNER, self::TERM, $chat, $request, 8, 0,
            $this->placement(), $old['ordinal']));
        $this->assertNull($service->pending(self::OWNER));
        $this->assertSame($before, $this->draft());
    }

    public function test_editor_saves_only_the_matching_candidate_and_protects_other_writers(): void
    {
        DB::statement('create table scheduling.transfer_batches (id text primary key, term_id text, actor_id text, session_hash text,
            expected_revision integer, source_hash text, created_at text, expires_at text, review text, selection_hash text, result text)');
        $service = app(Proposals::class);
        $receipt = $service->stage(self::OWNER, self::TERM, $this->chat(), (string) Str::uuid(), 8, 0, $this->placement());
        $path = '/schedules/terms/'.self::TERM;
        $before = $this->draft();
        $this->actor();
        $editor = $this->getJson($path.'/editor')->assertOk()->assertJsonPath('proposal.id', $receipt['id'])
            ->assertJsonPath('proposal.version', 1)->json();
        $token = $editor['proposal'];
        $this->getJson($path.'/versions')->assertOk()->assertJsonPath('editor.proposal', $token);
        $entries = $editor['entries'];
        $entries[0]['start'] = 11;
        $change = ['expectedRevision' => 8, 'action' => 'schedule', 'input' => ['cards' => $editor['cards'], 'entries' => $entries]];
        $this->postJson($path.'/commands', $change)->assertConflict();
        $this->postJson($path.'/commands', $change + ['proposal' => $token])->assertOk()
            ->assertJsonPath('proposal.version', 2)->assertJsonPath('entries.0.start', 11);
        $this->postJson($path.'/commands', $change + ['proposal' => $token])->assertConflict();
        $this->getJson($path.'/editor')->assertOk()->assertJsonPath('proposal.version', 2)->assertJsonPath('entries.0.start', 11);
        $this->getJson($path.'/tuki/context')->assertOk()->assertJsonPath('proposal.version', 2)->assertJsonMissingPath('draftState');
        $this->getJson($path.'/tuki/context?view=published')->assertOk()->assertJsonMissingPath('proposal.version');
        $token['version'] = 2;

        foreach (['build-assessment-request', 'lock', 'external-lock', 'finalize', 'clear-unpublished'] as $action) {
            $this->postJson($path.'/commands', ['expectedRevision' => 8, 'action' => $action, 'input' => [], 'proposal' => $token])->assertConflict();
        }
        $this->postJson($path.'/release', ['expectedRevision' => 8])->assertConflict();
        $this->getJson($path.'/transfer/timetable?scope=venue&keys[]=g3&source=draft')->assertOk()->assertJsonPath('version', '8');
        $this->postJson($path.'/transfer/apply', ['reviewId' => (string) Str::uuid(), 'selected' => []])->assertConflict();
        $file = UploadedFile::fake()->createWithContent('programs.csv', "Code,Name\nBSOA,Office Administration\n");
        $this->post($path.'/transfer/review', ['file' => $file, 'dataset' => 'programs'], ['Accept' => 'application/json'])->assertConflict();
        config(['scheduling.faculty_enabled' => true]);
        $this->putJson($path.'/faculty-requirements/planning', ['open' => true])->assertConflict();
        $this->putJson($path.'/faculty-requirements/requests/'.Str::uuid().'/card', ['cardId' => 'class-a', 'expectedRevision' => 1])->assertConflict();
        $this->getJson('/schedules/terms/'.self::OTHER.'/editor')->assertOk()->assertJsonMissingPath('proposal.id');
        $this->assertSame($before, $this->draft());
        $this->assertSame(8, (int) DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
        $this->assertSame(1, count(Proposals::decode($service->pending(self::OWNER)->adjustments)));
        $this->postJson($path.'/commands', $change + ['proposal' => $token])->assertOk()->assertJsonPath('proposal.version', 2);
        $this->postJson($path.'/tuki/proposals/'.$receipt['id'].'/decision', [
            'requestId' => (string) Str::uuid(), 'version' => 2, 'decision' => 'decline',
        ])->assertOk();
        $this->postJson($path.'/commands', $change + ['proposal' => $token])->assertConflict();
        $this->assertSame($before, $this->draft());
    }

    public function test_program_years_and_manual_section_changes_stay_in_the_owned_proposal(): void
    {
        $base = '/schedules/terms/'.self::TERM;
        $this->actor();
        $before = $this->draft();
        $before['setup']['programs'][0]['years'][0] = 1;
        $before['setup']['programs'][0]['enabledYears'] = [1];
        $before['setup']['headcounts']['abhist1a'] = 24;
        $before['cards'][] = array_replace($before['cards'][0], ['id' => 'history-class', 'sectionId' => 'abhist1a', 'section' => 'ABHIST 1A', 'students' => 24]);
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($before, JSON_THROW_ON_ERROR)]);
        $other = $this->draft(self::OTHER);
        $chat = $this->chat();
        $receipt = $this->postJson($this->base()."/chats/$chat/messages", ['requestId' => (string) Str::uuid(), 'editorRevision' => 8,
            'view' => 'draft', 'text' => 'Enable years 1 and 2 for BSA'])->assertOk()
            ->assertJsonPath('reply.metadata.proposal.operations.0', 'program_years')->json('reply.metadata.proposal');
        $this->getJson($this->base().'/proposals')->assertOk()->assertJsonPath('pending.setupChanges.0.label', 'BSA');
        $editor = $this->getJson($base.'/editor')->assertOk()->assertJsonPath('proposal.version', 1)->json();
        $sections = array_column($editor['catalog']['sections'], null, 'id');
        $this->assertNull($sections['bsa1a']['students']);
        $this->assertNull($sections['bsa2a']['students']);
        $this->assertArrayNotHasKey('bsa3a', $sections);

        $setup = $editor['setup'];
        $agriculture = array_search('BSA', array_column($setup['programs'], 'code'), true);
        $setup['programs'][$agriculture]['years'][0]++;
        $setup['headcounts']['bsa1b'] = 0;
        $write = ['action' => 'sections', 'expectedRevision' => 8, 'proposal' => $editor['proposal'], 'input' => $setup];
        $saved = $this->postJson($base.'/commands', $write)->assertOk()->assertJsonPath('proposal.version', 2)->json();
        $sections = array_column($saved['catalog']['sections'], null, 'id');
        $this->assertSame(0, $sections['bsa1b']['students']);
        $this->assertSame(24, $sections['abhist1a']['students']);
        $this->postJson($base.'/commands', $write)->assertConflict();
        $write['proposal'] = $saved['proposal'];
        $write['input']['programs'] = array_values(array_filter($setup['programs'], fn ($row) => $row['code'] !== 'ABHIST'));
        $this->postJson($base.'/commands', $write)->assertUnprocessable()->assertJsonPath('message', 'ABHIST 1A is used by a built card or booking.');
        $this->getJson($base.'/editor')->assertOk()->assertJsonPath('proposal.version', 2);

        $this->assertSame($before, $this->draft());
        $this->assertSame($other, $this->draft(self::OTHER));
        $this->postJson($this->base().'/proposals/'.$receipt['id'].'/decision', [
            'requestId' => (string) Str::uuid(), 'version' => 2, 'decision' => 'decline',
        ])->assertOk()->assertJsonPath('receipt.revision', 8);
        $this->assertSame($before, $this->draft());
    }

    public function test_net_zero_candidate_can_close_without_incrementing_draft_revision(): void
    {
        $this->actor();
        $staged = $this->manuallyAdjustedProposal();
        $proposals = app(Proposals::class);
        $proposals->adjustLocked($proposals->pending(self::OWNER), $this->draft());
        $url = $this->base()."/proposals/{$staged['id']}";
        $this->getJson($this->base().'/proposals')->assertOk()
            ->assertJsonPath('pending.changes.0.tuki.start', 10)->assertJsonPath('pending.changes.0.current', null);
        $this->postJson($url.'/decision', ['requestId' => (string) Str::uuid(), 'version' => 3, 'decision' => 'approve'])
            ->assertOk()->assertJsonPath('receipt.revision', 8);
        $this->assertEmpty($this->draft()['entries']);
    }

    public function test_subject_changes_remain_candidate_only_until_an_exact_approval(): void
    {
        $this->actor();
        $before = $this->draft();
        $other = '/schedules/terms/'.self::OTHER.'/editor';
        $editor = '/schedules/terms/'.self::TERM.'/editor';
        $subjectId = 'custom-subject:fieldwork';
        $definition = ['id' => $subjectId, 'name' => 'Fictional Fieldwork', 'code' => 'FW 101', 'units' => 3, 'labMinutes' => 180];
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        app(ClassSetupWrites::class)->subject($term, $before, $definition, false);
        $this->getJson($other)->assertOk()->assertJsonPath('revision', 9);

        $plan = ['operations' => [['name' => 'subject_edit', 'input' => ['id' => $subjectId, 'fields' => ['name' => 'Revised Fieldwork']]]]];
        $service = app(Proposals::class);
        $chat = $this->chat();
        $declined = $this->postJson($this->base()."/chats/$chat/messages", [
            'requestId' => (string) Str::uuid(), 'editorRevision' => 8, 'view' => 'draft',
            'text' => 'Plan: '.json_encode($plan, JSON_THROW_ON_ERROR),
        ])->assertOk()->json('reply.metadata.proposal');
        $this->getJson($editor)->assertOk()->assertJsonFragment(['name' => 'Revised Fieldwork, Lab'])->assertJsonMissingPath('subjectEffects');
        $this->getJson($other)->assertOk()->assertJsonFragment(['name' => 'Fictional Fieldwork'])->assertJsonPath('revision', 9);
        $this->postJson($this->base().'/proposals/'.$declined['id'].'/decision', [
            'requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'decline',
        ])->assertOk()->assertJsonPath('receipt.revision', 8);
        $this->getJson($editor)->assertOk()->assertJsonFragment(['name' => 'Fictional Fieldwork']);
        $this->getJson($other)->assertOk()->assertJsonPath('revision', 9);

        $approved = $service->stage(self::OWNER, self::TERM, $chat, (string) Str::uuid(), 8, $service->generation(self::OWNER), $plan);
        $this->postJson('/schedules/terms/'.self::TERM.'/commands', [
            'action' => 'subject', 'expectedRevision' => 8, 'proposal' => ['id' => $approved['id'], 'version' => 1],
            'input' => array_replace($definition, ['name' => 'Registrar Fieldwork']),
        ])->assertOk()->assertJsonPath('proposal.version', 2)->assertJsonFragment(['name' => 'Registrar Fieldwork, Lab']);
        $this->getJson($other)->assertOk()->assertJsonFragment(['name' => 'Fictional Fieldwork'])->assertJsonPath('revision', 9);
        $this->getJson($this->base().'/proposals')->assertOk()->assertJsonPath('pending.subjectChanges.0.terms.0.id', self::OTHER);
        $decision = ['requestId' => (string) Str::uuid(), 'version' => 2, 'decision' => 'approve'];
        $path = $this->base().'/proposals/'.$approved['id'].'/decision';
        $receipt = $this->postJson($path, $decision)->assertOk()->assertJsonPath('receipt.revision', 9)->json();
        $this->postJson($path, $decision)->assertOk()->assertExactJson($receipt);
        $this->getJson($other)->assertOk()->assertJsonFragment(['name' => 'Registrar Fieldwork'])->assertJsonPath('revision', 10);
        $this->assertSame($before, $this->draft());
        $this->assertDatabaseCount('scheduling.subject_revisions', 1);
    }

    public function test_subject_effects_reject_in_use_labs_and_stale_downstream_revisions(): void
    {
        $this->actor();
        $subject = ['id' => 'custom-subject:lab-course', 'name' => 'Fictional Course', 'code' => 'FC 101', 'units' => 3, 'labMinutes' => 180];
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        app(ClassSetupWrites::class)->subject($term, $this->draft(), $subject, false);
        $later = $this->draft(self::OTHER);
        $later['cards'][0]['requiredLabComponentIds'] = [$subject['id'].':lab'];
        DB::table('scheduling.drafts')->where('term_id', self::OTHER)->update(['state' => json_encode($later, JSON_THROW_ON_ERROR)]);
        $service = app(Proposals::class);
        $chat = $this->chat();
        $stage = fn ($name, $input) => $service->stage(self::OWNER, self::TERM, $chat, (string) Str::uuid(), 8, 0, ['operations' => [compact('name', 'input')]]);
        $this->reject(422, fn () => $stage('subject_delete', ['id' => $subject['id']]));
        $this->reject(422, fn () => $stage('subject_edit', ['id' => $subject['id'], 'fields' => ['labMinutes' => null]]));
        $this->reject(422, fn () => $stage('subject_delete', ['id' => $subject['id'].':lab']));
        $this->assertNull($service->pending(self::OWNER));

        $pending = $stage('subject_edit', ['id' => $subject['id'], 'fields' => ['name' => 'New Fictional Course']]);
        DB::table('scheduling.terms')->where('id', self::OTHER)->increment('revision');
        $path = $this->base().'/proposals/'.$pending['id'].'/decision';
        $this->postJson($path, ['requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'approve'])->assertConflict();
        $this->assertSame($pending['id'], $service->pending(self::OWNER)->id);
        $this->postJson($path, ['requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'decline'])->assertOk();
        $this->assertSame($later, $this->draft(self::OTHER));
        $this->assertSame(10, (int) DB::table('scheduling.terms')->where('id', self::OTHER)->value('revision'));
    }

    public function test_subject_preview_checks_future_code_collisions_and_preserves_later_overrides(): void
    {
        $this->actor();
        $setup = app(ClassSetupWrites::class);
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $later = DB::table('scheduling.terms')->where('id', self::OTHER)->first();
        $subject = ['id' => 'custom-subject:old', 'name' => 'Earlier title', 'code' => 'C 100', 'units' => 3];
        $setup->subject($term, $this->draft(), $subject, false);
        $setup->subject($later, $this->draft(self::OTHER), array_replace($subject, ['id' => 'custom-subject:other', 'code' => 'C 200']), false);
        $service = app(Proposals::class);
        $chat = $this->chat();
        $plan = ['operations' => [['name' => 'subject_edit', 'input' => ['id' => $subject['id'], 'fields' => ['code' => 'C 200']]]]];
        $stage = fn () => $service->stage(self::OWNER, self::TERM, $chat, (string) Str::uuid(), 8, 0, $plan);
        $this->reject(422, $stage);
        $this->assertNull($service->pending(self::OWNER));

        // The later override remains effective, so inheriting the earlier change no longer creates a duplicate.
        $setup->subject($later, $this->draft(self::OTHER), array_replace($subject, ['name' => 'Later title', 'code' => 'C 300']), false);
        $staged = $stage();
        $path = $this->base().'/proposals/'.$staged['id'].'/decision';
        $this->postJson($path, ['requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'approve'])->assertOk();
        $this->getJson('/schedules/terms/'.self::TERM.'/editor')->assertOk()->assertJsonFragment(['name' => 'Earlier title', 'code' => 'C 200']);
        $this->getJson('/schedules/terms/'.self::OTHER.'/editor')->assertOk()->assertJsonFragment(['name' => 'Later title', 'code' => 'C 300']);
    }

    public function test_approved_custom_subject_creation_and_unreferenced_deletion_include_its_lab(): void
    {
        $this->actor();
        $id = 'custom-subject:fictional-lab';
        $input = ['id' => $id, 'name' => 'Fictional Geometry', 'code' => 'TUKI FG', 'units' => 3, 'labMinutes' => 180];
        $service = app(Proposals::class);
        $chat = $this->chat();
        $stage = fn ($name, $input, $revision) => $service->stage(self::OWNER, self::TERM, $chat, (string) Str::uuid(),
            $revision, $service->generation(self::OWNER), ['operations' => [compact('name', 'input')]]);
        $create = $stage('subject_create', $input, 8);
        $this->assertDatabaseCount('scheduling.subject_revisions', 0);
        $editor = '/schedules/terms/'.self::TERM.'/editor';
        $this->getJson($editor)->assertOk()->assertJsonFragment(['name' => 'Fictional Geometry, Lab', 'id' => $id.':lab']);
        $this->postJson($this->base().'/proposals/'.$create['id'].'/decision', [
            'requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'approve',
        ])->assertOk()->assertJsonPath('receipt.revision', 9);
        $delete = $stage('subject_delete', ['id' => $id], 9);
        $this->getJson($editor)->assertOk()->assertJsonMissing(['id' => $id])->assertJsonMissing(['id' => $id.':lab']);
        $this->assertNotNull(DB::table('scheduling.subject_revisions')->where('subject_id', $id)->value('definition'));
        $this->postJson($this->base().'/proposals/'.$delete['id'].'/decision', [
            'requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'approve',
        ])->assertOk()->assertJsonPath('receipt.revision', 10);
        $this->assertDatabaseHas('scheduling.subject_revisions', ['subject_id' => $id, 'definition' => null]);
    }

    public function test_approving_candidate_section_headcounts_keeps_placed_cards(): void
    {
        $this->actor();
        $before = $this->draft();
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $placement = app(ClassPlacement::class)->simulate($term, $before, $this->placement());
        $baseline = $placement['state'];
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($baseline, JSON_THROW_ON_ERROR)]);

        $receipt = app(Proposals::class)->stage(self::OWNER, self::TERM, $this->chat(), (string) Str::uuid(), 8, 0, ['operations' => [[
            'name' => 'section_headcount', 'input' => ['sectionId' => 'bsit3a', 'students' => 22],
        ]]]);
        $this->assertEquals($baseline, $this->draft());
        $this->postJson($this->base().'/proposals/'.$receipt['id'].'/decision', [
            'requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'approve',
        ])->assertOk()->assertJsonPath('receipt.revision', 9);
        $this->assertSame(22, $this->draft()['cards'][0]['students']);
        $this->assertSame(22, $this->draft()['entries'][0]['students']);
        $this->assertEquals($placement['after']['start'], $this->draft()['entries'][0]['start']);
        $this->assertSame($placement['after']['id'], $this->draft()['entries'][0]['id']);
        $this->assertSame([], $this->draft(self::OTHER)['setup']['headcounts']);
    }
}
