// Source: docs/archive/pre-map-baseline/SUBJECT-CATALOG.md. Provisional preview data.
// Elective and track alternatives, the unresolved addon, and Practicum are deferred.
import type { CatalogSubject } from "./card-builder-catalog";

type Course = readonly [code: string, name: string, units: number, lab?: true];
const terms: readonly (readonly [year: number, semester: number, courses: readonly Course[]])[] = [
  [1, 1, [
    ["ITCC41", "Computer Programming 1", 3, true],
    ["ITCC43", "Introduction to Computing", 3, true],
    ["GEC 11", "Understanding the Self", 3],
    ["GEC 14", "Mathematics in the Modern World", 3],
    ["GEC 15", "Purposive Communication", 3],
    ["PE31", "Physical Activities Towards Health and Fitness I (PATH-Fit I): Movement Competency Training", 2],
    ["GEC 18", "Ethics", 3],
    ["NSTP1", "National Service Training Program I", 3],
  ]],
  [1, 2, [
    ["ITCC42", "Discrete Structures", 3],
    ["ITCC44", "Computer Programming 2", 3, true],
    ["GEC 13", "The Contemporary World", 3],
    ["GEC 12", "Readings in Philippine History", 3],
    ["GEC 16", "Art Appreciation", 3],
    ["GEE 16", "The Entrepreneurial Mind", 3],
    ["GEC 19", "The Life and Works of Jose Rizal", 3],
    ["NSTP2", "National Service Training Program II", 3],
    ["PE32", "Physical Activities Towards Health and Fitness 2 (PATH-Fit 2): Exercise-based Fitness Activities", 2],
  ]],
  [2, 1, [
    ["ITCC45", "Computer Programming 3", 3, true],
    ["ITCC47", "Data Structures and Algorithms", 3, true],
    ["IT51", "Computer Architecture", 3, true],
    ["IT53", "Fundamentals of Networking", 3, true],
    ["IT55", "Web Systems and Technologies 1", 3, true],
    ["GEC 17", "Science, Technology and Society", 3],
    ["GEE 11", "Environmental Science", 3],
    ["PE33", "Physical Activities Towards Health and Fitness 3 (PATH-Fit 3): Any of the Menu of Courses on Dance Sports, Martial Arts, Group Exercises, and Outdoor and Adventure Activities", 2],
  ]],
  [2, 2, [
    ["ITCC46", "Information Management", 3, true],
    ["ITCC48", "Application Development and Emerging Technologies", 3, true],
    ["IT52", "Operating Systems", 3, true],
    ["IT54", "Routing and Switching", 3, true],
    ["IT 56", "Web Systems and Technology 2", 3, true],
    ["STAT22", "Elementary Statistics and Probability", 3],
    ["GEE 15", "Gender and Society", 3],
    ["PE34", "Physical Activities Towards Health and Fitness 4 (PATH-Fit 4): Any of the Menu of Courses on Dance, Sports, Martial Arts, Group Exercises, and Outdoor and Adventure Activities", 2],
  ]],
  [3, 1, [
    ["IT57", "Introduction to Human Computer Interaction", 3, true],
    ["IT59", "Software Engineering", 3, true],
    ["IT61", "Fundamentals of Database Systems", 3, true],
    ["IT63", "Multimedia Technologies", 3, true],
    ["IT95", "Research Methods for IT", 3],
  ]],
  [3, 2, [
    ["IT58", "Emerging Technologies in HCI", 3, true],
    ["IT60", "Information Assurance and Security 1", 3, true],
    ["IT99", "IT Trips and Seminars", 1],
    ["IT100.1", "IT Capstone Project and Research I", 3],
    ["IT62", "Technopreneurship", 3],
  ]],
  [4, 1, [
    ["IT65", "Information Assurance and Security 2", 3, true],
    ["IT67", "Integrative Programming and Technologies", 3, true],
    ["IT 69", "Systems Administration and Maintenance", 3, true],
    ["IT 71", "Systems Integration and Architecture", 3, true],
    ["IT 73", "Social and Professional Issues in IT", 3],
    ["IT 100.2", "IT Capstone Project and Research 2", 3],
  ]],
];

export const provisionalSubjects = terms.flatMap(([year, semester, courses]) => courses.map(([code, name, units, lab]) => ({
  year, semester,
  subject: {
    id: "curriculum:" + code.replaceAll(" ", "").toLowerCase(), kind: "subject", programs: ["BSIT"],
    code, name, units, minutes: (units - (lab ? 1 : 0)) * 60, ...(lab ? { labMinutes: 180 } : {}),
  } satisfies CatalogSubject,
})));
