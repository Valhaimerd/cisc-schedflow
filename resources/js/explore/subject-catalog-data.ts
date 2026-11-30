import type { CatalogSubject } from "./card-builder-catalog";
import { provisionalSubjects } from "./provisional-curriculum";

// Transcribed from docs/subject-catalog. The archived semester map supplies
// provisional preview timing for BSIT. Unresolved rows remain reference entries.
const bsitRows = [
  ["add101","addon units","4th year (provisional)",3],
  ["GEC 11","Understanding the Self","1st year",3],
  ["GEC 12","Readings in Philippine History","1st year",3],
  ["GEC 13","The Contemporary World","1st year",3],
  ["GEC 14","Mathematics in the Modern World","1st year",3],
  ["GEC 15","Purposive Communication","1st year (provisional)",3],
  ["GEC 16","Art Appreciation","1st year (provisional)",3],
  ["GEC 17","Science, Technology and Society","2nd year",3],
  ["GEC 18","Ethics","1st year",3],
  ["GEC 19","The Life and Works of Jose Rizal","1st year",3],
  ["GEE 11","Environmental Science","2nd year",3],
  ["GEE 15","Gender and Society","2nd year",3],
  ["GEE 16","The Entrepreneurial Mind","1st year (provisional)",3],
  ["IT51","Computer Architecture","2nd year",3],
  ["IT51A","Computer Architecture, Lab","2nd year",0],
  ["IT 52","Operating Systems","2nd year",3],
  ["IT52A","Operating System, Lab","2nd year",0],
  ["IT53","Fundamentals of Networking","2nd year",3],
  ["IT53A","Fundamentals of Networking, Lab","2nd year",0],
  ["IT 54","Routing and Switching","2nd year",3],
  ["IT54A","Routing and Switching, Lab","2nd year",0],
  ["IT55","Web Systems and Technologies 1","2nd year",3],
  ["IT55A","Web Systems and Technologies 1, Lab","2nd year",0],
  ["IT 56","Web Systems and Technology 2","2nd year",3],
  ["IT 56A","Web Systems and Technologies 2, Lab","2nd year",0],
  ["IT 57","Introduction to Human Computer Interaction","3rd year",3],
  ["IT57A","Introduction to Human Computer Interaction, Lab","3rd year",0],
  ["IT 58","Emerging Technologies in HCI","3rd year",3],
  ["IT58A","Emerging Technologies in HCI, Lab","3rd year",0],
  ["IT 59","Software Engineering","3rd year",3],
  ["IT59A","Software Engineering, Lab","3rd year",0],
  ["IT 60","Information Assurance and Security 1","3rd year",3],
  ["IT60A","Information Assurance and Security 1, Lab","3rd year",0],
  ["IT 61","Fundamentals of Database Systems","3rd year",3],
  ["IT61A","Fundamentals of Database Systems, Lab","3rd year",0],
  ["IT 62","Technopreneurship","3rd year",3],
  ["IT 63","Multimedia Technologies","3rd year",3],
  ["IT63A","Multimedia Technologies, Lab","3rd year",0],
  ["IT 65","Information Assurance and Security 2","4th year",3],
  ["IT65A","Information Assurance and Security 2, Lab","4th year",0],
  ["IT67","Integrative Programming and Technologies","4th year",3],
  ["IT67A","Integrative Programming and Technologies, Lab","4th year",0],
  ["IT 69","Systems Administration and Maintenance","4th year",3],
  ["IT 69A","Systems Administration and Maintenance, Lab","4th year",0],
  ["IT 71","System Integration and Architecture","4th year",3],
  ["IT 71A","Systems Integration and Architecture, Lab","4th year",0],
  ["IT 73","Social and Professional Issues in IT","4th year",3],
  ["IT 95","Research Methods for IT","3rd year",3],
  ["IT 98","Practicum","4th year",6],
  ["IT99","IT Trips and Seminars","3rd year",1],
  ["IT100.1","IT Capstone Project and Research I","3rd year",3],
  ["IT 100.2","IT Capstone Project and Research 2","4th year",3],
  ["ITCC 41","Computer Programming 1","1st year",3],
  ["ITCC41A","Computer Programming 1, Lab","1st year",0],
  ["ITCC42","Discrete Structures","1st year",3],
  ["ITCC43","Introduction to Computing","1st year",3],
  ["ITCC43A","Introduction to Computing, Lab","1st year",0],
  ["ITCC44","Computer Programming 2","1st year",3],
  ["ITCC44A","Computer Programming 2, Lab","1st year",0],
  ["ITCC45","Computer Programming 3","2nd year",3],
  ["ITCC45A","Computer Programming 3, Lab","2nd year",0],
  ["ITCC46","Information Management","2nd year",3],
  ["ITCC46A","Information Management, Lab","2nd year",0],
  ["ITCC47","Data Structures and Algorithms","2nd year",3],
  ["ITCC47A","Data Structures and Algorithms, Lab","2nd year",0],
  ["ITCC48","Application Development and Emerging Technologies","2nd year",3],
  ["ITCC48A","Application Development and Emerging Technologies, Lab","2nd year",0],
  ["ITDN 81","Scaling Networks","3rd year (observed)",3],
  ["ITDN 81A","Scaling Networks, Lab","3rd year (observed)",0],
  ["ITDN 82","Connecting Networks","3rd year (observed)",3],
  ["ITDN 82A","Connecting Networks, Lab","3rd year (observed)",0],
  ["ITDN 83","Internet of Things","3rd year (observed)",3],
  ["ITDN 83A","Internet of Things, Lab","3rd year (observed)",0],
  ["ITDN 84","Network Security","3rd year (observed)",3],
  ["ITDN 84A","Network Security, Lab","3rd year (observed)",0],
  ["ITDN 85","Special Topics and Networking","4th year (observed)",3],
  ["ITDN 85A","Special Topics in Networking, Lab","4th year (observed)",0],
  ["IT Elective 1","IT Elective","3rd year",3],
  ["IT Elective 2","IT Elective","3rd year",3],
  ["IT Elective 3","IT Elective","3rd year",3],
  ["IT Elective 4","IT Elective","3rd year",3],
  ["IT Elective 5","IT Elective","4th year",3],
  ["ITIM 81","Programming for Data Science and AI","3rd year (observed)",3],
  ["ITIM81A","Programming for Data Science and AI, Lab","3rd year (observed)",0],
  ["ITIM 82","Big Data Analytics","3rd year (observed)",3],
  ["ITIM 82A","Big Data Analytics, Lab","3rd year (observed)",0],
  ["ITIM 83","Data Mining","3rd year (observed)",3],
  ["ITIM 83A","Data Mining, Lab","3rd year (observed)",0],
  ["ITIM 84","Intelligent Systems","3rd year (observed)",3],
  ["ITIM 84A","Intelligent Systems, Lab","3rd year (observed)",0],
  ["ITIM 85","Special Topics in Information Management","4th year (observed)",3],
  ["ITIM 85A","Special Topics in Information Management, Lab","4th year (observed)",0],
  ["ITSD 81","Desktop Application Development","3rd year (observed)",3],
  ["ITSD 81A","Desktop Application Development, Lab","3rd year (observed)",0],
  ["ITSD 82","Web Software Tools","3rd year or 4th year (observed)",3],
  ["ITSD 82A","Web Software Tools, Lab","3rd year or 4th year (observed)",0],
  ["ITSD 83","Mobile Application Development 1","3rd year (observed)",3],
  ["ITSD 83A","Mobile Application Development 1, Lab","3rd year (observed)",0],
  ["ITSD 84","Mobile Application Development 2","3rd year (observed)",3],
  ["ITSD 84A","Mobile Application Development 2, Lab","3rd year (observed)",0],
  ["ITSD 85","Special Topics in Software Development","4th year (observed)",3],
  ["ITSD 85A","Special Topics in Software Development, Lab","4th year (observed)",0],
  ["NSTP1","National Service Training Program I","1st year",3],
  ["NSTP2","National Service Training Program II","1st year",3],
  ["NSTPC1","Civic Welfare Training Service I","1st year (provisional)",3],
  ["NSTPC2","Civic Welfare Training Service II","Unconfirmed",3],
  ["NSTPL2","Literacy Training Service II","Unconfirmed",3],
  ["NSTPR1","Reserve Officers’ Training Corps I","Unconfirmed",3],
  ["NSTPR2","Reserve Officers’ Training Corps II","Unconfirmed",3],
  ["PE 31","PATH-Fit I – Movement Competency Training","1st year",2],
  ["PE 32","PATH-Fit II – Exercise-Based Fitness Activities","1st year",2],
  ["PE33","Physical Activities Towards Health and Fitness 3 (PATH-Fit 3)","2nd year",2],
  ["PE 34","Physical Activities Towards Health and Fitness (PATH-FIT 4)","2nd year",2],
  ["STAT22","Elementary Statistics and Probability","2nd year",3],
] as const;

