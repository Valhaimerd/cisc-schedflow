create table scheduling.transfer_batches (
    id uuid primary key,
    term_id uuid not null references scheduling.terms (id),
    actor_id uuid not null,
    session_hash text not null,
    expected_revision integer not null check (expected_revision >= 0),
    source_hash text not null,
    created_at timestamptz not null default now(),
    expires_at timestamptz not null,
    review jsonb,
    selection_hash text,
    result jsonb,
    check ((review is not null and selection_hash is null and result is null)
        or (review is null and selection_hash is not null and result is not null))
);

create index transfer_batches_expiration on scheduling.transfer_batches (expires_at) where review is not null;
create index transfer_batches_term on scheduling.transfer_batches (term_id, created_at);
alter table scheduling.transfer_batches enable row level security;
revoke all on scheduling.transfer_batches from public, anon, authenticated;
