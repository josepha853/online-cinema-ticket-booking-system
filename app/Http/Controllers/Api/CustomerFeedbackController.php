<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SubmitFeedbackRequest;
use App\Models\Booking;
use App\Models\Feedback;
use App\Models\Show;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerFeedbackController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        $feedback = Feedback::query()
            ->where('user_id', $request->user()->getKey())
            ->with('show.movie')
            ->orderByDesc('created_at')
            ->orderByDesc('feedback_id');

        return $this->listing($feedback, $request, 'Your reviews retrieved.');
    }

    public function store(SubmitFeedbackRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $show = Show::query()->findOrFail($data['show_id']);

        if (! $show->endsAt()->isPast()) {
            return ApiResponse::error('You can review a movie after its show has ended.', 422);
        }

        $hasConfirmedBooking = Booking::query()
            ->where('user_id', $user->getKey())
            ->where('show_id', $show->getKey())
            ->where('status', 'confirmed')
            ->exists();

        if (! $hasConfirmedBooking) {
            return ApiResponse::error('A confirmed booking is required to review this show.', 403);
        }

        $feedback = DB::transaction(function () use ($data, $user): Feedback {
            $existing = Feedback::query()
                ->where('user_id', $user->getKey())
                ->where('show_id', $data['show_id'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->update([
                    'rating' => $data['rating'],
                    'comment' => $data['comment'] ?? null,
                    'status' => 'pending',
                ]);

                return $existing->refresh();
            }

            return Feedback::query()->create([
                'user_id' => $user->getKey(),
                'show_id' => $data['show_id'],
                'rating' => $data['rating'],
                'comment' => $data['comment'] ?? null,
                'status' => 'pending',
                'created_at' => now(),
            ]);
        }, 3);

        return ApiResponse::success(
            $feedback->load('show.movie'),
            'Your review was submitted for moderation.',
            $feedback->wasRecentlyCreated ? 201 : 200,
        );
    }
}
