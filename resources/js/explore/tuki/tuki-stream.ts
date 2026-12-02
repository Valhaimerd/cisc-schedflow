import { WorkspaceError } from "../schedule-workspace-api";
import type { Message } from "./use-tuki-history";

export async function readReply(response: Response, delta: (text: string) => void): Promise<Message> {
  if (!response.headers.get("Content-Type")?.includes("application/x-ndjson")) return (await response.json()).reply;
  if (!response.body) throw new Error("The response was interrupted. Send again to retry.");
  const reader = response.body.getReader();
  const decoder = new TextDecoder();
  let buffer = "";
  function line(raw: string): Message | undefined {
    if (!raw.trim()) return;
    const frame = JSON.parse(raw);
    if (frame.error) throw new WorkspaceError(frame.error, frame.status ?? 503);
    if (typeof frame.delta === "string") delta(frame.delta);
    if (frame.reply) return frame.reply;
  }
  try {
    while (true) {
      const { value, done } = await reader.read();
      buffer += decoder.decode(value, { stream: !done });
      const rows = buffer.split("\n");
      buffer = rows.pop() ?? "";
      if (done && buffer) rows.push(buffer);
      for (const row of rows) {
        const reply = line(row);
        if (reply) return reply;
      }
      if (done) throw new Error("The response was interrupted. Send again to retry.");
    }
  } finally {
    await reader.cancel().catch(() => {});
    reader.releaseLock();
  }
}
