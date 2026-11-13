<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\ReviewFeedbackRequest;
use App\Models\AuditLog;
use App\Models\Feedback;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeedbackModerationController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'in:pending,approved,rejected'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Feedback::query()
            ->with(['user:user_id,name,email', 'show:show_id,movie_id,show_date,start_time', 'show.movie:movie_id,title'])
            ->orderByDesc('created_at')
            ->orderByDesc('feedback_id');

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return ApiResponse::paginated(
            $query->paginate($filters['per_page'] ?? 20),
            'Feedback retrieved.',
        );
    }

    public function update(ReviewFeedbackRequest $request, Feedback $feedback): JsonResponse
    {
        $updated = DB::transaction(function () use ($request, $feedback): Feedback {
            $lockedFeedback = Feedback::query()
                ->whereKey($feedback->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $lockedFeedback->update($request->validated());

            AuditLog::query()->create([
                'user_id' => $request->user()->getKey(),
                'action' => 'feedback.moderated',
                'target_table' => 'feedback',
                'target_id' => (string) $lockedFeedback->getKey(),
                'details' => [
                    'show_id' => $lockedFeedback->show_id,
                    'status' => $lockedFeedback->status,
                ],
                'created_at' => now(),
            ]);

            return $lockedFeedback->refresh()->load([
                'user:user_id,name,email',
                'show:show_id,movie_id,show_date,start_time',
                'show.movie:movie_id,title',
            ]);
        }, 3);

        return ApiResponse::success($updated, 'Feedback moderation saved.');
    }
}
