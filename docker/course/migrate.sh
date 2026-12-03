#!/bin/sh
# This script runs only inside the isolated course stack, with its own network and database.
set -eu
export PGHOST=db PGDATABASE=schedflow_course PGUSER=postgres
PGPASSWORD=$(cat /admin/password)
COURSE_DB_PASSWORD=$(cat /app-secrets/password)
export PGPASSWORD COURSE_DB_PASSWORD
{
cat <<'SQL'
\set ON_ERROR_STOP on
\getenv role_password COURSE_DB_PASSWORD
select pg_advisory_lock(851205);
select 'create role anon' where not exists (select 1 from pg_roles where rolname='anon') \gexec
select 'create role authenticated' where not exists (select 1 from pg_roles where rolname='authenticated') \gexec
select format('create role schedflow_app login password %L', :'role_password')
where not exists (select 1 from pg_roles where rolname='schedflow_app') \gexec
create schema if not exists auth;
create table if not exists auth.users(id uuid primary key);
create schema if not exists course_admin;
create table if not exists course_admin.migrations(file text primary key, digest text not null);
grant create on database schedflow_course to schedflow_app;
grant usage on schema auth to schedflow_app;
grant references on auth.users to schedflow_app;
SQL
for file in /migrations/*.sql; do
    filename=$(basename "$file")
    case "${filename#*_}" in
        stage[1-4]_*|tuki_*) ;;
        *) continue ;;
    esac
    checksum=$(sha256sum "$file" | cut -d' ' -f1)
    printf "\\set filename '%s'\n\\set checksum '%s'\n" "$filename" "$checksum"
    cat <<'SQL'
select exists(select 1 from course_admin.migrations where file=:'filename' and digest<>:'checksum') as changed,
       not exists(select 1 from course_admin.migrations where file=:'filename') as pending \gset
\if :changed
  \echo Applied migration differs from the checked-in file
  select 1/0;
\endif
\if :pending
begin;
set local role schedflow_app;
SQL
    printf '\\i %s\n' "$file"
    cat <<'SQL'
reset role;
insert into course_admin.migrations values (:'filename', :'checksum');
commit;
\endif
SQL
done
cat <<'SQL'
insert into auth.users values ('cb55c534-4939-40c7-8e11-000000000001'),('cb55c534-4939-40c7-8e11-000000000002') on conflict do nothing;
insert into scheduling.faculty_accounts (auth_id,email,faculty_id) values ('cb55c534-4939-40c7-8e11-000000000002','faculty1@cisc.schedflow','teacher-b') on conflict do nothing;
SQL
} > /tmp/course-migrate.sql
psql -Xq -f /tmp/course-migrate.sql
