<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\GuideAgent;
use PHPUnit\Framework\Attributes\DataProvider;

class TukiLanguageHoldoutTest extends TukiLanguageTestCase
{
    public static function messages(): iterable
    {
        $cases = json_decode(file_get_contents(__DIR__.'/../../Fixtures/TukiLanguage/holdout.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($cases as $case) {
            foreach ($case['utterances'] as $language => $text) {
                yield $case['id'].'.'.$language => [$case, $language, $text];
            }
        }
    }

    #[DataProvider('messages')]
    public function test_unseen_wording_through_the_registrar_chat(array $case, string $language, string $text): void
    {
        $before = $this->scheduleDigest();
        $chat = $this->newChat();
        $reply = $this->languageSend($chat, $text, $case['context']['selection']);
        $result = $reply['metadata']['interpretation'] ?? null;
        $this->assertIsArray($result);
        $this->assertSame($language, $result['language']);
        $this->assertSame($before, $this->scheduleDigest());
        $this->getJson($this->base().'/chats/'.$chat)->assertOk()->assertJsonPath('messages.0.content', $text);
        $this->assertNotSame('', $reply['content']);
        $expected = $case['expected'];
        if ($expected['clarify']) {
            $this->assertSame('clarify', $result['status']);
            $this->assertNull($result['arguments']['bookingId'] ?? null);
            $this->assertStringContainsString('IT 95', $reply['content']);
        } else {
            $this->assertSame($expected['intent'], $result['intent']);
            $this->assertSame('simulated', $result['status']);
            if (! empty($expected['fields']['prohibitMove'])) {
                $this->assertTrue($result['prohibitMove']);
                $this->assertSame('slot_checked', $result['reason']);
            }
            $args = $result['arguments'];
            $this->assertSame($expected['target'], $args['bookingId']);
            foreach (['day', 'start', 'date', 'roomId'] as $field) {
                if (array_key_exists($field, $expected['fields'])) {
                    $this->assertEquals($expected['fields'][$field], $args[$field] ?? null, $field);
                }
            }
        }
        GuideAgent::assertNeverPrompted();
    }
}
