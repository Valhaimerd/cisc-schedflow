<?php

namespace App\Scheduling\Tuki;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class IntakeJobs
{
    public const TABLE = 'scheduling.tuki_intake_jobs';

    public const WORKER_UNAVAILABLE = 'File review and whole-semester planning require a connected scheduling worker. You can still ask about cards, check a slot, or plan a section.';

    private const MAX_ATTEMPTS = 3;

    private const STALE = 'This file review is out of date. Send the files again from the current schedule.';

    private const FAILED = 'Tuki could not finish checking these files.';

    private const STALE_PLAN = 'The schedule changed during planning. Ask for new options from the current draft.';

    private const FAILED_PLAN = 'Tuki could not finish checking this semester.';

    /** Called inside the transaction that consumes the staged attachments and saves the reply. */
    public function enqueue(string $owner, string $term, string $chat, string $request, array $files): array
    {
        $id = (string) Str::uuid();
        $snapshot = $this->snapshot($owner, $term) ?? abort(404);
        $expires = $this->uploads($owner, $term, $chat, $files)->min('expires_at') ?? abort(404);
        DB::table(self::TABLE)->insert([
            'id' => $id, 'owner_id' => $owner, 'term_id' => $term, 'chat_id' => $chat, 'request_id' => $request,
            'file_ids' => json_encode($files, JSON_THROW_ON_ERROR), 'source_revision' => $snapshot->revision,
            'proposal_generation' => $snapshot->proposal_generation, 'pending_id' => $snapshot->pending_id,
            'pending_version' => $snapshot->pending_version, 'expires_at' => $expires, 'created_at' => AttachmentStorage::databaseNow(), 'updated_at' => AttachmentStorage::databaseNow(),
            'storage_backend' => AttachmentStorage::backend(),
        ]);

        return ['id' => $id, 'status' => 'queued'];
    }

    /** Called inside the transaction that saves the planning reply. */
    public function enqueueSemester(string $owner, string $term, string $chat, string $request, int $revision,
        array $admission, array $movable = []): array
    {
        $payload = ['movable' => array_values($movable)];
        $scope = ['owner_id' => $owner, 'term_id' => $term, 'chat_id' => $chat, 'request_id' => $request];
        $previous = DB::table(self::TABLE)->where($scope)->first();
        if ($previous) {
            abort_unless($this->isSemester($previous) && (int) $previous->source_revision === $revision
                && (int) $previous->proposal_generation === $admission['generation']
                && ($previous->pending_id !== null) === $admission['pending']
                && Proposals::decode($previous->planning_request) === $payload, 409, 'Use a new request for a different semester plan.');

            return ['id' => $previous->id, 'kind' => 'semester', 'status' => 'queued'];
        }

        $snapshot = $this->snapshot($owner, $term) ?? abort(404);
        abort_unless((int) $snapshot->revision === $revision, 409, 'The private draft changed. Ask again from the current schedule.');
        $termPending = $snapshot->pending_term_id === $term ? ['id' => $snapshot->pending_id, 'version' => (int) $snapshot->pending_version] : null;
        abort_unless((int) $snapshot->proposal_generation === $admission['generation']
            && ($snapshot->pending_id !== null) === $admission['pending']
            && ($admission['termPending'] ?? null) === $termPending, 409, 'Tuki review changed. Ask again from the current schedule.');

        $id = (string) Str::uuid();
        DB::table(self::TABLE)->insert($scope + [
            'id' => $id, 'file_ids' => '[]', 'planning_request' => json_encode($payload, JSON_THROW_ON_ERROR),
            'source_revision' => $revision, 'proposal_generation' => $snapshot->proposal_generation,
            'pending_id' => $snapshot->pending_id, 'pending_version' => $snapshot->pending_version,
            'expires_at' => AttachmentStorage::databaseNow()->addDay(), 'created_at' => AttachmentStorage::databaseNow(), 'updated_at' => AttachmentStorage::databaseNow(),
            'storage_backend' => AttachmentStorage::backend(),
        ]);

        return ['id' => $id, 'kind' => 'semester', 'status' => 'queued'];
    }

    public function read(string $owner, string $term, string $chat, string $id): array
    {
        return $this->response($this->scope($owner, $term, $chat, $id)->first() ?? abort(404));
    }

