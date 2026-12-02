<script setup lang="ts">
import { computed } from "vue";
import { entryVenue } from "./class-schedule/external-schedule";
import { assessmentDateRangeLabel, mondayOf, scheduleEnd, timeLabel, type PreviewEntry } from "./preview-schedule";
import { printGrid } from "./print-timetable";
import { isExternalSourceBooking } from "./schedule-sources";
import { transferVersionLabel, type TransferPreview } from "./transfer-files";

const props = defineProps<{ report: TransferPreview; termLabel: string; fixture: boolean }>();
const releaseStamp = computed(() => transferVersionLabel(props.report, props.fixture));
const pages = computed(() => props.report.groups.flatMap((group) => {
  const makeSheet = (mode: string, week: string, entries: PreviewEntry[]) => ({
    label: group.label, mode, week, grid: printGrid(entries, week),
  });
  const sheets = [];
  if (props.report.mode !== "exam") {
    sheets.push(makeSheet("Class Schedule", "", group.entries.filter(entry => entry.mode === "schedule")));
  }
  if (props.report.mode !== "schedule") {
    const exams = group.entries.filter(entry => entry.mode === "exam" && entry.date);
    const weeks = props.report.week ? [props.report.week] : [...new Set(exams.map(entry => mondayOf(entry.date!)))].sort();
    for (const week of weeks.length ? weeks : [""]) {
      sheets.push(makeSheet("Reserved Schedule", week, exams.filter(entry => mondayOf(entry.date!) === week)));
    }
  }
  return sheets;
}));
</script>

<template>
  <Teleport to="body">
    <div class="transfer-printout" aria-label="Printable timetable">
      <article v-for="(sheet, index) in pages" :key="index">
        <table>
          <colgroup><col style="width: 8%" /><template v-for="day in sheet.grid.days" :key="day.name">
            <col v-for="(_, lane) in day.lanes" :key="lane" :style="{ width: (92 / 7 / day.lanes.length) + '%' }" />
          </template></colgroup>
          <thead>
            <tr><th :colspan="sheet.grid.columns" class="transfer-print-title">
              <small>CISC SchedFlow · {{ sheet.mode }}</small>
              <h1>{{ sheet.label }}</h1>
              <p>{{ termLabel }} · {{ releaseStamp }}</p>
              <p v-if="sheet.week">Week of {{ assessmentDateRangeLabel(sheet.week) }}</p>
              <p v-else>{{ assessmentDateRangeLabel(report.term.startsOn, report.term.endsOn) }}</p>
            </th></tr>
            <tr class="print-days"><th scope="col">Time</th>
              <th v-for="day in sheet.grid.days" :key="day.name" :colspan="day.lanes.length" :scope="day.lanes.length > 1 ? 'colgroup' : 'col'">
                {{ day.name }} <span v-if="day.date">{{ day.date }}</span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in sheet.grid.rows" :key="row.hour">
              <th scope="row" :class="{ 'half-hour': !Number.isInteger(row.hour) }">{{ timeLabel(row.hour) }}</th>
              <td v-for="cell in row.cells" :key="cell.key" :rowspan="cell.span"
                :class="{ weekend: cell.weekend, booked: cell.entry, external: cell.entry && isExternalSourceBooking(cell.entry) }">
                <template v-if="cell.entry">
                  <strong v-if="cell.note">{{ cell.entry.label || cell.entry.subject }} <sup>[{{ cell.note }}]</sup></strong>
                  <template v-else>
                    <strong>{{ cell.entry.label }} {{ cell.entry.subject }}</strong>
                    <span>{{ cell.entry.section }}</span><span>{{ entryVenue(cell.entry) }}</span>
                    <span v-if="cell.entry.instructor">{{ cell.entry.instructor }}</span>
                    <span v-if="cell.entry.proctor">Proctor · {{ cell.entry.proctor }}</span>
                  </template>
                </template>
              </td>
            </tr>
            <tr class="print-end"><th scope="row">{{ timeLabel(scheduleEnd) }}</th><td :colspan="sheet.grid.columns - 1"></td></tr>
          </tbody>
        </table>
        <ol v-if="sheet.grid.details.length" class="print-notes" :aria-label="sheet.label + ' booking details'">
          <li v-for="(entry, i) in sheet.grid.details" :key="entry.id">
            <strong>[{{ i + 1 }}] {{ entry.label }} {{ entry.subject }}</strong>
            <span>{{ entry.section }}</span><span>{{ entryVenue(entry) }}</span>
            <span v-if="entry.instructor">{{ entry.instructor }}</span>
            <span v-if="entry.proctor">Proctor · {{ entry.proctor }}</span>
          </li>
        </ol>
      </article>
    </div>
  </Teleport>
</template>

<style>
.transfer-printout { display: none; }
@media print {
  @page schedflow-timetable { size: landscape; margin: 10mm; }
  body:has(> .transfer-printout) { display: block !important; height: auto !important; overflow: visible !important; background: white !important; }
  body:has(> .transfer-printout) > :not(.transfer-printout) { display: none !important; }
  .transfer-printout { display: block; color-scheme: light; color: #103e31; font: 8pt/1.2 Manrope, Arial, sans-serif; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
  .transfer-printout article { page: schedflow-timetable; }
  .transfer-printout article + article { break-before: page; }
  .transfer-printout table { border-collapse: collapse; width: 100%; table-layout: fixed; }
  .transfer-printout .transfer-print-title { border: 0; padding: 0 0 2mm; text-align: left; font-weight: 500; }
  .transfer-print-title :is(h1,p) { margin: 0; }
  .transfer-print-title h1 { font-size: 16pt; }
  .transfer-printout thead { display: table-header-group; }
  .transfer-printout :is(th,td) { border: .2mm solid #d7e3d6; vertical-align: top; overflow-wrap: anywhere; }
  .print-days th { padding: 1mm; background: #f0f5ee; text-align: center; }
  .transfer-printout :is(.print-days, .booked, .print-notes) span { display: block; }
  .transfer-printout tbody tr { height: 5.6mm; break-inside: avoid; }
  .transfer-printout tbody th { padding: .5mm 1mm; text-align: right; font-size: 7.5pt; font-weight: 600; white-space: nowrap; }
  .transfer-printout .half-hour { color: #64776e; font-weight: 400; }
  .transfer-printout .weekend { background: #f6f7f3; }
  .transfer-printout td.booked { padding: .6mm 1mm; background: #e4efe3; border: .25mm solid #96bba1; border-left: .8mm solid #45865a; }
  .transfer-printout td.booked.external { background: #e8effb; border-color: #a1badc; border-left-color: #4774a8; }
  .transfer-printout .print-end { height: auto; }
  .transfer-printout .print-end :is(td,th) { border: 0; }
  .print-notes { display: flex; flex-wrap: wrap; gap: 2mm 6mm; margin: 1mm 0 0; padding: 0; list-style: none; }
  .print-notes li { break-inside: avoid; }
}
</style>