const serviceRows = [
  ["ABM83","Desktop Publishing and Web Design","BSAM","4th year",3,"ABM83A"],
  ["ABM83A","Desktop Publishing and Web Design, Lab","BSAM","4th year",0,"Lab for ABM83"],
  ["ESC31","Computer Fundamentals and Programming","BSCE, BSME","2nd year",3,"Unverified"],
  ["ESC33","Computer Programming","BSEE","2nd year",3,"ESC33A"],
  ["ESC33A","Computer Programming, Lab","BSEE","2nd year",0,"Lab for ESC33"],
  ["GEE 13","Living in the IT Era","ABHIST, ABPHILO, ABPOLSCI, BAELS, BSA, BSAM, BSCHEM, BSDC, BSFT, BSHM, BSPSYCH, TM","1st or 2nd year by program",3,"Unverified"],
  ["GEE 22","Business Logic","BSACCY, BSIA, BSMA","1st year",3,"GEE22A"],
  ["GEE22A","Business Logic, Lab","BSACCY, BSIA, BSMA","1st year",0,"Required lab for GEE 22"],
  ["IT 74","IT Application Tools in Business","BSACCY, BSAIS, BSIA, BSMA","1st year",3,"Unverified"],
  ["OA 51","Keyboarding and Document Processing","BSOA","1st year",3,"Unverified"],
  ["OA 52","Integrated Software Application","BSOA","1st year",3,"Unverified"],
  ["OA 80","Web Design and Desktop Publishing","BSOA","4th year in December 2024, 3rd year in October 2026",3,"Unverified"],
  ["TVT 53","Teaching ICT as an Exploratory Course","BTVTEd-FSM, BTVTEd-GFD","Unconfirmed",3,"Unverified"],
  ["TVT 58","Teaching Common Competencies in ICT","BTVTEd-FSM, BTVTEd-GFD","Unconfirmed",3,"Unverified"],
  ["ES 16","Computer Programming","BSEE","2nd year",3,"ES16A"],
  ["ES16A","Computer Programming, Lab","BSEE","2nd year",0,"Lab for ES 16"],
  ["ES 17","Computer Fundamentals and Programming","BSME","2nd year",3,"Unverified"],
] as const;

