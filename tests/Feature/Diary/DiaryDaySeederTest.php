<?php

namespace Tests\Feature\Diary;

use App\Domain\Diary\Support\DiaryTaskText;
use App\Models\DiaryDay;
use Database\Seeders\DiaryDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiaryDaySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_contains_exactly_days_1_to_50_with_non_empty_texts(): void
    {
        $texts = DiaryDaySeeder::loadTexts();

        $this->assertCount(50, $texts);

        $numbers = array_column($texts, 'day_number');
        sort($numbers);
        $this->assertSame(range(1, 50), $numbers);

        foreach ($texts as $day) {
            $this->assertIsString($day['title']);
            $this->assertIsString($day['task_text']);
            $this->assertNotSame('', trim($day['title']), "Day {$day['day_number']} has an empty title");
            $this->assertNotSame('', trim($day['task_text']), "Day {$day['day_number']} has an empty task_text");
        }
    }

    /**
     * Number of [[answer]] markers per day, checked against the source
     * texts by hand. Days not listed have no answer fields.
     */
    private const EXPECTED_ANSWER_FIELDS = [
        1 => 1, 2 => 5, 3 => 3, 4 => 3, 5 => 1, 7 => 10, 8 => 3, 10 => 3,
        11 => 4, 13 => 2, 15 => 2, 16 => 7, 18 => 3, 19 => 2, 20 => 3, 22 => 2,
        24 => 3, 25 => 1, 26 => 2, 27 => 2, 29 => 2, 33 => 4, 34 => 2, 36 => 5,
        37 => 3, 38 => 2, 39 => 1, 40 => 3, 41 => 1, 46 => 1, 47 => 4, 50 => 5,
    ];

    public function test_each_day_has_the_expected_number_of_answer_markers(): void
    {
        $actual = [];
        foreach (DiaryDaySeeder::loadTexts() as $day) {
            $count = DiaryTaskText::answerFieldCount($day['task_text']);
            if ($count > 0) {
                $actual[$day['day_number']] = $count;
            }
        }
        ksort($actual);

        $this->assertSame(self::EXPECTED_ANSWER_FIELDS, $actual);
        $this->assertSame(95, array_sum($actual));
        $this->assertCount(32, $actual);
    }

    public function test_no_dotted_placeholder_lines_are_left_in_the_texts(): void
    {
        foreach (DiaryDaySeeder::loadTexts() as $day) {
            foreach (explode("\n", $day['task_text']) as $line) {
                $this->assertDoesNotMatchRegularExpression(
                    '/^\s*[.…_\-]{5,}\s*$/u',
                    $line,
                    "Day {$day['day_number']} still has a placeholder line instead of [[answer]]",
                );
            }
        }
    }

    public function test_seeder_fills_days_1_to_50_from_json_and_keeps_placeholders_for_the_rest(): void
    {
        $this->seed(DiaryDaySeeder::class);

        $this->assertSame(100, DiaryDay::query()->count());

        $texts = collect(DiaryDaySeeder::loadTexts())->keyBy('day_number');

        for ($dayNumber = 1; $dayNumber <= 50; $dayNumber++) {
            $day = DiaryDay::query()->where('day_number', $dayNumber)->firstOrFail();

            $this->assertNotSame(DiaryDaySeeder::placeholder($dayNumber), $day->getTranslation('title', 'ru'));
            $this->assertNotSame(DiaryDaySeeder::placeholder($dayNumber), $day->getTranslation('task_text', 'ru'));
            $this->assertSame($texts[$dayNumber]['title'], $day->getTranslation('title', 'ru'));
            $this->assertSame($texts[$dayNumber]['task_text'], $day->getTranslation('task_text', 'ru'));
        }

        foreach ([51, 100] as $dayNumber) {
            $day = DiaryDay::query()->where('day_number', $dayNumber)->firstOrFail();

            $this->assertSame("День {$dayNumber}: заголовок-заглушка", $day->getTranslation('title', 'ru'));
            $this->assertSame("День {$dayNumber}: заголовок-заглушка", $day->getTranslation('task_text', 'ru'));
        }
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(DiaryDaySeeder::class);
        $this->seed(DiaryDaySeeder::class);

        $this->assertSame(100, DiaryDay::query()->count());
    }
}
