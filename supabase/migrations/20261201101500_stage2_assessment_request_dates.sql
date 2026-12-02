alter table scheduling.faculty_assessment_requests
  add column preferred_start_date date,
  add column preferred_end_date date,
  add constraint faculty_request_dates_in_order check (
    preferred_end_date is null
    or (preferred_start_date is not null and preferred_end_date >= preferred_start_date)
  );