export const catalogPrograms = [
  ["BSIT","BS Information Technology"],
  ["ABHIST","BA History"],
  ["ABPHILO","BA Philosophy"],
  ["ABPOLSCI","BA Political Science"],
  ["BAELS","BA English Language Studies"],
  ["BSA","BS Agriculture"],
  ["BSACCY","BS Accountancy"],
  ["BSAIS","BS Accounting Information System"],
  ["BSAM","BS Agribusiness Management"],
  ["BSCE","BS Civil Engineering"],
  ["BSCHEM","BS Chemistry"],
  ["BSDC","BS Development Communication"],
  ["BSEE","BS Electrical Engineering"],
  ["BSFT","BS Food Technology"],
  ["BSHM","BS Hospitality Management"],
  ["BSIA","BS Internal Auditing"],
  ["BSMA","BS Management Accounting"],
  ["BSME","BS Mechanical Engineering"],
  ["BSOA","BS Office Administration"],
  ["BSPSYCH","BS Psychology"],
  ["BTVTEd-FSM","Bachelor of Technical-Vocational Teacher Education, Food Service Management"],
  ["BTVTEd-GFD","Bachelor of Technical-Vocational Teacher Education, Garments, Fashion and Design"],
  ["TM","Tourism (formal code unconfirmed)"],
] as const;

