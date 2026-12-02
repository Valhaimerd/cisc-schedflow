<script setup lang="ts">
import { nextTick, shallowRef, useTemplateRef } from "vue";
import WorkspaceNavIcon from "./WorkspaceNavIcon.vue";
import type { RequiredLabPlacementIssue } from "./card-placement";
import { dialogBackdrop } from "./dialog-backdrop";

const props = defineProps<{
  termLabel: string; cutoffLabel: string; closed: boolean; canLockEarly: boolean;
  disabled?: boolean; loading?: boolean;
  labIssues: RequiredLabPlacementIssue[]; lock: () => boolean | Promise<boolean>;
}>();
const dialog = useTemplateRef<HTMLDialogElement>("dialog");
const status = useTemplateRef<HTMLElement>("status");
const acknowledged = shallowRef(false);
const finalizing = shallowRef(false);
const backdrop = dialogBackdrop(() => dialog.value?.close(), () => finalizing.value);

function openWarning() {
  if (props.disabled) return;
  acknowledged.value = false;
  dialog.value?.showModal();
}

async function confirmLock() {
  if (finalizing.value || !props.canLockEarly || !acknowledged.value || props.closed || props.labIssues.length) return;
  finalizing.value = true;
  try {
    if (!(await props.lock())) return;
    dialog.value?.close();
    await nextTick();
    status.value?.focus();
  } finally {
    finalizing.value = false;
  }
}
</script>

<template>
  <span v-if="closed && !disabled" ref="status" class="overlay-toggle term-finalize term-locked" tabindex="-1">
    <WorkspaceNavIcon name="finalize" />
    Term finalized
  </span>
  <button v-else type="button" class="overlay-toggle workspace-icon-control term-finalize" aria-label="Finalize" aria-haspopup="dialog"
    :disabled="disabled" :data-loading="loading || undefined" @click="openWarning">
    <WorkspaceNavIcon name="finalize" label="Finalize" />
  </button>
  <dialog ref="dialog" class="term-lock-dialog" aria-labelledby="term-lock-heading" aria-describedby="term-lock-warning"
    v-on="backdrop" :aria-busy="finalizing || undefined" @cancel="finalizing && $event.preventDefault()" @keydown.esc.stop>
    <form @submit.prevent="confirmLock">
      <h2 id="term-lock-heading">Finalize academic term</h2>
      <p>{{ termLabel }} becomes read-only after {{ cutoffLabel }}.</p>
      <p id="term-lock-warning" v-if="closed">This term is already finalized.</p>
      <p id="term-lock-warning" v-else-if="canLockEarly">Finalizing makes this term’s cards and schedules read-only for everyone. Any unplaced cards will remain unplaced. You cannot undo this during the current preview session.</p>
      <p id="term-lock-warning" v-else>Early finalization is available during the term’s final month.</p>
      <p v-if="labIssues.length && !closed">Complete the missing lecture or lab placements before finalizing.</p>
      <ul v-if="labIssues.length && !closed" class="term-lab-blockers">
        <li v-for="({ course, section, group, parts }, index) in labIssues" :key="index">
          {{ course }} · {{ section }} · {{ group }}<span v-if="parts.length"> · Unplaced {{ parts.length === 1 ? 'part' : 'parts' }} {{ parts.join(', ') }}</span>
        </li>
      </ul>
      <label v-if="canLockEarly && !closed" class="term-lock-confirmation">
        <input v-model="acknowledged" type="checkbox" required />
        I understand that this term will become read-only.
      </label>
      <div class="term-lock-actions">
        <button type="button" class="overlay-toggle" :disabled="finalizing" autofocus @click="dialog?.close()">
          <WorkspaceNavIcon name="close" />
          Cancel
        </button>
        <button type="submit" class="overlay-toggle term-lock-confirm" :disabled="finalizing || !canLockEarly || !acknowledged || closed || !!labIssues.length">
          <WorkspaceNavIcon name="finalize" />
          Finalize
        </button>
      </div>
    </form>
  </dialog>
</template>

<style scoped>
.term-finalize {
  min-height: 44px;
  border: 0;
  border-radius: 7px;
  background: transparent;
  white-space: nowrap;
}

.term-finalize:hover,
.term-locked {
  background: var(--app-hover);
}

.term-locked {
  cursor: default;
}

.term-lock-dialog {
  width: min(430px, calc(100% - 32px));
  padding: 18px;
  border: 1px solid var(--line);
  border-radius: 12px;
  color: var(--ink);
  background: var(--app-surface);
  pointer-events: auto;
}

.term-lock-dialog::backdrop {
  background: var(--app-backdrop);
  backdrop-filter: blur(5px);
}

.term-lock-dialog form {
  display: grid;
  gap: 12px;
}

.term-lock-dialog :is(h2, p) {
  margin: 0;
}

.term-lock-dialog h2 {
  font-size: 18px;
}

.term-lock-confirmation,
.term-lock-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

.term-lock-actions {
  justify-content: flex-end;
}

.term-lock-actions .overlay-toggle {
  min-height: 44px;
}

.term-lock-confirm:enabled {
  color: var(--app-on-action);
  background: var(--app-action);
}

.term-lock-confirm:disabled {
  color: var(--app-muted);
  background: var(--app-inset);
  cursor: default;
}
</style>
