<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\AcademicHorizon;
use Illuminate\Support\Facades\Validator;

class ProposalOperations
{
    public function __construct(private ClassPlacement $placement) {}

    public function simulate(object $term, array $state, array $command): array
    {
        if (! array_key_exists('operations', $command)) {
            abort_if(array_diff(array_keys($command), ['cardId', 'part', 'bookingId', 'roomId', 'day', 'start', 'fixedRoom', 'fixedTime']),
                422, 'This placement includes an unsupported field.');

            return $this->placement->simulate($term, $state, $command, alternatives: false);
        }
        abort_unless(array_keys($command) === ['operations'], 422, 'Use only the operations field for a scheduling plan.');
        abort_if(AcademicHorizon::status($term)['closed'], 422, 'This term is closed.');
        $plan = Validator::make($command, [
            'operations' => 'required|array|list|min:1|max:12',
            'operations.*' => 'required|array:name,input',
            'operations.*.name' => 'required|string|max:60',
            'operations.*.input' => 'present|array',
        ])->validate();
        $before = $state;
        foreach ($plan['operations'] as $operation) {
            $state = $this->apply($term, $state, $operation['name'], $operation['input']);
        }

        return ['status' => ProposalDiff::changed($before, $state) ? 'ready' : 'unchanged', 'state' => $state,
            'command' => $plan, 'operations' => array_column($plan['operations'], 'name')];
    }

    private function apply(object $term, array $state, string $name, array $input): array
    {
        return match ($name) {
            'build_class', 'edit_class', 'remove_class', 'build_assessment', 'edit_assessment', 'remove_assessment' => app(CardOperations::class)->apply($term, $state, $name, $input),
            'place_part', 'move_placement', 'unplace', 'swap_bookings' => app(BookingOperations::class)->apply($term, $state, $name, $input),
            'program_add', 'program_remove', 'program_years', 'section_count', 'section_headcount',
            'subject_create', 'subject_edit', 'subject_delete' => app(CatalogSetup::class)->apply($term, $state, $name, $input),
            default => abort(422, 'This scheduling operation is unavailable.'),
        };
    }
}
