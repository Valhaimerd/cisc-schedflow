<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\ClassCatalog;

/** Bind a spoken assignment to one real class and one active member of faculty. */
final class InstructorChange
{
    public function resolve(array $snapshot, string $text, ?string $selection, bool &$preview): array|string|null
    {
        $text = trim(str_replace('’', "'", $text), " \n\r\t.!?");
        $text = preg_replace('/^(?:actually[, ]+|(?:could|can|would) (?:you|we) (?:please )?|please )/iu', '', $text);
        $text = preg_replace('/[., ]+same (?:room and time|time and room|room|time)(?: lang)?$/iu', '', $text);
        $keepLab = null;
        if (preg_match('/[.,]?\s+(?:the )?lab stays with ([\pL][\pL .’\'-]*)$/iu', $text, $clause)) {
            $keepLab = ClassCatalog::key(trim($clause[1]));
            $text = substr($text, 0, -strlen($clause[0]));
        }
        $person = "(?<person>[\\pL][\\pL .,'’-]{0,90}?)";
        $target = '(?<target>[^.!?,]{1,100}?)';
        if (preg_match('/\b(?:assign|reassign|teach|magtuturo|taking over)\b/iu', $text)
            && preg_match('/\b(?:if|unless|provided that|kung)\b|[.!?]\s*(?:move|place|ilipat|ilagay)\b/iu', $text)
            && ! preg_match('/^(?:check|tingnan|pakitingin)\b/iu', $text)) {
            return 'Which change should I prepare first? Confirm the instructor or the new meeting time.';
        }
        $patterns = [
            "/^(?:change|switch|set|update) (?:the |this )?(?:instructor|teacher|professor)(?: (?:of|for|on) $target)? to $person$/iu",
            "/^(?:put|leave) $person in charge of $target$/iu",
            "/^(?:assign|reassign) $person to (?=(?:this|the|selected|[A-Z]{2,10}\s*\d))$target$/iu",
            "/^(?:assign|reassign|switch|hand|give|turn) $target (?:over )?to $person$/iu",
            "/^(?:let|have) $person (?:teach|cover|take|handle) $target(?: instead| from now on)?$/iu",
            "/^i(?:'d like| would like| want) $person to (?:teach|cover|take over|handle) $target$/iu",
            "/^$person (?:should|can now|is going to) (?:teach|cover|take|handle) $target$/iu",
            "/^$person (?:is taking over|will (?:teach|handle)|takes over) $target$/iu",
            "/^(?:si )?$person na (?:ang )?(?:magtuturo|hahawak)(?: ng| sa)? $target$/iu",
            "/^(?:ipahawak|ipaubaya)(?: mo)? (?:kay|kina) $person (?:ang|yung) $target$/iu",
        ];
        $previewQuestion = preg_match("/^(?:would|could|can) $person (?:work|teach|take over) (?:here|this lecture|this class)$/iu", $text, $match);
        if (! $previewQuestion) {
            $previewQuestion = preg_match("/^(?:check(?: lang)?|tingnan|pakitingin) (?:if|whether|kung) $person (?:can|could) (?:teach|handle|take) (?:this|the selected) (?:lecture|class|lab)$/iu", $text, $match);
        }
        if (! $previewQuestion) {
            $match = [];
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $text, $match)) {
                    break;
                }
            }
        }
        if (empty($match['person'])) {
            return null;
        }
        if ($snapshot['view'] !== 'draft' || ! isset($snapshot['draftState']['setup'])) {
            return 'Open the private draft to check a faculty reassignment.';
        }
        $target = trim($match['target'] ?? 'this class');
        $cards = $snapshot['cards'];
        if (preg_match('/^(?:(?:(?:this|that|the|selected|napiling|ang|itong|yung) )*(?:one|lecture|class(?: card)?|card|lab|klase|laboratory)|dito|ito)$/iuD', $target)) {
            $card = collect($cards)->firstWhere('id', $selection);
            if (! $card || (preg_match('/\b(?:lab|laboratory)\b/i', $target) && empty($card['lab']))
                || (preg_match('/\blecture\b/i', $target) && ! empty($card['lab']))) {
                return 'Select the lecture or lab card whose instructor should change.';
            }
        } elseif (preg_match('/^(?:the )?(?:lecture (?:for )?)?(?<code>[A-Z]{2,10}\s?\d{1,3}[A-Z]?)(?: (?:for |in |ng )?(?<section>[A-Z][A-Z0-9-]+ [1-4][A-H]x?))?$/iuD', $target, $named)) {
            $matches = array_values(array_filter($cards, fn ($card) => $card['mode'] === 'schedule'
                && ReadTools::codeKey($card['label'] ?? '') === ReadTools::codeKey($named['code'])
                && (empty($named['section']) || strcasecmp($card['section'], $named['section']) === 0)));
            if (count($matches) !== 1) {
                return 'Which class card do you mean? Give the subject and section or select the card.';
            }
            $card = $matches[0];
        } else {
            return 'Which card and instructor should I use? I can prepare one reassignment at a time.';
        }
        if ($card['mode'] !== 'schedule') {
            return 'Choose the source class to change its instructor.';
        }
        if ($keepLab !== null) {
            $labs = array_filter($cards, fn ($lab) => ($lab['lab']['lectureId'] ?? null) === $card['id']);
            if (! $labs || collect($labs)->contains(fn ($lab) => ClassCatalog::key($lab['instructor'] ?? '') !== $keepLab
                && ! in_array($keepLab, explode(' ', ClassCatalog::key($lab['instructor'] ?? '')), true))) {
                return 'The current lab assignment does not match that instruction. Which lecture and lab should I use?';
            }
        }
        $catalog = app(ClassCatalog::class)->forTerm($snapshot['termRecord'], $snapshot['draftState']['setup'], $snapshot['draftState']['subjectEffects'] ?? []);
        $name = ClassCatalog::key($match['person']);
        $matches = array_values(array_filter($catalog['faculty'], fn ($teacher) => ClassCatalog::key($teacher['name']) === $name));
        if (! $matches) {
            $matches = array_values(array_filter($catalog['faculty'], fn ($teacher) => in_array($name, explode(' ', ClassCatalog::key($teacher['name'])), true)));
        }
        if (count($matches) !== 1) {
            return count($matches) > 1 ? 'Which instructor do you mean? '.implode(', ', array_column($matches, 'name')).'.' : 'Give the name of an active instructor in this semester.';
        }
        $preview = (bool) $previewQuestion;

        return ['name' => 'edit_class', 'input' => ['id' => $card['id'], 'facultyId' => $matches[0]['id']]];
    }
}
