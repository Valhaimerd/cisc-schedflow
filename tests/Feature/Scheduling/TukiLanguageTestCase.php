<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\PilotAgent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class TukiLanguageTestCase extends TukiTestCase
{
    protected function scenarioData(string $file): array
    {
        return json_decode(file_get_contents(__DIR__."/../../Fixtures/TukiLanguage/$file.json"), true, flags: JSON_THROW_ON_ERROR);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $world = $this->scenarioData('world');
        $this->travelTo(Carbon::parse($world['clock']));
        DB::statement('create table scheduling.term_faculty (term_id text, name text, active integer, id text, cisc integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text)');
        $columns = array_column(DB::select('pragma scheduling.table_info(terms)'), 'name');
        foreach (['starts_on', 'ends_on'] as $column) {
            if (! in_array($column, $columns, true)) {
                DB::statement("alter table scheduling.terms add column $column text");
            }
        }
        DB::table('scheduling.terms')->where('id', self::TERM)->update(['starts_on' => $world['covers'][0], 'ends_on' => $world['covers'][1]]);
        DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => 'teacher-a', 'name' => 'Fixture Instructor', 'active' => 1, 'cisc' => 1]);
        $cards = [];
        $entries = [];
        foreach ($world['cards'] as $fixture) {
            $duration = ($fixture['end'] - $fixture['start']) * 60;
            $card = [
                'id' => $fixture['id'], 'mode' => $fixture['mode'], 'subject' => match ($fixture['code']) {
                    'IT 95' => 'Research Methods for IT', 'IT 95A' => 'Research Methods Laboratory', default => 'Fundamentals of Networking',
                },
                'label' => $fixture['code'], 'section' => $fixture['section'], 'sectionId' => 'section:'.$fixture['section'],
                'subjectId' => $fixture['code'], 'components' => ['subject' => $fixture['code']],
                'instructor' => 'Fixture Instructor', 'parts' => [$duration],
            ];
            if ($fixture['mode'] === 'exam') {
                $card['assessmentType'] = 'Quiz';
            }
            if ($fixture['id'] === 'lab-a') {
                $card['subjectId'] = 'IT 95';
                $card['componentId'] = 'IT 95A';
                $card['lab'] = ['lectureId' => 'lecture-a', 'baseSection' => 'BSIT 2A', 'groupId' => '2B'];
            }
            $cards[] = $card;
            $entries[] = ['id' => $fixture['booking'], 'cardId' => $card['id'], 'part' => 0,
                'day' => $fixture['day'], 'start' => $fixture['start'], 'end' => $fixture['end'],
                'roomId' => $fixture['roomId'], 'roomLabel' => $world['rooms'][$fixture['roomId']],
                'date' => $fixture['mode'] === 'exam' ? '2026-12-04' : null] + $card;
        }
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => json_encode(compact('cards', 'entries'), JSON_THROW_ON_ERROR)]);
        $this->withSession(['schedule_registrar' => ['id' => self::OWNER, 'email' => config('scheduling.registrar_email'), 'expires' => now()->addDays(2)->timestamp]]);
        PilotAgent::fake()->preventStrayPrompts();
    }

    protected function newChat(): string
    {
        $id = (string) Str::uuid();
        $this->postJson($this->base().'/chats', ['id' => $id])->assertOk();

        return $id;
    }

    protected function languageSend(string $chat, string $text, ?string $selection = 'lecture-a', ?string $requestId = null, ?string $replyTo = null, string $view = 'draft'): array
    {
        return $this->postJson($this->base()."/chats/$chat/messages", [
            'requestId' => $requestId ?? (string) Str::uuid(), 'text' => $text, 'selection' => $selection, 'view' => $view,
        ] + ($replyTo ? ['replyTo' => $replyTo] : []))->assertOk()->json('reply');
    }

    protected function scheduleDigest(): string
    {
        $rows = [];
        foreach (['terms' => 'id', 'drafts' => 'term_id', 'releases' => 'id'] as $table => $key) {
            $rows[$table] = DB::table('scheduling.'.$table)->orderBy($key)->get()->all();
        }

        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }
}
