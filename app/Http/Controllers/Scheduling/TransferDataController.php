<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\ClassCatalog;
use App\Scheduling\ClassSetupWrites;
use App\Scheduling\TermWrites;
use App\Scheduling\TransferData;
use App\Scheduling\TransferDataImport;
use App\Scheduling\TransferDataSource;
use App\Scheduling\TransferFiles;
use App\Scheduling\Tuki\IntakeTransfer;
use App\Scheduling\Tuki\ProposalTransfers;
use App\Scheduling\Tuki\Proposals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use JsonException;
use Symfony\Component\HttpFoundation\Response;

class TransferDataController
{
    public function __construct(private TransferFiles $files, private ClassCatalog $catalog, private ClassSetupWrites $setup,
        private TermWrites $writes, private TransferDataImport $importer, private ProposalTransfers $proposalTransfers, private IntakeTransfer $intake) {}

    public function download(Request $request, string $term, AcademicHorizon $horizon): Response
    {
        $actor = RegistrarSessionController::requireRegistrar($request);
        $horizon->find($term);
        $query = $request->validate(['format' => 'required|in:csv,xlsx,summary', 'datasets' => 'required|array|list|min:1|max:7',
            'datasets.*' => ['required', 'distinct', Rule::in(array_keys(TransferData::COLUMNS))], 'template' => 'sometimes|boolean',
            'source' => 'sometimes|in:draft,pending',
            'version' => $request->input('source') === 'pending' ? 'sometimes|string|max:64' : 'sometimes|integer|min:0']);
        $template = $request->boolean('template');
        $source = $query['source'] ?? 'draft';
        abort_if($template && $source === 'pending', 422, 'Blank templates do not use a pending review.');
        abort_if($query['format'] === 'csv' && count($query['datasets']) !== 1, 422, 'Choose one dataset for CSV.');
        $prepared = $this->writes->locked($term, function (object $term) use ($query, $template, $actor, $source) {
            $proposal = $source === 'pending'
                ? (app(Proposals::class)->pending($actor, $term->id) ?? abort(404, 'This term has no pending Tuki proposal.'))
                : null;
            abort_if($proposal && (int) $proposal->base_revision !== (int) $term->revision, 409, 'The saved draft changed. Refresh the pending Tuki review before exporting.');
            $version = $proposal ? Proposals::versionToken($proposal) : (int) $term->revision;
            $suppliedVersion = $proposal ? ($query['version'] ?? null) : (isset($query['version']) ? (int) $query['version'] : null);
            abort_if($suppliedVersion !== null && $suppliedVersion !== $version, 409, 'This version changed. Refresh the export summary.');

            $rows = [];
            if (! $template) {
                $state = $proposal ? Proposals::decode($proposal->candidate) : $this->setup->state($term, includeStandardCards: true);
                $rows = TransferData::rows($state, $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []));
            }
            if ($query['format'] === 'summary') {
                $counts = [];
                foreach ($query['datasets'] as $dataset) {
                    $counts[$dataset] = count($rows[$dataset] ?? []);
                }

                return ['counts' => $counts, 'revision' => (int) ($proposal->base_revision ?? $term->revision)]
                    + ($proposal ? ['version' => $version, 'proposalVersion' => (int) $proposal->version] : []);
            }
            $stamp = $proposal ? 'Pending Tuki review · version '.$proposal->version : null;
            $tables = TransferData::tables($term, $query['datasets'], $rows, $template, $query['format'] === 'xlsx', $stamp);
            $type = $proposal ? 'pending-tuki-review-v'.$proposal->version : ($template ? 'template' : 'draft-r'.$term->revision);

            return [$tables, "schedflow-{$term->academic_year_start}-sem{$term->semester}-{$type}"];
        });

        if ($query['format'] === 'summary') {
            return response()->json($prepared)->header('Cache-Control', 'private, no-store');
        }
        [$tables, $name] = $prepared;