export type SourceSubject = CatalogSubject & {
  source: "bsit" | "service";
  sourceYear: string;
  evidence: "reviewed" | "provisional" | "reference" | "historical";
};

export type CatalogOfferingRule = {
  subjectId: string;
  program: string;
  year: number;
  sectionIds?: readonly string[];
  excluded?: boolean;
  track?: string;
  cohort?: number;
};

export type SubjectCatalogData = {
  subjects: readonly SourceSubject[];
  offerings: readonly CatalogOfferingRule[];
};

function codeKey(code: string) {
  return code.replace(/\s/g, "").toLowerCase();
}

const verifiedCredits = new Set(["gec17", "gee11", "it51", "it51a", "it53", "it53a", "it55", "it55a", "itcc45", "itcc45a", "itcc47", "itcc47a", "pe33"]);
const historicalCodes = new Set(["es16", "es16a", "es17"]);
const bsitLabParents = new Set(bsitRows.filter(([, , , units]) => units === 0).map(([code]) => codeKey(code).slice(0, -1)));
const previewBsitCourses = provisionalSubjects.filter(({ semester, year, subject }) => semester === 1
  && !subject.code.startsWith("NSTP")
  && bsitRows.some(([code, , sourceYear]) => codeKey(code) === codeKey(subject.code) && Number(sourceYear[0]) === year));
const previewBsitKeys = new Set(previewBsitCourses.map(({ subject }) => codeKey(subject.code)));

const bsitSubjects = bsitRows.map(([code, name, sourceYear, units]): SourceSubject => {
  const key = codeKey(code);
  const parent = units === 0 ? key.slice(0, -1) : undefined;
  const hasLab = bsitLabParents.has(key);
  const cisc = key.startsWith("it");
  const department = /^pe\d/.test(key) ? "PE" : key === "nstpc1" ? "CWTS" : key === "nstpr1" ? "ROTC" : undefined;
  return {
    id: "curriculum:" + key, code, name, kind: "subject", programs: ["BSIT"], units, source: "bsit", sourceYear,
    origin: "bsit", teachingOwner: cisc ? "cisc" : "external", external: cisc ? undefined : true, department,
    minutes: parent ? 180 : (units - Number(hasLab)) * 60,
    ...(parent ? { parentSubjectId: "curriculum:" + parent } : {}),
    ...(hasLab ? { labMinutes: 180, labComponentId: "curriculum:" + key + "a" } : {}),
    evidence: verifiedCredits.has(key) ? "reviewed" : previewBsitKeys.has(parent ?? key) || key === "nstpc1" ? "provisional" : "reference",
  };
});

