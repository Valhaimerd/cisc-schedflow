create table public.schedule_imports (
 id uuid primary key default gen_random_uuid(), actor uuid not null default auth.uid() references auth.users(id),
 batch_key text not null check(length(batch_key)=64), filename text not null check(length(filename)<=180),
 created_at timestamptz not null default now(), row_count integer not null check(row_count between 1 and 1000), unique(actor,batch_key)
);
create table public.schedule_import_rows (
 batch_id uuid not null references public.schedule_imports(id), source_row integer not null,
 booking_id uuid not null references public.bookings(id), fingerprint text not null unique,
 primary key(batch_id,source_row)
);
alter table public.schedule_imports enable row level security;
alter table public.schedule_import_rows enable row level security;
create policy imports_registrar on public.schedule_imports for all to authenticated
 using(public.has_role('registrar')) with check(public.has_role('registrar') and actor=auth.uid());
create policy import_rows_registrar on public.schedule_import_rows for all to authenticated
 using(public.has_role('registrar')) with check(public.has_role('registrar'));
revoke all on public.schedule_imports,public.schedule_import_rows from anon,authenticated;
grant select,insert on public.schedule_imports,public.schedule_import_rows to authenticated;

create function public.import_schedule_csv(p_key text,p_filename text,p_rows jsonb) returns integer
language plpgsql set search_path='' as $$
declare batch uuid; previous_count integer; r jsonb; n integer=0; offering uuid; booking uuid;
 section public.class_sections; starts timestamptz; ends timestamptz; fingerprint text;
begin
 if not public.has_role('registrar') then raise insufficient_privilege using message='Registrar access required'; end if;
 if p_rows is null or jsonb_typeof(p_rows)<>'array' or jsonb_array_length(p_rows) not between 1 and 1000
   or octet_length(p_rows::text)>2097152 then raise exception 'CSV batch exceeds its row or size limit'; end if;
 -- Serializes same-key retries; a committed batch always returns its original count.
 perform pg_advisory_xact_lock(hashtextextended(auth.uid()::text||p_key,0));
 select row_count into previous_count from public.schedule_imports where actor=auth.uid() and batch_key=p_key;
 if found then return previous_count; end if;
 insert into public.schedule_imports(batch_key,filename,row_count) values(p_key,left(p_filename,180),jsonb_array_length(p_rows)) returning id into batch;
 for r in select value from jsonb_array_elements(p_rows) loop
   n=n+1;
   begin
     starts=(r->>'start')::timestamptz; ends=(r->>'end')::timestamptz;
     if ends<=starts then raise exception 'End must be after start'; end if;
     if (r->>'class_size')::integer<1 or not exists(select 1 from public.rooms where id=r->>'room_id' and capacity>=(r->>'class_size')::integer) then raise exception 'Room or capacity is invalid'; end if;
     if exists(select 1 from public.bookings b where b.published and b.starts_at<ends and starts<b.ends_at
       and (b.room_id=r->>'room_id' or (b.kind='class' and b.instructor_id=nullif(r->>'instructor_id','')::uuid))) then raise exception 'Conflicts with a published room/instructor schedule'; end if;
     if exists(select 1 from public.schedule_import_rows ir join public.bookings b on b.id=ir.booking_id where ir.batch_id=batch
       and b.starts_at<ends and starts<b.ends_at and (b.room_id=r->>'room_id' or (b.kind='class' and b.instructor_id=nullif(r->>'instructor_id','')::uuid))) then raise exception 'Overlaps another imported row'; end if;
     if exists(select 1 from public.bookings b where b.room_id=r->>'room_id' and b.starts_at=starts and b.ends_at=ends
       and ((r->>'kind'='activity' and b.kind='activity' and b.title=r->>'title') or
       (r->>'kind'='class' and b.kind='class' and b.section_id=nullif(r->>'section_id','')::uuid and b.class_code=r->>'class_code' and b.component_code=r->>'component_code'))) then raise exception 'Duplicate of an existing schedule'; end if;
     offering=null;
     if r->>'kind'='class' then
       select * into section from public.class_sections where id=(r->>'section_id')::uuid;
       if not found then raise exception 'Unknown section'; end if;
       insert into public.subject_offerings(section_id,curriculum_id,parent_code,class_code)
       values(section.id,section.curriculum_id,r->>'parent_code',r->>'class_code')
       on conflict(section_id,curriculum_id,parent_code,class_code) do nothing returning id into offering;
       if offering is null then select id into offering from public.subject_offerings where section_id=section.id and curriculum_id=section.curriculum_id and parent_code=r->>'parent_code' and class_code=r->>'class_code'; end if;
     elsif r->>'kind' is distinct from 'activity' then raise exception 'Only class/activity rows are accepted'; end if;
     insert into public.bookings(kind,offering_id,component_code,instructor_id,room_id,class_size,published,title,instructor_name,starts_at,ends_at)
     values(r->>'kind',offering,nullif(r->>'component_code',''),nullif(r->>'instructor_id','')::uuid,r->>'room_id',(r->>'class_size')::integer,false,
       case when r->>'kind'='class' then 'Derived' else r->>'title' end,'Derived',starts,ends) returning id into booking;
     fingerprint=md5((r-'source_row')::text);
     insert into public.schedule_import_rows(batch_id,source_row,booking_id,fingerprint) values(batch,(r->>'source_row')::integer,booking,fingerprint);
   exception when others then
     raise exception 'CSV row %: %',coalesce(r->>'source_row',n::text),case
       when sqlstate='23505' then 'Duplicate import row'
       when sqlstate='23514' then 'Invalid date, time or class size'
       when sqlstate='P0001' then sqlerrm
       else 'Invalid academic context, instructor or room' end;
   end;
 end loop;
 return n;
end $$;
revoke all on function public.import_schedule_csv(text,text,jsonb) from public,anon;
grant execute on function public.import_schedule_csv(text,text,jsonb) to authenticated;
