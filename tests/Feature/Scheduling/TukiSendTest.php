<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\PilotAgent;
use Illuminate\Support\Facades\DB;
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
        config(['tuki.pilot_term' => self::TERM, 'tuki.gemini_model' => 'fixture-model', 'ai.providers.gemini.key' => 'fake-only']);
        $this->url = $this->base().'/chats/'.($id = (string) Str::uuid()).'/messages';
        $this->actor()->postJson($this->base().'/chats', ['id' => $id])->assertOk();
    }

    private function input(string $text, ?string $selection = null): array
    {
        return ['text' => $text, 'requestId' => (string) Str::uuid(), 'view' => 'draft', 'selection' => $selection];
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

    public function test_provider_usage_citation_replay_budget_and_read_without_provisioning(): void
    {
        config(['tuki.requests_per_hour' => 1]);
        PilotAgent::fake([new TextResponse('The registrar approves the release.', new TextUsage(101, 12), new Meta('gemini', 'fixture-model'))])->preventStrayPrompts();
        $input = $this->input('What does Publish do?');
        $reply = $this->postJson($this->url, $input)->assertOk()->assertJsonPath('reply.metadata.usage.inputTokens', 101)
            ->assertJsonPath('reply.metadata.usage.outputTokens', 12)->assertJsonPath('reply.metadata.usage.remainingQuota', null)->json('reply');
        $this->assertStringContainsString('Conflict and publication rules', $reply['metadata']['citations'][0]);
        $this->assertSame($reply, $this->postJson($this->url, $input)->assertOk()->json('reply'));
        $this->postJson($this->url, array_replace($input, ['text' => 'Different request']))->assertConflict();
        $this->postJson($this->url, $this->input('What does Publish do?'))->assertTooManyRequests();
        PilotAgent::assertPromptedTimes(1);
        $detail = $this->getJson(Str::beforeLast($this->url, '/messages'))->assertOk();
        $detail->assertJsonPath('messages.1.content', $reply['content']);
        $this->assertEquals(8, DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
        $this->assertEquals(0, DB::table('scheduling.drafts')->count());
        $this->assertEquals(0, DB::table('scheduling.releases')->count());
    }

    public function test_private_free_text_and_real_workspaces_stay_local(): void
    {
        PilotAgent::fake()->preventStrayPrompts();
        $this->postJson($this->url, $this->input('Publish the private roster of Professor Example'))->assertOk()->assertJsonPath('reply.metadata.source', 'local');
        config(['tuki.pilot_term' => self::OTHER]);
        $this->postJson($this->url, $this->input('What does Publish do?'))->assertOk()->assertJsonPath('reply.metadata.source', 'local');
        PilotAgent::assertNeverPrompted();
    }

    public function test_invalid_selection_leaves_no_turn_and_streamed_send_reopens_as_one_reply(): void
    {
        $this->postJson($this->url, $this->input('Who teaches this?', 'missing'))->assertNotFound();
        $this->getJson(Str::beforeLast($this->url, '/messages'))->assertJsonPath('chat.title', 'New chat')->assertJsonCount(0, 'messages');
        PilotAgent::fake(['Only the registrar publishes.'])->preventStrayPrompts();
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
        config(['tuki.pilot_term' => null]);
        for ($i = 0; $i < 8; $i++) {
            $this->postJson($this->url, $this->input('What does Publish do?'))->assertOk();
        }
        $this->postJson('/schedules/session', [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_transport_interruption_retains_one_turn_for_retry(): void
    {
        $attempt = 0;
        PilotAgent::fake(function () use (&$attempt) {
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
        $outbound = [];
        PilotAgent::fake(function ($prompt) use (&$outbound) {
            $outbound[] = (string) $prompt;

            return 'The selection is IT 95.';
        });
        $this->postJson($this->url, $this->input('Which card did I select?', 'fixture-card'))->assertOk()->assertSee('Private fixture title');
        for ($i = 0; $i < 7; $i++) {
            $this->postJson($this->url, $this->input("private interlude $i"))->assertOk();
        }
        $this->postJson($this->url, $this->input('What about my last selection?'))->assertOk()
            ->assertJsonPath('reply.metadata.choiceTurn', 1)->assertJsonPath('reply.metadata.selection', 'fixture-card')->assertSee('Private fixture title');
        $this->assertCount(2, $outbound);
        $this->assertStringNotContainsStringIgnoringCase('private', implode(' ', $outbound));
        $this->assertStringNotContainsString('fixture-card', implode(' ', $outbound));
        $this->postJson($this->url, $this->input('For BSIT 3A, who teaches IT 95?'))->assertOk()->assertSee('Private name')
            ->assertJsonPath('reply.metadata.selection', 'fixture-card');
        $this->postJson($this->url, $this->input('And that class?'))->assertOk()->assertJsonPath('reply.metadata.choiceTurn', 19);
        $this->postJson($this->url, $this->input('What time is IT 95 for BSIT 3B?', 'fixture-card'))->assertOk()
            ->assertSee('No matching card for IT 95 BSIT 3B')->assertJsonPath('reply.metadata.selection', null)
            ->assertDontSee('Private fixture title');
    }
}
