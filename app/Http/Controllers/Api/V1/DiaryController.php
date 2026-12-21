<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Diary\Services\DiaryService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Diary\SaveDiaryAnswerRequest;
use App\Http\Resources\DiaryDayResource;
use App\Http\Resources\DiaryEntryResource;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The 100-day practice diary: a strictly sequential, one-day-per-day program.
 * Every endpoint here is graduate-only — a caller whose `graduate_status` is
 * not `confirmed` gets `403 ACCESS_DENIED` from all three actions below.
 */
#[Group(name: 'Diary', description: 'The 100-day practice diary. Graduate-only: every endpoint rejects non-graduates with `403 ACCESS_DENIED`.')]
class DiaryController extends Controller
{
    public function __construct(private readonly DiaryService $diaryService)
    {
    }

    /**
     * List all 100 diary days for the authenticated user, each flagged with
     * its locked/active/completed status.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $days = $this->diaryService->getDaysForUser($request->user());

        return DiaryDayResource::collection($days);
    }

    /**
     * Show a single diary day's detail.
     *
     * `blocks` is `task_text` split into display order: `text` blocks and
     * `answer` blocks (answer fields, numbered from 1 by `field`). Once the
     * day is completed, `answers` lists the saved answers by field number.
     *
     * `403 DAY_LOCKED` ("This diary day is not open yet.") is returned when
     * the requested day is ahead of the user's progress — a day only becomes
     * viewable once it is the user's active day or already completed.
     */
    public function show(Request $request, int $dayNumber): DiaryDayResource
    {
        $day = $this->diaryService->getDayDetail($request->user(), $dayNumber);

        return new DiaryDayResource($day);
    }

    /**
     * Save the user's answers for their current active day, advancing their
     * progress to the next day.
     *
     * `answers` must hold exactly one string per `[[answer]]` marker in the
     * day's `task_text` (equivalently, per `answer` block), in field order.
     * Individual answers may be empty, but if the day has any fields at
     * least one answer must be filled in; a day without fields takes an
     * empty list. Otherwise `422 VALIDATION_ERROR` is returned.
     *
     * `403 DAY_LOCKED` is returned if `dayNumber` is not the user's current
     * active day (out of order — either ahead of or already past it; only
     * the single active day can be answered).
     *
     * `422 ALREADY_COMPLETED_TODAY` is returned if the user has already
     * completed a day within their current local calendar date, as derived
     * from the `timezone` field on this request — at most one day may be
     * completed per local day, regardless of which day is targeted.
     */
    public function saveAnswer(SaveDiaryAnswerRequest $request, int $dayNumber): DiaryEntryResource
    {
        $entry = $this->diaryService->saveAnswers(
            $request->user(),
            $dayNumber,
            $request->answers(),
            $request->validated('timezone'),
        );

        return new DiaryEntryResource($entry);
    }
}
