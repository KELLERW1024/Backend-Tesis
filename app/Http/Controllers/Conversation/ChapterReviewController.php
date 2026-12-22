<?php

namespace App\Http\Controllers\Conversation;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Services\ChapterReviewService;
use Illuminate\Http\JsonResponse;

class ChapterReviewController extends Controller
{
    public function __construct(private ChapterReviewService $reviews)
    {
    }

    public function index(int $conversation): JsonResponse
    {
        $this->owned($conversation);

        return response()->json(['revisiones' => $this->reviews->list($conversation)]);
    }

    public function dismiss(int $conversation, string $chapter, int $index): JsonResponse
    {
        $this->owned($conversation);
        abort_unless(preg_match('/^cap_\d+$/', $chapter) && $this->reviews->dismiss($conversation, $chapter, $index), 404);

        return response()->json(['revisiones' => $this->reviews->list($conversation)]);
    }

    public function chart(\Illuminate\Http\Request $request, int $conversation, string $chapter): JsonResponse
    {
        $this->owned($conversation);
        $validated = $request->validate([
            'answerId' => 'required|integer',
            'chart_image' => 'present|nullable|string',
            'chart_title' => 'nullable|string|max:255',
            'chart_note' => 'nullable|string',
        ]);
        abort_unless(preg_match('/^cap_\d+$/', $chapter) && $this->reviews->saveChart($conversation, $chapter, (int) $validated['answerId'], $validated), 404);

        return response()->json(['saved' => true]);
    }

    private function owned(int $conversation): Conversation
    {
        return Conversation::whereKey($conversation)
            ->whereHas('userPlan', fn ($query) => $query->where('user_id', auth()->id()))
            ->firstOrFail();
    }
}
