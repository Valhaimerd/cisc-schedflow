-- Permit password sessions to use their existing roles and row-level permissions.
-- Retain legacy MFA functions and data during the deployment rollback window.
create or replace function public.has_role(required_role text) returns boolean
language sql stable security definer set search_path = '' as $$
    select exists (
        select 1
        from public.account_roles
        where user_id = auth.uid() and role = required_role
    )
$$;

drop policy roles_mfa on public.account_roles;
drop policy staff_mfa on public.staff_members;
drop policy instructors_mfa on public.instructors;
drop policy bookings_mfa on public.bookings;
drop policy notifications_mfa on public.sms_notifications;
