# Tuki on the map · Chat UI and motion

**Design specification · 2 December 2026.** A registrar should be able to open Tuki, ask about the selected class, read the answer and return to the same spot on the timetable. The messenger bubble keeps that trip short. The chat borrows the familiar conversation, attachment chip and multiline composer from the supplied references. Its colors, typography and controls belong to SchedFlow.

## Launcher, bubble and panel

The square **Tuki launcher** stays beside the theme control. One selection turns it green and opens chat. The larger bubble only appears when the chat is minimized. Drag the bubble or focus it and use the arrow keys to move it.

The panel is up to **420 × 540 CSS px**. Drag its header or focus the title and use the arrow keys to move it. Minimizing returns the bubble to the panel’s last position. Clicking that bubble reopens the chat there. The panel stays within the visible viewport after resize or rotation. On narrow screens it uses an 8 px inset and adjusts to the visible space above the keyboard. The conversation scrolls while the header and composer stay available. Use the workspace’s phone and View Mode restrictions for actions. [Viewing and access](../CLASS-SCHEDULE-VIEWING.md)

The first panel open loads the conversation and proposal state for the signed-in registrar and selected term. Minimizing keeps that data and lets an in-flight reply finish. Reopening shows the loaded conversation immediately. Pending jobs resume checking progress while visible. Completed jobs refresh when the workspace detects a draft or proposal update. Switching terms or sessions starts a fresh load on the next open.

Illustrative desktop layout, with one attachment ready and one proposal pending:

```text
┌──────────────────────────────────────────┐
│ [gecko] Tuki               [History] [−] │
├──────────────────────────────────────────┤
│                 Move IT 95 to Monday.    │
│                                          │
│ Tuki                                     │
│ I placed IT 95 for BSIT 3A at 10 AM      │
│ in CISC Room 3. You can adjust it in     │
│ Schedule Builder before deciding.        │
│                                          │
├──────────────────────────────────────────┤
│ 1 placement pending · 1 manual edit      │
│ [Review]       [Decline]      [Approve]  │
├──────────────────────────────────────────┤
│ [PDF  schedule plan.pdf             ×]   │
│ Ask about this schedule…                 │
│ [+]                       [Usage]  [↑]   │
└──────────────────────────────────────────┘
```

Show the decision strip only when there is a pending proposal. Show attachment chips only when the composer contains files. Give the transcript that space the rest of the time. Use the existing workspace typeface, 15 px message text at about 1.5 line height, and 13 px secondary labels. Use the workspace surface, line, text, action, danger and focus tokens in both themes. Registrar messages align right on a tinted surface. Tuki’s replies align left with selectable text and evidence links. [Theme tokens](../../resources/css/theme.css)

## Where each control belongs

| Control | Interaction |
| --- | --- |
| **Chat history**, beside Minimize | Replace the transcript with a list in the same panel. Show a short title, last activity and a text marker on the conversation awaiting review. Put **New chat** here. Back returns to the same message position and unsent draft. Switching chats restores each chat’s own draft and staged files for the current session. A new chat can link to the outstanding decision. |
| **Minimize**, in the header | Return to the larger bubble and focus it so the registrar can reopen the same conversation, scroll position and decision. Keep the map and builders interactive while chat is open. The review dialog uses the normal modal focus and dismissal behavior. |
| **Attach file**, at the left of the composer | One labelled plus button opens the native picker for PDF, TXT and CSV. Dragging supported files over the composer reveals a drop target. Both paths create identical removable file chips. Show a readable filename, type and state, with the full name available on focus or tap. |
| **Send**, at the right of the composer | Send with Enter or the arrow. The field clears and the transcript moves to the latest message and Thinking indicator. Shift+Enter inserts a newline. Respect input-method composition and offer the same send action on touch. The field grows up to about four lines, then scrolls. A failed or stopped send restores the submitted text when the field is empty and keeps its attachments. While generating, the arrow becomes **Stop response**. Stopping text generation leaves any server-staged proposal available for review. |
| **Usage**, beside Send | One compact meter opens details on click, tap or keyboard focus. A hover preview may show the same information. Show the units and what they measure. Escape closes the disclosure and returns focus to the control. |
| **Review · Decline · Approve**, above the composer | Keep the labels visible. Review opens the chat’s change history with the pending batch expanded. Approve saves the reviewed version privately. Decline explicitly identifies Tuki’s changes and the registrar’s later adjustments that will be discarded. Keep the composer available for questions. A request for another change links back to the pending decision. [Change contract](CHANGES-AND-RECOVERY.md) |

Keep a normal question to **open → type → send**. A file can be dropped onto the same composer, followed by a question and Send. When a public-room timetable or card was already selected, carry its ID and working version into a clearly labelled context line when relevant. Distinguish the context captured for a sent message from a new selection made while Tuki is answering.

## File chips and token usage

**Files.** Selecting a file stages it in the composer. Sending authorizes analysis in the configured workspace. Reading a file or detecting a schedule never applies changes. Show per-file progress, then its result or a specific recovery action. PDF findings link to a page and relevant region. TXT findings link to line ranges. CSV findings identify row and column and carry proposed repairs into Stage 3 review. Keep uncertain fields unresolved and give credit to manual corrections in the review. A prose attachment with a schedule-like filename can return **“No timetable rows found. You can still ask about this document.”** Reject unsupported or oversized files on their chip, preserving the rest of the message. Apply the [Stage 4 provider and data-handling rules](AI-AND-EVIDENCE.md) before any external transmission.