        return $this->files->downloadTables($tables, $query['format'], $name);
    }

    public function review(Request $request, string $term, AcademicHorizon $horizon): JsonResponse
    {
        $actor = RegistrarSessionController::requireRegistrar($request);
        $target = $horizon->find($term);
        abort_if(AcademicHorizon::status($target)['closed'], 422, 'This term is closed.');
        $data = $request->validate(['file' => 'required_without:intake|prohibits:intake|file|max:10240', 'dataset' => ['nullable', Rule::in(array_keys(TransferData::COLUMNS))],
            'datasets' => 'sometimes|array|list|max:7', 'datasets.*' => ['required', 'distinct', Rule::in(array_keys(TransferData::COLUMNS))]]);
        $options = [];
        foreach (['mapping', 'edits', 'selected', 'source', 'proposal', 'intake'] as $option) {
            if (! $request->has($option)) {
                continue;
            }
            $value = $request->input($option);
            try {
                $options[$option] = is_string($value) ? json_decode($value, true, 32, JSON_THROW_ON_ERROR) : $value;
            } catch (JsonException) {
                abort(422, "Invalid $option.");
            }
        }
        Validator::make($options, ['mapping' => 'sometimes|array|max:7', 'mapping.*' => 'array|max:96', 'mapping.*.*' => 'nullable|string|max:120',
            'edits' => 'sometimes|array|max:5000', 'edits.*' => 'array|max:20', 'edits.*.*' => 'nullable|string|max:512',
            'selected' => 'sometimes|array|list|max:5000', 'selected.*' => 'string|max:512',
            'source' => 'sometimes|array:issuer,venue,dataset,version,previousVersion,complete', 'source.issuer' => 'required_with:source|string|max:120',
            'source.venue' => 'required_with:source|string|max:180', 'source.dataset' => 'required_with:source|in:class_placements,assessment_placements',
            'source.version' => 'required_with:source|string|max:120', 'source.previousVersion' => 'nullable|string|max:120',
            'source.complete' => isset($options['source']) ? 'required|accepted' : 'sometimes|accepted',
            'proposal' => 'sometimes|array:id,version', 'proposal.id' => 'required_with:proposal|uuid',
            'proposal.version' => 'required_with:proposal|integer|min:1',
            'intake' => 'sometimes|required|array:chatId,jobId,attachmentId,requestId', 'intake.requestId' => 'sometimes|uuid', 'intake.chatId' => 'required_with:intake|uuid',
            'intake.jobId' => 'required_with:intake|uuid', 'intake.attachmentId' => 'required_with:intake|uuid'])->validate();
        $intake = $options['intake'] ?? null;
        $source = $options['source'] ?? null;
        abort_if($intake && ($source || isset($options['proposal'])), 422, 'Chat findings start a new partial proposal.');
        if ($source) {
            $source['issuer'] = ClassCatalog::key(trim($source['issuer']));
            $source['previousVersion'] = trim($source['previousVersion'] ?? '');
            $source['version'] = trim($source['version']);
            $source['venue'] = trim($source['venue']);
            abort_if($source['issuer'] === '' || $source['version'] === '' || $source['venue'] === '', 422, 'Identify the issuer, venue and version for this complete source.');
            abort_if(isset($options['selected']), 422, 'Review every row for a complete departmental release.');
        }
        $file = $data['file'] ?? null;
        $tables = $file ? $this->files->readTables($file, $data['dataset'] ?? '') : [];
        $id = (string) Str::uuid();
        $expires = now()->addMinutes(30);
        $sourceHash = $file ? hash_file('sha256', $file->getRealPath()) : null;
        $session = $this->sessionHash($request);
        $selected = $options['selected'] ?? null;
        $result = $this->writes->locked($term, function (object $row) use ($tables, $data, $options, $selected, $id, $session, $actor, $expires, $sourceHash, $source, $intake) {
            $token = $options['proposal'] ?? null;
            $pendingProposal = $this->proposalTransfers->current($actor, $row, $token);
            $working = $pendingProposal ? Proposals::decode($pendingProposal->candidate) : null;
            abort_if(AcademicHorizon::status($row)['closed'], 422, 'This term is closed.');
            if ($intake) {
                abort_if(app(Proposals::class)->pending($actor), 409, 'Approve or decline your pending Tuki proposal before reviewing new import rows.');
                $file = $this->intake->source($actor, $row->id, $intake);
                $working = $this->setup->state($row);
                $tables = $this->intake->tables($file, $intake, $data['dataset'] ?? null, $row, $working);
                if (($file['purpose'] ?? '') === 'build-and-place' && isset($tables['class_cards'], $tables['class_placements'])) {
                    abort_if(! empty($data['datasets']) && array_diff(['class_cards', 'class_placements'], $data['datasets']), 422, 'Review new cards and their placements together.');
                }
                $sourceHash = $this->intake->fingerprint($file);
            }
            $parsed = TransferData::read($row, $tables, $data['datasets'] ?? [], $options['mapping'] ?? [], $options['edits'] ?? []);
            if ($source) {
                abort_unless(count($parsed['sheets']) === 1 && $parsed['sheets'][0]['name'] === $source['dataset']
                    && (! isset($data['datasets']) || $data['datasets'] === [$source['dataset']]), 422, 'A complete release must cover exactly the declared placement sheet.');
            }
            DB::beginTransaction();
            try {
                $result = $this->importer->evaluate($row, $parsed['input'], $selected, $source, $working);
            } finally {
                // Preview exercises catalog writes and schedule rules in one savepoint.
                DB::rollBack();
            }
            $rows = array_values($result['rows']);
            $blockedGroups = [];
            foreach ($rows as $item) {
                if ($item['status'] === 'blocked' && isset($item['evidence']['dependentGroup'])) {
                    $blockedGroups[$item['evidence']['dependentGroup']] = $item['message'];
                }
            }
            foreach ($rows as &$item) {
                $reason = $blockedGroups[$item['evidence']['dependentGroup'] ?? ''] ?? null;
                if ($reason !== null && $item['status'] !== 'blocked') {
                    $item['status'] = 'blocked';
                    $item['message'] = 'Resolve the linked card and its placements together. '.$reason;
                }
            }
            unset($item);
            $status = array_column($rows, 'status', 'key');
            if ($selected !== null) {
                $status = array_intersect_key($status, array_flip($selected));
            }
            $pending = DB::table('scheduling.transfer_batches');
            (clone $pending)->whereNotNull('review')->where('expires_at', '<=', now())->delete();
            $pending->insert(['id' => $id, 'term_id' => $row->id, 'actor_id' => $actor, 'session_hash' => $session,
                'expected_revision' => $row->revision, 'source_hash' => $sourceHash, 'created_at' => now(), 'expires_at' => $expires,
                'review' => json_encode(['input' => $parsed['input'], 'status' => $status, 'source' => $source, 'proposal' => $token,
                    'intake' => $intake], JSON_THROW_ON_ERROR)]);

            return ['rows' => $rows, 'expectedRevision' => (int) $row->revision, 'sheets' => $parsed['sheets'], 'warnings' => $parsed['warnings']]
                + ($token ? ['proposal' => $token] : []) + ($intake ? ['intake' => $intake] : []);
        });
        if (collect($result['rows'])->contains(fn ($r) => $r['dataset'] === 'subjects' && in_array($r['status'], ['ready', 'update'], true))) {
            $result['warnings'][] = 'Subject definitions take effect this semester and carry forward into later semesters.';
        }

        return response()->json($result + ['reviewId' => $id, 'expiresAt' => $expires->toIso8601String(), 'source' => $source,
            'columns' => TransferData::COLUMNS])->header('Cache-Control', 'private, no-store');
    }

    public function apply(Request $request, string $term, AcademicHorizon $horizon): JsonResponse
    {
        $actor = RegistrarSessionController::requireRegistrar($request);
        $horizon->find($term);
        $body = $request->validate(['reviewId' => 'required|uuid', 'selected' => 'present|array|list|max:5000', 'selected.*' => 'required|string|distinct|max:512',
            'updates' => 'sometimes|array|list|max:5000', 'updates.*' => 'required|string|distinct|max:512',
            'proposal' => 'sometimes|array:id,version', 'proposal.id' => 'required_with:proposal|uuid',
            'proposal.version' => 'required_with:proposal|integer|min:1']);
        $selected = $body['selected'];
        $updates = $body['updates'] ?? [];
        sort($selected);
        sort($updates);
        $hash = hash('sha256', json_encode([$selected, $updates], JSON_THROW_ON_ERROR));
        $session = $this->sessionHash($request);
        $result = $this->writes->locked($term, function (object $term) use ($actor, $session, $body, $selected, $updates, $hash) {
            $proposals = app(Proposals::class);
            $token = $body['proposal'] ?? null;
            $active = $proposals->pending($actor, $term->id);
            $prior = $this->proposalTransfers->replay($active, $body['reviewId'], $hash, $session, $token);
            if ($prior) {
                return $prior;
            }
            $table = DB::table('scheduling.transfer_batches')->where(['id' => $body['reviewId'], 'term_id' => $term->id, 'actor_id' => $actor, 'session_hash' => $session]);
            $batch = (clone $table)->lockForUpdate()->first();
            abort_if(! $batch && ! $token && $active, 409, 'Approve or decline the pending Tuki proposal for this term first.');
            abort_unless($batch, 404, 'This review is unavailable in this session.');
            if ($batch->result !== null) {
                abort_unless(hash_equals($batch->selection_hash, $hash), 409, 'This review was already applied with a different selection.');
                $receipt = json_decode($batch->result, true, flags: JSON_THROW_ON_ERROR);
                abort_unless(($receipt['reviewedProposal'] ?? null) == $token, 409, 'This file review belongs to a different schedule version.');

                return $receipt['outcome'];
            }
            $review = json_decode($batch->review, true, flags: JSON_THROW_ON_ERROR);
            abort_unless(($review['proposal'] ?? null) == $token, 409, 'This file review belongs to a different schedule version. Review it again.');
            $pending = $this->proposalTransfers->current($actor, $term, $token);
            $working = $pending ? Proposals::decode($pending->candidate) : null;
            abort_if(now()->gte($batch->expires_at), 410, 'This review expired. Review the file again.');
            abort_if((int) $term->revision !== (int) $batch->expected_revision, 409, 'The term changed. Review the file against the latest draft.');
            abort_if(AcademicHorizon::status($term)['closed'], 422, 'This term is closed.');
            $intake = $review['intake'] ?? null;
            if ($intake) {
                abort_if($proposals->pending($actor), 409, 'Approve or decline your pending Tuki proposal before staging new import rows.');
                $file = $this->intake->source($actor, $term->id, $intake);
                abort_unless(hash_equals($batch->source_hash, $this->intake->fingerprint($file)), 409, 'The source changed. Review it again.');
                $working = $this->setup->state($term);
            }
            foreach ($selected as $key) {
                $status = $review['status'][$key] ?? null;
                abort_if(! in_array($status, ['ready', 'unchanged', 'update'], true), 422, "Resolve or skip $key before applying.");
                abort_if($status === 'update' && ! in_array($key, $updates, true), 422, "Approve the changes to $key before applying.");
            }
            $source = $review['source'] ?? null;
            $approved = array_flip($selected);
            $dependencies = [];
            foreach ($review['input'] as $item) {
                if (isset($item['evidence']['dependentGroup'])) {
                    $dependencies[$item['evidence']['dependentGroup']][] = $item['key'];
                }
            }
            foreach ($dependencies as $keys) {
                abort_if(array_intersect($keys, $selected) && array_diff($keys, $selected), 422, 'Select the new card and its dependent placements together.');
            }
            if ($source) {
                foreach ($review['status'] as $key => $status) {
                    abort_if($status === 'blocked' || ($status !== 'unchanged' && ! in_array($key, $selected, true)), 422, 'Resolve and select all changes before accepting a complete departmental revision.');
                }
            }
            $evaluation = $this->importer->evaluate($term, $review['input'], $selected, $source, $working);
            if ($source) {
                foreach ($evaluation['rows'] as $key => $row) {
                    abort_if($row['status'] === 'blocked' || $row['status'] !== ($review['status'][$key] ?? null), 409, 'Departmental coverage changed. Review the complete source again.');
                }
            }
            $applied = $unchanged = 0;
            $changes = [];
            foreach ($evaluation['rows'] as $key => $row) {
                if ($row['status'] === 'unchanged') {
                    $unchanged++;

                    continue;
                }
                if (! isset($approved[$key])) {
                    continue;
                }
                abort_if($row['status'] === 'blocked', 422, $row['dataset'].' row '.$row['row'].' · '.$row['message']);
                abort_if($row['status'] !== $review['status'][$key], 409, 'The review changed. Compare the file again.');
                $applied++;
                $changes[] = ['dataset' => $row['dataset'], 'row' => $row['row'], 'id' => $row['after']['id'] ?? $row['after']['code'] ?? $row['removeId'],
                    'action' => isset($row['removeId']) ? 'withdraw' : ($row['before'] ? 'update' : 'create')]
                    + (isset($row['evidence']) ? ['evidence' => Arr::only($row['evidence'], ['kind', 'name', 'row', 'line', 'page', 'region', 'interval', 'cells', 'chatId', 'attachmentId'])] : []);
            }
            $revision = (int) $term->revision;
            $result = ['applied' => $applied, 'unchanged' => $unchanged, 'skipped' => count($evaluation['rows']) - $applied - $unchanged, 'revision' => $revision];
            if ($intake) {
                $result['staged'] = $applied > 0;
                if ($applied > 0) {
                    $result['proposal'] = ['id' => (string) Str::uuid(), 'version' => 1];
                    $effect = $this->proposalTransfers->effect($term, $batch, $evaluation['state'], $evaluation['rows'], $result, $changes, null, $hash, 'tuki');
                    $proposals->stageTransferLocked($term, $actor, $intake['chatId'], $working, $evaluation['state'], $effect);
                }

                return $result;
            }
            if ($pending) {
                $result['proposal'] = ['id' => $pending->id, 'version' => (int) $pending->version + 1];
                $state = $evaluation['state'];
                $state['transferEffects'][] = $this->proposalTransfers->effect($term, $batch, $state, $evaluation['rows'], $result, $changes, $source, $hash);
                $proposals->adjustLocked($pending, $state);

                return $result;
            }
            if ($applied) {
                DB::table('scheduling.drafts')->updateOrInsert(['term_id' => $term->id], ['state' => json_encode($evaluation['state'], JSON_THROW_ON_ERROR),
                    'updated_at' => now(), 'updated_by' => $actor]);
                DB::table('scheduling.terms')->where('id', $term->id)->update(['revision' => ++$revision]);
            }
            $result['revision'] = $revision;
            if ($source) {
                TransferDataSource::record($term, $source, $evaluation['rows'], $evaluation['state'], $this->catalog->forTerm($term, $evaluation['state']['setup']), $body['reviewId']);
            }
            $table->update(['review' => null, 'selection_hash' => $hash, 'result' => json_encode(['outcome' => $result, 'changes' => $changes,
                'source' => $source, 'appliedAt' => now()->toIso8601String()], JSON_THROW_ON_ERROR)]);

            return $result;
        });

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    private function sessionHash(Request $request): string
    {
        return hash('sha256', $request->session()->getId());
    }
}
