<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BookingConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CheckInTicketRequest;
use App\Models\Ticket;
use App\Services\TicketCheckinService;
use App\Services\TicketQrService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TicketController extends Controller
{
    public function qr(Ticket $ticket, TicketQrService $tickets): Response|JsonResponse
    {
        Gate::authorize('view', $ticket);

        try {
            $svg = $tickets->svg($ticket);
        } catch (BookingConflictException $exception) {
            return ApiResponse::error($exception->getMessage(), 409);
        }

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function checkIn(
        CheckInTicketRequest $request,
        TicketCheckinService $checkins,
    ): JsonResponse {
        try {
            $data = $request->validated();
            $credentialType = isset($data['qr_payload']) ? 'qr_payload' : 'ticket_code';
            $result = $checkins->checkIn(
                $data[$credentialType],
                $credentialType,
                $data['show_id'],
                $request->user(),
            );
        } catch (BookingConflictException $exception) {
            return ApiResponse::error($exception->getMessage(), 409);
        }

        return ApiResponse::success($result, 'Ticket checked in.', 201);
    }
}
