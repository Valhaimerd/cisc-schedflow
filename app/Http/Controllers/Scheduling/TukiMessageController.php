<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\TransferData;
use App\Scheduling\Tuki\Attachments;
use App\Scheduling\Tuki\Conversations;
use App\Scheduling\Tuki\FileRequest;
use App\Scheduling\Tuki\IntakeJobs;
use App\Scheduling\Tuki\PlanningAnswer;
use App\Scheduling\Tuki\Proposals;
use App\Scheduling\Tuki\ReadAnswer;
use App\Scheduling\Tuki\SmallTalk;
use App\Scheduling\Tuki\WorkspaceContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class TukiMessageController
{
    public function __invoke(Request $request, string $term, string $chat, Conversations $chats, WorkspaceContext $workspace, ReadAnswer $answers, Proposals $proposals): array|JsonResponse|StreamedResponse
    {
        $input = $request->validate(['requestId' => 'required|uuid', 'text' => 'required_without:attachmentIds|nullable|string|max:2000',
            'attachmentIds' => 'required_without:text|array|list|max:'.Attachments::MAX_FILES, 'attachmentIds.*' => 'required|distinct|uuid',
            'view' => 'required|in:draft,published', 'selection' => 'nullable|string|max:160', 'replyTo' => 'nullable|uuid',
            'editorRevision' => 'nullable|integer|min:0']);
        $owner = RegistrarSessionController::requireRegistrar($request);
        $selection = $input['selection'] ?? null;
        $view = $input['view'];
        $id = $input['requestId'];
        $text = $input['text'] ?? '';
        $fileIds = $input['attachmentIds'] ?? [];
        $lock = Cache::lock("tuki-turn:$owner:$chat:$id", 45);
        abort_unless($lock->get(), 409, 'This reply is already in progress. Retry the same message shortly.');
        $streaming = false;
        try {
            if ($fileIds !== []) {
                abort_unless(config('tuki.worker_available'), 503, IntakeJobs::WORKER_UNAVAILABLE);
                $result = DB::transaction(function () use ($chats, $owner, $term, $chat, $id, $view, $selection, $text, $fileIds) {
                    $context = ['view' => $view, 'selection' => $selection, 'attachmentIds' => $fileIds];
                    $turn = $chats->begin($owner, $term, $chat, $id, $text, $context,
                        fn () => app(Attachments::class)->forSend($owner, $term, $chat, $fileIds));

                    return ['reply' => $turn['reply'] ?? $chats->finish($owner, $term, $chat, $id,
                        FileRequest::notice(FileRequest::purpose($text)), ['source' => 'local', 'view' => $view])];
                });

                return response()->json($result)->header('Cache-Control', 'private, no-store');
            }
            $mayStage = $view === 'draft' && isset($input['editorRevision']);
            $intentText = SmallTalk::stripLeadingGreeting($text);
            $sectionPlan = PlanningAnswer::sectionRequest($intentText);
            $semesterPlan = PlanningAnswer::semesterRequest($intentText);
            $admission = $mayStage ? $proposals->admission($owner) : null;
            $planContext = ($sectionPlan !== null || $semesterPlan !== null) && $view === 'draft' && $proposals->available()
                ? ($admission ?? $proposals->admission($owner)) : ['generation' => 0, 'pending' => false];
            $recorded = $mayStage ? $proposals->stageReceipt($owner, $term, $chat, $id) : null;
            $snapshot = $workspace->snapshot($term, $view, $owner);
            $validate = fn () => $recorded ?? $workspace->projection($snapshot, $selection);
            $context = compact('view', 'selection');
            foreach (['replyTo', 'editorRevision'] as $field) {
                if (isset($input[$field])) {
                    $context[$field] = $input[$field];
                }
            }
            $turn = $chats->begin($owner, $term, $chat, $id, $text, $context, $validate, $admission);
            if ($turn['reply']) {
                return ['reply' => $turn['reply']];
            }
            if ($semesterPlan !== null) {
                if (! config('tuki.worker_available')) {
                    return ['reply' => $chats->finish($owner, $term, $chat, $id, IntakeJobs::WORKER_UNAVAILABLE, ['source' => 'local', 'view' => $view])];
                }
                if ($view === 'published') {
                    return ['reply' => $chats->finish($owner, $term, $chat, $id,
                        'Open Editor Mode for the term to plan its loaded classes.', ['source' => 'local', 'view' => $view])];
                }
                abort_if($mayStage && (int) $input['editorRevision'] !== $snapshot['revision'], 409,
                    'The private draft changed. Open the current schedule and ask again.');
                $movable = app(PlanningAnswer::class)->authorizedMoves($snapshot, $semesterPlan);
                if ($movable === null) {
                    return ['reply' => $chats->finish($owner, $term, $chat, $id,
                        'Name each booked class you may move, such as IT 95 in BSIT 3A. Use commas between classes. Each must identify one booked class in a mapped room.',
                        ['source' => 'local', 'view' => $view, 'revision' => $snapshot['revision']])];
                }

                return DB::transaction(function () use ($chats, $owner, $term, $chat, $id, $snapshot, $turn, $planContext, $movable) {
                    $job = app(IntakeJobs::class)->enqueueSemester($owner, $term, $chat, $id, $snapshot['revision'],
                        ($turn['admission'] ?? $planContext) + ['termPending' => $snapshot['proposal'] ?? null], $movable);
                    $notice = $movable ? 'Semester planning is queued. I’ll only consider moving the bookings you named.'
                        : 'Semester planning is queued. Existing bookings stay fixed.';

                    return ['reply' => $chats->finish($owner, $term, $chat, $id, $notice,
                        ['source' => 'local', 'view' => 'draft', 'revision' => $snapshot['revision'], 'intakeJob' => $job])];
                });
            }
            $memory = $chats->memory($owner, $term, $chat, $turn['ordinal'], $view);
            $followUp = FileRequest::followUp($text, $memory, $view, $id);
            if ($followUp !== null) {
                return ['reply' => $chats->finish($owner, $term, $chat, $id, $followUp['content'], $followUp['metadata'])];
            }
            $finish = function (?callable $delta) use ($chats, $answers, $proposals, $owner, $term, $chat, $id, $snapshot, $input, $intentText, $selection, $memory, $recorded, $turn, $sectionPlan, $planContext) {
                if ($recorded !== null) {
                    $answer = $this->staged($recorded);
                } else {
                    $answer = $sectionPlan !== null
                        ? app(PlanningAnswer::class)->section($snapshot, $sectionPlan, $planContext)
                        : $answers->compose($owner, $snapshot, $intentText, $selection, $memory, $delta);
                    $interpretation = $answer['metadata']['interpretation'] ?? [];
                    $admission = $turn['admission'];
                    $command = $interpretation['operationCommand'] ?? $interpretation['placementCommand'] ?? null;
                    if ($admission && ($interpretation['explicitStage'] ?? false) && $command !== null) {
                        abort_if($admission['pending'], 409, 'This request arrived while a proposal was awaiting review. Ask again after deciding.');
                        abort_unless((int) $input['editorRevision'] === $snapshot['revision'], 409, 'The private draft changed. Review the current schedule and ask again.');

                        // Commit the assistant message and proposal together after interpretation completes.
                        return DB::transaction(function () use ($proposals, $chats, $owner, $term, $chat, $id, $snapshot, $admission, $command, $answer, $turn) {
                            $receipt = $proposals->stage($owner, $term, $chat, $id, $snapshot['revision'],
                                $admission['generation'], $command, $turn['ordinal']);
                            $staged = $this->staged($receipt, $answer['metadata']);
                            if (isset($command['operations'][0]['input']['facultyId']) && $command['operations'][0]['name'] === 'edit_class') {
                                $staged['content'] = $answer['content'].' Ready for review.';
                            }

                            return ['reply' => $chats->finish($owner, $term, $chat, $id, $staged['content'], $staged['metadata'])];
                        });
                    }
                }

                return ['reply' => $chats->finish($owner, $term, $chat, $id, $answer['content'], $answer['metadata'])];
            };
            if (! in_array('application/x-ndjson', $request->getAcceptableContentTypes(), true)) {
                return $finish(null);
            }
            $response = response()->stream(function () use ($finish, $lock) {
                try {
                    $reply = $finish(fn (string $text) => $this->frame(['delta' => $text]));
                    $this->frame($reply);
                } catch (Throwable $error) {
                    $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 503;
                    $message = in_array($status, [409, 422, 429, 503], true) && $error instanceof HttpExceptionInterface
                        ? $error->getMessage() : 'The reply was interrupted. Retry this message.';
                    $this->frame(['error' => $message, 'status' => $status]);
                } finally {
                    $lock->release();
                }
            }, headers: ['Content-Type' => 'application/x-ndjson', 'X-Accel-Buffering' => 'no', 'Cache-Control' => 'private, no-store']);
            $streaming = true;

            return $response;
        } finally {
            if (! $streaming) {
                $lock->release();
            }
        }
    }

    private function staged(array $receipt, array $metadata = []): array
    {
        if (isset($receipt['operations'])) {
            return ['content' => 'The scheduling plan is ready for review.', 'metadata' => array_replace($metadata,
                ['proposal' => $receipt, 'view' => 'draft', 'revision' => $receipt['baseRevision']])];
        }
        $language = $metadata['interpretation']['language'] ?? 'en';
        $text = match ($language) {
            'fil' => 'May isang pagkakalagay na handa para sa Review.',
            'mix' => 'May isang placement na ready for Review.',
            default => 'One class placement is ready for review.',
        };
        $after = $receipt['after'];

        return ['content' => $text."\n".implode(' · ', [$after['label'], $after['section'], $after['roomLabel'],
            TransferData::displayTime($after['start'])]),
            'metadata' => array_replace($metadata, ['proposal' => $receipt, 'view' => 'draft', 'revision' => $receipt['baseRevision']])];
    }

    private function frame(array $data): void
    {
        echo json_encode($data, JSON_THROW_ON_ERROR)."\n";
        if (! app()->runningUnitTests() && ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }
}
