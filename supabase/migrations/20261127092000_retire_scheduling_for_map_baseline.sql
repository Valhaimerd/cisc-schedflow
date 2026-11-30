-- The public map reads its room geometry from the application. Keep historical
-- booking records and their constraints, but close the old scheduler API.
drop view public.published_schedule;
drop view public.assignable_instructors;

drop policy own_staff_role on public.staff_members;
drop policy own_roles on public.account_roles;
drop policy rooms_read on public.rooms;
drop policy instructors_read on public.instructors;
drop policy bookings_registrar on public.bookings;
drop policy bookings_instructor_read on public.bookings;
drop policy curriculum_read on public.curricula;
drop policy component_read on public.subject_components;
drop policy term_read on public.academic_terms;
drop policy term_admin on public.academic_terms;
drop policy section_read on public.class_sections;
drop policy section_admin on public.class_sections;
drop policy offering_registrar on public.subject_offerings;

revoke all on table public.staff_members, public.account_roles, public.rooms,
  public.instructors, public.bookings, public.sms_notifications, public.curricula,
  public.subject_components, public.academic_terms, public.class_sections,
  public.subject_offerings from public, anon, authenticated;

drop function public.save_class_booking(uuid, uuid, text, text, text, uuid, text, integer, boolean, jsonb);
drop function public.provision_instructor(text, text, text, boolean);
drop function public.has_role(text);
drop function public.account_mfa_verified();
drop function public.account_sms_status();
drop function public.start_account_sms(text, uuid, text, text);
drop function public.account_sms_delivery(text, uuid, boolean);
drop function public.verify_account_sms(text, uuid, text);
drop function public.disable_account_sms(text);
drop function private.check_sms_server(text);

-- Keep the validator functions for administrator access to historical data.
revoke execute on function public.instructor_eligible(uuid), public.validate_room_booking(),
  public.validate_component_parent(), public.validate_academic_booking()
  from public, anon, authenticated;

delete from public.account_roles where role in ('administrator', 'registrar', 'instructor');
delete from public.staff_members;

-- Exact room tuples from the original seeds, room renaming and Conference Room
-- migrations. Leave edited rows and rooms referenced by historical bookings.
delete from public.rooms as room
using (values
  ('g1', 'CISC Room 3', 40, 0), ('g2', 'CISC Room 2', 40, 0),
  ('g3', 'CISC Room 1', 45, 0), ('g4', 'CISC Laboratory 11', 35, 0),
  ('g5', 'Conference Room', 25, 0),
  ('s1', 'CISC Laboratory 26', 40, 1), ('s2', 'CISC Laboratory 25', 40, 1),
  ('s3', 'CISC Laboratory 24', 40, 1), ('s4', 'CISC Laboratory 23', 30, 1),
  ('s5', 'CISC Laboratory 22', 30, 1), ('s6', 'CISC Laboratory 21', 30, 1),
  ('s7', 'CISC Training Room', 25, 1)
) as seed(id, name, capacity, floor)
where (room.id, room.name, room.capacity, room.floor) = (seed.id, seed.name, seed.capacity, seed.floor)
  and not exists (select 1 from public.bookings where room_id = room.id);

do $$
begin
  lock table public.curricula, public.subject_components, public.class_sections,
    public.subject_offerings in share row exclusive mode;

  -- Fingerprint the 113 provisional components from 20261112061420 in code
  -- order, including every editable field. Any edit keeps the entire catalog.
  if exists (
    select 1 from public.curricula
    where id = 'bsit-provisional-2026' and name = 'BSIT supplied curriculum (provisional)'
      and program = 'BSIT' and provisional
  ) and not exists (
    select 1 from public.class_sections where curriculum_id = 'bsit-provisional-2026'
  ) and not exists (
    select 1 from public.subject_offerings where curriculum_id = 'bsit-provisional-2026'
  ) and (
    select md5(jsonb_agg(jsonb_build_array(code, title, units, parent_code, year_level, semester, track, active)
      order by code collate "C")::text)
    from public.subject_components where curriculum_id = 'bsit-provisional-2026'
  ) = 'b07ddfed8fcf8bba4941081bee0cccb1' then
    delete from public.subject_components where curriculum_id = 'bsit-provisional-2026';
    delete from public.curricula where id = 'bsit-provisional-2026';
  end if;
end
$$;
