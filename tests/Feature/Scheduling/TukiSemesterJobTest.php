<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\IntakeJobs;
use App\Scheduling\Tuki\SectionPlanner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TukiSemesterJobTest extends TukiTestCase
{
    private string $chat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installIntakeFixture();
        $this->chat = (string) Str::uuid();
        $this->actor()->postJson($this->base().'/chats', ['id' => $this->chat])->assertOk();
    }

    private function enqueue(?string $request = null, int $revision = 8, array $admission = ['generation' => 0, 'pending' => false]): array
    {
        return app(IntakeJobs::class)->enqueueSemester(self::OWNER, self::TERM, $this->chat,
            $request ?? (string) Str::uuid(), $revision, $admission);
    }

    private function path(string $id): string
    {
        return $this->base().'/chats/'.$this->chat.'/intake-jobs/'.$id;
    }

    public function test_a_greeting_before_a_semester_command_still_queues_one_job(): void
    {
        $url = $this->base().'/chats/'.$this->chat.'/messages';
        $input = ['requestId' => (string) Str::uuid(), 'view' => 'draft', 'editorRevision' => 8, 'text' => 'Hi, plan this semester'];
        $reply = $this->postJson($url, $input)->assertOk()->assertJsonPath('reply.metadata.intakeJob.kind', 'semester')->json('reply');
        $this->assertSame($reply, $this->postJson($url, $input)->assertOk()->json('reply'));
        $this->assertDatabaseCount(IntakeJobs::TABLE, 1);
        $this->assertDatabaseHas('scheduling.tuki_messages', ['request_id' => $input['requestId'], 'role' => 'user', 'content' => $input['text']]);
    }

    public function test_idempotent_admission_and_scope_preserve_the_captured_context(): void
    {
        $request = (string) Str::uuid();
        $job = $this->enqueue($request);
        $this->assertSame('semester', $job['kind']);
        $this->assertSame($job, $this->enqueue($request));
        $this->actor((string) Str::uuid())->getJson($this->path($job['id']))->assertNotFound();
        $this->actor()->getJson(str_replace(self::TERM, self::OTHER, $this->path($job['id'])))->assertNotFound();

        DB::table('scheduling.terms')->where('id', self::TERM)->increment('revision');
        $this->assertSame($job, $this->enqueue($request));
        $this->getJson($this->path($job['id']))->assertOk()->assertJsonPath('job.status', 'stale')->assertJsonMissingPath('job.result');
        $this->assertDatabaseCount(IntakeJobs::TABLE, 1);
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('The private draft changed.');
        $this->enqueue();
    }

    public function test_worker_keeps_a_timed_partial_result_and_discards_results_crossing_a_closed_proposal(): void
    {
        $partial = $this->enqueue();
        config(['tuki.semester_budget_ms' => 0]);
        $this->mock(SectionPlanner::class, function ($mock) {
            $mock->shouldReceive('planSemester')->once()->andReturnUsing(function (object $term, array $state, callable $stop) {
                $this->assertTrue($stop());

                return ['revision' => 8, 'options' => [], 'fixed' => [], 'searchLimited' => true, 'requestedParts' => [], 'elapsedMs' => 0];
            });
        });
        $this->assertTrue(app(IntakeJobs::class)->workOnce());
        $this->getJson($this->path($partial['id']))->assertOk()->assertJsonPath('job.status', 'ready')
            ->assertJsonPath('job.sourceRevision', 8)->assertJsonPath('job.proposalGeneration', 0)
            ->assertJsonPath('job.awaitingDecision', false)->assertJsonPath('job.result.searchLimited', true);

        $stale = $this->enqueue();
        $this->mock(SectionPlanner::class, function ($mock) {
            $mock->shouldReceive('planSemester')->once()->andReturnUsing(function (object $term, array $state, callable $stop) {
                DB::table('scheduling.tuki_proposals')->insert(['id' => (string) Str::uuid(), 'term_id' => self::OTHER,
                    'owner_id' => self::OWNER, 'status' => 'declined', 'version' => 1]);

                return ['revision' => 8, 'options' => [], 'fixed' => [], 'searchLimited' => true, 'requestedParts' => [], 'elapsedMs' => 0];
            });
        });
        $this->assertTrue(app(IntakeJobs::class)->workOnce());
        $this->getJson($this->path($stale['id']))->assertOk()->assertJsonPath('job.status', 'stale')->assertJsonMissingPath('job.result');
        $this->postJson($this->path($stale['id']).'/retry')->assertConflict();
        $this->assertDatabaseHas(IntakeJobs::TABLE, ['id' => $stale['id'], 'status' => 'stale', 'result' => null]);
        $this->assertSame(8, DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
        $this->assertDatabaseCount('scheduling.drafts', 0);
        $this->assertDatabaseCount('scheduling.releases', 0);
    }

    public function test_admission_rejects_a_changed_same_term_pending_version(): void
    {
        $id = (string) Str::uuid();
        DB::table('scheduling.tuki_proposals')->insert(['id' => $id, 'term_id' => self::TERM,
            'owner_id' => self::OWNER, 'status' => 'pending', 'version' => 2]);
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Tuki review changed.');
        $this->enqueue(admission: ['generation' => 1, 'pending' => true, 'termPending' => ['id' => $id, 'version' => 1]]);
    }
}