**Usage.** Label the first disclosure **Conversation context**. For example, a configured 32,000-token window with 18,000 tokens of assembled input and 2,000 reserved for the reply has **about 12,000 tokens available for additional context**. State when counts are estimates and include retrieved evidence, instructions and attachment excerpts in the input calculation. Display server-reported counts when available. When the limit is unknown, show **Context limit unavailable**. Show a separate **Provider allowance** row only when the server can report its actual unit, scope and reset time if known. A context percentage cannot establish remaining free credits or daily quota. If older chat is summarized, retain the original messages, decision receipts and source links for review.

## The gecko’s two poses

| Normal | Open mouth |
| --- | --- |
| <img src="../../public/tiko.svg" width="94" alt="Tuki with a closed smile"> | <img src="../../public/tiko-speaking.svg" width="94" alt="Tuki with an open mouth"> |

Both SVGs have a 453 × 350 view box and share the same face, sage-green shading and dark green features. Reference each file’s **`#gecko`** group in the workspace to show the same colors as the standalone artwork in either theme. The current disabled button already references the normal group. Its accessible label and the SVG titles currently say “Tiko”. Use **Tuki** for user-facing names when implementing. [Normal SVG](../../public/tiko.svg) · [Speaking SVG](../../public/tiko-speaking.svg) · [Existing button](../../resources/js/explore/WorkspaceInfo.vue)

Mount the normal and speaking fragments in the same fixed-size frame with identical alignment. Make one visible at a time. The speaking file also contains a standalone animation triggered by its root `#talking` target. For the themed chat control, the app should drive the two `#gecko` fragments from the text reveal clock. That gives the UI an exact stop point and keeps the face, eyes and hit area stationary relative to each other. Use one animated face at a time, on the bubble when collapsed and at the chat header when expanded.

| UI state | Face and motion |
| --- | --- |
| Idle or awaiting a decision | Closed smile. Float vertically about 2 px either side of center over a gentle 3.2-second cycle. The focus ring and surrounding controls stay still. |
| Opening or minimizing | Expand and fade in from the panel’s upper-left corner over about 280 ms. On minimize, the panel shrinks and fades over about 180 ms as the bubble appears at that spot. Focus the composer on a deliberate desktop open and return focus to the bubble on minimize. On phones, let the registrar choose when to raise the keyboard. |
| Loading or waiting for a reply | Pulse the ellipsis in the loading and Thinking labels. Give the outgoing message and pending reply a short entrance. Continue the header gecko’s idle float with its mouth closed until reply text appears. |
| New reply visibly appearing | Keep the same float running. Alternate open and normal mouth about every 180–240 ms **only while new text is being revealed**. Reveal whole words at intervals of at least 40 ms, grouping words when needed to clear a long backlog in roughly 1.4 seconds. |
| Stream paused, finished, skipped or stopped | Close the mouth when the reveal buffer stalls. Resume only for new visible text. When the **last visible character** appears, switch to normal on that same frame even if the mouth just opened. Idle float continues. Stop, error, switching to history or minimizing ends the reveal animation immediately. Returning to a stored reply displays it in full. |
| Reduced motion | Use the static normal face and show incoming text in readable chunks without a typewriter delay. Pause decorative loops when the workspace is hidden. |

Keep text revelation independent of scheduling state. A pending decision strip appears as soon as the server stages a valid proposal, even while Tuki’s explanation is still appearing. Give the active reply a **Show full reply** action that reveals received text immediately and displays subsequent chunks directly. Screen readers receive coherent messages or short status updates, with the visual character stream hidden from live announcements. Follow new messages only while the reader is at the bottom. Preserve their position while they inspect older text or evidence.

## Acceptance walkthrough for implementation

1. **Open and move.** Open the panel in one step and check that the square stays in place and turns green. Verify the bubble disappears on open. Move the panel by its header and confirm it collapses to a bubble at the same spot. Drag the bubble, reopen the chat and verify the map stays in place. Check both themes, keep the panel visible after resize, and confirm the composer stays reachable at 320 px width.
2. **Use files and history.** Drop a PDF, attach a TXT and a CSV via keyboard, remove one chip, switch chats and return. Verify filename, draft and attachment ownership. Recover from a rejected file without retyping. Review a prose-only PDF and a CSV with a shifted column as separate cases.
3. **Watch a slow reply.** Delay the first text, pause mid-stream and finish while text is still buffered. Verify the float remains continuous, the mouth opens only during visible reveal and returns to normal exactly at the end. Repeat using Stop, Show full reply, minimize, history and reduced motion. Check complete messages with a screen reader.
4. **Decide while editing.** Stage a BSIT 3A placement, move it manually in Schedule Builder, review Tuki’s original time and the registrar’s adjustment, then exercise Approve and Decline in separate runs. The controls stay reachable with a long message and several file chips. The guest timetable follows the existing Publish flow.
5. **Read usage.** Verify known and unknown limits, estimated counts, a provider quota error and keyboard/touch dismissal. A conversation with remaining context may still be rate-limited. Its pending review and decisions must remain available.

Use fictional attachments for screenshots and future provider tests. The size and timing values above are initial design targets for the rendered walkthrough.
