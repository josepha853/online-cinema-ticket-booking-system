<?php

namespace App\Http\Requests\Api;

use App\Models\TicketType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TicketTypeRequest extends CatalogRequest
{
    public function rules(): array
    {
        $ticketType = $this->route('ticket_type');
        $showId = $this->input('show_id', $ticketType instanceof TicketType ? $ticketType->show_id : null);

        return [
            'show_id' => [...$this->requiredOnCreate(), 'integer', 'exists:shows,show_id'],
            'name' => [
                ...$this->requiredOnCreate(),
                'string',
                'max:100',
                Rule::unique('ticket_types', 'name')
                    ->where(fn ($query) => $query->where('show_id', $showId))
                    ->ignore($ticketType instanceof TicketType ? $ticketType->getKey() : null, 'type_id'),
            ],
            'price' => [...$this->requiredOnCreate(), 'numeric', 'min:0'],
            'quantity_total' => [...$this->requiredOnCreate(), 'integer', 'min:0'],
            'quantity_remaining' => [...$this->requiredOnCreate(), 'integer', 'min:0'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $ticketType = $this->route('ticket_type');
                $total = $this->input('quantity_total', $ticketType instanceof TicketType ? $ticketType->quantity_total : null);
                $remaining = $this->input('quantity_remaining', $ticketType instanceof TicketType ? $ticketType->quantity_remaining : null);

                if ($total !== null && $remaining !== null && (int) $remaining > (int) $total) {
                    $validator->errors()->add('quantity_remaining', 'Remaining inventory cannot exceed total inventory.');
                }
            },
        ];
    }
}
