# Filipino, English and Taglish assignments

Parent [milestone 007](../Task.md#task-007). Read the [shared execution rules](../Task.md#shared-execution-rules) and the references below for the selected assignment. Local verification and the remaining human language review are recorded in the [delivery record](../DELIVERY-RECORD.md#language-verification).

[Message understanding](../MESSAGE-UNDERSTANDING.md) · [Function catalog](../FUNCTION-CATALOG.md) · [Milestone acceptance cases](../ACCEPTANCE-CASES.md#task-007)

## Assignment 107

**Label multilingual scheduling fixtures**

**Requires** a project checkout only. **Case coverage** 007-A, 007-B, 007-C, 007-D.

- [x] Create a fictional fixture and expected results for questions, moves, exclusions, corrections, dates, typos and dictated text. Record expected intent, booking or ambiguity, required fields, permissible differences and appropriate reply language. Hold out independently worded requests for evaluation.
- [x] Check each equivalent English, Filipino and Taglish request has the same scheduling expectation. Include near-identical pairs that require opposite responses. Record fluent-review provenance and explicitly identify samples still awaiting human review.

## Assignment 108

**Interpret intent and resolve noisy references**

**Requires** [103 · Grounded guide and card lookups](READ-ONLY-CHAT.md#assignment-103), [104 · Read-only answers through the provider](READ-ONLY-CHAT.md#assignment-104), [107 · Label multilingual scheduling fixtures](#assignment-107). **Case coverage** 007-A, 007-B, 007-C.

- [x] Connect the labelled utterances to the typed interpretation and scoped lookup. Preserve original text and negation. Normalize common words, resolve exact codes first and use approximate matches for suggestions. Honor reply-language preference while retaining actual room, button and subject labels.
- [x] Run equivalent prompts with a fake provider and vary selected section, lecture/lab suffix and a transposed code. Demonstrate identical simulated arguments for clear requests, one distinguishing question for ambiguities and zero scheduling writes.

## Assignment 109

**Handle corrections and time across turns**

**Requires** [108 · Interpret intent and resolve noisy references](#assignment-108). **Case coverage** 007-B, 007-D.

- [x] Bind options and corrections to the list and version shown in the owned chat. Resolve relative dates against the message timestamp in the campus timezone. Distinguish recurring class moves from dated exams and one-day requests. Use a simulated pending proposal for this language checkpoint.
- [x] Freeze the clock near Manila midnight, switch language on the second turn and retry an old option. Test a correction before staging and a correction during pending review. Record outcomes by language, including when clarification preserved the target. Record the real pending case for replay in 114.
