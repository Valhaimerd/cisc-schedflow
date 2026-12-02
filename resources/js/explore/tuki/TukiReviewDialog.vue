<script setup lang="ts">
import { computed, nextTick, onMounted, onBeforeUnmount, shallowRef, useId, useTemplateRef, watch } from "vue";
import { dialogBackdrop } from "../dialog-backdrop";
import { timeRange, weekDays } from "../preview-schedule";
import type { ProposalReview, TransferEvidence, TukiDecision } from "./use-tuki-proposals";

const props = defineProps<{
  review: ProposalReview; history: ProposalReview[]; term: string; writable: boolean; busy: boolean; issue: string;
  confirmDecline: boolean;
}>();
const emit = defineEmits<{ close: []; choose: [review: ProposalReview]; act: [decision: TukiDecision | "refresh"] }>();
const dialog = useTemplateRef<HTMLDialogElement>("dialog");
const confirm = useTemplateRef<HTMLButtonElement>("confirm");
const clearing = shallowRef(props.confirmDecline);
const title = useId();
const stale = computed(() => props.review.stale || props.review.closed);
const staleMessage = computed(() => {
  if (props.review.plan) return "The timetable changed. Decline this proposal and ask for new options.";
  return props.review.canRefresh === false
    ? "The draft or an affected source changed. Decline and review the current version."
    : "The private draft has changed. Refresh the comparison or decline the proposal.";
});
const movedBookings = computed(() => new Set(props.review.plan?.movedBookingIds ?? []));
const adjustedBookings = computed(() => new Set(props.review.adjustments.filter(({ actor }) => actor === "registrar")
  .flatMap(({ changes }) => changes ?? []).map(({ before, after }) => (before ?? after)?.id)));
