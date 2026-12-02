<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\ClassCatalog;
use App\Scheduling\ClassSetupWrites;
use App\Scheduling\DraftRules;
use App\Scheduling\Tuki\CardOperations;
use App\Scheduling\Tuki\ProposalOperations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TukiCardOperationsTest extends TukiTestCase
{
    private function term(): object
    {
        return (object) [
            'id' => self::TERM, 'academic_year_start' => 2026, 'semester' => 1, 'revision' => 8,
            'starts_on' => '2026-08-01', 'ends_on' => '2026-12-31', 'calendar_confirmed' => true,
            'early_close_on' => '2026-12-01', 'finalized_at' => null,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 15));
        DB::statement('create table scheduling.term_faculty (term_id text, name text, active integer, id text, cisc integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text)');
        foreach (['teacher-a' => 'Fictional A', 'teacher-b' => 'Fictional B', 'teacher-c' => 'Fictional C'] as $id => $name) {
            DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => $id, 'name' => $name, 'active' => true, 'cisc' => true]);
        }
    }

    private function classCommand(): array
    {
        return ['id' => 'lecture', 'subjectId' => 'curriculum:it51', 'sectionId' => 'bsit2a', 'facultyId' => 'teacher-a', 'labs' => [
            ['id' => 'lab-a', 'subjectId' => 'curriculum:it51a', 'facultyId' => 'teacher-b'],
            ['id' => 'lab-b', 'subjectId' => 'curriculum:it51a', 'facultyId' => 'teacher-b'],
        ]];
    }

    private function expectRejected(string $message, callable $operation): void
    {
        try {
            $operation();
            $this->fail('The operation unexpectedly passed.');
        } catch (HttpExceptionInterface $error) {
            $this->assertSame(422, $error->getStatusCode());
            $this->assertStringContainsString($message, $error->getMessage());
        }
    }

    public function test_class_group_matches_the_normal_builder_and_edits_the_selected_lab_only(): void
    {
        $term = $this->term();
        $state = app(ClassSetupWrites::class)->state($term);
        DB::table('scheduling.drafts')->insert(['term_id' => $term->id, 'state' => json_encode($state, JSON_THROW_ON_ERROR)]);
        $catalog = app(ClassCatalog::class)->forTerm($term, $state['setup']);
        $operations = app(CardOperations::class);
        $built = $operations->apply($term, $state, 'build_class', $this->classCommand());
        $common = ['mode' => 'schedule', 'subjectId' => 'curriculum:it51', 'sectionId' => 'bsit2a', 'students' => null, 'manualFields' => []];
        $lecture = $common + ['id' => 'lecture', 'label' => 'IT51', 'section' => 'BSIT 2A', 'subject' => 'Computer Architecture',
            'instructor' => 'Fictional A', 'parts' => [120], 'requiredLabComponentIds' => ['curriculum:it51a'],
            'components' => ['faculty' => 'teacher-a', 'subject' => 'curriculum:it51', 'section' => 'bsit2a']];
        $lab = fn (string $id, string $suffix): array => $common + ['id' => $id, 'label' => 'IT51A'.($suffix ? ' Lab'.$suffix : ''),
            'section' => 'BSIT 2A'.$suffix, 'subject' => 'Computer Architecture, Lab'.$suffix,
            'instructor' => 'Fictional B', 'parts' => [180],
            'components' => ['faculty' => 'teacher-b', 'subject' => 'curriculum:it51', 'section' => 'bsit2a'],
            'lab' => ['lectureId' => 'lecture', 'baseSection' => 'BSIT 2A', 'groupId' => $id],
            'componentId' => 'curriculum:it51a'];
        $normal = app(DraftRules::class)->schedule(['cards' => [$lecture, $lab('lab-a', ''), $lab('lab-b', 'x')], 'entries' => []], $state, $catalog, $term);
        $this->assertEquals($normal, $built);

        $edited = $operations->apply($term, $built, 'edit_class', ['id' => 'lab-b', 'facultyId' => 'teacher-c']);
        $this->assertSame(['lecture', 'lab-a', 'lab-b'], array_column($edited['cards'], 'id'));
        $this->assertSame(array_slice($built['cards'], 0, 2), array_slice($edited['cards'], 0, 2));
        $this->assertSame('Fictional C', $edited['cards'][2]['instructor']);
        $this->assertSame($state, app(ClassSetupWrites::class)->state($term));
        $this->assertSame($state, $operations->apply($term, $edited, 'remove_class', ['id' => 'lecture']));
    }

    public function test_placed_removal_duplicate_and_partial_groups_are_rejected(): void
    {
        $term = $this->term();
        $state = app(ClassSetupWrites::class)->state($term);
        $operations = app(CardOperations::class);
        $command = $this->classCommand();
        $invalid = $command;
        $invalid['labs'][1]['facultyId'] = 'not-in-this-term';
        $this->expectRejected('active CISC instructor', fn () => $operations->apply($term, $state, 'build_class', $invalid));
        $this->expectRejected('required lab groups', fn () => $operations->apply($term, $state, 'build_class', array_replace($command, ['labs' => []])));

        $built = $operations->apply($term, $state, 'build_class', $command);
        $duplicate = $command;
        $duplicate['id'] = 'another';
        $duplicate['labs'][0]['id'] = 'another-lab-a';
        $duplicate['labs'][1]['id'] = 'another-lab-b';
        $this->expectRejected('already exists', fn () => $operations->apply($term, $built, 'build_class', $duplicate));
        $placed = app(DraftRules::class)->schedule(['cards' => $built['cards'], 'entries' => [
            ['id' => 'lab-entry', 'cardId' => 'lab-a', 'part' => 0, 'roomId' => 'g3', 'day' => 0, 'start' => 10],
        ]], $built, app(ClassCatalog::class)->forTerm($term, $built['setup']), $term);
        $this->expectRejected('Unplace every booking', fn () => $operations->apply($term, $placed, 'remove_class', ['id' => 'lecture']));
        $this->assertSame(['lecture', 'lab-a', 'lab-b'], array_column($placed['cards'], 'id'));
        $this->assertSame(0, DB::table('scheduling.drafts')->count());
    }

    public function test_a_partially_invalid_plan_preserves_the_complete_previous_state(): void
    {
        $term = $this->term();
        $state = app(ClassSetupWrites::class)->state($term);
        DB::table('scheduling.drafts')->insert(['term_id' => $term->id, 'state' => json_encode($state, JSON_THROW_ON_ERROR)]);
        $plan = ['operations' => [
            ['name' => 'build_class', 'input' => $this->classCommand()],
            ['name' => 'remove_class', 'input' => ['id' => 'different-term']],
        ]];
        $this->expectRejected('existing class card', fn () => app(ProposalOperations::class)->simulate($term, $state, $plan));
        $this->assertSame($state, app(ClassSetupWrites::class)->state($term));
        $this->assertSame(8, (int) DB::table('scheduling.terms')->where('id', $term->id)->value('revision'));
    }

    private function researchClassWithPlacement(): array
    {
        $term = $this->term();
        $state = app(ClassSetupWrites::class)->state($term);
        $state = app(CardOperations::class)->apply($term, $state, 'build_class', [
            'id' => 'research', 'subjectId' => 'curriculum:it95', 'sectionId' => 'bsit3a', 'facultyId' => 'teacher-a',
        ]);

        return app(DraftRules::class)->schedule(['cards' => $state['cards'], 'entries' => [
            ['id' => 'it95-meeting', 'cardId' => 'research', 'part' => 0, 'roomId' => 'g3', 'day' => 0, 'start' => 10],
        ]], $state, app(ClassCatalog::class)->forTerm($term, $state['setup']), $term);
    }

    public function test_it95_assessment_matches_the_existing_builder_and_keeps_its_source_dependency(): void
    {
        $term = $this->term();
        $state = $this->researchClassWithPlacement();
        $operations = app(CardOperations::class);
        $withQuiz = $operations->apply($term, $state, 'build_assessment', [
            'id' => 'quiz', 'sourceCardId' => 'research', 'assessmentType' => 'Quiz', 'minutes' => 60,
        ]);
        $quiz = ['id' => 'quiz', 'mode' => 'exam', 'subject' => 'Research Methods for IT quiz', 'label' => 'IT 95',
            'subjectId' => 'curriculum:it95', 'sectionId' => 'bsit3a', 'section' => 'BSIT 3A', 'instructor' => 'Fictional A',
            'students' => null, 'proctor' => '', 'assessmentType' => 'Quiz', 'parts' => [60], 'examSubject' => 'Research Methods for IT',
            'assessmentCatalogFields' => ['section', 'subject'], 'manualFields' => []];
        $catalog = app(ClassCatalog::class)->forTerm($term, $state['setup']);
        $normal = app(DraftRules::class)->schedule(['cards' => [$state['cards'][0], $quiz], 'entries' => $state['entries']], $state, $catalog, $term);
        $this->assertEquals($normal, $withQuiz);
        $this->expectRejected('Remove Research Methods for IT quiz', fn () => app(DraftRules::class)
            ->schedule(['cards' => $withQuiz['cards'], 'entries' => []], $withQuiz, $catalog, $term));

        $savedState = json_encode($withQuiz, JSON_THROW_ON_ERROR);
        $draft = DB::table('scheduling.drafts')->where('term_id', $term->id);
        $draft->insert(['term_id' => $term->id, 'state' => $savedState]);
        $place = ['name' => 'place_part', 'input' => ['cardId' => 'quiz', 'part' => 0, 'roomId' => 'g3',
            'date' => '2026-11-18', 'start' => 13]];
        $plan = app(ProposalOperations::class);
        $this->assertSame('ready', $plan->simulate($term, $withQuiz, ['operations' => [$place]])['status']);
        $this->expectRejected('Unplace every booking', fn () => $plan->simulate($term, $withQuiz, ['operations' => [
            $place, ['name' => 'remove_class', 'input' => ['id' => 'research']],
        ]]));
        $this->assertSame($savedState, $draft->value('state'));

        $withQuiz['cards'][1]['subject'] = 'Department review quiz';
        $edited = $operations->apply($term, $withQuiz, 'edit_assessment', ['id' => 'quiz', 'minutes' => 90, 'proctorId' => 'teacher-b']);
        $this->assertSame('Department review quiz', $edited['cards'][1]['subject']);
        $this->assertSame($withQuiz['cards'][0], $edited['cards'][0]);
        $this->assertSame($withQuiz['entries'], $edited['entries']);
        $this->assertSame('Fictional B', $edited['cards'][1]['proctor']);
        $this->assertSame([90], $edited['cards'][1]['parts']);
        $removed = $operations->apply($term, $edited, 'remove_assessment', ['id' => 'quiz']);
        $this->assertSame($state, $removed);
    }

    public function test_missing_unplaced_and_inactive_sources_cannot_build_an_assessment(): void
    {
        $term = $this->term();
        $state = $this->researchClassWithPlacement();
        $operations = app(CardOperations::class);
        $command = ['id' => 'quiz', 'sourceCardId' => 'research', 'assessmentType' => 'Quiz'];
        $this->expectRejected('existing source class', fn () => $operations->apply($term, $state, 'build_assessment',
            array_replace($command, ['sourceCardId' => 'another-term'])));
        $this->expectRejected('placed class and an active instructor', fn () => $operations->apply($term, array_replace($state, ['entries' => []]), 'build_assessment', $command));
        DB::table('scheduling.term_faculty')->where('id', 'teacher-a')->update(['active' => false]);
        $this->expectRejected('placed class and an active instructor', fn () => $operations->apply($term, $state, 'build_assessment', $command));
        $this->assertSame(['research'], array_column($state['cards'], 'id'));
        $this->assertSame(['it95-meeting'], array_column($state['entries'], 'id'));
        $this->assertSame(0, DB::table('scheduling.drafts')->count());
    }

    public function test_extra_nested_fields_fail_validation(): void
    {
        $input = $this->classCommand();
        $input['labs'][0]['sectionId'] = 'bsit2b';
        $this->expectException(ValidationException::class);
        app(CardOperations::class)->apply($this->term(), app(ClassSetupWrites::class)->state($this->term()), 'build_class', $input);
    }
}
