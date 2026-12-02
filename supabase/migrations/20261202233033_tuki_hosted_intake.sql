-- Docker and Vercel may share a database while using different attachment stores.
alter table scheduling.tuki_attachments
    add column storage_backend text not null default 'local' check (storage_backend in ('local', 'supabase'));
alter table scheduling.tuki_intake_jobs
    add column storage_backend text not null default 'local' check (storage_backend in ('local', 'supabase'));

create index tuki_attachments_backend_expiry
    on scheduling.tuki_attachments(storage_backend, expires_at, id);
create index tuki_intake_backend_queue
    on scheduling.tuki_intake_jobs(storage_backend, created_at, id)
    where status in ('queued', 'running');
create index tuki_intake_backend_expiry
    on scheduling.tuki_intake_jobs(storage_backend, expires_at, id);
