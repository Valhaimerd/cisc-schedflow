<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Scheduling\RegistrarSessionController;
use App\Scheduling\ClassCatalog;
use App\Scheduling\ClassSetupWrites;
use App\Scheduling\DraftRules;
use App\Scheduling\FacultyAccess;
use App\Scheduling\TermWrites;
use App\Scheduling\Tuki\Proposals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class DraftResourceController
{
    public function index(Request $request, string $term, string $resource): array
    {
        [$rows, $revision] = $this->read($request, $term, $resource);
        $filter = $request->validate(['mode' => 'sometimes|in:schedule,exam']);
        if (isset($filter['mode'])) {
            $rows = array_filter($rows, fn ($item) => $item['mode'] === $filter['mode']);
        }
        $sortable = $resource === 'cards' ? ['id', 'subject', 'section', 'label'] : ['id', 'day', 'start', 'roomId'];

        return ResourcePage::from($request, $rows, $sortable, ['id', 'label', 'subject', 'section', 'roomLabel', 'roomId'])
            + ['revision' => $revision];
    }

    public function show(Request $request, string $term, string $resource, string $id): array
    {
        [$rows, $revision] = $this->read($request, $term, $resource);

        return ['data' => array_column($rows, null, 'id')[$id] ?? abort(404), 'revision' => $revision];
    }

    private function read(Request $request, string $term, string $resource): array
    {
        $this->registrar($request);
        abort_unless(Str::isUuid($term), 404);
        $row = DB::table('scheduling.terms as t')->leftJoin('scheduling.drafts as d', 't.id', '=', 'd.term_id')
            ->where('t.id', $term)->first(['t.revision', 'd.state']) ?? abort(404);
        $state = $row->state === null ? [] : json_decode($row->state, true, flags: JSON_THROW_ON_ERROR);

        return [$state[$resource === 'cards' ? 'cards' : 'entries'] ?? [], (int) $row->revision];
    }

    public function write(Request $request, string $term, string $resource, TermWrites $writes, ClassSetupWrites $setup,
        DraftRules $rules, ClassCatalog $catalog, Proposals $proposals, ?string $id = null): Response
    {
        $owner = $this->registrar($request);
        abort_unless(Str::isUuid($term), 404);
        $deleting = $request->isMethod('delete');
        $creating = $request->isMethod('post');
        $input = $request->validate([
            'expectedRevision' => 'required|integer|min:0',
            'data' => $deleting ? 'prohibited' : 'required|array',
            'data.id' => [$creating ? 'required' : 'sometimes', 'string', $resource === 'cards' ? 'max:160' : 'max:190'],
        ]);
        if (! $deleting) {
            // DraftRules validates and normalizes the complete card or placement.
            $input['data'] = $request->input('data');
        }
        if ($creating) {
            $id = $input['data']['id'];
            abort_unless(preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]*$/D', $id), 400, 'Choose a URL-safe identifier.');
        } elseif (isset($input['data']['id'])) {
            abort_if($input['data']['id'] !== $id, 400, 'The resource ID must match the URL.');
        }
        $key = $resource === 'cards' ? 'cards' : 'entries';
        $result = $writes->locked($term, function ($row) use ($writes, $setup, $rules, $catalog, $proposals, $owner, $input, $id, $key, $creating, $deleting) {
            $proposals->guard($owner, $row->id);

            return $writes->reviseLocked($row, (int) $input['expectedRevision'], function ($row) use ($setup, $rules, $catalog, $owner, $input, $id, $key, $creating, $deleting) {
                $state = $setup->state($row);
                $items = array_column($state[$key], null, 'id');
                abort_if($creating && isset($items[$id]), 409, 'This identifier is already in use.');
                abort_if(! $creating && ! isset($items[$id]), 404);
                if ($deleting) {
                    unset($items[$id]);
                } else {
                    $items[$id] = ['id' => $id] + $input['data'];
                }
                $payload = ['cards' => $state['cards'], 'entries' => $state['entries']];
                $payload[$key] = array_values($items);
                $validated = $rules->schedule($payload, $state, $catalog->forTerm($row, $state['setup']), $row);
                $setup->save($row->id, $validated, $owner);

                return $deleting ? [] : ['data' => array_column($validated[$key], null, 'id')[$id]];
            });
        });
        if ($deleting) {
            return response()->noContent()->header('X-Schedule-Revision', (string) $result['revision']);
        }

        $response = new JsonResponse($result, $creating ? 201 : 200);
        if ($creating) {
            $response->headers->set('Location', $request->url().'/'.rawurlencode($id));
        }

        return $response;
    }

    private function registrar(Request $request): string
    {
        if (! RegistrarSessionController::authorized($request) && FacultyAccess::actor($request)) {
            abort(403, 'Registrar access is required.');
        }

        return RegistrarSessionController::requireRegistrar($request);
    }
}
