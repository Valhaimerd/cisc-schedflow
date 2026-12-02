import assert from "node:assert/strict";
import { randomUUID } from "node:crypto";
import { readFile } from "node:fs/promises";
import { setTimeout as sleep } from "node:timers/promises";
import { request } from "@playwright/test";

const baseURL = process.env.COURSE_TEST_URL || "http://127.0.0.1:8185";
assert.equal(new URL(baseURL).hostname, "127.0.0.1", "Use the isolated course fixture on loopback.");
const contexts = [];
async function client() {
  const api = await request.newContext({ baseURL, extraHTTPHeaders: { Accept: "application/json" } });
  contexts.push(api);
  return api;
}
async function json(responsePromise, status = 200) {
  const response = await responsePromise;
  assert.equal(response.status(), status, `${response.url()} returned ${response.status()}`);
  return response.json();
}
async function login(role) {
  const api = await client();
  const { csrfToken } = await json(api.get("/api/v1/auth/session"));
  const actor = await json(api.post("/api/v1/auth/login", {
    headers: { "X-CSRF-TOKEN": csrfToken },
    data: { email: role + "1@cisc.schedflow", password: role === "registrar" ? "Course-Registrar-85" : "Course-Faculty-85" },
  }));
  assert.equal(actor.registrar, role === "registrar");
  if (role === "faculty") assert.equal(actor.faculty.id, "teacher-b");
  return { api, headers: { "X-CSRF-TOKEN": actor.csrfToken } };
}

async function importSample({ api, headers }, term, format) {
  const stem = `/schedules/terms/${term}`;
  const chatId = randomUUID();
  const chats = stem + "/tuki/chats";
  await json(api.post(chats, { headers, data: { id: chatId } }));
  const chat = chats + "/" + chatId;
  const name = "weekly-timetable." + format;
  const bytes = await readFile(new URL("../../output/pdf/tuki-timetable/" + name, import.meta.url));
  const upload = await json(api.post(chat + "/attachments", { headers, multipart: {
    file: { name, mimeType: format === "pdf" ? "application/pdf" : "text/plain", buffer: bytes },
  } }), 201);
  const attachmentId = upload.attachment.id;
  const receipt = await json(api.post(chat + "/messages", { headers, data: {
    requestId: randomUUID(), view: "draft", text: "Put this on the timetable and build whatever is missing.", attachmentIds: [attachmentId],
  } }));
  const jobId = receipt.reply.metadata.intakeJob.id;
  let status;
  for (let i = 0; i < 60; i++) {
    status = (await json(api.get(chat + "/intake-jobs/" + jobId))).job.status;
    if (!["queued", "running"].includes(status)) break;
    await sleep(500);
  }
  assert.equal(status, "ready", format + " background job");
  const review = await json(api.post(stem + "/transfer/review", { headers, multipart: {
    intake: JSON.stringify({ chatId, jobId, attachmentId }), edits: "{}",
  } }));
  assert.deepEqual(review.rows.map(row => row.dataset).sort(), ["class_cards", "class_placements", "class_placements"]);
  assert(review.rows.every(row => row.status === "ready"));
  console.log(format.toUpperCase(), "worker finished; one missing card and two placements ready for review.");
}

try {
  const guest = await client();
  const health = await json(guest.get("/api/health"));
  assert.deepEqual(health, { status: "ok", version: process.env.APP_VERSION || "development", database: "connected" });
  for (const url of ["/explore", "/manifest.webmanifest", "/api/docs", "/api/openapi.yaml", "/vendor/swagger-ui/swagger-ui-bundle.js", "/vendor/swagger-ui/swagger-ui.css"]) {
    const res = await guest.get(url);
    assert.equal(res.status(), 200, url);
    if (url.endsWith(".yaml")) assert.match(await res.text(), /openapi: ['"]?3\./);
    if (url.endsWith(".js")) assert.match(res.headers()["content-type"], /javascript/);
  }
  const { current, data: terms } = await json(guest.get("/api/v1/terms"));
  const term = terms.find(term => term.year === current.year && term.semester === current.semester);
  assert(term, "The active semester is available for guests.");
  const apiTerm = "/api/v1/terms/" + term.id;
  const denied = await json(guest.get(apiTerm + "/cards"), 401);
  assert.equal(denied.error.code, "UNAUTHENTICATED");
  const faculty = await login("faculty");
  const staffDenial = await faculty.api.get(apiTerm + "/cards");
  assert([401, 403].includes(staffDenial.status()), "Faculty cannot open registrar drafts.");
  const registrar = await login("registrar");
  const cards = await json(registrar.api.get(apiTerm + "/cards"));
  const published = await json(guest.get(apiTerm + "/weekly"));
  assert(Array.isArray(cards.data) && Array.isArray(published.data));
  console.log("Health, OpenAPI assets, role logins, private draft authorization and public timetable passed.");
  if (process.argv.includes("--imports")) {
    assert.equal(term.year, 2026, "The unmodified samples target AY 2026 first semester.");
    assert.equal(term.semester, 1);
    assert(cards.data.some(card => card.id === "lecture"));
    for (const format of ["pdf", "txt"]) await importSample(registrar, term.id, format);
    assert.deepEqual(await json(registrar.api.get(apiTerm + "/cards")), cards);
    assert.deepEqual(await json(guest.get(apiTerm + "/weekly")), published);
    console.log("The draft and public release still match their original snapshots.");
  }
} finally {
  await Promise.all(contexts.map(api => api.dispose()));
}
