-- pg_net stores HTTP headers in its request queue. Sign each request instead
-- of putting the shared Vault secret into the queue.
do $$
begin
    if to_regclass('cron.job') is null or to_regclass('storage.buckets') is null then
        return;
    end if;

    create extension if not exists pgcrypto with schema extensions;
    create function scheduling.tuki_worker_headers(task text, signing_key text)
    returns jsonb
    language sql volatile set search_path = pg_catalog
    as $headers$
        with stamp as materialized (
            select floor(extract(epoch from clock_timestamp()))::bigint::text as seconds,
                   gen_random_uuid()::text as nonce
        )
        select jsonb_build_object(
            'X-Tuki-Timestamp', seconds,
            'X-Tuki-Nonce', nonce,
            'X-Tuki-Signature', encode(extensions.hmac(task || ':' || seconds || ':' || nonce, signing_key, 'sha256'), 'hex')
        )
        from stamp;
    $headers$;
    revoke all on function scheduling.tuki_worker_headers(text, text) from public, anon, authenticated;

    perform cron.schedule('schedflow-tuki-work', '30 seconds', $work$
        select net.http_post(
            url := endpoint.decrypted_secret || '/internal/tuki/work',
            headers := scheduling.tuki_worker_headers('work', token.decrypted_secret),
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
            headers := scheduling.tuki_worker_headers('prune', token.decrypted_secret),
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
