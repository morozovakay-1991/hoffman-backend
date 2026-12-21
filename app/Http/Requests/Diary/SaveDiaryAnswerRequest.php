<?php

namespace App\Http\Requests\Diary;

use App\Domain\Diary\Support\DiaryTaskText;
use App\Http\Requests\ApiFormRequest;
use App\Models\DiaryDay;
use Illuminate\Validation\Validator;

/**
 * `answers` holds one string per answer field of the day's task text, in
 * field order, so it must contain exactly as many items as the text has
 * `[[answer]]` markers. Individual answers may be empty, but a day with
 * fields needs at least one filled-in answer; a day without fields takes an
 * empty list.
 */
class SaveDiaryAnswerRequest extends ApiFormRequest
{
    public const MAX_ANSWER_LENGTH = 10000;

    private ?DiaryDay $day = null;

    private bool $dayResolved = false;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Pull the device timezone out of the X-Timezone header (rather than the
     * body) so it validates alongside the rest of the payload.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'timezone' => $this->header('X-Timezone'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $answersRules = ['present', 'array', 'list'];

        // An unknown day is left to the service, which answers 404.
        $fieldCount = $this->answerFieldCount();
        if ($fieldCount !== null) {
            $answersRules[] = 'size:'.$fieldCount;
        }

        return [
            'answers' => $answersRules,
            // Empty strings arrive as null (ConvertEmptyStringsToNull).
            'answers.*' => ['nullable', 'string', 'max:'.self::MAX_ANSWER_LENGTH],
            'timezone' => ['required', 'string', 'timezone'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->has('answers') || ($this->answerFieldCount() ?? 0) === 0) {
                    return;
                }

                $answers = (array) $this->input('answers', []);
                $hasFilledAnswer = collect($answers)->contains(fn ($answer) => is_string($answer) && trim($answer) !== '');

                if (! $hasFilledAnswer) {
                    $validator->errors()->add('answers', 'At least one answer must be filled in.');
                }
            },
        ];
    }

    /**
     * The validated answers with empty ones normalised to ''.
     *
     * @return list<string>
     */
    public function answers(): array
    {
        /** @var list<string|null> $answers */
        $answers = $this->validated('answers');

        return array_map(fn (?string $answer) => $answer ?? '', $answers);
    }

    private function answerFieldCount(): ?int
    {
        if (! $this->dayResolved) {
            $this->day = DiaryDay::query()->where('day_number', (int) $this->route('dayNumber'))->first();
            $this->dayResolved = true;
        }

        return $this->day === null ? null : DiaryTaskText::answerFieldCount((string) $this->day->task_text);
    }
}
