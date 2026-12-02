create table scheduling.tuki_intake_jobs (
    id uuid primary key,
    owner_id uuid not null,
    term_id uuid not null references scheduling.terms(id),
    chat_id uuid not null references scheduling.tuki_chats(id) on delete cascade,
    request_id uuid not null,
    file_ids jsonb not null check (jsonb_typeof(file_ids) = 'array' and jsonb_array_length(file_ids) between 1 and 4),
    source_revision integer not null check (source_revision >= 0),
    proposal_generation bigint not null check (proposal_generation >= 0),
    pending_id uuid,
    pending_version integer check (pending_version > 0),
    status text not null default 'queued' check (status in ('queued', 'running', 'ready', 'failed', 'stale')),
    completed integer not null default 0 check (completed between 0 and 4),
    attempts integer not null default 0 check (attempts between 0 and 3),
    lease_token uuid,
    lease_until timestamptz,
    result jsonb,
    failure text,
    expires_at timestamptz not null,
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    unique (chat_id, request_id),
    check ((pending_id is null) = (pending_version is null)),
    check ((status = 'running') = (lease_token is not null and lease_until is not null)),
    check ((status = 'ready') = (result is not null))
);

create index tuki_intake_ready_queue on scheduling.tuki_intake_jobs(created_at, id) where status in ('queued', 'running');
create index tuki_intake_expiry on scheduling.tuki_intake_jobs(expires_at, id);

alter table scheduling.tuki_intake_jobs enable row level security;
revoke all on scheduling.tuki_intake_jobs from public, anon, authenticated;
