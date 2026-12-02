<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\AttachmentIntake;
use App\Scheduling\Tuki\IntakeJobs;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class TukiIntakeJobTest extends TukiTestCase
{
    private string $chat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installIntakeFixture();
        Storage::fake('local');
        $id = (string) Str::uuid();
        $this->actor()->postJson($this->base().'/chats', ['id' => $id])->assertOk();
        $this->chat = $this->base().'/chats/'.$id;
    }

    private function send(): array
    {
        $file = $this->post($this->chat.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('fixture.txt', 'Fictional intake proof.'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('attachment');
        $request = ['requestId' => (string) Str::uuid(), 'view' => 'draft', 'attachmentIds' => [$file['id']]];
        $response = $this->postJson($this->chat.'/messages', $request)->assertOk()->assertJsonPath('reply.metadata.intakeJob.status', 'queued')->json();
        $this->assertSame($response, $this->postJson($this->chat.'/messages', $request)->assertOk()->json());
        $this->assertDatabaseCount(IntakeJobs::TABLE, 1);

        return [$response['reply']['metadata']['intakeJob']['id'], $file];
    }

    private function path(string $job): string
    {
        return $this->chat.'/intake-jobs/'.$job;
    }

    public function test_interrupted_lease_recovers_once_and_only_the_owner_reads_the_result(): void
    {
        [$id, $file] = $this->send();
        $job = $this->path($id);
        $this->getJson($job)->assertOk()->assertJsonPath('job.status', 'queued')->assertJsonPath('job.progress.total', 1);
        $this->actor((string) Str::uuid())->getJson($job)->assertNotFound();
        $this->actor()->getJson(str_replace(self::TERM, self::OTHER, $job))->assertNotFound();
        DB::table(IntakeJobs::TABLE)->where('id', $id)->update(['status' => 'running', 'attempts' => 1,
            'lease_token' => (string) Str::uuid(), 'lease_until' => now()->addMinute()]);
        $this->assertFalse(app(IntakeJobs::class)->workOnce());
        $this->travel(2)->minutes();
        $this->assertTrue(app(IntakeJobs::class)->workOnce());
        $this->assertFalse(app(IntakeJobs::class)->workOnce());
        $this->getJson($job)->assertOk()->assertJsonPath('job.status', 'ready')->assertJsonPath('job.progress.completed', 1)
            ->assertJsonPath('job.result.files.0.attachment.id', $file['id']);
        $this->assertDatabaseHas(IntakeJobs::TABLE, ['id' => $id, 'attempts' => 2, 'status' => 'ready']);
        DB::table('scheduling.terms')->where('id', self::TERM)->increment('revision');
        $this->getJson($job)->assertOk()->assertJsonPath('job.status', 'stale')->assertJsonMissingPath('job.result');
        $this->assertDatabaseCount('scheduling.drafts', 0);
        $this->assertDatabaseCount('scheduling.releases', 0);
        $this->assertDatabaseCount('scheduling.tuki_proposals', 0);
        $this->assertDatabaseCount('scheduling.tuki_messages', 2);

        $expires = DB::table('scheduling.tuki_attachments')->where('id', $file['id'])->value('expires_at');
        $this->assertDatabaseHas(IntakeJobs::TABLE, ['id' => $id, 'expires_at' => $expires]);
        $this->actor(expiry: 9 * 86400);
        $this->travel(8)->days();
        $this->getJson($job)->assertNotFound();
        $this->assertSame(1, app(IntakeJobs::class)->prune());
        $this->assertDatabaseCount(IntakeJobs::TABLE, 0);
    }

    public function test_review_changes_during_processing_discard_the_result(): void
    {
        DB::table('scheduling.tuki_proposals')->insert(['id' => (string) Str::uuid(), 'term_id' => self::TERM,
            'owner_id' => self::OWNER, 'generation' => 1, 'status' => 'pending', 'version' => 1]);
        [$id] = $this->send();
        $this->mock(AttachmentIntake::class, function ($mock) {
            $mock->shouldReceive('process')->once()->andReturnUsing(function () {
                DB::table('scheduling.tuki_proposals')->increment('version');

                return ['files' => [['findings' => ['example' => 'stale']]]];
            });
        });
        $this->assertTrue(app(IntakeJobs::class)->workOnce());
        $this->getJson($this->path($id))->assertOk()->assertJsonPath('job.status', 'stale')->assertJsonMissingPath('job.result');
        $this->postJson($this->path($id).'/retry')->assertConflict();
        $this->assertDatabaseHas(IntakeJobs::TABLE, ['id' => $id, 'status' => 'stale', 'result' => null]);
    }

    public function test_failed_worker_retries_are_bounded_and_reuse_one_job(): void
    {
        [$id] = $this->send();
        $path = $this->path($id);
        $this->mock(AttachmentIntake::class, function ($mock) {
            $mock->shouldReceive('process')->times(3)->andThrow(new RuntimeException('private diagnostic'));
        });
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->assertTrue(app(IntakeJobs::class)->workOnce());
            $this->getJson($path)->assertOk()->assertJsonPath('job.status', 'failed')
                ->assertJsonPath('job.retryable', $attempt < 3)->assertDontSee('private diagnostic');
            $retry = $this->postJson($path.'/retry');
            $attempt < 3 ? $retry->assertOk()->assertJsonPath('job.status', 'queued') : $retry->assertConflict();
        }
        $this->assertDatabaseCount(IntakeJobs::TABLE, 1);
        $this->assertDatabaseCount('scheduling.tuki_messages', 2);
    }
}
