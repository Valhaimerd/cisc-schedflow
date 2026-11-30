-- Close the legacy importer before the map baseline drops its shared role helper.
drop policy imports_registrar on public.schedule_imports;
drop policy import_rows_registrar on public.schedule_import_rows;
revoke all on table public.schedule_imports, public.schedule_import_rows from public, anon, authenticated;
drop function public.import_schedule_csv(text, text, jsonb);
