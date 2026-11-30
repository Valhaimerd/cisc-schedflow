create schema scheduling;
revoke all on schema scheduling from public, anon, authenticated;

create table scheduling.terms (
  id uuid primary key default gen_random_uuid(),
  academic_year_start smallint not null check (academic_year_start between 2000 and 9998),
  semester smallint not null check (semester between 1 and 3),
  starts_on date not null,
  ends_on date not null check (ends_on >= starts_on),
  early_close_on date not null check (early_close_on between starts_on and ends_on),
  calendar_confirmed boolean not null default false,
  finalized_at timestamptz,
  revision integer not null default 0 check (revision >= 0),
  unique (academic_year_start, semester),
  exclude using gist (daterange(starts_on, ends_on, '[]') with &&) where (calendar_confirmed)
);

create table scheduling.term_non_teaching_dates (
  term_id uuid not null references scheduling.terms (id),
  date date not null,
  primary key (term_id, date)
);
