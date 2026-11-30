import { expect, test } from "@playwright/test";
import { fulfilledAssessmentRequests } from "../../resources/js/explore/assessment-requests";
import { facultyAssignedLoad } from "../../resources/js/explore/faculty-load";
import { prototypeTermData } from "../../resources/js/explore/prototype-term-data";

test("faculty totals count course assignments and labs once, without counting reservations", ({ isMobile }) => {
  test.skip(isMobile, "Validates the same term data used by all devices.");
  const { cards } = prototypeTermData;
  const lecture = cards.find(({ id }) => id === "programming")!;
  const lab = cards.find(({ id }) => id === "programming-lab-1")!;
  const parallelLab = cards.find(({ id }) => id === "programming-lab-2")!;
  const exam = cards.find(({ id }) => id === "practical")!;
  const splitLecture = { ...lecture, parts: [60, 60] };
  const duplicate = { ...lecture, id: "duplicate", instructor: " sam flores " };
  const assignment = [splitLecture, lab, parallelLab, exam, duplicate];
  expect(facultyAssignedLoad(assignment, "flores")).toEqual({ subjects: 1, units: 3 });
  expect(facultyAssignedLoad(assignment, "reyes")).toEqual({ subjects: 1, units: 1 });
  expect(facultyAssignedLoad([lab, parallelLab], "flores")).toEqual({ subjects: 1, units: 1 });
  expect(facultyAssignedLoad([], "flores")).toEqual({ subjects: 0, units: 0 });
});

test("one built assessment fulfills one exact request regardless of who proctors it", ({ isMobile }) => {
  test.skip(isMobile, "Validates the same term data used by all devices.");
  const { cards, assessmentRequests } = prototypeTermData;
  const practical = cards.find(({ id }) => id === "practical")!;
  const request = assessmentRequests.find(({ id }) => id === "sample-programming-practical")!;
  const duplicate = { ...request, id: "duplicate" };
  const requests = [request, duplicate, { ...request, id: "quiz", type: "Quiz" as const }];
  const wrongCards = [
    { ...practical, id: "short", parts: [60] },
    { ...practical, id: "other-section", section: "BSIT 1A" },
    { ...practical, id: "wrong-instructor", instructor: "Alex Reyes", proctor: "Sam Flores" },
  ];
  expect(fulfilledAssessmentRequests(requests, wrongCards)).toEqual(new Set());
  const valid = { ...practical, proctor: "Morgan Cruz" };
  expect(fulfilledAssessmentRequests(requests, [...wrongCards, valid])).toEqual(new Set([request.id]));
  expect(fulfilledAssessmentRequests(requests, [valid, { ...valid, id: "second" }])).toEqual(new Set([request.id, duplicate.id]));
});
