<?php

namespace App\Scheduling;

class AssessmentCatalog
{
    public static function source(array $card, array $cards, array $entries, array $instructors): ?array
    {
        return self::findSource($card, $cards, $entries, array_map(ClassCatalog::key(...), $instructors));
    }

    public static function linkedSource(array $card, array $cards, ?array $entries = null): ?array
    {
        return self::findSource($card, $cards, $entries, null);
    }

    private static function findSource(array $card, array $cards, ?array $entries, ?array $active): ?array
    {
        $placed = [];
        foreach ($entries ?? [] as $entry) {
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
                && ($active === null || in_array(ClassCatalog::key($source['instructor']), $active, true))
                && ClassCatalog::key($source['instructor']) === ClassCatalog::key($card['instructor'])
                && ($entries === null || count($placed[$source['id']] ?? []) === count($source['parts']))
                && (empty($source['lab']) || $card['assessmentType'] === 'Practical')) {
                return $source;
            }
        }

        return null;
    }
}
