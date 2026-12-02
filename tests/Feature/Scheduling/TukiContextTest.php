<?php

namespace Tests\Feature\Scheduling;

use Illuminate\Support\Facades\DB;

class TukiContextTest extends TukiTestCase
{
    public function test_opt_in_session_and_expiry(): void
    {
        $url = $this->base().'/context';
        $this->getJson($url)->assertUnauthorized();
        $this->withSession(['schedule_faculty' => ['id' => self::OWNER]])->getJson($url)->assertUnauthorized();
        $this->actor(expiry: -1)->getJson($url)->assertUnauthorized();
        config(['tuki.enabled' => false]);
        $this->actor()->getJson($url)->assertNotFound();
        config(['tuki.enabled' => true, 'scheduling.enabled' => false]);
        $this->getJson($url)->assertNotFound();
    }

    public function test_context_reads_only_the_selected_term_and_view_without_provisioning(): void
    {
        DB::table('scheduling.drafts')->insert(['term_id' => self::OTHER, 'state' => json_encode(['cards' => [['id' => 'foreign', 'mode' => 'schedule', 'subject' => 'IT 95']]])]);
        $this->actor()->getJson($this->base().'/context')->assertOk()->assertJsonPath('revision', 8)->assertJsonPath('termId', self::TERM);
        $this->getJson($this->base().'/context?selection=foreign')->assertNotFound();
        $this->getJson($this->base(self::OTHER).'/context?selection=foreign')->assertOk()->assertJsonPath('selection.id', 'foreign');
        $this->getJson($this->base(self::OTHER).'/context?view=published&selection=foreign')->assertNotFound();
        $this->assertSame(1, DB::table('scheduling.drafts')->count());
        $this->assertSame(0, DB::table('scheduling.releases')->count());
        $this->assertEquals([8, 8], DB::table('scheduling.terms')->pluck('revision')->all());
    }
}
