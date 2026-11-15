<?php

declare(strict_types=1);

namespace Tests\Exam;

use App\Libraries\ExamVisibility;
use PHPUnit\Framework\TestCase;

final class ExamVisibilityResolveTest extends TestCase
{
    public function testResolveTestFollowsTriStateAndIgnoresLegacyZeroResultsVisible(): void
    {
        $globals = [
            'show_score'   => true,
            'show_correct' => false,
            'allow_review' => true,
        ];

        $testInheritingGlobal = (object) [
            'show_score_after_exam' => null,
            'show_correct_answers'  => null,
            'allow_review'          => null,
            'results_visible'       => 0,
        ];

        $this->assertSame([
            'show_score'   => true,
            'show_correct' => false,
            'allow_review' => true,
        ], ExamVisibility::resolveTest($testInheritingGlobal, $globals));

        $testExplicitOverrides = (object) [
            'show_score_after_exam' => '0',
            'show_correct_answers'  => '1',
            'allow_review'          => '0',
            'results_visible'       => 1,
        ];

        $this->assertSame([
            'show_score'   => false,
            'show_correct' => true,
            'allow_review' => false,
        ], ExamVisibility::resolveTest($testExplicitOverrides, $globals));
    }
}
