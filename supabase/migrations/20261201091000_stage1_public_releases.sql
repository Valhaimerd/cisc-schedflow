create table scheduling.releases (
  id uuid primary key default gen_random_uuid(),
  term_id uuid not null references scheduling.terms (id),
  working_revision integer not null check (working_revision >= 0),
  published_at timestamptz not null default now(),
  entries jsonb not null check (jsonb_typeof(entries) = 'array'),
  unique (term_id, working_revision)
);

create index releases_term_published_idx on scheduling.releases (term_id, published_at desc, id desc);
