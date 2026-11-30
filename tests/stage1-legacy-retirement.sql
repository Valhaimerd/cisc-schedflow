-- Run on an isolated database using psql -X -v ON_ERROR_STOP=1.
\if :{?seed_import}
-- The existing map-baseline upgrade fixture supplies the Auth user and booking.
insert into public.schedule_imports (id, actor, batch_key, filename, row_count)
values ('00000000-0000-4000-8000-000000000003', '00000000-0000-4000-8000-000000000001',
  repeat('0', 64), 'fixture.csv', 1);

insert into public.schedule_import_rows (batch_id, source_row, booking_id, fingerprint)
values ('00000000-0000-4000-8000-000000000003', 1, '00000000-0000-4000-8000-000000000002', 'fixture');

\elif :{?check_csv_closed}
do $$
begin
  if to_regprocedure('public.import_schedule_csv(text,text,jsonb)') is not null or exists (
    select 1 from pg_policies where schemaname = 'public'
      and tablename in ('schedule_imports', 'schedule_import_rows')
  ) then
    raise exception 'The legacy CSV importer remains accessible';
  end if;

  if exists (
    select 1 from unnest(array['anon', 'authenticated']) as roles(role_name)
    cross join unnest(array['public.schedule_imports', 'public.schedule_import_rows']) as tables(table_name)
    where has_table_privilege(role_name, table_name, 'SELECT, INSERT, UPDATE, DELETE, TRUNCATE, REFERENCES, TRIGGER')
  ) then
    raise exception 'A browser role retains CSV table privileges';
  end if;
end
$$;

\if :{?expect_import_row}
do $$
begin
  if not exists (
    select 1 from public.schedule_import_rows i join public.bookings b on b.id = i.booking_id
    where i.fingerprint = 'fixture' and b.published
  ) then
    raise exception 'Closing the CSV importer removed its historical booking link';
  end if;
end
$$;
\endif

\elif :{?record_preserved}
create table public.stage1_retirement_sentinel as
select array(select id from auth.users order by id) as auth_ids;
grant select on public.stage1_retirement_sentinel to authenticated;

\else
do $$
declare
  relation_name text;
begin
  foreach relation_name in array array[
    'public.staff_members', 'public.account_roles', 'public.rooms', 'public.instructors',
    'public.bookings', 'public.sms_notifications', 'public.curricula', 'public.subject_components',
    'public.academic_terms', 'public.class_sections', 'public.subject_offerings', 'public.schedule_imports',
    'public.schedule_import_rows', 'public.published_schedule', 'public.assignable_instructors',
    'private.account_sms_config', 'private.account_sms_settings',
    'private.account_sms_challenges', 'private.account_sms_sessions'
  ] loop
    if to_regclass(relation_name) is not null then
      raise exception 'Legacy relation % survived Stage 1 retirement', relation_name;
    end if;
  end loop;

  if exists (
    select 1 from pg_proc p join pg_namespace n on n.oid = p.pronamespace
    where (n.nspname = 'public' and p.proname in (
      'import_schedule_csv', 'queue_schedule_notice', 'save_class_booking', 'provision_instructor',
      'has_role', 'account_mfa_verified', 'account_sms_status', 'start_account_sms',
      'account_sms_delivery', 'verify_account_sms', 'disable_account_sms', 'validate_room_booking',
      'validate_academic_booking', 'validate_component_parent', 'instructor_eligible'
    )) or (n.nspname = 'private' and p.proname = 'check_sms_server')
  ) then
    raise exception 'A retired scheduler routine remains';
  end if;

  if not exists (
    select 1 from public.stage1_retirement_sentinel
    where auth_ids = array(select id from auth.users order by id)
  ) or not has_table_privilege('authenticated', 'public.stage1_retirement_sentinel', 'SELECT')
    or to_regnamespace('private') is null
    or not exists (select 1 from pg_extension where extname = 'btree_gist') then
    raise exception 'Stage 1 retirement changed Auth data, an unrelated object, or the shared schema and extension';
  end if;
end
$$;
\endif
