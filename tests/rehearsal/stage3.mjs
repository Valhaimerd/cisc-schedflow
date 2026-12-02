import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { randomBytes, randomUUID } from "node:crypto";
import { mkdir, readdir, readFile, writeFile } from "node:fs/promises";
import { join, resolve } from "node:path";
import { setTimeout as delay } from "node:timers/promises";
import { fileURLToPath } from "node:url";
import { chromium, expect, request } from "@playwright/test";

// Run from any directory. Only the application has a host port. No host credentials or .env are forwarded.
const fixtures = fileURLToPath(new URL(".", import.meta.url));
const root = resolve(fixtures, "../..");
const name = "schedflow-test-" + randomBytes(6).toString("hex");
const app = name + "-app", db = name + "-db", auth = name + "-auth";
const password = randomBytes(24).toString("hex");
const registrarId = randomUUID(), facultyId = randomUUID();
const tag = "cisc-schedflow:stage3-rehearsal";
const dataSheets = ["programs", "sections", "subjects", "class_cards", "class_placements", "assessment_cards", "assessment_placements"];
const evidence = process.env.SCHEDFLOW_REHEARSAL_EVIDENCE;
const containers = [], clients = [];
let network = false, browser;

function docker(args, input, binary = false) {
  return execFileSync("docker", args, {
    cwd: root, input, encoding: binary ? undefined : "utf8", maxBuffer: 32 * 1024 * 1024,
    stdio: ["pipe", "pipe", "pipe"], windowsHide: true,
  });
}
function run(container, args) {
  docker(["run", "-d", "--name", container, "--network", name, ...args]);
  containers.push(container);
}
function sql(statement) {
  return docker(["exec", "-i", db, "psql", "-XAtq", "-v", "ON_ERROR_STOP=1", "-U", "postgres"], statement).trim();
}
async function waitFor(check, label) {
  let failure;
  for (let attempt = 0; attempt < 80; attempt++) {
    try { if (await check()) return; } catch (error) { failure = error; }
    await delay(250);
  }
  throw new Error("Timed out waiting for " + label, { cause: failure });
}
async function checked(responsePromise, status = 200) {
  const response = await responsePromise;
  if (response.status() !== status) {
    throw new Error(response.url() + " expected " + status + ", received " + response.status() + ". " + (await response.text()).slice(0, 1600));
  }
  return response;
}
async function client(baseURL, email) {
  const api = await request.newContext({ baseURL, extraHTTPHeaders: { Accept: "application/json" } });
  clients.push(api);
  const document = await (await checked(api.get("/explore"))).text();
  let csrf = document.match(/<meta name="csrf-token" content="([^"]+)"/)[1];
  if (email) {
    const login = await (await checked(api.post("/schedules/session", {
      headers: { "X-CSRF-TOKEN": csrf }, data: { email, password },
    }))).json();
    assert.equal(login.registrar, email.startsWith("registrar"));
    if (!login.registrar) assert.equal(login.faculty.id, "teacher-one");
    csrf = login.csrfToken;
  }
  return { api, headers: { "X-CSRF-TOKEN": csrf } };
}
function workbook(buffer, records) {
  return docker(["exec", "-i", app, "php", "/qa/workbook.php"],
    JSON.stringify({ workbook: buffer.toString("base64"), records }), true);
}
function monday(start, weeks) {
  const day = new Date(start + "T00:00:00Z");
  day.setUTCDate(day.getUTCDate() + (8 - day.getUTCDay()) % 7 + 7 * weeks);
  return day.toISOString().slice(0, 10);
}

