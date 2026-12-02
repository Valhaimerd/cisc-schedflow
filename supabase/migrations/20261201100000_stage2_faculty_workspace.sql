alter table scheduling.terms add column faculty_planning_open boolean not null default false;
alter table scheduling.releases add column faculty_meetings jsonb not null default '{}'::jsonb
  check (jsonb_typeof(faculty_meetings) = 'object');

create table scheduling.faculty_accounts (
  auth_id uuid primary key references auth.users (id) on delete cascade,
  email text not null unique check (email = lower(email)),
  faculty_id text not null unique
);

create table scheduling.faculty_preferences (
  term_id uuid not null,
  faculty_id text not null,
  min_subjects smallint not null check (min_subjects between 3 and 12),
  max_subjects smallint not null check (max_subjects between min_subjects and 12),
  min_units smallint not null check (min_units between 6 and 24),
  max_units smallint not null check (max_units between min_units and 24),
  choices jsonb not null check (jsonb_typeof(choices) = 'object'),
  revision integer not null check (revision > 0),
  updated_by uuid not null,
  updated_at timestamptz not null default now(),
  primary key (term_id, faculty_id),
  foreign key (term_id, faculty_id) references scheduling.term_faculty (term_id, id)
);

create table scheduling.faculty_assessment_requests (
  id uuid primary key,
  term_id uuid not null,
  faculty_id text not null,
  source_card_id text not null,
  section_id text not null,
  subject_id text not null,
  section text not null,
  subject text not null,
  assessment_type text not null check (assessment_type in ('Exam', 'Practical', 'Quiz', 'Removal exam')),
  room_type text not null check (room_type in ('lecture', 'lab')),
  assessment_card_id text,
  revision integer not null default 1 check (revision > 0),
  withdrawn_at timestamptz,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now(),
  created_by uuid not null,
  reviewed_by uuid,
  foreign key (term_id, faculty_id) references scheduling.term_faculty (term_id, id)
);

create index faculty_requests_roster on scheduling.faculty_assessment_requests (term_id, faculty_id);
create unique index faculty_requests_active on scheduling.faculty_assessment_requests
  (term_id, faculty_id, section_id, subject_id, assessment_type) where withdrawn_at is null;
create unique index faculty_requests_assessment on scheduling.faculty_assessment_requests
  (term_id, assessment_card_id) where assessment_card_id is not null;

alter table scheduling.faculty_accounts enable row level security;
alter table scheduling.faculty_preferences enable row level security;
alter table scheduling.faculty_assessment_requests enable row level security;
revoke all on scheduling.faculty_accounts, scheduling.faculty_preferences, scheduling.faculty_assessment_requests
  from public, anon, authenticated;
