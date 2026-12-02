import { computed, onUnmounted, ref, type Ref } from "vue";
import { WorkspaceError } from "../schedule-workspace-api";
import { transferRequest } from "../transfer-files";

export type TukiAttachment = { id: string; name: string; type: string; size: number; available?: boolean };
type Upload = { key: string; name: string; extension: string; error: string };

const maxFiles = 4;

export function attachmentLabel(type: string) {
  return ({ "application/pdf": "PDF", "text/csv": "CSV", "text/plain": "TXT" } as Record<string, string>)[type] ?? "File";
}

export function useTukiAttachments(options: {
  path: string; current: Ref<{ id: string } | undefined>; csrf: () => string; maxKib: () => number;
  staged: Ref<Record<string, TukiAttachment[]>>;
  change: (chat: string, update: (files: TukiAttachment[]) => TukiAttachment[]) => void;
  onError: (reason: unknown) => void;
}) {
  const uploads = ref<Record<string, Upload[]>>({});
  const deleting = ref<Record<string, string>>({});
  const staged = computed(() => options.staged.value[options.current.value?.id ?? ""] ?? []);
  const activeUploads = computed(() => uploads.value[options.current.value?.id ?? ""] ?? []);
  const removing = computed(() => deleting.value[options.current.value?.id ?? ""]);
  const busy = computed(() => !!removing.value || activeUploads.value.some(upload => !upload.error));
  const controller = new AbortController();
  onUnmounted(() => controller.abort());

  function url(chat: string, id?: string) {
    return `/schedules/${options.path}/${encodeURIComponent(chat)}/attachments${id ? `/${encodeURIComponent(id)}` : ""}`;
  }
  function changeUploads(chat: string, update: (pending: Upload[]) => Upload[]) {
    uploads.value[chat] = update(uploads.value[chat] ?? []);
  }
  function dismiss(chat: string, key: string) {
    changeUploads(chat, pending => pending.filter(upload => upload.key !== key));
  }
  async function add(files: FileList | File[]) {
    const chat = options.current.value?.id;
    if (!chat || busy.value) return;
    const maxKib = options.maxKib();
    let room = maxFiles - staged.value.length;
    const accepted: { upload: Upload; file: File }[] = [];
    const batch = Array.from(files).slice(0, maxFiles + 1).map(file => {
      const extension = file.name.match(/\.(pdf|txt|csv)$/i)?.[1].toUpperCase() ?? "File";
      let error = "";
      if (extension === "File") error = "Choose a PDF, TXT, or CSV file.";
      else if (file.size > maxKib * 1024) error = `Choose a file up to ${maxKib / 1024} MiB.`;
      else if (file.size === 0) error = "Choose a file with content.";
      else if (room === 0) error = "You can attach up to four files.";
      const upload = { key: crypto.randomUUID(), name: file.name, extension, error };
      if (!error) { room -= 1; accepted.push({ upload, file }); }
      return upload;
    });
    changeUploads(chat, pending => [...pending.filter(upload => !upload.error), ...batch]);
    for (const { upload, file } of accepted) {
      if (controller.signal.aborted) return;
      try {
        const body = new FormData();
        body.append("file", file);
        const response = await transferRequest(url(chat), {
          method: "POST", body, headers: { "X-CSRF-TOKEN": options.csrf() }, signal: controller.signal,
        });
        const { attachment } = await response.json() as { attachment: TukiAttachment };
        options.change(chat, files => files.some(file => file.id === attachment.id) ? files : [...files, attachment]);
        dismiss(chat, upload.key);
      } catch (reason) {
        if (controller.signal.aborted) return;
        const error = reason instanceof WorkspaceError ? reason.message : "The upload failed. Select the file again.";
        changeUploads(chat, pending => pending.map(item => item.key === upload.key ? { ...item, error } : item));
        if (reason instanceof WorkspaceError && (reason.status === 401 || reason.status === 419)) {
          options.onError(reason);
          return;
        }
      }
    }
  }
  async function remove(id: string) {
    const chat = options.current.value?.id;
    if (!chat || busy.value) return;
    deleting.value[chat] = id;
    try {
      await transferRequest(url(chat, id), { method: "DELETE", headers: { "X-CSRF-TOKEN": options.csrf() }, signal: controller.signal });
      options.change(chat, files => files.filter(file => file.id !== id));
    } catch (reason) {
      if (!controller.signal.aborted) options.onError(reason);
    } finally {
      delete deleting.value[chat];
    }
  }
  return { staged, uploads: activeUploads, removing, busy, url, add, remove,
    dismiss: (key: string) => { if (options.current.value) dismiss(options.current.value.id, key); },
    sent: (chat: string, ids: string[]) => { if (ids.length) options.change(chat, files => files.filter(file => !ids.includes(file.id))); },
  };
}