const moveSummary = computed(() => {
  const count = movedBookings.value.size;
  if (!count) return "No existing bookings would move";
  return count === 1 ? "1 existing booking would move" : `${count} existing bookings would move`;
});
const stateLabels = { pending: "Pending review", approved: "Approved", declined: "Declined" } as const;
const values = [{ key: "before", label: "Before" }, { key: "tuki", label: "Tuki" }, { key: "current", label: "Current" }] as const;
const decisionTime = new Intl.DateTimeFormat("en", { dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Manila" });

function sourcePath(evidence: TransferEvidence) {
  const [term, chat, attachment] = [props.review.termId, evidence.chatId, evidence.attachmentId].map(encodeURIComponent);
  return `/schedules/terms/${term}/tuki/chats/${chat}/attachments/${attachment}`;
}
function sourceLocation(evidence: TransferEvidence) {
  if (evidence.kind === "txt") return `Line ${evidence.line}`;
  if (evidence.kind === "pdf") return `Page ${evidence.page}${evidence.interval?.end ? ` · ${evidence.interval.start}–${evidence.interval.end}` : ""}`;
  return `Row ${evidence.row}`;
}

function cancel() {
  if (props.busy) return;
  if (clearing.value) clearing.value = false;
  else emit("close");
}
const backdrop = dialogBackdrop(cancel, () => props.busy);
watch(() => [props.review.id, props.review.version], () => { clearing.value = false; });
async function beginDecline() {
  clearing.value = true;
  await nextTick();
  confirm.value?.focus();
}
onMounted(() => dialog.value?.showModal());
onBeforeUnmount(() => dialog.value?.close());
</script>

<template>
  <Teleport to="body">
    <dialog ref="dialog" :aria-labelledby="title" class="tuki-review-dialog" @cancel.prevent="cancel" @keydown.esc.stop v-on="backdrop">
      <div class="tuki-review-layout">
        <header class="tuki-review-header">
          <div>
            <h2 :id="title">Review Tuki proposal</h2>
            <p>{{ term }} · {{ stateLabels[review.status] }}</p>
          </div>
          <button type="button" class="review-close" aria-label="Close review" autofocus :disabled="busy" @click="cancel">×</button>
        </header>
        <section class="tuki-review-body" :aria-busy="busy">
          <p v-if="issue" class="tuki-review-notice" role="alert">{{ issue }}</p>
          <p v-else-if="review.status === 'pending' && review.closed" class="tuki-review-notice">The semester is closed. You can decline this proposal.</p>
          <p v-else-if="review.status === 'pending' && review.stale" class="tuki-review-notice">
            {{ staleMessage }}
          </p>
          <section v-if="review.plan" class="tuki-review-change" aria-label="Timetable plan summary">
            <h3>{{ moveSummary }}</h3>
            <p><strong>{{ review.plan.scheduled }} of {{ review.plan.requested }} requested parts have a slot</strong></p>
            <p>{{ review.plan.alreadyPlaced }} already placed · {{ review.plan.newlyPlaced }} newly placed · {{ review.plan.outstanding.length }} outstanding</p>
            <ul v-if="review.plan.outstanding.length" class="tuki-review-outstanding" aria-label="Outstanding parts">
              <li v-for="part in review.plan.outstanding" :key="part.cardId + ':' + part.part">
                <strong>{{ part.label }}</strong> · {{ part.section }} · Part {{ part.part + 1 }}
                <span>{{ part.reason }}</span>
              </li>
            </ul>
          </section>
          <p v-if="review.adjustments.length" class="tuki-review-meta">
            {{ review.adjustments.length }} {{ review.adjustments.length === 1 ? 'registrar adjustment' : 'registrar adjustments' }}
          </p>
          <article v-for="change in review.changes" :key="change.before?.id ?? change.tuki?.id ?? change.current?.id" class="tuki-review-change">
            <h3>{{ (change.current ?? change.tuki ?? change.before)?.subject }}</h3>
            <p>{{ (change.current ?? change.tuki ?? change.before)?.label }} · {{ (change.current ?? change.tuki ?? change.before)?.section }}</p>
            <p v-if="change.before && movedBookings.has(change.before.id)">Existing booking would move</p>
            <dl>
              <div v-for="{ key, label } in values" :key="key">
                <dt>{{ label }}</dt>
                <dd v-if="change[key]">
                  <span>{{ change[key].date ?? weekDays[change[key].day] }}</span>
                  <span>{{ timeRange(change[key]) }}</span>
                  <span>{{ change[key].roomLabel ?? change[key].roomId }}</span>
                </dd>
                <dd v-else>Unplaced</dd>
                <dd v-if="review.plan && key === 'current' && adjustedBookings.has((change.current ?? change.tuki ?? change.before)?.id)">
                  Registrar adjusted
                </dd>
              </div>
            </dl>
          </article>
          <article v-for="change in review.cardChanges ?? []" :key="change.before?.id ?? change.tuki?.id ?? change.current?.id" class="tuki-review-change">
            <h3>{{ (change.current ?? change.tuki ?? change.before)?.subject }}</h3>
            <p>{{ (change.current ?? change.tuki ?? change.before)?.label }} · {{ (change.current ?? change.tuki ?? change.before)?.section }} · Card</p>
            <dl>
              <div v-for="{ key, label } in values" :key="key">
                <dt>{{ label }}</dt>
                <dd v-if="change[key]">
                  <span>{{ change[key].label }} · {{ change[key].section }}</span>
                  <span>{{ change[key].subject }}</span>
                  <span>{{ change[key].instructor || change[key].proctor || "Unassigned" }}</span>
                  <span>{{ change[key].parts.join(" + ") }} min</span>
                  <span v-if="change[key].lab">Lab {{ change[key].lab.groupId }}</span>
                  <span>{{ change[key].externalVenue?.name || change[key].examVenue?.name || (change[key].roomId ? "Assigned room " + change[key].roomId : "Internal") }}</span>
                </dd>
                <dd v-else>No card</dd>
              </div>
            </dl>
          </article>
          <article v-for="change in review.setupChanges ?? []" :key="change.id" class="tuki-review-change">
            <h3>{{ change.label }}</h3>
            <dl>
              <div v-for="{ key, label } in values" :key="key">
                <dt>{{ label }}</dt>
                <dd>{{ change[key] ?? "None" }}</dd>
              </div>
            </dl>
          </article>
          <article v-for="change in review.subjectChanges ?? []" :key="change.id" class="tuki-review-change">
            <h3>{{ (change.current ?? change.tuki ?? change.before)?.code }} · Subject</h3>
            <dl>
              <div v-for="{ key, label } in values" :key="key">
                <dt>{{ label }}</dt>
                <dd v-if="change[key]">
                  <span>{{ change[key].code }} · {{ change[key].name }}</span>
                  <span>{{ change[key].units }} units</span>
                  <span v-if="change[key].labMinutes">{{ change[key].labMinutes }} min lab</span>
                </dd>
                <dd v-else>No subject</dd>
              </div>
            </dl>
            <ul v-if="change.terms.length" aria-label="Later terms affected">
              <li v-for="later in change.terms" :key="later.id">{{ later.year }}–{{ later.year + 1 }} · Semester {{ later.semester }}</li>
            </ul>
          </article>
          <article v-for="transfer in review.transfers ?? []" :key="transfer.id" class="tuki-review-change">
            <h3>{{ transfer.actor === 'tuki' ? 'Tuki import' : 'Registrar import' }}</h3>
            <p v-if="transfer.source">{{ transfer.source.issuer }} · {{ transfer.source.venue }} · {{ transfer.source.version }}</p>
            <p v-if="!transfer.changes.length">The reviewed rows already matched.</p>
            <ul v-else class="tuki-transfer-changes">
              <li v-for="change in transfer.changes" :key="`${change.dataset}-${change.row}-${change.id}`">
                {{ change.action }} · {{ change.dataset.replaceAll('_', ' ') }}
                <span v-if="change.evidence">
                  {{ sourceLocation(change.evidence) }} ·
                  <a v-if="change.evidence.available !== false" :href="sourcePath(change.evidence)" download>{{ change.evidence.name }}</a>
                  <template v-else>{{ change.evidence.name }} · Original unavailable</template>
                </span>
                <span v-else>Row {{ change.row }}</span>
              </li>
            </ul>
          </article>
          <p v-if="!review.changes.length && !review.cardChanges?.length && !review.setupChanges?.length && !review.subjectChanges?.length && !review.transfers?.length">No scheduling changes to review.</p>
          <section v-if="history.length" class="tuki-review-history" aria-label="Proposal history">
            <h3>Proposal history</h3>
            <button v-for="prior in history" :key="prior.id" type="button" :aria-current="prior.id === review.id"
              :disabled="busy" @click="emit('choose', prior)">
              {{ stateLabels[prior.status] }}
              <span>{{ decisionTime.format(new Date(prior.receipt?.decidedAt ?? prior.createdAt)) }}</span>
            </button>
          </section>
          <div v-if="clearing && review.status === 'pending'" class="tuki-review-notice">
            <strong>Discard this proposal?</strong>
            <p>This discards the proposal and {{ review.adjustments.length }} {{ review.adjustments.length === 1 ? 'registrar adjustment' : 'registrar adjustments' }}.</p>
          </div>
        </section>
        <footer v-if="writable && review.status === 'pending'" class="tuki-review-footer">
          <span v-if="busy" role="status">Saving…</span>
          <template v-if="clearing">
            <button type="button" :disabled="busy" @click="clearing = false">Cancel</button>
            <button ref="confirm" type="button" class="review-decline" :disabled="busy" @click="emit('act', 'decline')">Confirm decline</button>
          </template>
          <template v-else>
            <button v-if="review.stale && !review.closed && review.canRefresh !== false" type="button" :disabled="busy" @click="emit('act', 'refresh')">Refresh comparison</button>
            <button type="button" :disabled="busy" @click="beginDecline">Decline</button>
            <button type="button" class="review-approve" :disabled="busy || stale" @click="emit('act', 'approve')">Approve</button>
          </template>
        </footer>
      </div>
    </dialog>
  </Teleport>
</template>

<style scoped>
.tuki-review-dialog {
  inline-size: min(600px, calc(100% - 24px)); max-block-size: calc(100dvh - 24px); padding: 0;
  border: 1px solid var(--app-line); border-radius: 16px; color: var(--app-text); background: var(--app-surface);
}
.tuki-review-dialog::backdrop { background: #0d241b70; backdrop-filter: blur(3px); }
.tuki-review-layout { display: grid; grid-template-rows: auto minmax(0, 1fr) auto; max-block-size: calc(100dvh - 26px); }
.tuki-review-header, .tuki-review-footer { padding: 14px 16px; display: flex; align-items: flex-start; gap: 8px; }
.tuki-review-header { justify-content: space-between; border-bottom: 1px solid var(--app-line); }
.tuki-review-header h2, .tuki-review-body h3 { margin: 0; }
.tuki-review-header p, .tuki-review-change p, .tuki-review-meta { margin: 4px 0 0; color: var(--app-muted); }
.tuki-review-body { display: grid; gap: 12px; overflow: auto; padding: 14px 16px; }
.tuki-review-change { border: 1px solid var(--app-line); border-radius: 10px; padding: 12px; }
.tuki-review-change dl { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-block: 12px 0; }
.tuki-review-change dl > div { padding: 8px; border-radius: 7px; background: var(--app-soft); overflow-wrap: anywhere; }
.tuki-review-change dt { font-weight: 700; }
.tuki-review-change dd { display: grid; gap: 2px; margin: 4px 0 0; font-size: .875rem; }
.tuki-review-outstanding { margin: 8px 0 0; padding-inline-start: 1.125rem; overflow-wrap: anywhere; }
.tuki-review-outstanding li + li { margin-block-start: 6px; }
.tuki-review-outstanding span { display: block; }
.tuki-transfer-changes li { overflow-wrap: anywhere; }
.tuki-transfer-changes li span { display: block; font-size: .875rem; }
.tuki-transfer-changes a { color: inherit; text-underline-offset: .15em; }
.tuki-review-notice { margin: 0; padding: 10px; border-radius: 7px; color: var(--app-danger); background: var(--app-danger-surface); }
.tuki-review-notice p { margin: 4px 0 0; }
.tuki-review-history { display: grid; gap: 6px; }
.tuki-review-dialog button {
  border: 1px solid var(--app-line); border-radius: 8px; background: var(--app-surface); cursor: pointer;
  min-block-size: 38px; padding: 6px 10px; font: inherit; color: inherit; overflow-wrap: anywhere;
}
.tuki-review-history button { display: flex; justify-content: space-between; flex-wrap: wrap; text-align: left; gap: 6px; }
.tuki-review-history button span { color: var(--app-muted); }
.tuki-review-history button[aria-current="true"] { background: var(--app-selected); }
.tuki-review-dialog button:hover:enabled { background: var(--app-hover); }
.tuki-review-dialog button:focus-visible { outline: 2px solid var(--app-focus); outline-offset: 1px; }
.tuki-review-dialog button:disabled { cursor: default; color: var(--app-disabled-text); background: var(--app-disabled); }
.tuki-review-dialog .review-approve:enabled { background: var(--app-action); color: var(--app-on-action); }
.tuki-review-dialog .review-approve:hover:enabled { background: var(--app-action-hover); }
.tuki-review-dialog .review-decline:enabled { color: var(--app-danger); }
.tuki-review-footer { border-top: 1px solid var(--app-line); justify-content: end; flex-wrap: wrap; }
@media(max-width: 450px) { .tuki-review-change dl { grid-template-columns: 1fr; } }
</style>
