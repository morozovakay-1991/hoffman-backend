<?php

namespace Tests\Feature\Diary;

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
