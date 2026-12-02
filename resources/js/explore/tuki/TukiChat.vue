<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, shallowRef, useTemplateRef, watch } from "vue";
import { useTukiAnchor } from "./use-tuki-anchor";
import { useTukiHistory, type ChatSummary } from "./use-tuki-history";
import { attachmentLabel, useTukiAttachments } from "./use-tuki-attachments";
import { useTukiReply } from "./use-tuki-reply";
import { useTukiProposals, type TukiDecision } from "./use-tuki-proposals";
import type { IntakeTransfer } from "../transfer-files";
import { scheduleRequest, WorkspaceError } from "../schedule-workspace-api";
import TukiFace from "./TukiFace.vue";
import TukiIntakeStatus from "./TukiIntakeStatus.vue";
import TukiPlanOptions from "./TukiPlanOptions.vue";
import TukiReviewDialog from "./TukiReviewDialog.vue";

const props = defineProps<{
  termId: string; termLabel: string; csrf: string; view: "draft" | "published"; selection: { id: string; label: string } | null;
  proposalVersion?: number; writable?: boolean; prepareWrite?: () => Promise<number | null>; intakeAvailable?: boolean;
}>();
const emit = defineEmits<{ expired: []; proposalChanged: []; switchTerm: [termId: string]; reviewIntake: [source: IntakeTransfer] }>();
const home = useTemplateRef<HTMLElement>("home");
const launcher = useTemplateRef<HTMLButtonElement>("launcher");
const composer = useTemplateRef<HTMLTextAreaElement>("composer");
const filePicker = useTemplateRef<HTMLInputElement>("filePicker");
const attachButton = useTemplateRef<HTMLButtonElement>("attachButton");
const header = useTemplateRef<HTMLElement>("header");
const transcript = useTemplateRef<HTMLElement>("transcript");
const { launcherStyle, panelStyle, ready, dock, down, move, up, clicked } = useTukiAnchor(home);
const history = useTukiHistory(props, () => emit("expired"));
const { chats, current, messages, earlier, more, busy, error, drafts } = history;
const attachments = useTukiAttachments({ path: history.path, current, csrf: () => props.csrf,
  staged: history.staged, change: history.changeAttachments, onError: history.fail });
const { staged: attachedFiles, uploads, busy: attaching, removing } = attachments;
const open = shallowRef(false);
const screen = shallowRef<"chat" | "history">("chat");
const options = shallowRef(false);
const paused = shallowRef(false);
const hidden = shallowRef(false);
const scrollPositions = new Map<string, number>();
const draft = computed({ get: () => drafts.value[current.value?.id ?? ""] ?? "",
  set: (value: string) => { if (current.value) drafts.value[current.value.id] = value; } });
const usageOpen = shallowRef(false);
const usageButton = useTemplateRef<HTMLButtonElement>("usageButton");
const follow = shallowRef(true);
const composing = shallowRef(false);
const motion = matchMedia("(prefers-reduced-motion: reduce)");
const proposals = useTukiProposals(props, () => emit("proposalChanged"), () => emit("expired"));
const { pending, history: proposalHistory, shown: reviewed, issue: reviewIssue, busy: deciding } = proposals;
const editable = computed(() => props.writable ?? props.view === "draft");
const currentPending = computed(() => pending.value?.termId === props.termId);
const currentHistory = computed(() => proposalHistory.value.filter(row => row.chatId === current.value?.id));
const contextLabel = computed(() => [props.termLabel, props.view === "draft"
  ? (currentPending.value ? "Pending Tuki review" : "Private draft") : "Published"].join(" · "));
