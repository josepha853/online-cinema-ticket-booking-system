<?php

namespace App\Http\Requests\Api;

use App\Models\Seat;
use Illuminate\Validation\Rule;

class SeatRequest extends CatalogRequest
{
    public function rules(): array
    {
        $seat = $this->route('seat');
        $audId = $this->input('aud_id', $seat instanceof Seat ? $seat->aud_id : null);
        $rowLabel = $this->input('row_label', $seat instanceof Seat ? $seat->row_label : null);

        return [
            'aud_id' => [...$this->requiredOnCreate(), 'integer', 'exists:auditoriums,aud_id'],
            'row_label' => [...$this->requiredOnCreate(), 'string', 'max:10'],
            'seat_number' => [
                ...$this->requiredOnCreate(),
                'integer',
                'min:1',
                Rule::unique('seats', 'seat_number')
                    ->where(fn ($query) => $query->where('aud_id', $audId)->where('row_label', $rowLabel))
                    ->ignore($seat instanceof Seat ? $seat->getKey() : null, 'seat_id'),
            ],
            'seat_type' => [...$this->requiredOnCreate(), 'string', 'max:50'],
            'status' => ['sometimes', 'string', 'in:active,available,blocked,inactive'],
        ];
    }
}
