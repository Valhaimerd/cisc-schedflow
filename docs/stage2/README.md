# Stage 2 — Faculty workspace

**Status** Implemented in the local workspace with Supabase Development. The [functional specification](FUNCTIONAL-SPEC.md) describes the expected behavior and [local setup](LOCAL-WORKSPACE.md) covers provisioning, endpoint access, and verification.

Faculty use the existing map and sign in through the shared **Log in** control. **Weekly schedule** includes a **Faculty** view for published classes and assessments. The top-right **Faculty Preferences** and **Assessment Request** controls are available from either timetable. The registrar reviews assessment requests in **Faculty requirements** under Reserved Schedule and continues to place and publish schedules. [Stage 1 local workspace](../stage1/LOCAL-WORKSPACE.md)

| Role | Future terms | Preferences and requests |
| --- | --- | --- |
| Guest | Hidden, including terms with an approved release | Unavailable |
| Faculty | Selectable for timetable viewing after publication | Own preferences and requests, subject to the term’s submission rules |
| Registrar | Working and published schedules within the existing planning horizon | Review submissions and manage assessment cards through the existing editor |

Review the [operating defaults](FUNCTIONAL-SPEC.md#operating-defaults) before a broader rollout. Stage 2 refines the earlier [faculty timetable and requirements proposal](../CLASS-SCHEDULE-VIEWING.md).
