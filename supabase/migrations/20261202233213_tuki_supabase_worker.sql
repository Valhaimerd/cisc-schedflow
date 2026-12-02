-- This migration also runs on disposable PostgreSQL used for scheduling tests.
do $$
begin
    if to_regclass('storage.buckets') is null then
        return;
    end if;

    insert into storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
    values ('tuki-uploads', 'tuki-uploads', false, 8388608, array['application/octet-stream']);

    create policy tuki_uploads_server_only on storage.objects as restrictive for all to anon, authenticated
        using (bucket_id <> 'tuki-uploads') with check (bucket_id <> 'tuki-uploads');

    create extension if not exists pg_cron with schema pg_catalog;
    create extension if not exists pg_net with schema extensions;
    revoke select on net.http_request_queue from public, anon, authenticated;

    -- Vault values are provisioned separately for the approved deployment.
    -- Until both exist, the jobs make no HTTP requests.
    perform cron.schedule('schedflow-tuki-work', '30 seconds', $work$
        select net.http_post(
            url := endpoint.decrypted_secret || '/internal/tuki/work',
            headers := jsonb_build_object('Authorization', 'Bearer ' || token.decrypted_secret),
            timeout_milliseconds := 120000
        )
        from vault.decrypted_secrets endpoint
        cross join vault.decrypted_secrets token
        where endpoint.name = 'schedflow_tuki_worker_origin'
          and token.name = 'schedflow_tuki_worker_token'
          and exists (
              select 1 from scheduling.tuki_intake_jobs
              where storage_backend = 'supabase' and expires_at > now()
                and (status = 'queued' or (status = 'running' and lease_until <= now()))
          )
          and not exists (
              select 1 from scheduling.tuki_intake_jobs
              where storage_backend = 'supabase' and status = 'running' and lease_until > now()
          );
    $work$);

    perform cron.schedule('schedflow-tuki-prune', '*/5 * * * *', $prune$
        select net.http_post(
            url := endpoint.decrypted_secret || '/internal/tuki/prune',
            headers := jsonb_build_object('Authorization', 'Bearer ' || token.decrypted_secret),
            timeout_milliseconds := 30000
        )
        from vault.decrypted_secrets endpoint
        cross join vault.decrypted_secrets token
        where endpoint.name = 'schedflow_tuki_worker_origin'
          and token.name = 'schedflow_tuki_worker_token'
          and (
              exists (select 1 from scheduling.tuki_attachments where storage_backend = 'supabase' and expires_at <= now())
              or exists (select 1 from scheduling.tuki_intake_jobs where storage_backend = 'supabase' and expires_at <= now())
              or exists (
                  select 1 from storage.objects as object
                  where object.bucket_id = 'tuki-uploads' and object.created_at <= now() - interval '7 days'
                    and not exists (select 1 from scheduling.tuki_attachments where id::text = object.name)
              )
          );
    $prune$);
end
$$;
