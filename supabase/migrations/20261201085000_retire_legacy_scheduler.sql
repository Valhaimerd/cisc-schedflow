-- Verify a restorable archive before applying this migration to an existing database.
-- Restrict removal to the retired scheduler objects and their own table metadata.
drop table public.schedule_import_rows, public.schedule_imports, public.sms_notifications;
drop table public.bookings;
drop table public.subject_offerings;
drop table public.class_sections;
drop table public.subject_components;
drop table public.academic_terms, public.curricula;
drop table public.rooms, public.instructors, public.account_roles, public.staff_members;

drop table private.account_sms_challenges, private.account_sms_sessions,
  private.account_sms_settings, private.account_sms_config;

drop function public.validate_room_booking(), public.validate_academic_booking(),
  public.validate_component_parent(), public.instructor_eligible(uuid);