const confirmingDecline = shallowRef(false);
const decisionNotice = shallowRef("");
const stagingPlan = shallowRef(false);
let lastPlanAttempt: { key: string; requestId: string } | undefined;
let reviewTrigger: HTMLElement | null = null;
const reviewHistory = computed(() => {
  const local = pending.value;
  const chatId = reviewed.value?.chatId ?? current.value?.id;
  const earlier = proposalHistory.value.filter(row => row.chatId === chatId);
  return local && "changes" in local && local.id !== reviewed.value?.id
    ? [local, ...earlier] : earlier;
});
watch(() => props.proposalVersion, () => {
  if (open.value) void proposals.reload();
});
async function reviewProposal(event: MouseEvent, decision?: TukiDecision) {
  reviewTrigger = event.currentTarget as HTMLElement;
  confirmingDecline.value = decision === "decline";
  await proposals.inspect(currentPending.value ? undefined : currentHistory.value[0]);
}
async function selectPlan(sourceRequestId: string, optionId: string, event: MouseEvent) {
  const chat = current.value?.id;
  if (!chat || !editable.value || pending.value || stagingPlan.value || !props.prepareWrite) return;
  const trigger = event.currentTarget as HTMLElement;
  stagingPlan.value = true;
  error.value = "";
  try {
    const editorRevision = await props.prepareWrite();
    if (chat !== current.value?.id) return;
    if (editorRevision === null) {
      error.value = "Save your open Schedule Builder edits before staging this option.";
      return;
    }
    const key = [chat, sourceRequestId, optionId, editorRevision].join("/");
    if (lastPlanAttempt?.key !== key) lastPlanAttempt = { key, requestId: crypto.randomUUID() };
    await scheduleRequest(history.path + "/" + chat + "/plan-selection", { method: "POST", csrf: props.csrf,
      body: { requestId: lastPlanAttempt.requestId, sourceRequestId, optionId, editorRevision } });
    lastPlanAttempt = undefined;
    reviewTrigger = trigger;
    confirmingDecline.value = false;
    await proposals.inspect();
  } catch (reason) {
    if (reason instanceof WorkspaceError && [401, 419].includes(reason.status)) emit("expired");
    else history.fail(reason instanceof Error ? reason.message : "Could not stage this option.");
  } finally {
    stagingPlan.value = false;
  }
}
async function closeReview() {
  proposals.close();
  await nextTick();
  if (reviewTrigger?.isConnected) reviewTrigger.focus();
  else focusChat();
}
async function resolveReview(decision: TukiDecision | "refresh") {
  await proposals.act(decision);
  if (!reviewed.value) {
    decisionNotice.value = decision === "approve" ? "Approved into the private draft." : "Proposal declined.";
    await closeReview();
  }
}
function followReply() {
  if (follow.value) void nextTick(() => { if (follow.value && transcript.value) transcript.value.scrollTop = transcript.value.scrollHeight; });
}
const reply = useTukiReply({ props, path: history.path, current, messages, draft, attachments: attachedFiles,
  visible: () => open.value && screen.value === "chat" && !hidden.value, reduced: () => paused.value || motion.matches,
  onError: history.fail, scroll: followReply,
  get prepareWrite() { return editable.value ? props.prepareWrite : undefined; },
  onComplete: (_, chat, files) => { attachments.sent(chat, files); void proposals.reload(); },
});
const { lastUsage, sending, waiting, revealing, pose, partial, announcement, revealedId, visualText } = reply;
const dragDepth = shallowRef(0);
const canAttach = computed(() => !!current.value && !busy.value && !attaching.value && !waiting.value && !revealing.value);
function hasFiles(event: DragEvent) { return !!event.dataTransfer?.types.includes("Files"); }
function dragOver(event: DragEvent) {
  if (!hasFiles(event)) return;
  event.preventDefault();
  event.dataTransfer!.dropEffect = canAttach.value ? "copy" : "none";
  if (event.type === "dragenter" && canAttach.value) dragDepth.value += 1;
}
function dropFiles(event: DragEvent) {
  dragDepth.value = 0;
  if (!hasFiles(event)) return;
  event.preventDefault();
  if (canAttach.value && event.dataTransfer?.files.length) void attachments.add(event.dataTransfer.files);
}
function pickFiles(event: Event) {
  const input = event.target as HTMLInputElement;
  if (canAttach.value && input.files?.length) void attachments.add(input.files);
  input.value = "";
}
async function removeFile(id: string) {
  await attachments.remove(id);
  await nextTick();
  if (document.activeElement === document.body) attachButton.value?.focus();
}
function dismissFile(key: string) {
  attachments.dismiss(key);
  void nextTick(() => attachButton.value?.focus());
}
function send() {
  if (!busy.value && !attaching.value && !composing.value) {
    error.value = "";
    decisionNotice.value = "";
    usageOpen.value = false;
    void reply.send();
  }
}
function enter(event: KeyboardEvent) {
  if (event.isComposing || composing.value || event.keyCode === 229 || event.shiftKey) return;
  event.preventDefault();
  send();
}
function escape() {
  if (usageOpen.value) { usageOpen.value = false; usageButton.value?.focus(); }
  else if (options.value) { options.value = false; header.value?.focus(); }
  else if (screen.value === "history") void back();
  else minimize();
}

