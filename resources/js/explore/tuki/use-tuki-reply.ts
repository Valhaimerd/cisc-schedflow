import { computed, nextTick, onUnmounted, shallowRef, type Ref } from "vue";
import { scheduleResponse, WorkspaceError } from "../schedule-workspace-api";
import { readReply } from "./tuki-stream";
import { type ChatSummary, type Message } from "./use-tuki-history";
import type { TukiAttachment } from "./use-tuki-attachments";

type Turn = { requestId: string; text: string; view: "draft" | "published"; selection: string | null; replyTo?: string;
  editorRevision?: number; attachments?: TukiAttachment[] };
type Options = {
  props: { view: Turn["view"]; selection: { id: string } | null; csrf: string };
  path: string; current: Ref<ChatSummary | undefined>; messages: Ref<Message[]>; draft: Ref<string>; attachments: Ref<TukiAttachment[]>;
  reduced: () => boolean; onError: (e: unknown) => void; scroll: (force?: boolean) => void; visible: () => boolean;
  prepareWrite?: () => Promise<number | null>; onComplete?: (reply: Message, chat: string, attached: string[]) => void;
};

export function useTukiReply(o: Options) {
  const waiting = shallowRef(false);
  const revealing = shallowRef(false);
  const pose = shallowRef(false);
  const visualText = shallowRef("");
  const revealedId = shallowRef("");
  const announcement = shallowRef("");
  const partial = shallowRef(false);
  const sending = shallowRef<Turn>();
  const retries = new Map<string, Turn>();
  const lastUsage = computed(() => o.messages.value.findLast(m => m.metadata.usage)?.metadata.usage);
  let controller: AbortController | undefined;
  let restoreDraft: (() => void) | undefined;
  let frame = 0;
  let received = "";
  let skip = false;
  let lastFrame = 0;
  let since = 0;
  const wordInterval = 40;
  const revealBudget = 1400;
  function settle() {
    cancelAnimationFrame(frame);
    frame = 0;
    revealing.value = false;
    pose.value = false;
  }
  function showFull() {
    skip = true;
    settle();
    partial.value = false;
    visualText.value = received;
  }
  function quiet() {
    controller?.abort();
    restoreDraft?.();
    restoreDraft = undefined;
    waiting.value = false;
    sending.value = undefined;
    showFull();
    revealedId.value = "";
    received = "";
    visualText.value = "";
  }
  function stop() {
    if (waiting.value) {
      quiet();
      announcement.value = "Response stopped. Send again to retry.";
    } else if (revealing.value) {
      settle();
      partial.value = true;
      announcement.value = "Reveal stopped.";
    }
  }
  function advance(time: number) {
    if (skip || !o.visible() || o.reduced()) { showFull(); o.scroll(); return; }
    const rest = received.slice(visualText.value.length);
    // Reveal whole words. Scale each frame to the backlog so a long answer finishes promptly.
    const groups = rest.match(/\s*\S+\s*|\s+/gu) ?? [];
    if (time - lastFrame >= wordInterval || !visualText.value) {
      const step = Math.max(1, Math.ceil(groups.length / Math.max(1, (revealBudget - (time - since)) / wordInterval)));
      visualText.value += groups.slice(0, step).join("");
      lastFrame = time;
      o.scroll();
    }
    if (visualText.value === received) { settle(); return; }
    pose.value = Math.floor((time - since) / 195) % 2 === 0;
    frame = requestAnimationFrame(advance);
  }
  function receive(text: string) {
    received = text;
    if (!received.startsWith(visualText.value)) visualText.value = "";
    if (skip || o.reduced() || !o.visible()) { showFull(); o.scroll(); return; }
    if (frame || visualText.value === received) return;
    since = performance.now();
    revealing.value = true;
    frame = requestAnimationFrame(advance);
  }
  async function send() {
    const chat = o.current.value;
    const input = o.draft.value;
    const text = input.trim();
    const attachments = o.attachments.value;
    if (!chat || (!text && !attachments.length) || waiting.value) return;
    quiet();
    skip = false;
    const retry = retries.get(chat.id);
    const selection = o.props.selection?.id ?? null;
    const last = o.messages.value.at(-1);
    const replyTo = !retry && last?.role === "assistant" ? last.requestId : undefined;
    const view = o.props.view;
    const retryIds = new Set(retry?.attachments?.map(file => file.id));
    const reuse = retry?.text === text && retry.view === view && retry.selection === selection
      && retryIds.size === attachments.length && attachments.every(file => retryIds.has(file.id));
    const turn: Turn = reuse ? retry : { requestId: crypto.randomUUID(), text, view, selection, replyTo, attachments };
    const active = new AbortController();
    controller = active;
    restoreDraft = () => { if (o.current.value?.id === chat.id && !o.draft.value) o.draft.value = input; };
    o.draft.value = "";
    waiting.value = true;
    sending.value = turn;
    announcement.value = "Waiting for Tuki.";
    o.scroll(true);
    try {
      const revision = attachments.length ? undefined : await o.prepareWrite?.();
      if (active.signal.aborted || o.current.value?.id !== chat.id || o.props.view !== view) return;
      if (revision === null) {
        o.onError(new Error("Save the open schedule edits before sending this request."));
        return;
      }
      if (!reuse) turn.editorRevision = revision;
      retries.set(chat.id, turn);
      const { attachments: attached, ...message } = turn;
      const attachmentIds = attached?.map(file => file.id) ?? [];
      const response = await scheduleResponse(o.path + "/" + chat.id + "/messages", {
        method: "POST", csrf: o.props.csrf, signal: active.signal,
        body: attachmentIds.length ? { ...message, attachmentIds } : message, accept: "application/x-ndjson, application/json",
      });
      const reply = await readReply(response, chunk => {
        if (active.signal.aborted) return;
        revealedId.value = turn.requestId;
        receive(received + chunk);
      });
      if (active.signal.aborted || o.current.value?.id !== chat.id) return;
      const user: Message = { role: "user", requestId: turn.requestId, content: turn.text, ordinal: reply.ordinal - 1,
        attachments: reply.metadata.attachments ?? attached,
        metadata: { view: turn.view, selection: turn.selection, replyTo: turn.replyTo, editorRevision: turn.editorRevision } };
      o.messages.value = [...o.messages.value.filter(m => m.requestId !== turn.requestId), user, reply].sort((a,b) => a.ordinal - b.ordinal);
      restoreDraft = undefined;
      retries.delete(chat.id);
      announcement.value = "Tuki. " + reply.content;
      revealedId.value = turn.requestId;
      receive(reply.content);
      o.onComplete?.(reply, chat.id, attachmentIds);
      await nextTick();
      o.scroll();
    } catch (e) {
      if (!active.signal.aborted) {
        if (e instanceof WorkspaceError && e.status === 409 && !e.message.includes("already in progress")) {
          retries.delete(chat.id);
        }
        settle();
        revealedId.value = "";
        announcement.value = "";
        o.onError(e);
      }
    } finally {
      if (controller === active) {
        restoreDraft?.();
        restoreDraft = undefined;
        waiting.value = false;
        sending.value = undefined;
      }
    }
  }
  function reconcile() {
    const chat = o.current.value;
    if (!chat) return;
    const retry = retries.get(chat.id);
    if (retry && o.messages.value.some(m => m.requestId === retry.requestId && m.role === "assistant")) {
      if (o.draft.value.trim() === retry.text) o.draft.value = "";
      retries.delete(chat.id);
    }
    const last = o.messages.value.at(-1);
    if (!last || last.role !== "user" || retries.has(chat.id)) return;
    if (last.metadata.view !== "draft" && last.metadata.view !== "published") return;
    retries.set(chat.id, { requestId: last.requestId, text: last.content, view: last.metadata.view,
      selection: last.metadata.selection ?? null, replyTo: last.metadata.replyTo ?? undefined, editorRevision: last.metadata.editorRevision,
      attachments: last.attachments });
    if (!o.draft.value) o.draft.value = last.content;
  }
  onUnmounted(quiet);
  return { lastUsage, waiting, revealing, pose, revealedId, visualText, partial, announcement, sending, send, stop, quiet, reconcile, showFull };
}
