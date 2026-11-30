create table scheduling.drafts (
  term_id uuid primary key references scheduling.terms (id),
  state jsonb not null check (jsonb_typeof(state) = 'object'),
  updated_by uuid,
  updated_at timestamptz not null default now()
);

create table scheduling.term_faculty (
  term_id uuid not null references scheduling.terms (id),
  id text not null,
  name text not null check (btrim(name) <> ''),
  cisc boolean not null default false,
  active boolean not null default true,
  primary key (term_id, id)
);

create unique index term_faculty_name_idx on scheduling.term_faculty (term_id, lower(name));

create table scheduling.subject_revisions (
  subject_id text not null,
  effective_order integer not null,
  definition jsonb,
  primary key (subject_id, effective_order)
);
