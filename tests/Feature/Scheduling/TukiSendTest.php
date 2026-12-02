<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\GuideAgent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\TextResponse;

class TukiSendTest extends TukiTestCase
{
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tuki.gemini_model' => 'fixture-model', 'ai.providers.gemini.key' => 'fake-only']);
        $this->url = $this->base().'/chats/'.($id = (string) Str::uuid()).'/messages';
        $this->actor()->postJson($this->base().'/chats', ['id' => $id])->assertOk();
    }

    private function input(string $text, ?string $selection = null): array
    {
        return ['text' => $text, 'requestId' => (string) Str::uuid(), 'view' => 'draft', 'selection' => $selection];
    }

    public function test_small_talk_uses_the_local_gecko_voice_and_respects_chat_language(): void
    {
        GuideAgent::fake()->preventStrayPrompts();
        foreach ([
            'Hello' => 'Hi, I’m Tuki!',
            'hELLo!!!' => 'Hi, I’m Tuki!',
            'Kumusta, Tuki?' => 'Ayos naman!',
            'Thanks po' => 'Walang problema',
            'Who are you?' => 'timetable gecko',
            'Bye!' => 'See you',
        ] as $text => $copy) {
            $response = $this->postJson($this->url, $this->input($text))->assertOk()
                ->assertJsonPath('reply.metadata.source', 'local')->assertJsonPath('reply.metadata.usage.inputTokens', 0)
                ->assertJsonPath('reply.metadata.usage.outputTokens', 0)->assertJsonMissingPath('reply.metadata.selection')
                ->assertJsonMissingPath('reply.metadata.interpretation');
            $this->assertStringContainsString($copy, $response->json('reply.content'));
        }

        $this->postJson($this->url, $this->input('English please'))->assertOk();
        $this->postJson($this->url, $this->input('Kumusta?'))->assertOk()->assertSee('Doing well!');
        $this->assertDatabaseCount('scheduling.drafts', 0);
        $this->assertDatabaseCount('scheduling.releases', 0);
        $this->assertSame(8, DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
        GuideAgent::assertNeverPrompted();
    }

    public function test_capability_questions_and_feedback_receive_specific_local_replies(): void
    {
        GuideAgent::fake()->preventStrayPrompts();
        $this->postJson($this->url, $this->input('Tell me about black holes.'))->assertOk()->assertSee('the occasional lizard fact');
        $this->postJson($this->url, $this->input('what are you capable off?'))->assertOk()
            ->assertSee('check time slots')->assertSee('prepare changes for review')->assertJsonPath('reply.metadata.source', 'local');
        $this->postJson($this->url, $this->input('Ano ang kaya mong gawin?'))->assertOk()->assertSee('magsuri ng oras');
        $this->postJson($this->url, $this->input('you keep repeating the same words XD'))->assertOk()
            ->assertSee('Fair point')->assertSee('attach')->assertJsonMissingPath('reply.metadata.interpretation');
        GuideAgent::assertNeverPrompted();
    }

    public function test_consecutive_scope_replies_offer_a_more_specific_next_step(): void
    {
        GuideAgent::fake()->preventStrayPrompts();
        $first = $this->postJson($this->url, $this->input('Tell me about black holes.'))->assertOk()->json('reply.content');
        $second = $this->postJson($this->url, $this->input('What’s the weather tomorrow?'))->assertOk()
            ->assertSee('check a class, find a slot, or understand Publish')->json('reply.content');
        $this->assertNotSame($first, $second);
        GuideAgent::assertNeverPrompted();
    }

    public function test_lizard_facts_are_reviewed_local_and_replay_the_same_answer(): void
    {
        GuideAgent::fake()->preventStrayPrompts();
        $reviewedFacts = [
            'How do geckos climb walls?' => 'Tokay geckos grip walls with tiny hairs on their toes. Those hairs are called setae.',
            'Do lizards regrow their tails?' => 'A tokay gecko can grow a new tail after losing one, though the replacement is usually shorter.',
            'Do geckos make sounds?' => 'Leopard geckos can chirp when startled and click around other geckos.',
            'Are all geckos nocturnal?' => 'Tokay geckos hunt at night. Day geckos are active in daylight.',
        ];
        foreach ($reviewedFacts as $question => $fact) {
            $this->postJson($this->url, $this->input($question))->assertOk()
                ->assertJsonPath('reply.metadata.source', 'local')->assertJsonPath('reply.content', $fact);
        }

        $input = $this->input('Give me a random lizard fact');
        $reply = $this->postJson($this->url, $input)->assertOk()->assertJsonPath('reply.metadata.source', 'local')->json('reply');
        $this->assertContains($reply['content'], $reviewedFacts);
        $this->assertSame($reply, $this->postJson($this->url, $input)->assertOk()->json('reply'));
        $this->getJson(Str::beforeLast($this->url, '/messages'))->assertJsonCount(10, 'messages');
        GuideAgent::assertNeverPrompted();
    }

    public function test_reviewed_handbook_wording_reaches_the_chat(): void
    {
        $voice = resource_path('scheduling/tuki/voice.md');
        $lines = file($voice, FILE_IGNORE_NEW_LINES);
        $key = array_find_key($lines, fn ($line) => str_starts_with($line, '- en |'));
        $lines[$key] = '- en | Hello from the handbook fixture.';
        File::partialMock()->shouldReceive('lines')->with($voice)
            ->andReturn(new LazyCollection($lines));
        $this->postJson($this->url, $this->input('Hello'))->assertOk()
            ->assertJsonPath('reply.content', 'Hello from the handbook fixture.');
    }

    public function test_companion_remembers_fact_topics_and_offers_attachment_picker(): void
    {
        GuideAgent::fake()->preventStrayPrompts();
        $this->postJson($this->url, $this->input('Long day, Tuki.'))->assertOk()->assertSee('gecko');
        $topics = [];
        foreach (['Give me a gecko break.', 'Another one?', 'One more!', 'Isa pa.'] as $text) {
            $topic = $this->postJson($this->url, $this->input($text))->assertOk()->json('reply.metadata.companion.fact');
            $this->assertNotEmpty($topic);
            $this->assertNotContains($topic, $topics);
            $topics[] = $topic;
        }
        $this->postJson($this->url, $this->input('Another one?'))->assertOk()->assertSee('four');
        $this->postJson($this->url, $this->input('I have the timetable on my laptop'))->assertOk()->assertJsonPath('reply.metadata.attachFile', true);
        GuideAgent::assertNeverPrompted();
    }

    public function test_show_the_other_card_offers_only_other_matches(): void
    {
        $cards = [];
        foreach (['BSIT 3A', 'BSIT 3B'] as $id => $section) {
            $cards[] = ['id' => "card-$id", 'mode' => 'schedule', 'label' => 'IT 95', 'subject' => 'Research Methods for IT',
                'section' => $section, 'parts' => [180]];
        }
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => json_encode(compact('cards'))]);
        $this->postJson($this->url, $this->input('Can you show me the other IT 95 card?', 'card-0'))->assertOk()
            ->assertJsonPath('reply.metadata.cardChoices.0.id', 'card-1')->assertJsonCount(1, 'reply.metadata.cardChoices')
            ->assertJsonMissingPath('reply.metadata.proposal');
    }

    public function test_selected_card_does_not_turn_unrelated_questions_into_record_lookups(): void
    {
        GuideAgent::fake()->preventStrayPrompts();
        $card = ['id' => 'bio-card', 'mode' => 'schedule', 'label' => 'BIO 31', 'section' => 'BSIT 3A',
            'subject' => 'Gecko Biology', 'parts' => [90]];
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => json_encode(['cards' => [$card]])]);

        foreach (['What’s the weather tomorrow?', 'What medicine can I give a sick gecko?', 'Can lizards move backward?'] as $text) {
            $this->postJson($this->url, $this->input($text, 'bio-card'))->assertOk()
                ->assertJsonPath('reply.metadata.source', 'local')->assertJsonMissingPath('reply.metadata.selection')
                ->assertDontSee('Gecko Biology');
        }
        $this->postJson($this->url, $this->input('Which card did I select?', 'bio-card'))->assertOk()
            ->assertJsonPath('reply.metadata.selection', 'bio-card')->assertSee('Gecko Biology');
        GuideAgent::assertNeverPrompted();
    }

    public function test_a_named_lab_section_never_falls_back_to_a_different_card(): void
    {
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM,
            'state' => json_encode(['cards' => [['id' => 'another-lab', 'mode' => 'schedule', 'label' => 'IT 53A',
                'subject' => 'Fundamentals of Networking, Lab', 'section' => 'BSIT 2B', 'parts' => [180]]], 'entries' => []], JSON_THROW_ON_ERROR)]);

        foreach (['BSIT 2Ay', 'BSIT 2Az'] as $section) {
            $this->postJson($this->url, $this->input("Who teaches IT 53A for $section?", 'another-lab'))
                ->assertOk()->assertJsonPath('reply.metadata.selection', null)
                ->assertJsonPath('reply.content', "No matching card for IT 53A $section in this term and view.");
        }
    }

    public function test_provider_usage_citation_replay_and_read_without_provisioning(): void
    {
        GuideAgent::fake([new TextResponse('The registrar approves the release.', new TextUsage(101, 12), new Meta('gemini', 'fixture-model'))])->preventStrayPrompts();
        $input = $this->input('What does Publish do?');
        $reply = $this->postJson($this->url, $input)->assertOk()->assertJsonPath('reply.metadata.usage.inputTokens', 101)
            ->assertJsonPath('reply.metadata.usage.outputTokens', 12)->assertJsonPath('reply.metadata.usage.remainingQuota', null)->json('reply');
        $this->assertStringContainsString('Conflict and publication rules', $reply['metadata']['citations'][0]);
        $this->assertSame($reply, $this->postJson($this->url, $input)->assertOk()->json('reply'));
        $this->postJson($this->url, array_replace($input, ['text' => 'Different request']))->assertConflict();
        GuideAgent::assertPromptedTimes(1);
        $detail = $this->getJson(Str::beforeLast($this->url, '/messages'))->assertOk();
        $detail->assertJsonPath('messages.1.content', $reply['content']);
        $this->assertEquals(8, DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
        $this->assertEquals(0, DB::table('scheduling.drafts')->count());
        $this->assertEquals(0, DB::table('scheduling.releases')->count());
    }

    public function test_paraphrased_guide_questions_use_gemini_across_semesters_without_private_context(): void
    {
        $card = ['id' => 'private-card', 'mode' => 'schedule', 'label' => 'IT 95', 'section' => 'BSIT 3A',
            'subject' => 'Private class title', 'parts' => [180]];
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => json_encode(['cards' => [$card]])]);

        $outbound = [];
        GuideAgent::fake(function ($prompt) use (&$outbound) {
            $outbound[] = json_decode((string) $prompt, true, flags: JSON_THROW_ON_ERROR);

            return 'Here is what the guide says.';
        })->preventStrayPrompts();

        $this->postJson($this->url, $this->input('Which card did I select?', 'private-card'))->assertOk()
            ->assertJsonPath('reply.metadata.source', 'local')->assertSee('Private class title');

        $this->postJson($this->url, $this->input('After I publish, what changes for guests? Private note: Example.', 'private-card'))->assertOk()
            ->assertJsonPath('reply.metadata.source', 'gemini')->assertSee('Conflict and publication rules');

        $otherChat = $this->base(self::OTHER).'/chats/'.Str::uuid();
        $this->postJson($this->base(self::OTHER).'/chats', ['id' => Str::afterLast($otherChat, '/')])->assertOk();
        foreach (['How do I start semester planning?' => 'Plan a timetable', 'How does proposal review work?' => 'Review a proposal',
            'Which attachments can Tuki read?' => 'Review scheduling files'] as $question => $heading) {
            $this->postJson($otherChat.'/messages', $this->input($question))->assertOk()
                ->assertJsonPath('reply.metadata.source', 'gemini')->assertSee($heading);
        }

        foreach (['Conflict and publication rules', 'Plan a timetable', 'Review a proposal', 'Review scheduling files'] as $i => $heading) {
            $this->assertSame(['guides'], array_keys($outbound[$i]));
            $this->assertSame([$heading], array_column($outbound[$i]['guides'], 'heading'));
        }
        $this->assertStringNotContainsStringIgnoringCase('private', json_encode($outbound[0], JSON_THROW_ON_ERROR));
        GuideAgent::assertPromptedTimes(4);
    }

    public function test_guide_requests_continue_past_the_former_hourly_pilot_cap(): void
    {
        GuideAgent::fake(fn () => 'Here is what the guide says.')->preventStrayPrompts();

        for ($i = 0; $i < 13; $i++) {
            $this->postJson($this->url, $this->input('What does Publish do?'))->assertOk()
                ->assertJsonPath('reply.metadata.source', 'gemini');
        }
        GuideAgent::assertPromptedTimes(13);
    }

    public function test_private_free_text_and_schedule_questions_stay_local(): void
    {
        GuideAgent::fake()->preventStrayPrompts();
        $this->postJson($this->url, $this->input('Publish the private roster of Professor Example'))->assertOk()->assertJsonPath('reply.metadata.source', 'local');
        $this->postJson($this->url, $this->input('Which card did I select?'))->assertOk()->assertJsonPath('reply.metadata.source', 'local');
        GuideAgent::assertNeverPrompted();
    }

    public function test_guide_questions_stay_local_when_the_api_key_is_missing(): void
    {
        config(['ai.providers.gemini.key' => null]);
        GuideAgent::fake()->preventStrayPrompts();

        $this->postJson($this->url, $this->input('What does Publish do?'))->assertOk()
            ->assertJsonPath('reply.metadata.source', 'local')->assertSee('Conflict and publication rules');
        GuideAgent::assertNeverPrompted();
    }

    public function test_the_scheduling_overview_is_useful_without_gemini(): void
    {
        config(['ai.providers.gemini.key' => null]);
        GuideAgent::fake()->preventStrayPrompts();
        $response = $this->postJson($this->url, $this->input('how does scheduling works?'))->assertOk()
            ->assertJsonPath('reply.metadata.source', 'local')->assertSee('How scheduling works');
        foreach (['semester', 'Editor Mode', 'class cards', 'place', 'private draft', 'Publish'] as $step) {
            $this->assertStringContainsString($step, $response->json('reply.content'));
        }
        GuideAgent::assertNeverPrompted();
    }

    public function test_the_scheduling_overview_shares_only_guide_content_with_gemini(): void
    {
        $card = ['id' => 'private-card', 'mode' => 'schedule', 'label' => 'IT 95', 'section' => 'BSIT 3A',
            'subject' => 'Confidential fixture title', 'parts' => [180]];
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => json_encode(['cards' => [$card]])]);
        $outbound = [];
        GuideAgent::fake(function ($prompt) use (&$outbound) {
            $outbound = json_decode((string) $prompt, true, flags: JSON_THROW_ON_ERROR);

            return 'Start by choosing the semester.';
        })->preventStrayPrompts();

        $this->postJson($this->url, $this->input('I’m new to scheduling. Where do I start? Confidential note.', 'private-card'))->assertOk()
            ->assertJsonPath('reply.metadata.source', 'gemini')->assertSee('How scheduling works');
        $this->assertSame(['guides'], array_keys($outbound));
        $this->assertSame(['How scheduling works'], array_column($outbound['guides'], 'heading'));
        $this->assertSame(['heading', 'excerpt'], array_keys($outbound['guides'][0]));
        $this->assertStringNotContainsStringIgnoringCase('confidential', json_encode($outbound, JSON_THROW_ON_ERROR));
        GuideAgent::assertPromptedTimes(1);
    }

    public function test_invalid_selection_leaves_no_turn_and_streamed_send_reopens_as_one_reply(): void
    {
        $this->postJson($this->url, $this->input('Who teaches this?', 'missing'))->assertNotFound();
        $this->getJson(Str::beforeLast($this->url, '/messages'))->assertJsonPath('chat.title', 'New chat')->assertJsonCount(0, 'messages');
        GuideAgent::fake(['Only the registrar publishes.'])->preventStrayPrompts();
        $input = $this->input('What does Publish do?');
        $response = $this->postJson($this->url, $input, ['Accept' => 'application/x-ndjson, application/json'])->assertOk();
        $frames = array_map(fn ($line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR), explode("\n", trim($response->streamedContent())));
        $deltas = implode('', array_column($frames, 'delta'));
        $this->assertSame('Only the registrar publishes.', $deltas);
        $reply = end($frames)['reply'];
        $this->assertStringStartsWith($deltas, $reply['content']);
        $this->assertSame($reply, $this->postJson($this->url, $input)->assertOk()->json('reply'));
        $this->getJson(Str::beforeLast($this->url, '/messages'))->assertJsonCount(2, 'messages');
    }

    public function test_chat_traffic_does_not_consume_the_sign_in_limit(): void
    {
        config(['tuki.gemini_model' => null]);
        for ($i = 0; $i < 8; $i++) {
            $this->postJson($this->url, $this->input('What does Publish do?'))->assertOk();
        }
        $this->postJson('/schedules/session', [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_transport_interruption_retains_one_turn_for_retry(): void
    {
        $attempt = 0;
        GuideAgent::fake(function () use (&$attempt) {
            if (++$attempt === 1) {
                throw new \RuntimeException('private transport detail');
            }

            return 'Reviewed.';
        });
        $input = $this->input('What does Publish do?');
        $this->postJson($this->url, $input)->assertServiceUnavailable()->assertDontSee('private transport detail');
        $this->postJson($this->url, $input)->assertOk();
        $this->getJson(Str::beforeLast($this->url, '/messages'))->assertJsonCount(2, 'messages');
    }

    public function test_recall_points_to_the_original_turn_and_uses_current_facts_after_compaction(): void
    {
        $card = ['id' => 'fixture-card', 'label' => 'IT 95', 'subject' => 'Private fixture title', 'section' => 'BSIT 3A',
            'mode' => 'schedule', 'instructor' => 'Private name', 'components' => ['subject' => 'it95'], 'parts' => [1]];
        DB::statement('create table scheduling.term_faculty (term_id text, active integer, name text)');
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => json_encode(['cards' => [$card]])]);
        GuideAgent::fake()->preventStrayPrompts();
        $this->postJson($this->url, $this->input('Which card did I select?', 'fixture-card'))->assertOk()->assertSee('Private fixture title');
        for ($i = 0; $i < 7; $i++) {
            $this->postJson($this->url, $this->input("private interlude $i"))->assertOk();
        }
        $this->postJson($this->url, $this->input('What about my last selection?'))->assertOk()
            ->assertJsonPath('reply.metadata.choiceTurn', 1)->assertJsonPath('reply.metadata.selection', 'fixture-card')->assertSee('Private fixture title');
        $this->postJson($this->url, $this->input('For BSIT 3A, who teaches IT 95?'))->assertOk()->assertSee('Private name')
            ->assertJsonPath('reply.metadata.selection', 'fixture-card');
        $this->postJson($this->url, $this->input('And that class?'))->assertOk()->assertJsonPath('reply.metadata.choiceTurn', 19);
        $this->postJson($this->url, $this->input('What time is IT 95 for BSIT 3B?', 'fixture-card'))->assertOk()
            ->assertSee('No matching card for IT 95 BSIT 3B')->assertJsonPath('reply.metadata.selection', null)
            ->assertDontSee('Private fixture title');
        GuideAgent::assertNeverPrompted();
    }
}
