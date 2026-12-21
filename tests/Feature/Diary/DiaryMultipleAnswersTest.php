<?php

namespace Tests\Feature\Diary;

use App\Enums\GraduateStatus;
use App\Http\Requests\Diary\SaveDiaryAnswerRequest;
use App\Models\DiaryDay;
use App\Models\DiaryEntry;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DiaryMultipleAnswersTest extends TestCase
{
    use RefreshDatabase;

    private const THREE_FIELDS_TEXT = "Intro\n[[answer]]\nBetween one\n[[answer]]\n\nBetween two\n[[answer]]\nOutro";

    private function graduate(): User
    {
        $user = User::factory()->graduateStatus(GraduateStatus::Confirmed)->create();
        Subscription::factory()->for($user)->create(['expires_at' => now()->addYear()]);

        return $user;
    }

    private function dayOne(string $taskText): DiaryDay
    {
        return DiaryDay::factory()->create(['day_number' => 1, 'task_text' => ['ru' => $taskText]]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postAnswers(User $user, array $payload): TestResponse
    {
        return $this->actingAsApiUser($user)
            ->withHeader('X-Timezone', 'UTC')
            ->postJson('/api/v1/diary/days/1/answer', $payload);
    }

    public function test_day_detail_exposes_task_text_and_ordered_blocks(): void
    {
        $this->dayOne(self::THREE_FIELDS_TEXT);
        $user = $this->graduate();

        $this->actingAsApiUser($user)->getJson('/api/v1/diary/days/1')
            ->assertOk()
            ->assertJsonPath('data.task_text', self::THREE_FIELDS_TEXT)
            ->assertJsonPath('data.blocks', [
                ['type' => 'text', 'text' => 'Intro'],
                ['type' => 'answer', 'field' => 1],
                ['type' => 'text', 'text' => 'Between one'],
                ['type' => 'answer', 'field' => 2],
                ['type' => 'text', 'text' => 'Between two'],
                ['type' => 'answer', 'field' => 3],
                ['type' => 'text', 'text' => 'Outro'],
            ]);
    }

    public function test_several_answers_are_saved_and_returned_by_field_number(): void
    {
        $day = $this->dayOne(self::THREE_FIELDS_TEXT);
        $user = $this->graduate();

        $this->postAnswers($user, ['answers' => ['First', '', 'Third']])
            ->assertCreated()
            ->assertJsonPath('data.answers', ['First', '', 'Third']);

        $entry = DiaryEntry::query()->where('user_id', $user->id)->where('diary_day_id', $day->id)->sole();
        $this->assertSame(['First', '', 'Third'], $entry->answers);

        $this->actingAsApiUser($user)->getJson('/api/v1/diary/days/1')
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.answers', ['First', '', 'Third']);
    }

    public function test_wrong_number_of_answers_is_rejected(): void
    {
        $this->dayOne(self::THREE_FIELDS_TEXT);
        $user = $this->graduate();

        foreach ([['Only one'], ['1', '2', '3', '4'], []] as $answers) {
            $this->postAnswers($user, ['answers' => $answers])
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'VALIDATION_ERROR')
                ->assertJsonPath('error.fields.answers.0', 'The answers field must contain 3 items.');
        }

        $this->assertDatabaseCount('diary_entries', 0);
    }

    public function test_all_empty_answers_are_rejected_when_the_day_has_fields(): void
    {
        $this->dayOne(self::THREE_FIELDS_TEXT);
        $user = $this->graduate();

        $this->postAnswers($user, ['answers' => ['', '   ', null]])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.fields.answers.0', 'At least one answer must be filled in.');

        $this->assertDatabaseCount('diary_entries', 0);
    }

    public function test_a_day_without_fields_is_saved_with_an_empty_answers_list(): void
    {
        $this->dayOne('Just read and reflect today.');
        $user = $this->graduate();

        $this->actingAsApiUser($user)->getJson('/api/v1/diary/days/1')
            ->assertOk()
            ->assertJsonPath('data.blocks', [['type' => 'text', 'text' => 'Just read and reflect today.']]);

        $this->postAnswers($user, ['answers' => []])
            ->assertCreated()
            ->assertJsonPath('data.answers', []);

        $this->assertSame([], DiaryEntry::query()->sole()->answers);

        $this->actingAsApiUser($user)->getJson('/api/v1/diary/days/1')
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.answers', []);
    }

    public function test_a_day_without_fields_rejects_answers(): void
    {
        $this->dayOne('Just read and reflect today.');
        $user = $this->graduate();

        $this->postAnswers($user, ['answers' => ['Unexpected']])
            ->assertStatus(422)
            ->assertJsonPath('error.fields.answers.0', 'The answers field must contain 0 items.');
    }

    public function test_an_answer_over_the_maximum_length_is_rejected(): void
    {
        $this->dayOne(self::THREE_FIELDS_TEXT);
        $user = $this->graduate();
        $max = SaveDiaryAnswerRequest::MAX_ANSWER_LENGTH;

        $this->postAnswers($user, ['answers' => ['ok', str_repeat('я', $max + 1), '']])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.fields', ['answers.1' => ["The answers.1 field must not be greater than {$max} characters."]]);

        $this->postAnswers($user, ['answers' => ['ok', str_repeat('я', $max), '']])
            ->assertCreated();
    }

    public function test_answers_must_be_a_list_of_strings(): void
    {
        $this->dayOne(self::THREE_FIELDS_TEXT);
        $user = $this->graduate();

        $response = $this->postAnswers($user, ['answers' => ['a', ['nested'], 'c']]);
        $response->assertStatus(422);
        $this->assertSame(['answers.1'], array_keys($response->json('error.fields')));

        $this->postAnswers($user, ['answers' => ['first' => 'a', 'second' => 'b', 'third' => 'c']])
            ->assertStatus(422)
            ->assertJson(fn ($json) => $json->has('error.fields.answers')->etc());
    }

    public function test_the_old_single_answer_format_is_rejected(): void
    {
        $this->dayOne(self::THREE_FIELDS_TEXT);
        $user = $this->graduate();

        $this->postAnswers($user, ['answer' => 'Old style'])
            ->assertStatus(422)
            ->assertJsonPath('error.fields.answers.0', 'The answers field must be present.');
    }

    public function test_day_list_exposes_blocks_only_for_unlocked_days(): void
    {
        $this->dayOne(self::THREE_FIELDS_TEXT);
        DiaryDay::factory()->create(['day_number' => 2, 'task_text' => ['ru' => "A\n[[answer]]"]]);
        $user = $this->graduate();

        $days = collect($this->actingAsApiUser($user)->getJson('/api/v1/diary/days')->json('data'))->keyBy('day_number');

        $this->assertCount(7, $days[1]['blocks']);
        $this->assertNull($days[2]['blocks']);
    }
}
