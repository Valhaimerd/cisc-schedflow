-- Run with psql -v ON_ERROR_STOP=1. For the upgrade check, run with
-- -v prepare_upgrade=1 before the cleanup migration and -v check_upgrade=1 after.
\if :{?prepare_upgrade}
insert into auth.users (id, email, email_confirmed_at)
values ('00000000-0000-4000-8000-000000000001', 'fixture@example.invalid', now());

insert into public.staff_members (user_id)
values ('00000000-0000-4000-8000-000000000001');

insert into public.account_roles (user_id, role)
select '00000000-0000-4000-8000-000000000001', unnest(array['administrator', 'registrar', 'instructor']);

insert into public.bookings (id, room_id, title, instructor_name, starts_at, ends_at, class_size, published,
  created_by, kind)
values ('00000000-0000-4000-8000-000000000002', 'g1', 'Retained activity', 'Department activity',
  '2026-11-27 08:00+08', '2026-11-27 09:00+08', 10, true, '00000000-0000-4000-8000-000000000001', 'activity');

update public.rooms set capacity = 24 where id = 'g5';
insert into public.rooms values ('fixture-room', 'Other room', 30, 0);

update public.subject_components set title = 'Department revision'
where curriculum_id = 'bsit-provisional-2026' and code = (
  select min(code) from public.subject_components where curriculum_id = 'bsit-provisional-2026'
);

create table public.map_fixture_unrelated (id integer primary key);
insert into public.map_fixture_unrelated values (1);
grant select on public.map_fixture_unrelated to anon, authenticated;

\else
do $$
declare
  browser_role name;
  retired_table text;
begin
  foreach retired_table in array array[
    'staff_members', 'account_roles', 'rooms', 'instructors', 'bookings', 'sms_notifications',
    'curricula', 'subject_components', 'academic_terms', 'class_sections', 'subject_offerings'
  ] loop
    if not (select relrowsecurity from pg_class where oid = ('public.' || retired_table)::regclass)
      or exists (select 1 from pg_policies where schemaname = 'public' and tablename = retired_table) then
      raise exception 'RLS state is incorrect for %', retired_table;
    end if;
    foreach browser_role in array array['anon'::name, 'authenticated'::name] loop
      if has_table_privilege(browser_role, 'public.' || retired_table,
        'SELECT, INSERT, UPDATE, DELETE, TRUNCATE, REFERENCES, TRIGGER') then
        raise exception 'Retired table % still grants access to %', retired_table, browser_role;
      end if;
    end loop;
  end loop;

  if to_regclass('public.published_schedule') is not null
    or to_regclass('public.assignable_instructors') is not null
    or exists (
      select 1 from pg_proc p
      where p.pronamespace = 'public'::regnamespace and p.proname in (
        'save_class_booking', 'provision_instructor', 'has_role', 'account_mfa_verified',
        'account_sms_status', 'start_account_sms', 'account_sms_delivery', 'verify_account_sms', 'disable_account_sms'
      )
    ) then
    raise exception 'A retired view or RPC still exists';
  end if;

  if exists (select 1 from public.account_roles) or exists (select 1 from public.staff_members) then
    raise exception 'A retired app-role assignment remains';
  end if;
end
$$;

-- Exercise a real select as each browser role, including a JWT for the former staff user.
begin;
set local role anon;
do $$
begin
  perform 1 from public.bookings;
  raise exception 'Anonymous scheduling read succeeded';
exception when insufficient_privilege then null;
end
$$;
set local role authenticated;
set local request.jwt.claims = '{"sub":"00000000-0000-4000-8000-000000000001","role":"authenticated"}';
do $$
begin
  perform 1 from public.bookings;
  raise exception 'Former scheduler read succeeded';
exception when insufficient_privilege then null;
end
$$;
rollback;

\if :{?check_upgrade}
do $$
begin
  if (select array_agg(id order by id) from public.rooms)
      is distinct from array['fixture-room', 'g1', 'g5']::text[]
    or not exists (select 1 from public.rooms where id = 'g5' and capacity = 24)
    or not exists (select 1 from public.bookings where title = 'Retained activity' and room_id = 'g1' and published)
    or not exists (select 1 from auth.users where email = 'fixture@example.invalid')
    or not exists (select 1 from public.subject_components where title = 'Department revision')
    or not has_table_privilege('anon', 'public.map_fixture_unrelated', 'SELECT')
    or not exists (select 1 from public.map_fixture_unrelated where id = 1) then
    raise exception 'Historical or unrelated data was not preserved';
  end if;

  begin
    delete from public.rooms where id = 'g1';
    raise exception 'The retained booking lost its room foreign key';
  exception when foreign_key_violation then null;
  end;

  begin
    insert into public.bookings (room_id, title, instructor_name, starts_at, ends_at, class_size, published,
      created_by, kind)
    values ('g1', 'Overlapping activity', 'Department activity', '2026-11-27 08:30+08', '2026-11-27 09:30+08',
      10, true, '00000000-0000-4000-8000-000000000001', 'activity');
    raise exception 'The retained booking lost its overlap constraint';
  exception when exclusion_violation then null;
  end;
end
$$;
\else
do $$
begin
  if exists (select 1 from public.rooms) or exists (select 1 from public.curricula)
    or exists (select 1 from public.subject_components) then
    raise exception 'Fresh replay retained obsolete seed data';
  end if;
end
$$;
\endif
\endif
