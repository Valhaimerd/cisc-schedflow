<?php

namespace App\Scheduling;

class AssessmentCatalog
{
    public static function source(array $card, array $cards, array $entries, array $instructors): ?array
    {
        $active = array_map(ClassCatalog::key(...), $instructors);
        $placed = [];
        foreach ($entries as $entry) {
            if ($entry['mode'] === 'schedule') {
                $placed[$entry['cardId']][$entry['part']] = true;
            }
        }
        $section = $card['sectionId'] ?? '';
        $subject = $card['componentId'] ?? $card['subjectId'] ?? '';
        foreach ($cards as $source) {
            if ($source['mode'] !== 'schedule' || empty($source['components']) || $section === '' || $subject === '') {
                continue;
            }
            $sourceSection = $source['sectionId'] ?? 'manual-section:'.ClassCatalog::key($source['lab']['baseSection'] ?? $source['section']);
            if ($sourceSection === $section && ($source['componentId'] ?? $source['subjectId'] ?? $source['components']['subject']) === $subject
                && in_array(ClassCatalog::key($source['instructor']), $active, true)
                && ClassCatalog::key($source['instructor']) === ClassCatalog::key($card['instructor'])
                && count($placed[$source['id']] ?? []) === count($source['parts'])
                && (empty($source['lab']) || $card['assessmentType'] === 'Practical')) {
                return $source;
            }
        }

        return null;
    }
}
