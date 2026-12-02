create table scheduling.tuki_chats (
    id uuid primary key,
    owner_id uuid not null,
    term_id uuid not null references scheduling.terms(id),
    title text not null,
    updated_at timestamptz not null default now()
);
create index tuki_chat_history on scheduling.tuki_chats(owner_id, term_id, updated_at desc, id);

create table scheduling.tuki_messages (
    chat_id uuid not null references scheduling.tuki_chats(id) on delete cascade,
    ordinal integer not null check (ordinal > 0),
    request_id uuid not null,
    role text not null check (role in ('user', 'assistant')),
    content text not null,
    metadata jsonb not null default '{}',
    created_at timestamptz not null default now(),
    primary key (chat_id, ordinal),
    unique (chat_id, request_id, role)
);
alter table scheduling.tuki_chats enable row level security;
alter table scheduling.tuki_messages enable row level security;
revoke all on scheduling.tuki_chats, scheduling.tuki_messages from public, anon, authenticated;