    public function retry(string $owner, string $term, string $chat, string $id): array
    {
        abort_unless(config('tuki.worker_available'), 503, self::WORKER_UNAVAILABLE);

        return DB::transaction(function () use ($owner, $term, $chat, $id) {
            $query = $this->scope($owner, $term, $chat, $id);
            $job = (clone $query)->lockForUpdate()->first() ?? abort(404);
            abort_unless($job->status === 'failed' && (int) $job->attempts < self::MAX_ATTEMPTS && $this->current($job), 409,
                $this->isSemester($job) ? self::STALE_PLAN : 'This file review cannot be retried. Send the files again from the current schedule.');
            $query->update(['status' => 'queued', 'failure' => null, 'completed' => 0, 'updated_at' => AttachmentStorage::databaseNow()]);
            $job->status = 'queued';
            $job->completed = 0;

            return $this->response($job);
        });
    }

    public function workOnce(): bool
    {
        $job = $this->claim();
        if ($job === null) {
            return false;
        }
        if ($job->status === 'failed') {
            return true;
        }

        $semester = $this->isSemester($job);
        try {
            abort_unless($this->current($job), 404);
            $progress = function (int $completed) use ($job) {
                abort_unless($this->lease($job)->update(['completed' => $completed, 'lease_until' => $this->leaseEnd(),
                    'updated_at' => AttachmentStorage::databaseNow()]), 409);
            };
            $result = $semester ? $this->planSemester($job, $progress) : app(AttachmentIntake::class)->process($job, $progress);
            abort_unless($this->current($job), 404);
            $this->finish($job, 'ready', $result);
        } catch (Throwable $error) {
            // File paths, private text and processing diagnostics never enter responses or logs.
            if ($error instanceof HttpExceptionInterface && $error->getStatusCode() === 404) {
                $this->finish($job, 'stale', null, $semester ? self::STALE_PLAN : self::STALE);
            } else {
                $this->finish($job, 'failed', null, $semester ? self::FAILED_PLAN : self::FAILED);
            }
        }

        return true;
    }

    public function prune(): int
    {
        $ids = DB::table(self::TABLE)->where('storage_backend', AttachmentStorage::backend())
            ->where('expires_at', '<=', AttachmentStorage::databaseNow())->orderBy('expires_at')->limit(100)->pluck('id');

        return DB::table(self::TABLE)->whereIn('id', $ids)->delete();
    }

    public static function fileIds(object $job): array
    {
        return json_decode($job->file_ids, true, flags: JSON_THROW_ON_ERROR);
    }

    private function isSemester(object $job): bool
    {
        return ($job->planning_request ?? null) !== null;
    }

    private function planSemester(object $job, callable $progress): array
    {
        $snapshot = app(WorkspaceContext::class)->snapshot($job->term_id, 'draft', $job->owner_id);
        abort_unless($snapshot['revision'] === (int) $job->source_revision && $this->current($job), 404);
        $progress(1);
        $started = hrtime(true);
        $budget = max(0, min(2000, config('tuki.semester_budget_ms', 2000))) * 1_000_000;
        $lastCheck = $started;
        $stop = function () use ($job, $started, $budget, &$lastCheck): bool {
            $now = hrtime(true);
            if ($now - $lastCheck >= 500_000_000) {
                abort_unless($this->current($job), 404);
                $lastCheck = $now;
            }

            return $now - $started >= $budget;
        };
        $request = Proposals::decode($job->planning_request);
        $plan = app(SectionPlanner::class)->planSemester($snapshot['termRecord'], $snapshot['draftState'] ?? [], $stop, $request['movable']);

        return app(PlanningAnswer::class)->describe($plan, $snapshot['cards']);
    }

    private function claim(): ?object
    {
        return DB::transaction(function () {
            $job = DB::table(self::TABLE)->where('storage_backend', AttachmentStorage::backend())->where('expires_at', '>', AttachmentStorage::databaseNow())
                ->where(fn (Builder $queue) => $queue->where('status', 'queued')->orWhere(fn (Builder $interrupted) => $interrupted->where('status', 'running')->where('lease_until', '<=', AttachmentStorage::databaseNow())))
                ->orderBy('created_at')->orderBy('id')->lock('for update skip locked')->first();
            if ($job === null) {
                return null;
            }

            $query = DB::table(self::TABLE)->where('id', $job->id);
            if ((int) $job->attempts === self::MAX_ATTEMPTS) {
                $job->status = 'failed';
                $query->update(['status' => 'failed', 'failure' => $this->isSemester($job) ? self::FAILED_PLAN : self::FAILED,
                    'lease_token' => null, 'lease_until' => null, 'updated_at' => AttachmentStorage::databaseNow()]);

                return $job;
            }

            $job->status = 'running';
            $job->attempts++;
            $job->lease_token = (string) Str::uuid();
            $query->update(['status' => 'running', 'attempts' => $job->attempts, 'completed' => 0,
                'lease_token' => $job->lease_token, 'lease_until' => $this->leaseEnd(), 'updated_at' => AttachmentStorage::databaseNow()]);

            return $job;
        });
    }

