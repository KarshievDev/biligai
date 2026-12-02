<?php

namespace Tests\Unit;

use App\Services\ExamService;
use PHPUnit\Framework\TestCase;

class ExamParseTest extends TestCase
{
    public function test_parses_valid_blocks(): void
    {
        $raw = "1. 2 + 2 nechiga teng?\nA) 3\nB) 4\nC) 5\nJavob: B\n\n2. Poytaxt qaysi?\nA) Toshkent\nB) Samarqand\nJavob: A";
        $p = ExamService::parseBulk($raw);
        $this->assertSame([], $p['errors']);
        $this->assertCount(2, $p['questions']);
        $this->assertSame('2 + 2 nechiga teng?', $p['questions'][0]['text']);
        $this->assertSame(['3', '4', '5'], $p['questions'][0]['options']);
        $this->assertSame(1, $p['questions'][0]['correct']);
        $this->assertSame(0, $p['questions'][1]['correct']);
    }

    public function test_reports_missing_answer_and_bad_index(): void
    {
        $p = ExamService::parseBulk("Savol?\nA) bir\nB) ikki\n\nSavol 2?\nA) x\nB) y\nJavob: D");
        $this->assertCount(0, $p['questions']);
        $this->assertCount(2, $p['errors']);
    }

    public function test_windows_line_endings_and_uzbek_answer_word(): void
    {
        $p = ExamService::parseBulk("1) Savol?\r\nA. bir\r\nB. ikki\r\nJAVOB = b");
        $this->assertSame([], $p['errors']);
        $this->assertSame(1, $p['questions'][0]['correct']);
    }

    public function test_parses_optional_topic_line(): void
    {
        $raw = "1. x² − 9 = 0?\nMavzu: Tenglamalar\nA) ±3\nB) 3\nJavob: A";
        $p = ExamService::parseBulk($raw);
        $this->assertSame([], $p['errors']);
        $this->assertSame('Tenglamalar', $p['questions'][0]['topic']);
    }

    public function test_parses_questions_with_blank_lines_between_parts(): void
    {
        $raw = "1. Kuch birligi?\n\nMavzu: Mexanika\n\nA) Paskal\n\nB) Nyuton\n\nC) Joul\n\nJavob: B\n\n\n2. Tezlik?\n\nMavzu: Kinematika\n\nA) 4 m\n\nB) 100 m\n\nJavob: B";
        $p = ExamService::parseBulk($raw);
        $this->assertSame([], $p['errors']);
        $this->assertCount(2, $p['questions']);
        $this->assertSame('Mexanika', $p['questions'][0]['topic']);
        $this->assertSame(['Paskal', 'Nyuton', 'Joul'], $p['questions'][0]['options']);
        $this->assertSame(1, $p['questions'][0]['correct']);
        $this->assertSame('Kinematika', $p['questions'][1]['topic']);
        $this->assertSame(1, $p['questions'][1]['correct']);
    }

    public function test_demo_bank_is_consistent(): void
    {
        $bank = require __DIR__.'/../../database/seed-data/exam_bank.php';
        $this->assertCount(10, $bank);
        foreach ($bank as $s => $qs) {
            $this->assertCount(15, $qs, "fan $s");
            foreach ($qs as $q) {
                [$text, $opts, $ok] = $q;
                $this->assertNotSame('', $text);
                $this->assertGreaterThanOrEqual(2, count($opts));
                $this->assertLessThan(count($opts), $ok, $text);
                $this->assertNotEmpty($q[3] ?? '', "topic missing: $text");
            }
        }
    }
}
