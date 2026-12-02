<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\AssessmentCatalog;
use App\Scheduling\ClassCatalog;
use App\Scheduling\ClassSetupWrites;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ReadTools
{
    private const LIMIT = 12;

    // Each passage starts at reviewed text inside one specific heading. User input never becomes a file path.
    private const GUIDES = [
        ['docs/stage4/README.md', 'How scheduling works', 'Choose the semester', 'current', ['how does scheduling', 'how scheduling works', 'new to scheduling', 'started with scheduling', 'scheduling overview', 'scheduling workflow']],
        ['docs/stage1/FUNCTIONAL-SPEC.md', 'Conflict and publication rules', 'The public timetable changes', 'current', ['publish', 'publication', 'release', 'guest']],
        ['docs/stage1/FUNCTIONAL-SPEC.md', 'Workspace and terms', '- **Finalize**', 'current', ['finalize', 'finalization', 'close term']],
        ['docs/stage1/FUNCTIONAL-SPEC.md', 'Reserved Schedule', '- A pair qualifies', 'current', ['quiz', 'assessment', 'source', 'eligibility', 'reserved schedule']],
        ['docs/stage1/FUNCTIONAL-SPEC.md', 'Class Schedule', '| **Faculty Loading Cards**', 'current', ['build card', 'loading', 'build class', 'faculty loading cards']],
        ['docs/CLASS-SCHEDULE-COVERAGE.md', 'Which classes belong in the CISC workspace', 'Include a class', 'current', ['coverage', 'external', 'off-map']],
        ['docs/stage3/README.md', 'Print the timetable already on screen', '1. In Weekly Schedule', 'current', ['print', 'pdf', 'export']],
        ['docs/stage3/README.md', 'Import one change as registrar', '1. On an editing-size screen', 'current', ['import', 'csv', 'upload']],
        ['docs/stage4/README.md', 'Plan a timetable', 'Ask Tuki for timetable options', 'current', ['semester planning', 'plan a semester', 'plan a timetable', 'timetable options', 'placement options']],
        ['docs/stage4/README.md', 'Review a proposal', 'A Tuki proposal is', 'current', ['proposal', 'approve', 'decline', 'revert']],
        ['docs/stage4/README.md', 'Review scheduling files', 'Attach a PDF', 'current', ['attachment', 'attachments', 'file review', 'read a file']],
    ];

    public function __construct(private ClassCatalog $catalog) {}

    public function findGuidance(string $query): array
    {
        $question = ClassCatalog::key($query);
        $matches = [];
        foreach (self::GUIDES as [$path, $heading, $prefix, $status, $keywords]) {
            if (! array_filter($keywords, fn ($keyword) => preg_match('/\b'.preg_quote($keyword, '/').'\b/u', $question))) {
                continue;
            }
            $text = str_replace("\r\n", "\n", file_get_contents(base_path($path)));
            $section = preg_split('/^#{1,6} '.preg_quote($heading, '/').' *$/m', $text, 2)[1] ?? '';
            $section = preg_split('/^#{1,6} /m', $section, 2)[0];
            $line = collect(explode("\n", $section))->first(fn ($line) => str_starts_with($line, $prefix));
            if (! $line) {
                throw new RuntimeException("Reviewed guide passage missing: $path, $heading");
            }
            $excerpt = preg_replace('/\[([^\]]+)\]\([^)]+\)/u', '$1', $line);
            $excerpt = trim(str_replace(['**', '|'], ['', ' '], $excerpt), " -\t");
            $revision = hash('sha256', $text);
            $matches[] = compact('path', 'heading', 'revision', 'status') + [
                'excerpt' => Str::limit($excerpt, 550),
                'citation' => "$path · $heading · ".substr($revision, 0, 12),
            ];
        }

        return array_slice($matches, 0, 3);
    }

    public function findRecords(array $snapshot, string $query = '', array $filters = []): array
    {
        $needle = ClassCatalog::key($query);
        $kind = $filters['kind'] ?? 'card';
        if ($kind !== 'card') {
            abort_if(count($filters) > 1, 422, 'Use a card lookup for section and subject pairings.');

            return $this->catalogRecords($snapshot, $kind, $needle);
        }
        $matches = [];
        foreach ($snapshot['cards'] as $card) {
            if (isset($filters['code']) && self::codeKey($card['label'] ?? '') !== self::codeKey($filters['code'])) {
                continue;
            }
            foreach (['mode', 'section', 'subject', 'componentId'] as $field) {
                if (isset($filters[$field]) && ClassCatalog::key($card[$field] ?? '') !== ClassCatalog::key($filters[$field])) {
                    continue 2;
                }
            }
            $fields = Arr::only($card, ['id', 'subject', 'label', 'section', 'assessmentType']);
            $codeMatch = $needle !== '' && preg_replace('/\s+/u', '', $needle) === preg_replace('/\s+/u', '', ClassCatalog::key($card['label'] ?? ''));
            if ($needle !== '' && ! $codeMatch && ! str_contains(ClassCatalog::key(implode(' ', $fields)), $needle)) {
                continue;
            }
            $matches[] = $this->identity($snapshot, $card);
            if (count($matches) === self::LIMIT) {
                break;
            }
        }

        return $matches;
    }

    public static function codeKey(string $code): string
    {
        return str_replace(' ', '', ClassCatalog::key($code));
    }

    private function catalogRecords(array $snapshot, string $kind, string $query): array
    {
        $collection = ['subject' => 'subjects', 'section' => 'sections', 'faculty' => 'faculty'][$kind] ?? null;
        if (! $collection || $snapshot['view'] !== 'draft') {
            return [];
        }
        $term = app(AcademicHorizon::class)->find($snapshot['termId']);
        abort_if((int) $term->revision !== $snapshot['revision'], 409, 'Refresh the term before looking up its catalog.');
        $state = $snapshot['draftState'] ?? app(ClassSetupWrites::class)->state($term);
        $catalog = $this->catalog->forTerm($term, $state['setup'] ?? $this->catalog->defaults(), $state['subjectEffects'] ?? []);
        abort_if((int) DB::table('scheduling.terms')->where('id', $term->id)->value('revision') !== $snapshot['revision'],
            409, 'The catalog changed during lookup. Refresh the term.');
        $matches = [];
        foreach ($catalog[$collection] as $item) {
            $names = Arr::only($item, ['code', 'name', 'id']);
            if ($query !== '' && ! str_contains(ClassCatalog::key(implode(' ', $names)), $query)
                && str_replace(' ', '', $query) !== str_replace(' ', '', ClassCatalog::key($item['code'] ?? ''))) {
                continue;
            }
            $matches[] = $names + ['kind' => $kind, 'citation' => "{$term->id}/draft/{$term->revision}/catalog/$kind/{$item['id']}"];
            if (count($matches) === self::LIMIT) {
                break;
            }
        }

        return $matches;
    }

    private function identity(array $snapshot, array $card): array
    {
        return Arr::only($card, ['id', 'subject', 'label', 'section', 'sectionId', 'mode', 'componentId', 'assessmentType']) + [
            'citation' => "{$snapshot['termId']}/{$snapshot['view']}/{$snapshot['revision']}/{$card['id']}",
        ];
    }

    public function inspectCard(array $snapshot, string $id): ?array
    {
        $cards = $snapshot['cards'];
        $card = collect($cards)->firstWhere('id', $id);
        if (! $card) {
            return null;
        }
        $record = $this->identity($snapshot, $card);
        $fields = ['id', 'roomId', 'roomLabel', 'date', 'day', 'start', 'end', 'part'];
        if ($snapshot['view'] === 'published') {
            return $record + ['placements' => [Arr::only($card, $fields)]];
        }

        $placements = [];
        foreach ($snapshot['entries'] as $entry) {
            if ($entry['cardId'] === $id) {
                $placements[] = Arr::only($entry, $fields);
            }
        }
        $name = trim($card['instructor'] ?? '');
        $active = $name !== '' && DB::table('scheduling.term_faculty')->where(['term_id' => $snapshot['termId'], 'active' => true])
            ->pluck('name')->contains(fn ($rosterName) => ClassCatalog::key($rosterName) === ClassCatalog::key($name));
        $dependants = [];
        $source = null;
        $blockers = [];
        if ($placements) {
            $blockers[] = 'Unplace every booking before removing this card.';
        }
        if (collect($cards)->contains(fn ($other) => ($other['lab']['lectureId'] ?? null) === $id)) {
            $blockers[] = 'Remove the lecture and its lab cards together.';
        }
        if ($card['mode'] === 'exam') {
            $source = AssessmentCatalog::linkedSource($card, $cards, $snapshot['entries']);
            if (! $source || ! $active) {
                $blockers[] = 'Placing this assessment requires a fully placed source class with an active instructor.';
            }
        } else {
            $others = array_filter($cards, fn ($item) => $item['id'] !== $id);
            foreach ($cards as $assessment) {
                if ($assessment['mode'] !== 'exam' || ! AssessmentCatalog::linkedSource($assessment, [$card])) {
                    continue;
                }
                $placed = AssessmentCatalog::linkedSource($assessment, [$card], $snapshot['entries']);
                // A different qualifying class can still supply the same pairing.
                if (AssessmentCatalog::linkedSource($assessment, $others, $placed ? $snapshot['entries'] : null)) {
                    continue;
                }
                if (count($dependants) < self::LIMIT) {
                    $dependants[] = $this->identity($snapshot, $assessment);
                    $blockers[] = "Remove the linked assessment “{$assessment['subject']}” for {$assessment['section']} before removing its source class.";
                }
            }
            if (! $active) {
                $blockers[] = 'An active instructor is required for assessment eligibility.';
            }
        }
        $venue = $card['externalVenue']['name'] ?? $card['examVenue']['name'] ?? $this->catalog->rooms()[$card['roomId'] ?? ''] ?? 'Internal';

        return $record + ['parts' => $card['parts'] ?? [], 'faculty' => $name, 'facultyActive' => $active,
            'standardTemplate' => (bool) ($card['standardTemplate'] ?? false), 'venue' => $venue,
            'placements' => $placements, 'source' => $source ? $this->identity($snapshot, $source) : null,
            'dependants' => $dependants, 'blockers' => $blockers];
    }
}
