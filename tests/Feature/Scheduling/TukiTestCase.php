<?php

namespace Tests\Feature\Scheduling;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class TukiTestCase extends TestCase
{
    protected const TERM = '10000000-0000-4000-8000-000000000001';

    protected const OTHER = '10000000-0000-4000-8000-000000000002';

    protected const OWNER = '20000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        config(['scheduling.enabled' => true, 'tuki.enabled' => true, 'scheduling.registrar_id' => null]);
        DB::statement("attach database ':memory:' as scheduling");
        DB::statement('create table scheduling.terms (id text primary key, academic_year_start integer, semester integer, revision integer, calendar_confirmed integer default 1)');
        DB::statement('create table scheduling.drafts (term_id text primary key, state text)');
        DB::statement('create table scheduling.releases (id text primary key, term_id text, working_revision integer, entries text, draft_checkpoint text)');
        foreach ([self::TERM, self::OTHER] as $i => $id) {
            DB::table('scheduling.terms')->insert(['id' => $id, 'academic_year_start' => 2026, 'semester' => $i + 1, 'revision' => 8]);
        }
        DB::statement('create table scheduling.tuki_chats (id text primary key, owner_id text, term_id text, title text, updated_at text)');
        DB::statement('create table scheduling.tuki_messages (chat_id text, ordinal integer, request_id text, role text, content text, metadata text, created_at text, primary key(chat_id, ordinal), unique(chat_id,request_id,role))');
        DB::statement('create table scheduling.tuki_attachments (id text primary key, owner_id text, term_id text,
            chat_id text, name text, media_type text, byte_size integer, fingerprint text,
            expires_at text, created_at text, sent_request text, storage_backend text default \'local\')');
    }

    protected function actor(string $owner = self::OWNER, int $expiry = 300): static
    {
        return $this->withSession(['schedule_registrar' => ['id' => $owner, 'email' => config('scheduling.registrar_email'), 'expires' => time() + $expiry]]);
    }

    protected function installIntakeFixture(): void
    {
        DB::statement("create table scheduling.tuki_proposals (generation integer primary key autoincrement, id text unique,
            owner_id text, term_id text, chat_id text, stage_request text, request_hash text, base_revision integer,
            version integer default 1, baseline text, initial text, candidate text, command text, stage_receipt text,
            adjustments text default '[]', status text default 'pending', created_at text,
            decision_request text, decision_receipt text, decision_version integer, decided_at text,
            unique(owner_id,stage_request))");
        DB::statement('create table scheduling.tuki_intake_jobs (id text primary key, owner_id text, term_id text,
            chat_id text, request_id text, file_ids text, planning_request text, source_revision integer, proposal_generation integer,
            pending_id text, pending_version integer, status text default \'queued\', completed integer default 0,
            attempts integer default 0, lease_token text, lease_until text, result text, failure text,
            expires_at text, created_at text, updated_at text, storage_backend text default \'local\', unique(chat_id,request_id))');
    }

    protected function base(string $term = self::TERM): string
    {
        return "/schedules/terms/$term/tuki";
    }
}