try {
  const image = process.argv.includes("--use-image")
    ? docker(["image", "inspect", "-f", "{{.Id}}", tag]).trim()
    : docker(["build", "-q", "-t", tag, "."]).trim().split(/\s+/).at(-1);
  docker(["network", "create", name]);
  network = true;
  run(db, ["--network-alias", "database", "--tmpfs", "/var/lib/postgresql/data", "-e", "POSTGRES_PASSWORD=" + password, "postgres:17-alpine"]);
  const mount = ["--mount", "type=bind,source=" + fixtures + ",target=/qa,readonly"];
  run(auth, [...mount, "--network-alias", "identity", "-e", "REGISTRAR_ID=" + registrarId,
    "-e", "FACULTY_ID=" + facultyId, "-e", "FIXTURE_PASSWORD=" + password, image, "php", "-S", "0.0.0.0:8090", "/qa/auth.php"]);
  await waitFor(() => docker(["exec", db, "pg_isready", "-h", "127.0.0.1", "-U", "postgres"]).includes("accepting connections"), "PostgreSQL");
  sql(`create role anon; create role authenticated; create role schedflow_app login password '${password}';
       create schema auth; create table auth.users(id uuid primary key);
       grant create on database postgres to schedflow_app; grant usage on schema auth to schedflow_app;
       grant references on auth.users to schedflow_app;`);
  const migrations = join(root, "supabase", "migrations");
  const files = (await readdir(migrations)).filter(file => /^\d+_(stage[1-4]|tuki)_.*\.sql$/.test(file)).sort();
  assert(files.some(file => file.includes("stage3_transfer_batches")));
  for (const file of files) sql("set role schedflow_app;\n" + await readFile(join(migrations, file), "utf8"));
  sql(await readFile(join(root, "tests", "stage3-database.sql"), "utf8"));
  sql(`insert into auth.users values ('${facultyId}');
       insert into scheduling.faculty_accounts values ('${facultyId}', 'faculty1@cisc.schedflow', 'teacher-one');`);
  run(app, [...mount, "-p", "127.0.0.1::8000", "-e", "SCHEDFLOW_SCHEDULING_ENABLED=true",
    "-e", "SCHEDFLOW_FACULTY_ENABLED=true", "-e", "SCHEDFLOW_STANDARD_CARDS=false", "-e", "SCHEDFLOW_REGISTRAR_ID=" + registrarId,
    "-e", "SUPABASE_URL=http://identity:8090", "-e", "SUPABASE_PUBLISHABLE_KEY=rehearsal", "-e", "DB_CONNECTION=pgsql",
    "-e", "DB_HOST=database", "-e", "DB_DATABASE=postgres", "-e", "DB_USERNAME=schedflow_app", "-e", "DB_PASSWORD=" + password,
    "-e", "SESSION_DRIVER=database", "-e", "SESSION_TABLE=scheduling.web_sessions",
    "-e", "CACHE_STORE=database", "-e", "DB_CACHE_TABLE=scheduling.web_cache",
    "-e", "DB_CACHE_LOCK_TABLE=scheduling.web_cache_locks",
    "-e", "DB_SSLMODE=disable", "-e", "APP_KEY=base64:" + randomBytes(32).toString("base64"), image]);
  const url = "http://" + docker(["port", app, "8000/tcp"]).trim();
  await waitFor(async () => (await fetch(url + "/up")).ok, "Laravel");
  console.log("Runtime", docker(["exec", app, "php", "-r", "echo PHP_VERSION;"]), "PostgreSQL", sql("show server_version"), "image", image.substring(0, 19));

  const registrar = await client(url, "registrar1@cisc.schedflow");
  const guest = await client(url), faculty = await client(url, "faculty1@cisc.schedflow");
  assert(Number(sql("select count(*) from scheduling.web_sessions")) >= 3);
  assert(Number(sql("select count(*) from scheduling.web_cache")) >= 1);
  console.log("PostgreSQL sessions and login rate limiting verified.");
  const terms = await (await checked(registrar.api.get("/schedules/terms"))).json();
  const term = terms.terms.find(t => t.year === terms.current.year && t.semester === terms.current.semester);
  assert(term && /^[0-9a-f-]{36}$/.test(term.id));
  const holiday = monday(term.startsOn, 2), exam = monday(term.startsOn, 3);
  sql(`update scheduling.terms set calendar_confirmed=true where id='${term.id}';
       insert into scheduling.term_faculty (term_id,id,name,cisc,active) values
       ('${term.id}','teacher-one','Fixture Teacher',true,true), ('${term.id}','teacher-two','Fixture Proctor',true,true);
       insert into scheduling.term_non_teaching_dates values ('${term.id}','${holiday}');`);
  const path = "/schedules/terms/" + term.id, transfer = path + "/transfer";
  const bundle = transfer + "/data?format=xlsx&" + dataSheets.map(sheet => "datasets[]=" + sheet).join("&");
  const revision = () => Number(sql(`select revision from scheduling.terms where id='${term.id}'`));
  for (const actor of [guest, faculty]) {
    await checked(actor.api.get(bundle), 401);
    await checked(actor.api.post(transfer + "/review", { headers: actor.headers }), 401);
    await checked(actor.api.get(transfer + "/timetable?source=draft"), 403);
  }
  await checked(guest.api.get(transfer + "/timetable?scope=faculty"), 403);
  const all = path + "/weekly?mode=all";
  const before = await (await checked(guest.api.get(all))).json();
  assert.equal(before.releaseId, null);
  assert.deepEqual(before.entries, []);
  const template = await (await checked(registrar.api.get(bundle + "&template=1"))).body();
  const sheetRows = {
    programs: [{ code: "QA", name: "Quality Assurance" }],
    sections: [{ program_code: "QA", year: "1", letter: "A" }],
    subjects: [{ code: "QA 10", name: "Timetable Workshop", units: "3", has_lab: "no" }],
    class_cards: [{ id: "qa-class", subject_code: "QA 10", section: "QA 1A", instructor: "Fixture Teacher", part_minutes: "180" }],
    class_placements: [{ id: "qa-class-meeting", card_id: "qa-class", part: "0", room_id: "g3", weekday: "1", start_time: "09:00" }],
    assessment_cards: [{ id: "qa-quiz", source_card_id: "qa-class", assessment_type: "Quiz", proctor: "Fixture Proctor", part_minutes: "60" }],
    assessment_placements: [{ id: "qa-quiz-meeting", card_id: "qa-quiz", part: "0", room_id: "g3", weekday: "1", start_time: "14:00", date: exam }],
  };
  const filled = workbook(template, sheetRows);
  const review = async (bytes, filename = "handoff.xlsx", mimeType = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet") => (await checked(registrar.api.post(transfer + "/review", { headers: registrar.headers,
    multipart: { file: { name: filename, mimeType, buffer: bytes } },
  }))).json();
  const apply = (body, status = 200) => checked(registrar.api.post(transfer + "/apply", { headers: registrar.headers, data: body }), status);
  const first = await review(filled), stale = await review(filled);
  assert.deepEqual(first.rows.map(row => row.status), Array(7).fill("ready"), JSON.stringify(first.rows));
  assert.equal(sql("select count(*) from scheduling.drafts"), "0");
  assert.equal(sql("select count(*) from scheduling.subject_revisions"), "0");
  const initialRevision = revision();
  const body = { reviewId: first.reviewId, selected: first.rows.map(row => row.key), updates: [] };
  const receipt = await (await apply(body)).json();
  assert.equal(receipt.applied, 7);
  assert.equal(receipt.revision, initialRevision + 1);
  assert.deepEqual(await (await apply(body)).json(), receipt);
  await apply({ ...body, reviewId: stale.reviewId }, 409);
  await apply({ ...body, selected: [] }, 409);
  assert.equal(revision(), receipt.revision);
  assert.deepEqual(await (await checked(guest.api.get(all))).json(), before);
  assert.equal(sql("select jsonb_array_length(state->'cards') || ':' || jsonb_array_length(state->'entries') from scheduling.drafts"), "2:2");
  const exported = await (await checked(registrar.api.get(bundle))).body();
  const reimport = await review(exported);
  assert(reimport.rows.length >= 7);
  assert(reimport.rows.every(row => row.status === "unchanged"), JSON.stringify(reimport.rows.filter(row => row.status !== "unchanged")));
  assert.equal((await (await apply({ reviewId: reimport.reviewId, selected: [] })).json()).revision, receipt.revision);
  assert.equal(revision(), receipt.revision);
  console.log("Seven linked rows applied; retry and exported-workbook reimport preserved revision", receipt.revision);

  const candidate = await (await checked(registrar.api.get(path + "/release"))).json();
  assert.deepEqual(candidate.blockers, []);
  assert.equal(candidate.changes.length, 2);
  const publish = rev => registrar.api.post(path + "/release", { headers: registrar.headers, data: { expectedRevision: rev } });
  await checked(publish(initialRevision), 409);
  const release = await (await checked(publish(receipt.revision), 201)).json();
  const visible = await (await checked(guest.api.get(all))).json();
  assert.equal(visible.releaseId, release.releaseId);
  assert.deepEqual(visible.entries.map(x => x.mode).sort(), ["exam", "schedule"]);
  assert(!JSON.stringify(visible).includes("Fixture Teacher"));
  assert(!JSON.stringify(visible).includes("Fixture Proctor"));
  assert.equal(sql("select count(*) from scheduling.releases"), "1");
  const otherFaculty = await (await checked(faculty.api.get(transfer + "/timetable?scope=faculty&mode=exam&keys[]=teacher-two"))).json();
  assert.equal(otherFaculty.entryCount, 1);
  assert.equal(otherFaculty.groups[0].entries[0].proctor, "Fixture Proctor");
  const facultyPath = path + "/faculty-requirements";
  const requirements = await (await checked(faculty.api.get(facultyPath))).json();
  assert.equal(requirements.sources.length, 1);
  const preference = await (await checked(faculty.api.put(facultyPath + "/preferences", {
    headers: faculty.headers,
    data: { expectedRevision: 0, minSubjects: 3, maxSubjects: 5, minUnits: 6, maxUnits: 15,
      years: [], sections: [], subjects: [] },
  }))).json();
  assert.equal(preference.preference.revision, 1);
  const assessment = await (await checked(faculty.api.post(facultyPath + "/requests", {
    headers: faculty.headers, data: { sourceId: requirements.sources[0].id, type: "Exam", roomType: "lecture" },
  }))).json();
  const registrarRequirements = await (await checked(registrar.api.get(facultyPath))).json();
  assert(registrarRequirements.requests.some(entry => entry.id === assessment.id && entry.status === "requested"));
  console.log("Faculty preferences and assessment request verified with the registrar review.");

  const scoped = transfer + "/timetable?source=published&scope=all&mode=all&version=" + release.releaseId;
  const csv = await (await checked(registrar.api.get(scoped + "&format=csv"))).text();
  assert(csv.includes("QA 1A") && csv.includes("Timetable Workshop"));
  const ics = await (await checked(registrar.api.get(scoped + "&format=ics"))).text();
  assert.equal(ics.match(/BEGIN:VEVENT/g)?.length, 2);
  assert(ics.includes("RRULE:FREQ=WEEKLY"));
  assert(ics.includes("EXDATE") && ics.includes(holiday.replaceAll("-", "")));
  assert(ics.includes(exam.replaceAll("-", "")));
  const calendarReview = await review(Buffer.from(ics), "published.ics", "text/calendar");
  assert.deepEqual(calendarReview.rows.map(row => row.status), ["unchanged", "unchanged"], JSON.stringify(calendarReview.rows));
  const xlsx = await (await checked(registrar.api.get(scoped + "&format=xlsx"))).body();
  const sheets = JSON.parse(workbook(xlsx));
  assert.deepEqual(Object.keys(sheets), ["Class Schedule", "Reserved Schedule"]);
  for (const values of Object.values(sheets)) {
    assert.equal(values.length, 2);
    assert(values[1].includes("QA 1A"));
  }
  console.log("Explicit publication released 2 meetings; published XLSX, weekly ICS, exceptions and faculty scope passed.");

  browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: "reduce" });
  await page.goto(url + "/explore");
  await page.getByRole("button", { name: "Import / Export", exact: true }).click();
  const panel = page.locator("#transfer-panel");
  await panel.getByLabel("Timetable by").selectOption("section");
  const picker = panel.getByRole("combobox", { name: "Section", exact: true });
  await picker.fill("QA 1A");
  await page.getByRole("option", { name: "QA 1A", exact: true }).click();
  await expect(panel.getByRole("button", { name: "Print timetable" })).toBeEnabled();
  await expect(panel.getByLabel("Timetable preview")).toContainText("Timetable Workshop");
  if (evidence) {
    await mkdir(evidence, { recursive: true });
    await page.screenshot({ path: join(evidence, "postgres-guest-preview.png") });
  }
  await page.emulateMedia({ media: "print" });
  await expect(page.locator(".transfer-printout")).toBeVisible();
  await expect(page.locator(".transfer-printout")).toContainText("QA 10 Timetable Workshop");
  await expect(page.locator(".transfer-printout")).not.toContainText("Fixture Teacher");
  const pdf = await page.pdf({ preferCSSPageSize: true, printBackground: true });
  assert.equal(pdf.subarray(0, 4).toString(), "%PDF");
  if (evidence) await writeFile(join(evidence, "postgres-guest-timetable.pdf"), pdf);
  console.log("Guest printable PDF", pdf.length, "bytes; first release is revision", receipt.revision);

  // Accept one complete departmental handoff, then rehearse an omission and a legitimate correction.
  const header = "id,card_id,part,room_id,weekday,start_time\r\n";
  const sourceReview = async (time, version, previousVersion) => {
    const csv = header + (time ? "qa-class-meeting,qa-class,0,g3,1," + time + "\r\n" : "");
    return (await checked(registrar.api.post(transfer + "/review", {
      headers: registrar.headers,
      multipart: { dataset: "class_placements",
        source: JSON.stringify({ issuer: "Fixture Department", venue: "g3", dataset: "class_placements", version, previousVersion, complete: true }),
        file: { name: "department.csv", mimeType: "text/csv", buffer: Buffer.from(csv) } },
    }))).json();
  };
  const accepted = await sourceReview("09:00", "A", "");
  assert.equal(accepted.rows[0].status, "unchanged");
  await apply({ reviewId: accepted.reviewId, selected: [] });
  const omission = await sourceReview(null, "B", "A");
  assert.equal(omission.rows[0].status, "blocked");
  await apply({ reviewId: omission.reviewId, selected: [] }, 422);
  assert.equal(sql("select version from scheduling.transfer_sources"), "A");
  const correction = await sourceReview("10:00", "B", "A");
  assert.equal(correction.rows[0].status, "update");
  const correctionBody = { reviewId: correction.reviewId, selected: [correction.rows[0].key] };
  await apply(correctionBody, 422);
  const corrected = await (await apply({ ...correctionBody, updates: correctionBody.selected })).json();
  assert.equal(corrected.revision, receipt.revision + 1);
  assert.equal(sql("select version from scheduling.transfer_sources"), "B");
  assert.deepEqual(await (await checked(guest.api.get(all))).json(), visible);
  const nextRelease = await (await checked(publish(corrected.revision), 201)).json();
  assert.notEqual(nextRelease.releaseId, release.releaseId);
  const final = await (await checked(guest.api.get(all))).json();
  assert.equal(final.entries.find(row => row.mode === "schedule").start, 10);
  assert.deepEqual(final.entries.find(row => row.mode === "exam"), visible.entries.find(row => row.mode === "exam"));
  assert.equal(sql("select count(*) from scheduling.releases"), "2");
  assert.equal(revision(), corrected.revision);
  await checked(registrar.api.get(scoped + "&format=xlsx"), 409);
  console.log("Departmental withdrawal blocked; approved 09:00 → 10:00 correction stayed private until revision", corrected.revision, "was published.");
} finally {
  try {
    await browser?.close();
    await Promise.all(clients.map(client => client.dispose()));
  } finally {
    if (containers.length) docker(["rm", "-f", "-v", ...containers.reverse()]);
    if (network) docker(["network", "rm", name]);
  }
}