function rememberScroll() {
  if (screen.value === "chat" && current.value && transcript.value) scrollPositions.set(current.value.id, transcript.value.scrollTop);
}
async function restoreScroll() {
  await nextTick();
  if (transcript.value && current.value) transcript.value.scrollTop = scrollPositions.get(current.value.id) ?? transcript.value.scrollHeight;
  reply.reconcile();
}
function focusChat() {
  if (window.matchMedia("(pointer: fine)").matches) composer.value?.focus({ preventScroll: true });
  else header.value?.focus({ preventScroll: true });
}
async function toggle(event: MouseEvent) {
  if (!clicked(event)) return;
  if (open.value) return minimize();
  open.value = true;
  screen.value = "chat";
  void proposals.reload();
  await history.initial();
  if (!open.value || screen.value !== "chat") return;
  await restoreScroll();
  focusChat();
}
function minimize(restoreFocus = true) {
  rememberScroll();
  dragDepth.value = 0;
  history.cancel();
  reply.quiet();
  usageOpen.value = false;
  open.value = false;
  options.value = false;
  if (restoreFocus) void nextTick(() => launcher.value?.focus({ preventScroll: true }));
}
function reviewIntake(source: Omit<IntakeTransfer, "chatId">) {
  if (!current.value || pending.value || !props.intakeAvailable) return;
  emit("reviewIntake", { ...source, chatId: current.value.id });
  minimize(false);
}
async function showHistory() {
  rememberScroll();
  dragDepth.value = 0;
  options.value = false;
  reply.quiet();
  usageOpen.value = false;
  screen.value = "history";
  await history.list();
}
async function choose(chat?: ChatSummary) {
  if (chat) await history.select(chat);
  else await history.fresh();
  if (!open.value || error.value) return;
  screen.value = "chat";
  await restoreScroll();
  focusChat();
}
async function back() {
  screen.value = "chat";
  await restoreScroll();
  focusChat();
}
async function older() {
  const el = transcript.value;
  if (!el) return;
  const height = el.scrollHeight;
  await history.older();
  await nextTick();
  el.scrollTop += el.scrollHeight - height;
}
function dockTo(edge: "left" | "right" | "home") {
  dock(edge);
  options.value = false;
  header.value?.focus();
}
function pageVisibility() { hidden.value = document.hidden; }
onMounted(() => document.addEventListener("visibilitychange", pageVisibility));
onUnmounted(() => document.removeEventListener("visibilitychange", pageVisibility));
</script>

