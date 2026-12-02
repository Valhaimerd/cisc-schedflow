import type { Page } from "@playwright/test";
import { catalog } from "../../resources/js/explore/card-builder-catalog";
import { classCatalogFor, defaultClassSetup, reusableCurriculum } from "../../resources/js/explore/class-builder";
import { prototypeTermData } from "../../resources/js/explore/prototype-term-data";
import type { EditorTerm } from "../../resources/js/explore/schedule-workspace-api";

// Multi-room, split, partner and conflicting placements need a controlled starting schedule.
// Serve this scenario through the same draft and publication boundaries as the live workspace.
export async function placementScenario(page: Page) {
  const term = { ...prototypeTermData.term, id: "placement-scenario", startsOn: "2026-08-01", endsOn: "2026-12-31",
    confirmed: true, closed: false, canFinalize: false };
  const second = { ...term, id: "second", semester: 2, startsOn: "2027-01-01", endsOn: "2027-05-31" } as const;
  const setup = defaultClassSetup(true);
  const curriculum = classCatalogFor(term, setup, reusableCurriculum);
  const initial = structuredClone(prototypeTermData);
  const draft: EditorTerm = {
    term, revision: 1, setup, catalog: { ...curriculum, authoritative: true, sections: catalog.section.filter((item) => item.kind === "section"), faculty: catalog.faculty },
    cards: initial.cards, entries: initial.entries, locked: false, externalLocked: false, nonTeachingDates: [], suspensions: [],
  };
  const emptyTerm = { ...draft, term: second, cards: [], entries: [] };
  const published = { termId: term.id, releaseId: "placement-release", entries: structuredClone(initial.entries) };
  await page.route("**/explore", async (route) => {
    const response = await route.fetch();
    await route.fulfill({ response, body: (await response.text()).replace('"liveScheduling":false', '"liveScheduling":true') });
  });
  await page.route("**/schedules/terms", (route) => route.fulfill({ json: { current: term, terms: [term, second], registrar: true } }));
  await page.route("**/schedules/terms/*/weekly?*", (route) => route.fulfill({ json: published }));
  await page.route("**/schedules/terms/*/editor", (route) => route.fulfill({ json: draft }));
  await page.route("**/schedules/terms/second/editor", (route) => route.fulfill({ json: emptyTerm }));
  await page.route("**/schedules/terms/*/versions", (route) => route.fulfill({ json: {
    termId: route.request().url().includes("/second/") ? second.id : term.id, releaseId: published.releaseId, registrar: true, publicAvailable: true, editor: { term: route.request().url().includes("/second/") ? second : term, revision: draft.revision },
  } }));
  await page.route("**/schedules/terms/*/commands", (route) => {
    const command = route.request().postDataJSON();
    if (command.expectedRevision !== draft.revision) return route.fulfill({ status: 409, json: { message: "Stale draft." } });
    const changes = command.action === "schedule-builder" ? command.input.changes : [command];
    for (const { action, input } of changes) {
      switch (action) {
        case "schedule":
          draft.cards = input.cards;
          draft.entries = input.entries;
          break;
        case "lock": draft.locked = input.locked; break;
        case "external-lock": draft.externalLocked = input.locked; break;
        default: throw new Error(`Unexpected command in placement scenario: ${action}`);
      }
    }
    draft.revision++;
    return route.fulfill({ json: draft });
  });
}
