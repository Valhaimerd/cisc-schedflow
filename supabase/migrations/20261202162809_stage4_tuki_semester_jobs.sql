alter table scheduling.tuki_intake_jobs
    add column planning_request jsonb,
    drop constraint tuki_intake_jobs_file_ids_check,
    add constraint tuki_intake_jobs_payload_check check (
        case
            when planning_request is null then
                jsonb_typeof(file_ids) = 'array' and jsonb_array_length(file_ids) between 1 and 4
            else
                file_ids = '[]'::jsonb and jsonb_typeof(planning_request) = 'object'
                and planning_request ? 'movable' and jsonb_typeof(planning_request->'movable') = 'array'
        end
    );