<template>
  <span ref="home" class="tuki-anchor" aria-hidden="true" />
  <Teleport to="body">
    <button v-if="ready" ref="launcher" type="button" class="tuki-launcher" :style="launcherStyle"
      :aria-label="open ? 'Minimize Tuki chat' : 'Open Tuki chat'" :aria-expanded="open" aria-controls="tuki-chat"
      @pointerdown.stop="down" @pointermove.stop="move" @pointerup.stop="up" @pointercancel="up"
      @click.stop="toggle" @keydown.left.prevent="dock('left')" @keydown.right.prevent="dock('right')">
      <TukiFace :animate="!open && !paused && !hidden" />
    </button>
    <Transition name="tuki-panel">
      <section v-if="open" id="tuki-chat" class="tuki-panel" aria-label="Tuki chat" :style="panelStyle"
        @keydown.esc.stop.prevent="escape">
        <header>
          <button type="button" class="tuki-tool" :aria-label="screen === 'chat' ? 'Chat history' : 'Back to chat'"
            @click="screen === 'chat' ? showHistory() : back()">
            <svg v-if="screen === 'chat'" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11a9 9 0 1 1 2.5 7M3 5v6h6m3-5v6l4 2" /></svg>
            <span v-else aria-hidden="true">←</span>
          </button>
          <TukiFace :speaking="pose && !paused && !hidden" :animate="!paused && !hidden" />
          <div class="tuki-heading"><h2 ref="header" tabindex="-1">{{ screen === 'history' ? 'Chat history' : 'Tuki' }}</h2>
            <small>{{ contextLabel }}</small></div>
          <button type="button" class="tuki-tool" aria-label="Chat options" :aria-expanded="options" @click="options = !options">⋯</button>
          <button type="button" class="tuki-tool" aria-label="Minimize chat" @click="minimize()">−</button>
        </header>
        <div v-if="options" class="tuki-options" role="group" aria-label="Launcher options">
          <button type="button" @click="dockTo('left')">Dock left</button><button type="button" @click="dockTo('right')">Dock right</button>
          <button type="button" @click="dockTo('home')">Beside theme</button>
          <button type="button" :aria-pressed="paused" @click="paused = !paused">Pause animation</button>
        </div>
        <div v-if="error" class="tuki-error" role="alert">{{ error }}
          <button v-if="!current || screen === 'history'" type="button" @click="screen === 'history' ? history.list() : history.initial()">Try again</button>
        </div>
        <div v-if="screen === 'history'" class="tuki-history" :aria-busy="busy">
          <button type="button" class="tuki-new" :disabled="busy" @click="choose()">＋ New chat</button>
          <button v-for="chat in chats" :key="chat.id" type="button" :aria-current="chat.id === current?.id" @click="choose(chat)">
            <strong>{{ chat.title }}</strong>
            <small v-if="pending?.chatId === chat.id">Pending review</small>
            <small v-else-if="chat.updated_at">{{ new Date(chat.updated_at).toLocaleDateString() }}</small>
          </button>
          <button v-if="more" type="button" @click="history.list(true)">Older chats</button>
        </div>
        <template v-else>
          <div ref="transcript" class="tuki-transcript" aria-label="Messages" tabindex="0"
            @scroll="transcript && (follow = transcript.scrollHeight - transcript.scrollTop - transcript.clientHeight < 35)">
            <button v-if="earlier" type="button" :disabled="busy" @click="older">Earlier messages</button>
            <p v-if="busy && !messages.length" role="status">Loading conversation…</p>
            <p v-else-if="current && !messages.length && !waiting" class="tuki-empty">Ask about a class, a section, or how scheduling works.</p>
            <article v-for="m in messages" :key="m.ordinal" :class="['tuki-message', m.role]">
              <small>{{ m.role === 'user' ? 'You' : 'Tuki' }}</small>
              <p v-if="m.role === 'assistant' && m.requestId === revealedId && (revealing || partial)" aria-hidden="true">{{ visualText }}</p>
              <p v-if="m.content" :class="{ 'tuki-sr': m.role === 'assistant' && m.requestId === revealedId && (revealing || partial) }">{{ m.content }}</p>
              <ul v-if="m.attachments?.length && current" class="tuki-sent-files" aria-label="Sent files">
                <li v-for="file in m.attachments" :key="file.id">
                  <a v-if="file.available !== false" :href="attachments.url(current.id, file.id)" download>{{ file.name }}</a>
                  <span v-else>{{ file.name }} · Original expired</span>
                </li>
              </ul>
              <TukiIntakeStatus v-if="m.role === 'assistant' && m.metadata.intakeJob && current"
                :key="m.metadata.intakeJob.id" :active="open && !hidden" :reference="m.metadata.intakeJob"
                :path="history.path + '/' + current.id" :csrf="csrf" :review-available="!!intakeAvailable" :pending="!!pending"
                :plan-selectable="editable" :staging="stagingPlan"
                @expired="emit('expired')" @review="reviewIntake" @select="(id, event) => selectPlan(m.requestId, id, event)" />
              <TukiPlanOptions v-if="m.metadata.planning" :plan="m.metadata.planning" :busy="stagingPlan"
                :selectable="editable && !pending && !m.metadata.planning.version?.awaitingDecision"
                @select="(id, event) => selectPlan(m.requestId, id, event)" />
              <details v-if="m.metadata.citations?.length" class="tuki-evidence"><summary>Sources ({{ m.metadata.citations.length }})</summary>
                <ul><li v-for="cite in m.metadata.citations" :key="cite">{{ cite }}</li></ul></details>
            </article>
            <article v-if="sending && !messages.some(m => m.requestId === sending?.requestId && m.role === 'user')" class="tuki-message user">
              <small>You</small><p v-if="sending.text">{{ sending.text }}</p>
              <ul v-if="sending.attachments?.length" class="tuki-sent-files" aria-label="Sending files">
                <li v-for="file in sending.attachments" :key="file.id">{{ file.name }}</li>
              </ul>
            </article>
            <article v-if="waiting" class="tuki-message assistant"><small>Tuki</small><p aria-hidden="true">{{ visualText || 'Thinking…' }}</p></article>
            <button v-if="revealing || partial || (waiting && revealedId)" type="button" @click="reply.showFull">Show full reply</button>
          </div>
          <div class="tuki-sr" role="status" aria-atomic="true">{{ announcement }}</div>
          <div v-if="pending || currentHistory.length || decisionNotice || (reviewIssue && !reviewed)" class="tuki-proposal-bar">
            <div>
              <strong v-if="currentPending">Tuki proposal pending</strong>
              <strong v-else-if="pending">Tuki proposal in another term</strong>
              <strong v-else-if="currentHistory.length">Proposal history</strong>
              <small v-if="decisionNotice" role="status">{{ decisionNotice }}</small>
              <small v-if="reviewIssue && !reviewed" role="alert">{{ reviewIssue }}</small>
            </div>
            <div>
              <button v-if="pending && !currentPending" type="button" @click="emit('switchTerm', pending.termId)">Open pending term</button>
              <button v-if="currentPending || currentHistory.length" type="button" aria-haspopup="dialog" @click="reviewProposal($event)">Review</button>
              <template v-if="currentPending && editable">
                <button type="button" aria-haspopup="dialog" @click="reviewProposal($event, 'decline')">Decline</button>
                <button type="button" class="tuki-approve" aria-haspopup="dialog" @click="reviewProposal($event, 'approve')">Approve</button>
              </template>
            </div>
          </div>
          <form class="tuki-composer" @submit.prevent="send" @dragenter="dragOver" @dragover="dragOver"
            @dragleave="dragDepth = Math.max(0, dragDepth - 1)" @drop="dropFiles">
            <div v-if="dragDepth" class="tuki-drop" aria-hidden="true">Drop PDF, TXT, or CSV files here</div>
            <small v-if="selection" class="tuki-selection">Selected · {{ selection.label }}</small>
            <ul v-if="attachedFiles.length || uploads.length" class="tuki-attachments" aria-label="Attached files">
              <li v-for="file in attachedFiles" :key="file.id">
                <div>
                  <a :href="attachments.url(current!.id, file.id)" download>{{ file.name }}</a>
                  <small>{{ attachmentLabel(file.type) }} · {{ removing === file.id ? 'Removing…' : 'Ready to send' }}</small>
                </div>
                <button type="button" :aria-label="'Remove ' + file.name" :disabled="!canAttach" @click="removeFile(file.id)">×</button>
              </li>
              <li v-for="item in uploads" :key="item.key" :class="{ 'tuki-attachment-error': item.error }">
                <div role="status"><strong>{{ item.name }}</strong><small>{{ item.error || item.extension + ' · Uploading…' }}</small></div>
                <button v-if="item.error" type="button" :aria-label="'Remove ' + item.name" @click="dismissFile(item.key)">×</button>
              </li>
            </ul>
            <textarea ref="composer" v-model="draft" aria-label="Message Tuki" placeholder="Ask about this schedule…" rows="2" maxlength="2000" :disabled="!current"
              @keydown.enter="enter" @compositionstart="composing = true" @compositionend="composing = false" />
            <div v-if="usageOpen" class="tuki-usage" aria-label="Usage details">
              <strong>Conversation context</strong>
              <div>{{ lastUsage?.contextEstimate == null ? "Context estimate unavailable" : "Estimated input · " + lastUsage.contextEstimate + " tokens" }}</div>
              <div>Context limit unavailable</div>
              <div>{{ lastUsage?.inputTokens == null ? "Input tokens unavailable" : "Measured input · " + lastUsage.inputTokens + " tokens" }}</div>
              <div>{{ lastUsage?.outputTokens == null ? "Output tokens unavailable" : "Measured output · " + lastUsage.outputTokens + " tokens" }}</div>
              <div>{{ lastUsage?.remainingQuota == null ? "Provider allowance unavailable" : "Remaining provider allowance · " + lastUsage.remainingQuota }}</div>
            </div>
            <div class="tuki-actions">
              <input ref="filePicker" type="file" name="attachments" accept=".pdf,.txt,.csv" multiple hidden @change="pickFiles" />
              <button ref="attachButton" type="button" class="tuki-attach" aria-label="Attach file" title="Attach PDF, TXT, or CSV"
                :disabled="!canAttach" @click="filePicker?.click()">＋</button>
              <button ref="usageButton" type="button" :aria-expanded="usageOpen" @click="usageOpen = !usageOpen">Usage</button>
              <button v-if="waiting || revealing" type="button" class="tuki-send" aria-label="Stop response" @click="reply.stop">■</button>
              <button v-else type="submit" class="tuki-send" aria-label="Send message"
                :disabled="(!draft.trim() && !attachedFiles.length) || busy || attaching || !current">↑</button>
            </div>
          </form>
        </template>
      </section>
    </Transition>
  </Teleport>
  <TukiReviewDialog v-if="reviewed" :review="reviewed" :history="reviewHistory" :term="termLabel"
    :writable="editable" :busy="deciding" :issue="reviewIssue" :confirm-decline="confirmingDecline"
    @act="resolveReview" @choose="proposals.inspect" @close="closeReview" />
</template>

<style src="./tuki-chat.css" />
