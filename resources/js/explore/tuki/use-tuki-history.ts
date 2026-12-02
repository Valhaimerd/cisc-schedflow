import { onUnmounted, ref, shallowRef } from "vue";
import { scheduleRequest, WorkspaceError } from "../schedule-workspace-api";
import type { TukiAttachment } from "./use-tuki-attachments";
import type { PlanningResult } from "./tuki-planning";

export type ChatSummary = { id: string; title: string; updated_at?: string };
export type Usage = { inputTokens: number | null; outputTokens: number | null; contextEstimate: number | null; remainingQuota: number | null };
export type FilePurpose = "review" | "summary" | "cards" | "build-and-place";
export type IntakeJobReference = { id: string; kind?: "intake" | "semester"; status: "queued" | "running" | "ready" | "failed" | "stale";
  requestId?: string; attachmentId?: string; purpose?: FilePurpose };
export type Message = { ordinal: number; requestId: string; role: "user" | "assistant"; content: string; attachments?: TukiAttachment[];
  metadata: { usage?: Usage; citations?: string[]; source?: string; view?: "draft" | "published"; selection?: string | null; replyTo?: string | null;
    editorRevision?: number; proposal?: { id: string; version: number; after?: unknown }; attachments?: TukiAttachment[];
    revision?: number | null; cardChoices?: { id: string; label: string }[]; attachFile?: boolean; intakeJob?: IntakeJobReference; planning?: PlanningResult } };
type Detail = { chat: ChatSummary; messages: Message[]; hasEarlier: boolean; attachments?: TukiAttachment[] };

export function useTukiHistory(props: { termId: string; csrf: string }, expired: () => void) {
  const chats = shallowRef<ChatSummary[]>([]);
  const current = shallowRef<ChatSummary>();
  const messages = shallowRef<Message[]>([]);
  const earlier = shallowRef(false);
  const more = shallowRef(false);
  const busy = shallowRef(false);
  const error = shallowRef("");
  const drafts = ref<Record<string, string>>({});
  const staged = ref<Record<string, TukiAttachment[]>>({});
  const attachmentVersions = new Map<string, number>();
  function changeAttachments(chat: string, update: (files: TukiAttachment[]) => TukiAttachment[]) {
    attachmentVersions.set(chat, (attachmentVersions.get(chat) ?? 0) + 1);
    staged.value[chat] = update(staged.value[chat] ?? []);
  }
  let page = 0;
  let operation: AbortController | undefined;
  const path = "terms/" + encodeURIComponent(props.termId) + "/tuki/chats";
  function fail(reason: unknown) {
    if (reason instanceof WorkspaceError && (reason.status === 401 || reason.status === 419)) { expired(); return; }
    error.value = reason instanceof Error ? reason.message : "Unable to load the conversation. Try again.";
  }
  async function read(fn: (signal: AbortSignal) => Promise<void>) {
    operation?.abort();
    const controller = new AbortController();
    operation = controller;
    busy.value = true;
    error.value = "";
    try { await fn(controller.signal); }
    catch (reason) { if (!controller.signal.aborted) fail(reason); }
    finally { if (operation === controller) busy.value = false; }
  }
  async function list(append = false) {
    await read(async signal => {
      const next = append ? page + 1 : 1;
      const data = await scheduleRequest<{ chats: ChatSummary[]; hasMore: boolean }>(path + "?page=" + next, { signal });
      if (signal.aborted) return;
      page = next;
      chats.value = append ? [...chats.value, ...data.chats] : data.chats;
      more.value = data.hasMore;
    });
  }
  let creationId: string | null = null;
  async function fresh() {
    creationId ??= crypto.randomUUID();
    await read(async signal => {
      const data = await scheduleRequest<Detail>(path, { method: "POST", body: { id: creationId }, signal, csrf: props.csrf });
      if (signal.aborted) return;
      creationId = null;
      current.value = data.chat;
      chats.value = [data.chat, ...chats.value.filter(row => row.id !== data.chat.id)];
      messages.value = data.messages;
      earlier.value = data.hasEarlier;
      staged.value[data.chat.id] = data.attachments ?? [];
    });
  }
  async function select(chat: ChatSummary) {
    const version = attachmentVersions.get(chat.id);
    await read(async signal => {
      const data = await scheduleRequest<Detail>(path + "/" + chat.id, { signal });
      if (signal.aborted) return;
      current.value = data.chat;
      messages.value = data.messages;
      earlier.value = data.hasEarlier;
      if (version === attachmentVersions.get(chat.id)) staged.value[chat.id] = data.attachments ?? [];
    });
  }
  async function older() {
    if (!current.value || !messages.value.length) return;
    await read(async signal => {
      const data = await scheduleRequest<Detail>(path + "/" + current.value!.id + "?before=" + messages.value[0].ordinal, { signal });
      if (signal.aborted) return;
      messages.value = [...data.messages, ...messages.value];
      earlier.value = data.hasEarlier;
    });
  }

  async function loadInitial() {
    await list();
    if (error.value || operation?.signal.aborted) return;
    if (chats.value[0]) await select(chats.value[0]);
    else await fresh();
  }
  let initialLoad: Promise<void> | undefined;
  function initial() {
    if (current.value) return;
    return initialLoad ??= loadInitial().finally(() => { initialLoad = undefined; });
  }
  function cancel() { operation?.abort(); busy.value = false; }
  onUnmounted(cancel);
  return { chats, current, messages, earlier, more, busy, error, drafts, staged, changeAttachments,
    path, list, fresh, select, older, initial, fail };
}
