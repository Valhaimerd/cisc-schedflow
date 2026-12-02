<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\Conversations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TukiHistoryTest extends TukiTestCase
{
    public function test_reopen_and_retry_is_private_ordered_and_term_bound(): void
    {
        $id = (string) Str::uuid();
        $url = $this->base().'/chats';
        $this->actor()->postJson($url, ['id' => $id])->assertOk();
        $this->postJson($url, ['id' => $id])->assertOk();
        $this->getJson($url)->assertJsonCount(1, 'chats');
        $history = app(Conversations::class);
        foreach (['Publish?', 'Selected room?'] as $text) {
            $request = (string) Str::uuid();
            $history->begin(self::OWNER, self::TERM, $id, $request, $text, []);
            $reply = $history->finish(self::OWNER, self::TERM, $id, $request, 'A grounded reply', []);
            $this->assertSame($reply, $history->begin(self::OWNER, self::TERM, $id, $request, $text, [])['reply']);
        }
        $this->actor()->getJson("$url/$id")->assertJsonCount(4, 'messages')->assertJsonPath('messages.2.content', 'Selected room?')
            ->assertJsonPath('messages.3.ordinal', 4);
        $this->getJson($this->base(self::OTHER)."/chats/$id")->assertNotFound();
        $this->actor((string) Str::uuid())->getJson($url)->assertJsonCount(0, 'chats');
        $this->getJson("$url/$id")->assertNotFound();
        $this->postJson($url, ['id' => $id])->assertNotFound();
        $this->actor(expiry: -1)->getJson("$url/$id")->assertUnauthorized();
        $this->flushSession();
        $this->getJson("$url/$id")->assertUnauthorized();
        $this->withSession(['schedule_faculty' => ['id' => self::OWNER]])->getJson("$url/$id")->assertUnauthorized();
        $this->assertSame(0, DB::table('scheduling.drafts')->count());
        $this->assertSame(0, DB::table('scheduling.releases')->count());
        $this->assertEquals(8, DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
    }
}
