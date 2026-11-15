<?php

declare(strict_types=1);

namespace Tests\Exam;

use App\Libraries\QuestionScoreState;
use PHPUnit\Framework\TestCase;

final class QuestionScoreStateTest extends TestCase
{
    public function testClassifiesMultipleChoiceFromTestLogAnswersAndStandaloneFields(): void
    {
        $pgUnanswered = (object) ['question_type' => 1, 'score' => 0.0];
        $pgCorrect    = (object) ['question_type' => 1, 'score' => 1.0];
        $pgWrong      = (object) ['question_type' => 1, 'score' => 0.0];
        $pgPending    = (object) ['question_type' => 1, 'score' => null];

        $this->assertSame('unanswered', QuestionScoreState::classify($pgUnanswered, [(object) ['is_selected' => 0]]));
        $this->assertSame('correct', QuestionScoreState::classify($pgCorrect, [(object) ['is_selected' => 1]]));
        $this->assertSame('wrong', QuestionScoreState::classify($pgWrong, [(object) ['is_selected' => 1]]));
        $this->assertSame('pending', QuestionScoreState::classify($pgPending, [(object) ['is_selected' => 1]]));

        $pgkEmpty   = (object) ['type' => 2, 'selected_answer_ids' => '[]', 'score' => 0.0];
        $pgkPending = (object) ['type' => 2, 'selected_answer_ids' => '[1,3]', 'score' => null];
        $this->assertSame('unanswered', QuestionScoreState::classify($pgkEmpty));
        $this->assertSame('pending', QuestionScoreState::classify($pgkPending));
    }

    public function testClassifiesEssayMatchingAndTrueFalseWithoutMiscountingPendingAsWrong(): void
    {
        $essayBlank   = (object) ['question_type' => 3, 'answer_text' => "  \n ", 'score' => null];
        $essayPending = (object) ['question_type' => 3, 'answer_text' => 'Karena gaya gesek', 'score' => null];
        $essayZero    = (object) ['question_type' => 3, 'answer_text' => 'Tidak relevan', 'score' => 0.0];
        $essayScored  = (object) ['question_type' => 3, 'answer_text' => 'Gaya gesek sebanding', 'score' => 4.0];

        $this->assertSame('unanswered', QuestionScoreState::classify($essayBlank));
        $this->assertSame('pending', QuestionScoreState::classify($essayPending));
        $this->assertSame('wrong', QuestionScoreState::classify($essayZero));
        $this->assertSame('correct', QuestionScoreState::classify($essayScored));

        // Type 4 Matching & Type 5 True/False store JSON objects in answer_text
        $matchBlank     = (object) ['question_type' => 4, 'answer_text' => '{"Pernyataan A":"","Pernyataan B":"  "}', 'score' => 0.0];
        $matchPending   = (object) ['question_type' => 4, 'answer_text' => '{"Pernyataan A":"Pasangan 1"}', 'score' => null];
        $tfBlank        = (object) ['question_type' => 5, 'answer_text' => '{}', 'score' => 0.0];
        $tfCorrect      = (object) ['question_type' => 5, 'answer_text' => '{"Pernyataan 1":"Benar"}', 'score' => 2.0];

        $this->assertSame('unanswered', QuestionScoreState::classify($matchBlank));
        $this->assertSame('pending', QuestionScoreState::classify($matchPending));
        $this->assertSame('unanswered', QuestionScoreState::classify($tfBlank));
        $this->assertSame('correct', QuestionScoreState::classify($tfCorrect));
    }

    public function testSummarizeUsesGroupedAnswersAndReportsExactTypeLabels(): void
    {
        $logs = [
            (object) ['log_id' => 11, 'question_type' => 1, 'answer_text' => null, 'score' => 1.0],
            (object) ['log_id' => 12, 'question_type' => 1, 'answer_text' => null, 'score' => 0.0],
            (object) ['log_id' => 13, 'question_type' => 3, 'answer_text' => 'Essay answer', 'score' => null],
            (object) ['log_id' => 14, 'question_type' => 4, 'answer_text' => '{"A":""}', 'score' => 0.0],
        ];
        $answersByLogId = [
            11 => [(object) ['is_selected' => 1]],
            12 => [(object) ['is_selected' => 1]],
        ];

        $summary = QuestionScoreState::summarize($logs, $answersByLogId);

        $this->assertSame(4, $summary['total']);
        $this->assertSame(1, $summary['correct']);
        $this->assertSame(1, $summary['wrong']);
        $this->assertSame(1, $summary['pending']);
        $this->assertSame(1, $summary['unanswered']);
        $this->assertTrue($summary['needs_manual_grading']);

        $this->assertSame('Pilihan Ganda', QuestionScoreState::questionTypeLabel(1));
        $this->assertSame('Pilihan Ganda Kompleks', QuestionScoreState::questionTypeLabel(2));
        $this->assertSame('Essay', QuestionScoreState::questionTypeLabel(3));
        $this->assertSame('Menjodohkan', QuestionScoreState::questionTypeLabel(4));
        $this->assertSame('Benar/Salah', QuestionScoreState::questionTypeLabel(5));
    }
}
