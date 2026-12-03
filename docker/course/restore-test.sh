#!/bin/sh
# Exercise a whole-database logical restore with the course cluster's existing roles.
set -eu
umask 077
export PGHOST=db PGUSER=postgres PGDATABASE=schedflow_course
PGPASSWORD=$(cat /admin/password)
export PGPASSWORD
work=$(mktemp -d)
scratch=course_restore_$(od -An -N8 -tx1 /dev/urandom | tr -d ' \n')
export work
trap 'dropdb --if-exists "$scratch" >/dev/null; rm -f "$work"/*; rmdir "$work"' EXIT
cat > "$work/rows.sql" <<'SQL'
select format('select %L, count(*), md5(coalesce(string_agg(to_jsonb(t)::text, chr(10) order by to_jsonb(t)::text collate "C"),'''')) from %I.%I t',
              schemaname||'.'||tablename,schemaname,tablename)
from pg_tables where schemaname in ('scheduling','auth','course_admin')
order by schemaname,tablename
\gexec
SQL
# Keep the exporting transaction open until both the binary dump and the fingerprints have read it.
cat > "$work/source.sh" <<'SH'
set -eu
pg_dump --format=custom --snapshot="$COURSE_SNAPSHOT" --file="$work/course.dump"
{
    printf "begin isolation level repeatable read read only; set transaction snapshot '%s';\n" "$COURSE_SNAPSHOT"
    cat "$work/rows.sql"
    echo 'commit;'
} | psql -XAtq -v ON_ERROR_STOP=1 > "$work/source.rows"
touch "$work/completed"
SH
psql -XAtq -v ON_ERROR_STOP=1 <<'SQL'
begin isolation level repeatable read read only;
select pg_export_snapshot() as snapshot \gset
\setenv COURSE_SNAPSHOT :snapshot
\! sh "$work/source.sh"
commit;
SQL
test -f "$work/completed"
createdb --template=template0 "$scratch"
pg_restore --single-transaction --exit-on-error --dbname="$scratch" "$work/course.dump"
psql -XAtq -v ON_ERROR_STOP=1 -d "$scratch" -f "$work/rows.sql" > "$work/restored.rows"
test -s "$work/source.rows"
cmp "$work/source.rows" "$work/restored.rows"
printf 'Restored %s tables into %s; all counts and row digests matched.\n' "$(wc -l < "$work/restored.rows")" "$scratch"
awk -F'|' '$1 ~ /^(scheduling\.(drafts|releases|terms|faculty_accounts)|course_admin\.migrations)$/ {print $1, $2, "rows"}' "$work/restored.rows"
sha256sum "$work/course.dump" | cut -d' ' -f1 | awk '{print "Backup SHA-256", $1}'
if [ -d /backup ]; then
    destination="/backup/schedflow-${scratch#course_restore_}.dump"
    cp "$work/course.dump" "$destination"
    echo "Verified database backup written to $destination"
fi