const serviceSubjects = serviceRows.map(([code, name, program, sourceYear, units, lab]): SourceSubject => {
  const key = codeKey(code);
  const parent = /^(?:Required lab|Lab) for (.+)$/.exec(lab)?.[1];
  const labComponent = lab !== "Unverified" && !parent;
  return {
    id: "service:" + key, code, name, kind: "subject", programs: program.split(", "), units, source: "service", sourceYear,
    origin: "other", teachingOwner: "cisc", department: "CISC",
    minutes: parent ? 180 : (units - Number(labComponent)) * 60,
    ...(parent ? { parentSubjectId: "service:" + codeKey(parent) } : {}),
    ...(labComponent ? { labMinutes: 180, labComponentId: "service:" + codeKey(lab) } : {}),
    ...(key === "esc33a" ? { assignedCode: true } : {}),
    evidence: historicalCodes.has(key) ? "historical" : key === "esc31" ? "provisional" : "reference",
  };
});

const gee13First = ["ABHIST", "BAELS", "BSCHEM", "BSFT", "BSHM", "BSPSYCH", "TM"];
const gee13Second = ["ABPOLSCI", "BSA", "BSAM", "BSDC"];

export const subjectCatalogData: SubjectCatalogData = {
  subjects: [...bsitSubjects, ...serviceSubjects],
  offerings: [
    ...previewBsitCourses.map(({ subject, year }) => ({ subjectId: subject.id, program: "BSIT", year })),
    { subjectId: "curriculum:nstpc1", program: "BSIT", year: 1 },
    ...["BSCE", "BSME"].map((program) => ({ subjectId: "service:esc31", program, year: 2 })),
    { subjectId: "service:esc33", program: "BSEE", year: 2, sectionIds: ["bsee2a", "bsee2b"] },
    ...["BSACCY", "BSIA", "BSMA"].map((program) => ({ subjectId: "service:gee22", program, year: 1 })),
    ...gee13First.map((program) => ({ subjectId: "service:gee13", program, year: 1 })),
    ...gee13Second.map((program) => ({ subjectId: "service:gee13", program, year: 2 })),
    { subjectId: "service:oa80", program: "BSOA", year: 3 },
  ],
};

export function subjectCatalogIssues({ subjects, offerings }: SubjectCatalogData) {
  const issues: string[] = [];
  const byId = new Map<string, SourceSubject>();
  const byCode = new Map<string, SourceSubject>();
  for (const subject of subjects) {
    const code = codeKey(subject.code);
    const prior = byCode.get(code);
    if (byId.has(subject.id)) issues.push(`${subject.code}: duplicate subject ID.`);
    if (prior?.programs.some((program) => subject.programs.includes(program))) issues.push(`${subject.code}: duplicate normalized code.`);
    byId.set(subject.id, subject);
    byCode.set(code, subject);
    if (!Number.isFinite(subject.units) || subject.units < 0) issues.push(`${subject.code}: invalid credit units.`);
  }
  for (const subject of subjects) {
    if (subject.parentSubjectId && !byId.has(subject.parentSubjectId)) issues.push(`${subject.code}: missing parent.`);
    if (subject.parentSubjectId && subject.units !== 0) issues.push(`${subject.code}: linked labs add zero credits.`);
    if (subject.labComponentId && byId.get(subject.labComponentId)?.parentSubjectId !== subject.id) issues.push(`${subject.code}: invalid lab link.`);
  }
  const rules = new Map<string, boolean>();
  for (const rule of offerings) {
    const subject = byId.get(rule.subjectId);
    if (!subject || subject.parentSubjectId || !subject.programs.includes(rule.program) || ![1, 2, 3, 4].includes(rule.year)) {
      issues.push(`${rule.subjectId}: invalid offering scope.`);
    } else if (!rule.excluded && (subject.minutes < 30 || subject.minutes % 30 !== 0 || subject.minutes > 720)) {
      issues.push(`${subject.code}: invalid meeting duration.`);
    }
    for (const sectionId of rule.sectionIds ?? [""]) {
      const key = JSON.stringify([rule.subjectId, rule.program, rule.year, sectionId, rule.track, rule.cohort]);
      if (rules.has(key)) issues.push(`${rule.subjectId}: conflicting offering.`);
      rules.set(key, !!rule.excluded);
    }
  }
  return issues;
}
