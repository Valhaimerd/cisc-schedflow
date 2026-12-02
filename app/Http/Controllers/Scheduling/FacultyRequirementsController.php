<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\FacultyAccess;
use App\Scheduling\FacultyRelease;
use App\Scheduling\FacultyRequirements;
use App\Scheduling\PublishTerm;
use App\Scheduling\TermWrites;
use App\Scheduling\Tuki\Proposals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FacultyRequirementsController
{
    public function __construct(private FacultyRequirements $requirements, private AcademicHorizon $horizon, private TermWrites $writes) {}

    public function show(Request $request, string $term): JsonResponse
    {
        $actor = $this->actor($request);
        $row = $this->horizon->find($term);
        $people = DB::table('scheduling.term_faculty')->where('term_id', $term)->get()->keyBy('id');
        $release = PublishTerm::latestRelease($term);
        if (! $actor) {
            $draft = $this->requirements->draft($term);
            $active = $people->filter(fn ($person) => $person->active && $person->cisc);
            $loads = $this->requirements->loads($row, $draft, $active);
            $choices = $this->requirements->options($row, $draft);
            $preferences = DB::table('scheduling.faculty_preferences')->where('term_id', $term)->get()->keyBy('faculty_id');
            $faculty = $people->filter(fn ($person) => $active->has($person->id) || $preferences->has($person->id))
                ->sortBy('name')->map(fn ($person) => [
                    'id' => $person->id, 'name' => $person->name, 'active' => $active->has($person->id),
                    'load' => $loads[$person->id] ?? null,
                    'preference' => $this->requirements->preference($preferences->get($person->id)),
                ])->values();

            return response()->json([
                'planningOpen' => (bool) $row->faculty_planning_open, 'closed' => AcademicHorizon::status($row)['closed'],
                'faculty' => $faculty, 'options' => $choices,
                'requests' => $this->requirements->requests($term, $draft, $release, $people),
            ]);
        }

        $member = $people->get($actor->faculty_id);
        $this->checkVisible($row, $release, $member);
        $draft = $this->requirements->draft($term);
        [$preferencesOpen, $requestsOpen] = $this->windows($row, $release, $member);
        $preference = DB::table('scheduling.faculty_preferences')->where(['term_id' => $term, 'faculty_id' => $actor->faculty_id])->first();
        $choices = $preferencesOpen || $preference ? $this->requirements->options($row, $draft) : ['years' => [], 'subjects' => [], 'sections' => []];
        if (! $preferencesOpen && $preference) {
            $saved = $this->requirements->preference($preference);
            $choices['subjects'] = array_values(array_filter($choices['subjects'], fn ($item) => in_array($item['id'], $saved['subjects'], true)));
            $choices['sections'] = array_values(array_filter($choices['sections'], fn ($item) => in_array($item['id'], $saved['sections'], true)));
        }

        return response()->json([
            'preferencesOpen' => $preferencesOpen, 'requestsOpen' => $requestsOpen,
            'preference' => $this->requirements->preference($preference),
            'options' => $choices,
            'sources' => $requestsOpen ? array_values($this->requirements->sources($draft, $release, $member)) : [],
            'requests' => $member ? $this->requirements->requests($term, $draft, $release, $people, $member) : [],
        ]);
    }

    public function preferences(Request $request, string $term): JsonResponse
    {
        $actor = $this->actor($request, facultyOnly: true);
        $this->horizon->find($term);
        $input = $request->validate([
            'expectedRevision' => 'required|integer|min:0',
            'minSubjects' => 'required|integer|between:3,12', 'maxSubjects' => 'required|integer|between:3,12|gte:minSubjects',
            'minUnits' => 'required|integer|between:6,24', 'maxUnits' => 'required|integer|between:6,24|gte:minUnits',
            'years' => 'present|array|list|max:4', 'years.*' => 'required|integer|distinct|between:1,4',
            'sections' => 'present|array|list|max:8', 'sections.*' => 'required|string|distinct|max:180',
            'subjects' => 'present|array|list|max:500', 'subjects.*' => 'required|string|distinct|max:180',
        ]);

        return response()->json($this->writes->locked($term, function (object $row) use ($actor, $input) {
            $member = FacultyAccess::member($row->id, $actor->faculty_id);
            $release = PublishTerm::latestRelease($row->id);
            $this->checkVisible($row, $release, $member);
            [$writable] = $this->windows($row, $release, $member);
            abort_unless($writable, 422, 'Teaching preferences are closed for this term.');
            $choices = Arr::only($input, ['years', 'sections', 'subjects']);
            $choices['years'] = array_map(intval(...), $choices['years']);
            $options = $this->requirements->options($row, $this->requirements->draft($row->id));
            foreach (['years', 'sections', 'subjects'] as $key) {
                $ids = $key === 'years' ? $options[$key] : array_column($options[$key], 'id');
                if (array_diff($choices[$key], $ids)) {
                    throw ValidationException::withMessages([$key => 'Review the selected '.$key.'. An option is no longer available in this term.']);
                }
            }
            $keys = ['term_id' => $row->id, 'faculty_id' => $member->id];
            $table = DB::table('scheduling.faculty_preferences');
            $revision = (int) (clone $table)->where($keys)->value('revision');
            abort_if($revision !== (int) $input['expectedRevision'], 409, 'Your preferences changed in another session. Reload before saving.');
            $table->updateOrInsert($keys, [
                'min_subjects' => $input['minSubjects'], 'max_subjects' => $input['maxSubjects'],
                'min_units' => $input['minUnits'], 'max_units' => $input['maxUnits'],
                'choices' => json_encode($choices, JSON_THROW_ON_ERROR), 'revision' => $revision + 1,
                'updated_by' => $actor->auth_id, 'updated_at' => now(),
            ]);

            return ['preference' => $this->requirements->preference(DB::table('scheduling.faculty_preferences')->where($keys)->first())];
        }));
    }

    public function submit(Request $request, string $term, ?string $assessment = null): JsonResponse
    {
        $actor = $this->actor($request, facultyOnly: true);
        $this->horizon->find($term);
        $input = $request->validate([
            'sourceId' => 'required|string|max:180', 'type' => 'required|in:Exam,Practical,Quiz,Removal exam',
            'roomType' => 'required|in:lab,lecture', 'expectedRevision' => $assessment ? 'required|integer|min:1' : 'prohibited',
            'preferredStartDate' => 'required_with:preferredEndDate|nullable|date_format:Y-m-d',
            'preferredEndDate' => 'nullable|date_format:Y-m-d|after_or_equal:preferredStartDate',
        ]);

        return response()->json($this->writes->locked($term, function (object $row) use ($actor, $input, $assessment) {
            $member = FacultyAccess::member($row->id, $actor->faculty_id);
            $release = PublishTerm::latestRelease($row->id);
            $this->checkVisible($row, $release, $member);
            [, $writable] = $this->windows($row, $release, $member);
            abort_unless($writable, 422, 'Assessment requests are closed for this term.');
            $draft = $this->requirements->draft($row->id);
            $source = $this->requirements->sources($draft, $release, $member)[$input['sourceId']] ?? null;
            abort_unless($source && (! $source['lab'] || $input['type'] === 'Practical'), 422,
                'Choose a published, fully placed class you teach and an eligible assessment type.');
            $keys = ['term_id' => $row->id, 'faculty_id' => $member->id, 'section_id' => $source['sectionId'],
                'subject_id' => $source['subjectId'], 'assessment_type' => $input['type']];
            $dates = $this->requestDates($input, $row);
            $query = DB::table('scheduling.faculty_assessment_requests');
            $matching = (clone $query)->where($keys)->whereNull('withdrawn_at')->first();
            if ($assessment) {
                $previous = (clone $query)->where(['term_id' => $row->id, 'faculty_id' => $member->id, 'id' => $assessment])->first() ?? abort(404);
                $this->checkPending($previous, $draft, $release, (int) $input['expectedRevision']);
                abort_if($matching && $matching->id !== $previous->id, 409, 'You already have a request for this assessment.');
            } elseif ($matching) {
                $sameDates = $dates === [] || ($matching->preferred_start_date === $dates['preferred_start_date']
                    && $matching->preferred_end_date === $dates['preferred_end_date']);
                abort_unless($matching->source_card_id === $source['id'] && $matching->room_type === $input['roomType']
                    && $sameDates,
                    409, 'You already have a request for this assessment.');

                return ['id' => $matching->id];
            }
            $data = $keys + [
                'source_card_id' => $source['id'], 'section' => $source['section'], 'subject' => $source['subject'],
                'room_type' => $input['roomType'], 'updated_at' => now(),
            ] + $dates;
            $id = $assessment ?? (string) Str::uuid();
            if (isset($previous)) {
                $query->where('id', $id)->update($data + ['revision' => (int) $previous->revision + 1]);
            } else {
                $query->insert($data + ['id' => $id, 'created_by' => $actor->auth_id, 'created_at' => now()]);
            }

            return ['id' => $id];
        }));
    }

    private function requestDates(array $input, object $term): array
    {
        if (! array_key_exists('preferredStartDate', $input) && ! array_key_exists('preferredEndDate', $input)) {
            return [];
        }

        $start = $input['preferredStartDate'] ?? null;
        $end = $input['preferredEndDate'] ?? null;
        foreach (['preferredStartDate' => $start, 'preferredEndDate' => $end] as $field => $date) {
            if ($date !== null && ($date < $term->starts_on || $date > $term->ends_on)) {
                throw ValidationException::withMessages([$field => 'Choose a date within the selected term.']);
            }
        }

        return ['preferred_start_date' => $start, 'preferred_end_date' => $end === $start ? null : $end];
    }

    public function withdraw(Request $request, string $term, string $assessment): JsonResponse
    {
        $actor = $this->actor($request, facultyOnly: true);
        $this->horizon->find($term);
        $input = $request->validate(['expectedRevision' => 'required|integer|min:1']);

        return response()->json($this->writes->locked($term, function (object $row) use ($actor, $assessment, $input) {
            $member = FacultyAccess::member($row->id, $actor->faculty_id);
            $release = PublishTerm::latestRelease($row->id);
            $this->checkVisible($row, $release, $member);
            [, $writable] = $this->windows($row, $release, $member);
            abort_unless($writable, 422, 'Assessment requests are closed for this term.');
            $query = DB::table('scheduling.faculty_assessment_requests')
                ->where(['id' => $assessment, 'term_id' => $row->id, 'faculty_id' => $member->id]);
            $previous = $query->first() ?? abort(404);
            $this->checkPending($previous, $this->requirements->draft($row->id), $release, (int) $input['expectedRevision']);
            $query->update(['withdrawn_at' => now(), 'updated_at' => now(), 'revision' => (int) $previous->revision + 1]);

            return ['id' => $assessment];
        }));
    }

    public function link(Request $request, string $term, string $assessment): JsonResponse
    {
        abort_unless(FacultyAccess::enabled(), 404);
        $registrar = RegistrarSessionController::requireRegistrar($request);
        $this->horizon->find($term);
        $input = $request->validate(['cardId' => 'required|string|max:180', 'expectedRevision' => 'required|integer|min:1']);

        return response()->json($this->writes->locked($term, function (object $row) use ($registrar, $assessment, $input) {
            app(Proposals::class)->guard($registrar, $row->id);
            abort_if(AcademicHorizon::status($row)['closed'], 422, 'This term is closed.');
            $query = DB::table('scheduling.faculty_assessment_requests')->where(['term_id' => $row->id, 'id' => $assessment]);
            $previous = $query->first() ?? abort(404);
            $draft = $this->requirements->draft($row->id);
            $release = PublishTerm::latestRelease($row->id);
            if ($previous->assessment_card_id === $input['cardId'] && $previous->withdrawn_at === null) {
                return ['id' => $assessment];
            }
            $this->checkPending($previous, $draft, $release, (int) $input['expectedRevision']);
            $member = FacultyAccess::member($row->id, $previous->faculty_id);
            $source = $member ? ($this->requirements->sources($draft, $release, $member)[$previous->source_card_id] ?? null) : null;
            $card = array_column($draft['cards'] ?? [], null, 'id')[$input['cardId']] ?? null;
            abort_unless($source && $source['sectionId'] === $previous->section_id && $source['subjectId'] === $previous->subject_id
                && $card && $this->requirements->matchesRequest($card, $previous, $member), 422, 'Choose an eligible assessment card for this request.');
            abort_if(DB::table('scheduling.faculty_assessment_requests')->where(['term_id' => $row->id, 'assessment_card_id' => $card['id']])
                ->where('id', '!=', $assessment)->exists(), 409, 'This assessment card is already linked to a request.');
            $query->update(['assessment_card_id' => $card['id'], 'reviewed_by' => $registrar,
                'updated_at' => now(), 'revision' => (int) $previous->revision + 1]);

            return ['id' => $assessment];
        }));
    }

    public function planning(Request $request, string $term): JsonResponse
    {
        abort_unless(FacultyAccess::enabled(), 404);
        $registrar = RegistrarSessionController::requireRegistrar($request);
        $this->horizon->find($term);
        $input = $request->validate(['open' => 'required|boolean']);

        return response()->json($this->writes->locked($term, function (object $row) use ($input, $registrar) {
            app(Proposals::class)->guard($registrar, $row->id);
            abort_if(AcademicHorizon::status($row)['closed'], 422, 'This term is closed.');
            DB::table('scheduling.terms')->where('id', $row->id)->update(['faculty_planning_open' => (bool) $input['open']]);

            return ['planningOpen' => (bool) $input['open']];
        }));
    }

    private function actor(Request $request, bool $facultyOnly = false): ?object
    {
        abort_unless(FacultyAccess::enabled(), 404);
        if (! $facultyOnly && RegistrarSessionController::authorized($request)) {
            return null;
        }

        return FacultyAccess::actor($request) ?? abort(401, 'Sign in with your faculty account.');
    }

    private function checkVisible(object $term, ?object $release, ?object $member): void
    {
        [$year] = AcademicHorizon::current(now());
        $inHorizon = $term->academic_year_start >= $year - 1 && $term->academic_year_start <= $year + 1;
        abort_unless($inHorizon && ($this->horizon->isPublic($term) || $release
            || ($term->faculty_planning_open && $member?->active && $member->cisc && ! AcademicHorizon::status($term)['closed'])), 404);
    }

    private function windows(object $term, ?object $release, ?object $member): array
    {
        $open = $member && $member->active && $member->cisc && ! AcademicHorizon::status($term)['closed'];
        $current = [(int) $term->academic_year_start, (int) $term->semester] === AcademicHorizon::current(now());

        return [$open && ($release || $current || $term->faculty_planning_open), $open && $release !== null];
    }

    private function checkPending(object $previous, array $draft, ?object $release, int $revision): void
    {
        abort_if((int) $previous->revision !== $revision, 409, 'The request changed. Reload before editing it.');
        $linked = $previous->assessment_card_id && (in_array($previous->assessment_card_id, array_column($draft['cards'] ?? [], 'id'), true)
            || in_array($previous->assessment_card_id, array_column(FacultyRelease::identities($release), 'cardId'), true));
        abort_if($previous->withdrawn_at || $linked, 422, 'Only pending, unlinked requests can be changed.');
    }
}
