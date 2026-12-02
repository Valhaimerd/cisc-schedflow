create table scheduling.tuki_attachments (
    id uuid primary key,
    owner_id uuid not null,
    term_id uuid not null references scheduling.terms(id),
    chat_id uuid not null references scheduling.tuki_chats(id) on delete restrict,
    name text not null,
    media_type text not null check (media_type in ('application/pdf', 'text/plain', 'text/csv')),
    byte_size integer not null check (byte_size between 1 and 8388608),
    fingerprint text not null check (length(fingerprint) = 64),
    sent_request uuid,
    expires_at timestamptz not null,
    created_at timestamptz not null default now()
);
create index tuki_staged_attachments on scheduling.tuki_attachments(chat_id, created_at) where sent_request is null;
create index tuki_attachment_expiry on scheduling.tuki_attachments(expires_at, id);
alter table scheduling.tuki_attachments enable row level security;
revoke all on scheduling.tuki_attachments from public, anon, authenticated;
