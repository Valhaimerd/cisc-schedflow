# ITSD 85 submission record

This checklist accompanies the course repair branch. It distinguishes evidence the panel can reproduce from work that needs students, participants, the instructor or a hosting administrator. [Repair plan](superpowers/plans/2026-12-03-itsd85-submission.md)

## Deliverables for review

| Item | Files and evidence |
| --- | --- |
| D1 · System Documentation | [Technical manual](01-system-documentation/ITSD85_Final_BSIT4C_SchedFlow_SystemDocumentation.pdf) · [Word source](01-system-documentation/ITSD85_Final_BSIT4C_SchedFlow_SystemDocumentation.docx) · [Editable design diagrams](diagrams/) |
| D2 · User Manual | [Illustrated guide](02-user-manual/ITSD85_Final_BSIT4C_SchedFlow_UserManual.pdf) · [Word source](02-user-manual/ITSD85_Final_BSIT4C_SchedFlow_UserManual.docx) |
| D3 · API Reference | [OpenAPI contract](03-api/openapi.yaml) · [PDF reference](03-api/ITSD85_Final_BSIT4C_SchedFlow_APIReference.pdf) · [Interactive local reference](http://127.0.0.1:8185/api/docs) |
| D4 · Research Paper | [Six-page paper](04-paper/ITSD85_Final_BSIT4C_SchedFlow_Paper.pdf) · [Word source](04-paper/ITSD85_Final_BSIT4C_SchedFlow_Paper.docx) · [Team's working document](https://docs.google.com/document/d/1-9ClLvkP2v_Rrf-6FD_dwC2Qza7o-eIZlZdijo00kD4/edit) |
| D5 · Repository front page | [README and demo sign-ins](../README.md) |
| Defense | [Slides](presentation/ITSD85_Final_BSIT4C_SchedFlow_Slides.pdf) · [PowerPoint](presentation/ITSD85_Final_BSIT4C_SchedFlow_Slides.pptx) · [Narrated demo, 5 min 42 s](presentation/ITSD85_Final_BSIT4C_SchedFlow_Demo.mp4) · [English captions](presentation/ITSD85_Final_BSIT4C_SchedFlow_Demo.vtt) · [Printable Appendix A](presentation/Panel-Scoresheet-For-Printing.pdf) |
| Individual hand-ins | [Contribution worksheets](presentation/contribution-worksheets/). Each student completes and verifies their own account and adds links to their work before submitting. |

## What was verified

| Area | Evidence and scope |
| --- | --- |
| Public, faculty and registrar workflows | The local Chromium suite on the course branch passed 228 desktop/mobile cases, with 118 project-specific skips. The complete run included the offline retry case. See [browser tests](../tests/browser/) and [deployment checks](01-system-documentation/COURSE-VERIFICATION.md). |
| Backend coverage | The integrated PHP 8.4 run passed 290 tests and 4,444 assertions. PCOV covered 6,235 of 6,766 executable application lines (92.15%). [Compressed Clover report](01-system-documentation/evidence/backend-clover.xml.gz) |
| API and persistence | The versioned card and placement APIs share the workspace's validation and draft revision rules. The course stack exercised staff sign-in, guest and faculty authorization, publication visibility and the served Swagger assets. PostgreSQL restoration into a separate empty database reproduced the row counts and digests of all 21 checked tables. [Rehearsal and recovery](01-system-documentation/COURSE-DEPLOYMENT.md) |
| Technology integration | 21 labeled registrar requests passed the local Laravel evaluation across English, Filipino and Taglish. In separate file rehearsals, PDF and TXT each produced a reviewable missing IT 62 card and two placements. The recorded PDF walkthrough staged the changes, displayed the timetable and ended by declining the proposal. Live records stayed local. [Language cases and limits](evaluation/tuki-method.md) · [PDF review](evaluation/timetable-samples/pdf-proposal.png) · [TXT review](evaluation/timetable-samples/txt-proposal.png) |
| Deployment reachability | Before the course branch merged, the public Vercel workspace returned HTTP 200 and advertised Tuki and its worker as enabled. Public `/api/docs` and `/api/health` returned 404 on that earlier release. Both routes are exercised in the local coursework deployment. The team needs a public, same-commit check and hosted sample-role access for the defense. |
| Research evidence | The paper reports dated software tests and their limitations. It has no real SUS or software-quality scores yet. The course packet includes consent, tasks, rating instructions, an anonymous CSV and a scoring tool. [Evaluation packet](evaluation/README.md) |

## Before the graded release

Track the outstanding work in the [target-user evaluation issue](https://github.com/Valhaimerd/cisc-schedflow/issues/2) and [release hand-in issue](https://github.com/Valhaimerd/cisc-schedflow/issues/3). The [course pull request](https://github.com/Valhaimerd/cisc-schedflow/pull/1) holds the actual check runs and review history. Access to the GitHub Projects board requires a separate project permission on this account.

1. **Complete field evaluation.** Recruit at least five consenting target users. Record task outcomes and genuine ratings, score them, and update D1 Chapter 6 and D4 with the sample size, exclusions, results and limitations. Confirm the proposal, citations, asset permissions and the team's AI disclosures. Obtain the instructor's actual approval. [Evaluation protocol](evaluation/README.md)
2. **Confirm repository access and teamwork.** Confirm the naming convention with the instructor before renaming the connected production repository. Give the instructor and teammate the needed private-repository access using their verified usernames. Record real work through issues, the project board and each student's own commits. A teammate reviews the course pull request before merge. Keep historical gaps explicit.
3. **Enable the required main-branch rules.** At the audit the private repository reported an unprotected main branch and GitHub refused the branch-rule request on its current plan. The owner must choose a supported repository or plan arrangement. Require pull requests and passing `backend` and `frontend` checks and block force pushes. Check the automation on a real PR and verify the production deployment after merge. The runner inventory had no self-hosted deployment runner. [Deployment options](01-system-documentation/COURSE-DEPLOYMENT.md)
4. **Rehearse the public demonstration.** Verify the health response includes the actual merged Git SHA and connected database, open the interactive docs, and demonstrate guest, faculty and registrar workflows using authorized sample identities at the public origin. Confirm HTTPS access for the evaluation period. The supplied video uses the isolated course stack, a synthesized English narration and native English captions. Upload it to the school's Drive and verify domain-link access with a school account.
5. **Freeze and submit.** After the green main run, human review, completed documents and public smoke test, create the annotated `v1.0` tag and GitHub release. Attach D1, D2 and D4 PDFs. In Classroom include repository, release, live workspace, those three PDFs, slide PDF, school-accessible video link and each member's completed contribution PDF. Record the SHA and known issues in the private submission comment. Each student or the designated group submitter verifies the Turned in status.
6. **At and after the defense.** Fill in the scheduled venue, time and panel details. Print one Appendix A form per panel member. Panel members enter scores, remarks, verdict and signatures. Submit the signed scan under the required scoresheet name. Apply panel revisions before tagging `v1.1`.

The team supplies approval, contribution evidence and participant responses. Keep signed consent forms and production credentials out of Git.
