<?php

namespace Tests\Unit\Diary;

use App\Domain\Diary\Support\DiaryTaskText;
use PHPUnit\Framework\TestCase;

class DiaryTaskTextTest extends TestCase
{
    public function test_text_before_between_and_after_markers_becomes_ordered_blocks(): void
    {
        $text = "Intro paragraph.\nSecond line.\n[[answer]]\n\nMiddle paragraph:\n[[answer]]\nClosing words.";

        $this->assertSame([
            ['type' => 'text', 'text' => "Intro paragraph.\nSecond line."],
            ['type' => 'answer', 'field' => 1],
            ['type' => 'text', 'text' => 'Middle paragraph:'],
            ['type' => 'answer', 'field' => 2],
            ['type' => 'text', 'text' => 'Closing words.'],
        ], DiaryTaskText::blocks($text));
        $this->assertSame(2, DiaryTaskText::answerFieldCount($text));
    }

    public function test_a_day_without_markers_is_a_single_text_block_with_no_fields(): void
    {
        $text = "Just read this.\n\nAnd reflect.";

        $this->assertSame([
            ['type' => 'text', 'text' => $text],
        ], DiaryTaskText::blocks($text));
        $this->assertSame(0, DiaryTaskText::answerFieldCount($text));
    }

    public function test_markers_at_the_edges_and_adjacent_markers_produce_no_blank_text_blocks(): void
    {
        $text = "[[answer]]\n[[answer]]\nText\n[[answer]]";

        $this->assertSame([
            ['type' => 'answer', 'field' => 1],
            ['type' => 'answer', 'field' => 2],
            ['type' => 'text', 'text' => 'Text'],
            ['type' => 'answer', 'field' => 3],
        ], DiaryTaskText::blocks($text));
        $this->assertSame(3, DiaryTaskText::answerFieldCount($text));
    }

    public function test_indentation_inside_text_blocks_is_preserved(): void
    {
        $text = "Question:\n   *   \n[[answer]]\n   *   \nNext";

        $this->assertSame([
            ['type' => 'text', 'text' => "Question:\n   *   "],
            ['type' => 'answer', 'field' => 1],
            ['type' => 'text', 'text' => "   *   \nNext"],
        ], DiaryTaskText::blocks($text));
    }

    public function test_empty_text_has_no_blocks(): void
    {
        $this->assertSame([], DiaryTaskText::blocks(''));
    }
}
