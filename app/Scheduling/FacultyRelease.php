<?php

namespace App\Scheduling;

use Illuminate\Support\Collection;

class FacultyRelease
{
    public static function meetings(array $draft, array $public, Collection $people): array
    {
        $published = array_column($public, null, 'id');
        $cards = array_column($draft['cards'] ?? [], null, 'id');
        $names = $people->groupBy(fn (object $person) => ClassCatalog::key($person->name));
        $meetings = [];
        foreach ($draft['entries'] ?? [] as $entry) {
            $card = $cards[$entry['cardId']] ?? null;
            if (! $card || ! isset($published[$entry['id']])) {
                continue;
            }

            $meeting = ['cardId' => $card['id']];
            if ($entry['mode'] === 'schedule') {
                $meeting['source'] = FacultyRequirements::sourceIdentity($card);
            }
            foreach ($entry['mode'] === 'exam' ? ['instructor', 'proctor'] : ['instructor'] as $role) {
                $matches = $names->get(ClassCatalog::key($card[$role] ?? ''));
                if ($matches?->count() === 1) {
                    $person = $matches->first();
                    $meeting[$role] = ['id' => $person->id, 'name' => $person->name];
                }
            }
            $meetings[$entry['id']] = $meeting;
        }

        return $meetings;
    }

    public static function identities(?object $release): array
    {
        return json_decode($release->faculty_meetings ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    }
}
