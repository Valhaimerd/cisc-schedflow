create table scheduling.tuki_proposals (
    generation bigint generated always as identity primary key,
    id uuid not null unique,
    owner_id uuid not null,
    term_id uuid not null references scheduling.terms(id),
    chat_id uuid not null references scheduling.tuki_chats(id),
    stage_request uuid not null,
    request_hash text not null,
    base_revision integer not null check (base_revision >= 0),
    version integer not null default 1 check (version > 0),
    baseline jsonb not null,
    initial jsonb not null,
    candidate jsonb not null,
    command jsonb not null,
    stage_receipt jsonb not null,
    adjustments jsonb not null default '[]',
    status text not null default 'pending' check (status in ('pending', 'approved', 'declined')),
    created_at timestamptz not null default now(),
    decision_request uuid,
    decision_receipt jsonb,
    decision_version integer,
    decided_at timestamptz,
    unique (owner_id, stage_request),
    check ((status = 'pending' and decision_request is null and decision_receipt is null and decision_version is null and decided_at is null)
        or (status <> 'pending' and decision_request is not null and decision_receipt is not null and decision_version is not null and decided_at is not null))
);

create unique index tuki_one_pending_proposal on scheduling.tuki_proposals(owner_id) where status = 'pending';
create index tuki_proposal_history on scheduling.tuki_proposals(owner_id, term_id, generation desc);
create index tuki_proposal_generation on scheduling.tuki_proposals(owner_id, generation desc);

alter table scheduling.tuki_proposals enable row level security;
revoke all on scheduling.tuki_proposals from public, anon, authenticated;
revoke all on sequence scheduling.tuki_proposals_generation_seq from public, anon, authenticated;
