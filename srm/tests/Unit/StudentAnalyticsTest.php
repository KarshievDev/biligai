<?php

namespace Tests\Unit;

use App\Services\StudentService;
use PHPUnit\Framework\TestCase;

class StudentAnalyticsTest extends TestCase
{
    public function test_mastery_level_thresholds(): void
    {
        $this->assertSame("Ma'lumot yo'q", StudentService::masteryLevel(null)['label']);
        $this->assertSame("A'lo", StudentService::masteryLevel(90.0)['label']);
        $this->assertSame('Yaxshi', StudentService::masteryLevel(75.0)['label']);
        $this->assertSame('Qoniqarli', StudentService::masteryLevel(60.0)['label']);
        $this->assertSame('Kuchaytirish kerak', StudentService::masteryLevel(40.0)['label']);
    }

    public function test_combine_rating_score_handles_partial_and_full_inputs(): void
    {
        $this->assertNull(StudentService::combineRatingScore(null, null));
        $this->assertSame(82.5, StudentService::combineRatingScore(82.5, null));
        $this->assertSame(74.0, StudentService::combineRatingScore(null, 74.0));
        // 0.6 * 80 + 0.4 * 90 = 48 + 36 = 84.0
        $this->assertSame(84.0, StudentService::combineRatingScore(80.0, 90.0));
    }

    public function test_classify_topics_flags_weak_topics_sorted_by_mistakes(): void
    {
        $rows = [
            ['subject' => 'Matematika', 'topic' => 'Tenglamalar', 'is_correct' => 0],
            ['subject' => 'Matematika', 'topic' => 'Tenglamalar', 'is_correct' => 0],
            ['subject' => 'Matematika', 'topic' => 'Tenglamalar', 'is_correct' => 0],
            ['subject' => 'Matematika', 'topic' => 'Tenglamalar', 'is_correct' => 1], // 25% (3 wrong)
            ['subject' => 'Matematika', 'topic' => 'Geometriya', 'is_correct' => 0],
            ['subject' => 'Matematika', 'topic' => 'Geometriya', 'is_correct' => 1],
            ['subject' => 'Matematika', 'topic' => 'Geometriya', 'is_correct' => 1], // 67% (1 wrong)
            ['subject' => 'Fizika', 'topic' => 'Elektr toki', 'is_correct' => 1],
            ['subject' => 'Fizika', 'topic' => 'Elektr toki', 'is_correct' => 1],     // 100% (strong)
        ];

        $res = StudentService::classifyTopics($rows);
        $this->assertCount(2, $res['weak']);
        $this->assertSame('Tenglamalar', $res['weak'][0]->topic);
        $this->assertSame(3, $res['weak'][0]->wrong);
        $this->assertSame(25, $res['weak'][0]->accuracy);
        $this->assertSame('red', $res['weak'][0]->tone);

        $this->assertSame('Geometriya', $res['weak'][1]->topic);
        $this->assertSame('amber', $res['weak'][1]->tone);

        $this->assertCount(1, $res['strong']);
        $this->assertSame('Elektr toki', $res['strong'][0]->topic);
    }
}
