# SchedFlow user acceptance study

Use this packet after the team and instructor agree on the purpose, retention date, and responsible contact. Recruit at least five intended users across the roles being evaluated. Report which roles were actually represented. Ask each person to use only a fictional schedule and accounts explicitly issued for the study. Tell participants which device, build and environment they are using, and tell them that a staged proposal goes to a private draft.

## Consent and privacy

Before beginning, give each participant a copy of the following statement. Enter the actual study contact and deletion date before collecting consent. Keep signed forms offline with the study contact, separately from research data. In Git, keep only fully anonymized results, after checking combinations of role, device and comments for identification.

> We are evaluating how people use SchedFlow to view and prepare class schedules. During this voluntary session, you will work with fictional records and rate your experience. We will record your assigned task, completion, elapsed time, assistance and ratings. You may skip a question or stop at any time. Your decision will have no effect on grades, employment or access to services. We will report grouped results. Please use the study code to request withdrawal before the stated aggregation date. The research team will explain when raw records will be deleted and how to contact them.
>
> Study contact ____________________. Withdrawal and deletion dates ____________________. I have read the statement, had an opportunity to ask questions, and agree to participate. Signature ____________________ Date __________. Give the participant their code separately.

## Moderator instructions

Use a private copy of the [task observation CSV](uat-template.csv) for one row per attempt. Record the participant code, assigned role, task, environment, tested Git revision, outcome (`completed`, `abandoned`, or `blocked`), elapsed seconds and any assistance. Write a short observation without names, email addresses or timetable details. Record the participant's ratings in the separate response CSV after they finish the tasks.

Assign R1, R2 and subsequent anonymous codes. Use the same fixture revision for comparable sessions. Give the participant the goal without demonstrating the steps. Start timing at the end of the prompt. Stop when the participant completes the observable outcome or elects to stop. Record completion, assistance and observer notes separately. Reset the fictional draft between sessions. Await completion of each task before giving either questionnaire.

| Role and task | Prompt | Observable result |
| --- | --- | --- |
| Guest, weekly lookup | Find the published meeting for the named section and tell me when and where it meets. | The participant identifies the day, time and venue from the released timetable. |
| Guest, print | Produce a printable timetable for the same section. | The participant reaches print preview showing the intended published selection. |
| Faculty, own timetable | Sign in with the assigned fixture account and find your teaching schedule. | The displayed schedule belongs to the assigned fictional identity. |
| Faculty, preference | Submit the assigned preference, then find it again. | The saved preference is visible after reopening. |
| Registrar, scheduling | Place or move the named fictional class and check its room and section views. | The requested day, time and room agree in both views. |
| Registrar, Tuki | Attach the BSIT 3A rehearsal PDF or TXT and ask Tuki to build missing cards. Review the result. | The participant identifies the missing IT 62 card and both proposed placements. Only run on a deployment with a worker and the specified fixture. |
| Registrar, release boundary | Show which action saves a private proposal and which makes it visible to guests. | The participant distinguishes Approve and Publish. Use only a disposable term for publication. |

## Questionnaire

After the tasks, administer the original ten System Usability Scale items in order with their original wording, using 1 for strongly disagree and 5 for strongly agree. Use the questionnaire in Brooke’s paper together with columns SUS1–SUS10 in the answer sheet. Keep the same wording for every respondent. [Original SUS questionnaire and scoring](https://hci-studies.org/methods-and-measures/downloads/SUS_Brooke1996.pdf)

Then ask the following course quality questions. Each characteristic has three items. Use 1 for strongly disagree through 5 for strongly agree. A participant may leave an item blank if they could not observe it. These are participant ratings of the five characteristics selected by ITSD 85. A security score describes perceived access and privacy during the tasks.

| Code | Statement |
| --- | --- |
| F1 | I could find the schedule information needed for my assigned task. |
| F2 | The timetable showed the intended room, day and time. |
| F3 | I could tell when the assigned task was complete. |
| P1 | The timetable opened within an acceptable time. |
| P2 | The interface responded promptly when I changed a selection. |
| P3 | Waiting for a result did not prevent me from finishing the task. |
| U1 | I could identify where to begin the assigned task. |
| U2 | I understood the labels on the controls I used. |
| U3 | I could tell how to correct an incorrect selection. |
| R1 | Reopening a view showed the state I expected. |
| R2 | Repeating a lookup gave consistent results. |
| R3 | The relevant controls were available when I needed them. |
| S1 | I could tell which information my assigned role was allowed to see. |
| S2 | I could tell whether the displayed timetable was public or private. |
| S3 | The system made the access boundary clear when I tried a restricted action. |

Ask one open question after both scales: “Which part of the task was hardest, and what would you change?” Remove identifying details before recording a quotation. Keep a dated record of defects and any follow-up verification.

## Analysis

Copy the empty CSV to a private working location. Enter only the anonymous code and responses. Run `python docs/evaluation/score.py path/to/responses.csv`. The script rejects invalid responses and duplicate codes, gives a sample size for each group of items, and excludes an incomplete group from that group’s mean. Report excluded responses and reasons where known. Do not substitute a neutral response for a blank.

For SUS, subtract 1 from odd responses, subtract even responses from 5, sum the ten contributions, and multiply by 2.5. Average the valid respondent scores. It is a 0–100 scale. The course cites 68 as approximately average and 80 or more as good. For each quality characteristic, average the three completed items per respondent, then average across valid respondents. Round to two decimals before applying the course bands. The bands are 1.00–1.79 Poor, 1.80–2.59 Fair, 2.60–3.39 Good, 3.40–4.19 Very Good, and 4.20–5.00 Excellent.

Record environment, revision, collection dates, participant count, role coverage, task completion, median time, assistance, exclusions, mean scores, interpretation and limitations in D1 Chapter 6 and D4. This packet contains no participant responses. Store raw consent, names and personal contact details outside the repository.
