create table scheduling.transfer_sources (
    term_id uuid not null references scheduling.terms (id),
    issuer text not null,
    dataset text not null check (dataset in ('class_placements', 'assessment_placements')),
    venue text not null,
    version text not null,
    members jsonb not null check (jsonb_typeof(members) = 'object'),
    batch_id uuid not null references scheduling.transfer_batches (id),
    primary key (term_id, dataset, venue, issuer)
);

alter table scheduling.transfer_sources enable row level security;
revoke all on scheduling.transfer_sources from public, anon, authenticated;
