-- Shared Laravel sessions and cache for stateless application replicas.
create table scheduling.web_sessions (
    id varchar(255) primary key,
    user_id bigint,
    ip_address varchar(45),
    user_agent text,
    payload text not null,
    last_activity integer not null
);
create index web_sessions_user_id on scheduling.web_sessions (user_id);
create index web_sessions_last_activity on scheduling.web_sessions (last_activity);

create table scheduling.web_cache (
    key varchar(255) primary key,
    value text not null,
    expiration bigint not null
);
create index web_cache_expiration on scheduling.web_cache (expiration);

create table scheduling.web_cache_locks (
    key varchar(255) primary key,
    owner varchar(255) not null,
    expiration bigint not null
);
create index web_cache_locks_expiration on scheduling.web_cache_locks (expiration);

alter table scheduling.web_sessions enable row level security;
alter table scheduling.web_cache enable row level security;
alter table scheduling.web_cache_locks enable row level security;

revoke all on scheduling.web_sessions, scheduling.web_cache, scheduling.web_cache_locks
    from public, anon, authenticated;
