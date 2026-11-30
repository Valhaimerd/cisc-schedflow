alter table scheduling.releases
  add column draft_checkpoint jsonb check (jsonb_typeof(draft_checkpoint) = 'object');
