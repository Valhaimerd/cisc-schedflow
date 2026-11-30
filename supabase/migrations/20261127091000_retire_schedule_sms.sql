-- Stop generating SMS notices while retaining existing records for database administrators.
drop trigger if exists schedule_notice on public.bookings;
drop function public.queue_schedule_notice();

drop policy notifications_registrar on public.sms_notifications;
revoke all on public.sms_notifications from public, anon, authenticated;
