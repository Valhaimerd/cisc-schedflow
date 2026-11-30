import { ciscFaculty, ciscSections, isMappedRoom } from "./class-schedule/external-resources";
import { isManagedSection } from "./class-builder";
import { matchesSection, sameResource } from "./class-schedule/external-schedule";
import { assessmentExternalVenue } from "./exam-card-rules";
import type { PreviewCard, PreviewEntry } from "./preview-schedule";

export function isManuallyBuilt(card: PreviewCard) {
  if (card.manualFields) return card.manualFields.length > 0;
  if (card.mode === "exam") {
    const fields = card.assessmentCatalogFields;
    return !!fields && (!fields.includes("section") || !fields.includes("subject") || (!!card.proctor && !fields.includes("proctor")));
  }
  const components = card.components;
  return !!card.typedSubject || !!components && ((!components.faculty && !!card.instructor)
    || (!components.section && !!card.section));
}

export function isExternalSourceCard(card: PreviewCard, faculty?: string[]) {
  return !!card.externalSubject || isManuallyBuilt(card) || !!card.externalVenue || !!assessmentExternalVenue(card) || hasPartnerDetails(card, faculty);
}

export function isExternalSourceBooking(entry: PreviewEntry, faculty?: string[]) {
  return !!entry.externalSubject || entry.source === "partner" || !!entry.externalStatus || !isMappedRoom(entry.roomId) || hasPartnerDetails(entry, faculty);
}

function hasPartnerDetails(item: Pick<PreviewEntry, "section" | "lab" | "instructor" | "proctor">, names = ciscFaculty) {
  return [item.instructor, item.proctor].some((name) => name?.trim() && !names.some((faculty) => sameResource(faculty, name)))
    || (!!item.section.trim() && !isManagedSection(item.lab?.baseSection ?? item.section) && !ciscSections.some((section) => matchesSection(item, section)));
}
