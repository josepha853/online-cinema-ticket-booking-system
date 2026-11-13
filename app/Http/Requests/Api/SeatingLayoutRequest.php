<?php

namespace App\Http\Requests\Api;

use App\Models\Auditorium;
use App\Models\Seat;
use App\Models\SeatingLayout;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SeatingLayoutRequest extends CatalogRequest
{
    public function rules(): array
    {
        $layout = $this->route('seating_layout');
        $audId = $this->input('aud_id', $layout instanceof SeatingLayout ? $layout->aud_id : null);

        return [
            'aud_id' => [...$this->requiredOnCreate(), 'integer', 'exists:auditoriums,aud_id'],
            'layout_name' => [...$this->requiredOnCreate(), 'string', 'max:255'],
            'layout_data' => [...$this->requiredOnCreate(), 'array'],
            'layout_data.rows' => [...$this->requiredOnCreate(), 'array', 'min:1'],
            'layout_data.rows.*.label' => ['required', 'string', 'max:10'],
            'layout_data.rows.*.seats' => ['required', 'array', 'min:1'],
            'layout_data.rows.*.seats.*' => ['required', 'integer', 'min:1'],
            'version' => [
                ...$this->requiredOnCreate(),
                'integer',
                'min:1',
                Rule::unique('seating_layouts', 'version')
                    ->where(fn ($query) => $query->where('aud_id', $audId))
                    ->ignore($layout instanceof SeatingLayout ? $layout->getKey() : null, 'layout_id'),
            ],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $layout = $this->route('seating_layout');
                $layoutData = $this->input(
                    'layout_data',
                    $layout instanceof SeatingLayout ? $layout->layout_data : null
                );
                if (! is_array($layoutData)) {
                    return;
                }

                $rows = $layoutData['rows'] ?? [];
                $rowLabels = [];
                $positions = [];
                $seatCount = 0;

                foreach ($rows as $index => $row) {
                    $label = (string) $row['label'];
                    if (isset($rowLabels[$label])) {
                        $validator->errors()->add("layout_data.rows.{$index}.label", 'Row labels must be unique.');
                    }
                    $rowLabels[$label] = true;

                    $rowSeats = [];
                    foreach ($row['seats'] as $seatNumber) {
                        if (isset($rowSeats[$seatNumber])) {
                            $validator->errors()->add("layout_data.rows.{$index}.seats", 'Seat numbers must be unique within each row.');
                        }

                        $rowSeats[$seatNumber] = true;
                        $positions[$label.':'.$seatNumber] = true;
                        $seatCount++;
                    }
                }

                $audId = $this->input('aud_id', $layout instanceof SeatingLayout ? $layout->aud_id : null);
                $auditorium = Auditorium::query()->find($audId);
                if (! $auditorium) {
                    return;
                }

                if ($seatCount !== $auditorium->capacity) {
                    $validator->errors()->add('layout_data', 'The seating layout must contain exactly the auditorium capacity in seats.');
                }

                $existingSeats = Seat::query()
                    ->where('aud_id', $auditorium->getKey())
                    ->where('status', '!=', 'inactive')
                    ->get(['row_label', 'seat_number']);

                if ($existingSeats->isNotEmpty()) {
                    if ($existingSeats->count() !== count($positions)) {
                        $validator->errors()->add('layout_data', 'The seating layout must match the auditorium individual seat records.');

                        return;
                    }

                    foreach ($existingSeats as $seat) {
                        if (! isset($positions[$seat->row_label.':'.$seat->seat_number])) {
                            $validator->errors()->add('layout_data', 'The seating layout must match the auditorium individual seat records.');
                            break;
                        }
                    }
                }
            },
        ];
    }
}
