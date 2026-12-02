-- Run against an isolated migrated PostgreSQL database through psql with ON_ERROR_STOP.
begin;
do $$
declare
  tbl regclass;
  term_key uuid;
  batch_key uuid := gen_random_uuid();
begin
  foreach tbl in array array[
    'scheduling.transfer_batches'::regclass, 'scheduling.transfer_sources'::regclass,
    'scheduling.web_sessions'::regclass, 'scheduling.web_cache'::regclass,
    'scheduling.web_cache_locks'::regclass
  ] loop
    if not (select relrowsecurity from pg_class where oid = tbl)
       or has_table_privilege('anon', tbl, 'SELECT,INSERT,UPDATE,DELETE')
       or has_table_privilege('authenticated', tbl, 'SELECT,INSERT,UPDATE,DELETE') then
      raise exception 'Unexpected browser access or missing RLS for %', tbl;
    end if;
  end loop;

  insert into scheduling.terms (academic_year_start, semester, starts_on, ends_on, early_close_on)
    values (9000, 1, '9000-08-01', '9000-12-31', '9000-12-01') returning id into term_key;
  insert into scheduling.transfer_batches
    (id, term_id, actor_id, session_hash, expected_revision, source_hash, expires_at, review)
    values (batch_key, term_key, gen_random_uuid(), 'fixture', 0, 'fixture', now() + interval '30 minutes', '{}');
  begin
    update scheduling.transfer_batches set result = '{}' where id = batch_key;
    raise exception 'A receipt retained its pending content';
  exception when check_violation then null;
  end;
  update scheduling.transfer_batches set review = null, selection_hash = 'fixture', result = '{"applied":1}'
    where id = batch_key;
  insert into scheduling.transfer_sources (term_id, issuer, dataset, venue, version, members, batch_id)
    values (term_key, 'Fixture', 'class_placements', 'fixture-room', '1', '{}', batch_key);
  begin
    insert into scheduling.transfer_sources select * from scheduling.transfer_sources where term_id = term_key;
    raise exception 'A second source snapshot reused the same scope';
  exception when unique_violation then null;
  end;
end $$;
rollback;