    private function finish(object $job, string $status, ?array $result, ?string $issue = null): void
    {
        $update = ['status' => $status, 'result' => $result === null ? null : json_encode($result, JSON_THROW_ON_ERROR),
            'failure' => $issue, 'lease_token' => null, 'lease_until' => null, 'updated_at' => AttachmentStorage::databaseNow()];
        if ($status === 'ready') {
            $update['completed'] = $this->isSemester($job) ? 2 : count(self::fileIds($job));
        }
        $this->lease($job)->update($update);
    }

    private function leaseEnd(): Carbon
    {
        return AttachmentStorage::databaseNow()->addSeconds(max(5, config('tuki.intake_lease_seconds', 45)));
    }

    private function lease(object $job): Builder
    {
        return DB::table(self::TABLE)->where(['id' => $job->id, 'status' => 'running', 'lease_token' => $job->lease_token])
            ->where('lease_until', '>', AttachmentStorage::databaseNow())->where('expires_at', '>', AttachmentStorage::databaseNow());
    }

    private function scope(string $owner, string $term, string $chat, string $id): Builder
    {
        return DB::table(self::TABLE)->where(['id' => $id, 'owner_id' => $owner, 'term_id' => $term, 'chat_id' => $chat])
            ->where('storage_backend', AttachmentStorage::backend())->where('expires_at', '>', AttachmentStorage::databaseNow());
    }

    private function uploads(string $owner, string $term, string $chat, array $ids): Builder
    {
        return DB::table(Attachments::TABLE)->where(['owner_id' => $owner, 'term_id' => $term, 'chat_id' => $chat])
            ->where('storage_backend', AttachmentStorage::backend())->where('expires_at', '>', AttachmentStorage::databaseNow())->whereIn('id', $ids);
    }

    private function snapshot(string $owner, string $term): ?object
    {
        // One consistent read without locking the term from inside a chat transaction.
        $proposals = DB::table(Proposals::TABLE)->where('owner_id', $owner);
        $pending = (clone $proposals)->where('status', 'pending');

        return DB::table('scheduling.terms')->where('id', $term)->select('revision')
            ->selectSub((clone $proposals)->selectRaw('coalesce(max(generation), 0)'), 'proposal_generation')
            ->selectSub((clone $pending)->select('id'), 'pending_id')->selectSub((clone $pending)->select('version'), 'pending_version')
            ->selectSub($pending->select('term_id'), 'pending_term_id')->first();
    }

    private function current(object $job): bool
    {
        $registrar = config('scheduling.registrar_id');
        if (! config('tuki.enabled') || ! config('scheduling.enabled') || ($registrar && $registrar !== $job->owner_id)) {
            return false;
        }
        $snapshot = $this->snapshot($job->owner_id, $job->term_id);
        if (! $snapshot || (int) $snapshot->revision !== (int) $job->source_revision
            || (int) $snapshot->proposal_generation !== (int) $job->proposal_generation
            || $snapshot->pending_id !== $job->pending_id || (int) $snapshot->pending_version !== (int) $job->pending_version) {
            return false;
        }
        if ($this->isSemester($job)) {
            return true;
        }
        $files = self::fileIds($job);

        return $this->uploads($job->owner_id, $job->term_id, $job->chat_id, $files)->where('sent_request', $job->request_id)->count() === count($files);
    }

    private function response(object $job): array
    {
        $semester = $this->isSemester($job);
        $status = $this->current($job) ? $job->status : 'stale';
        $response = ['id' => $job->id, 'status' => $status,
            'progress' => ['completed' => (int) $job->completed, 'total' => $semester ? 2 : count(self::fileIds($job))],
            'retryable' => $status === 'failed' && (int) $job->attempts < self::MAX_ATTEMPTS];
        if ($semester) {
            $response += ['kind' => 'semester', 'sourceRevision' => (int) $job->source_revision,
                'proposalGeneration' => (int) $job->proposal_generation, 'awaitingDecision' => $job->pending_id !== null];
        }

        return $response + match ($status) {
            'ready' => ['result' => json_decode($job->result, true, flags: JSON_THROW_ON_ERROR)],
            'stale' => ['message' => $semester ? self::STALE_PLAN : self::STALE],
            'failed' => ['message' => $job->failure],
            default => [],
        };
    }
}
