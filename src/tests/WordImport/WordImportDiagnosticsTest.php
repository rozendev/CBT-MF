<?php

namespace Tests\WordImport;

use App\Libraries\WordImport\WordImportDiagnostics;
use App\Libraries\WordImport\WordQuestionParser;
use PHPUnit\Framework\TestCase;

class WordImportDiagnosticsTest extends TestCase
{
    private function line(string $text, bool $isListItem = false, int $depth = 0, ?string $format = null): array
    {
        return [
            'kind'         => 'line',
            'text'         => $text,
            'is_list_item' => $isListItem,
            'list_depth'   => $depth,
            'list_format'  => $format,
        ];
    }

    private function mcQuestion(array $overrides = []): array
    {
        return array_merge([
            'question'          => 'Siapa penemu bola lampu?',
            'type'              => 1,
            'options'           => ['A' => 'Einstein', 'B' => 'Edison', 'C' => 'Newton', 'D' => 'Tesla'],
            'correct'           => ['B'],
            'answer_key'        => '',
            'matches'           => null,
            'duplicate_letters' => [],
            'source_paragraph'  => 1,
            'is_delimited'      => false,
            'delimited_lines'   => [],
            'jawaban_count'     => 0,
        ], $overrides);
    }

    public function testEmptyDocumentProducesE003(): void
    {
        $res = (new WordImportDiagnostics())->analyze([]);

        $this->assertCount(1, $res['errors']);
        $this->assertSame('E003', $res['errors'][0]['code']);
        $this->assertStringContainsString('error[E003]', $res['error_messages'][0]);
        $this->assertStringContainsString('help:', $res['error_messages'][0]);
    }

    public function testUnclosedAndOrphanDelimitersProduceE001E002E010(): void
    {
        $p1 = new WordQuestionParser();
        $q1 = $p1->parse([
            $this->line('1. /'),
            $this->line('Soal lupa tutup'),
            $this->line('*A. Ya'),
            $this->line('B. Tidak'),
        ]);
        $r1 = (new WordImportDiagnostics())->analyze($q1, $p1->getDiagnostics());
        $this->assertSame('E001', $r1['errors'][0]['code']);
        $this->assertSame(1, $r1['errors'][0]['paragraph']);

        $p2 = new WordQuestionParser();
        $q2 = $p2->parse([
            $this->line('1. Soal normal'),
            $this->line('\\'),
            $this->line('*A. Ya'),
            $this->line('B. Tidak'),
        ]);
        $r2 = (new WordImportDiagnostics())->analyze($q2, $p2->getDiagnostics());
        $this->assertSame('E002', $r2['errors'][0]['code']);
        $this->assertSame(2, $r2['errors'][0]['paragraph']);

        $p3 = new WordQuestionParser();
        $q3 = $p3->parse([
            $this->line('1. /'),
            $this->line('\\'),
            $this->line('*A. Ya'),
            $this->line('B. Tidak'),
        ]);
        $r3 = (new WordImportDiagnostics())->analyze($q3, $p3->getDiagnostics());
        $this->assertSame('E010', $r3['errors'][0]['code']);
    }

    public function testMultipleChoiceHardErrorsProduceE004E005E006E007(): void
    {
        $diag = new WordImportDiagnostics();

        $r4 = $diag->analyze([$this->mcQuestion(['options' => ['A' => 'Satu'], 'correct' => ['A']])]);
        $this->assertSame('E004', $r4['errors'][0]['code']);

        $r5 = $diag->analyze([$this->mcQuestion(['correct' => []])]);
        $this->assertSame('E005', $r5['errors'][0]['code']);

        $r6 = $diag->analyze([$this->mcQuestion(['duplicate_letters' => ['A']])]);
        $this->assertSame('E006', $r6['errors'][0]['code']);

        $r7 = $diag->analyze([$this->mcQuestion(['options' => ['A' => 'Satu', 'B' => " \u{00A0} "], 'correct' => ['A']])]);
        $this->assertSame('E007', $r7['errors'][0]['code']);
    }

    public function testPairAndTrueFalseHardErrorsProduceE008AndE009(): void
    {
        $diag = new WordImportDiagnostics();

        $rMissing = $diag->analyze([$this->mcQuestion(['type' => 4, 'options' => [], 'correct' => [], 'matches' => []])]);
        $this->assertSame('E008', $rMissing['errors'][0]['code']);

        $rIncomplete = $diag->analyze([$this->mcQuestion([
            'type' => 4, 'options' => [], 'correct' => [],
            'matches' => [['left' => 'Indonesia', 'right' => '']],
        ])]);
        $this->assertSame('E008', $rIncomplete['errors'][0]['code']);

        $rDelimiter = $diag->analyze([$this->mcQuestion([
            'type' => 4, 'options' => [], 'correct' => [],
            'matches' => [['left' => 'A|::|B', 'right' => 'C']],
        ])]);
        $this->assertSame('E008', $rDelimiter['errors'][0]['code']);

        $rBadTf = $diag->analyze([$this->mcQuestion([
            'type' => 5, 'options' => [], 'correct' => [],
            'matches' => [['left' => 'Bumi datar', 'right' => 'Salahh']],
        ])]);
        $this->assertSame('E009', $rBadTf['errors'][0]['code']);
    }

    public function testW001DetectsOptionsAccidentallyWrappedInsideDelimiter(): void
    {
        $p = new WordQuestionParser();
        $qs = $p->parse([
            $this->line('1. /'),
            $this->line('Ibukota Indonesia adalah?'),
            $this->line('A. Bandung'),
            $this->line('*B. Jakarta'),
            $this->line('C. Surabaya'),
            $this->line('\\'),
        ]);
        $res = (new WordImportDiagnostics())->analyze($qs, $p->getDiagnostics());

        $this->assertSame([], $res['errors']);
        $this->assertCount(1, $res['anomalies']);
        $this->assertSame('W001', $res['anomalies'][0]['code']);
        $this->assertStringContainsString('sebelum opsi A', $res['anomalies'][0]['help']);
    }

    public function testW001DoesNotFalsePositiveOnSingleLetterNameInsideDelimiter(): void
    {
        $p = new WordQuestionParser();
        $qs = $p->parse([
            $this->line('1. /'),
            $this->line('A. Yani adalah pahlawan revolusi.'),
            $this->line('Beliau gugur pada tahun 1965.'),
            $this->line('\\'),
            $this->line('*A. Benar'),
            $this->line('B. Salah'),
        ]);
        $res = (new WordImportDiagnostics())->analyze($qs, $p->getDiagnostics());

        $this->assertSame([], $res['errors']);
        $this->assertSame([], $res['anomalies']);
    }

    public function testW002DetectsLastOptionSwallowingNextQuestion(): void
    {
        $longText = 'Pilihan D. ' . str_repeat('Ini sebenarnya soal berikutnya yang tidak sengaja masuk ke opsi terakhir karena lupa menaruh nomor soal baru. ', 2) . 'Apakah kesimpulannya?';
        $res = (new WordImportDiagnostics())->analyze([
            $this->mcQuestion([
                'options' => [
                    'A' => 'Satu',
                    'B' => 'Dua',
                    'C' => 'Tiga',
                    'D' => $longText,
                ],
                'correct' => ['A'],
            ]),
        ]);

        $this->assertSame([], $res['errors']);
        $this->assertCount(1, $res['anomalies']);
        $this->assertSame('W002', $res['anomalies'][0]['code']);
    }

    public function testW002DoesNotFalsePositiveOnUniformlyLongOptions(): void
    {
        $long = str_repeat('Penjelasan lengkap tentang siklus air di permukaan bumi dan penguapan. ', 4);
        $res = (new WordImportDiagnostics())->analyze([
            $this->mcQuestion([
                'options' => [
                    'A' => $long,
                    'B' => $long,
                    'C' => $long,
                    'D' => $long . '?',
                ],
                'correct' => ['A'],
            ]),
        ]);

        $this->assertSame([], $res['anomalies']);
    }

    public function testW003DetectsDuplicateJawabanLines(): void
    {
        $p = new WordQuestionParser();
        $qs = $p->parse([
            $this->line('1. Soal esai pertama'),
            $this->line('Jawaban: Alpha'),
            $this->line('Jawaban: Beta'),
        ]);
        $res = (new WordImportDiagnostics())->analyze($qs, $p->getDiagnostics());

        $this->assertCount(1, $res['anomalies']);
        $this->assertSame('W003', $res['anomalies'][0]['code']);
    }

    public function testW004DetectsOptionCountOutlierWithHighThreshold(): void
    {
        $questions = [
            $this->mcQuestion(['question' => 'Q1']),
            $this->mcQuestion(['question' => 'Q2']),
            $this->mcQuestion(['question' => 'Q3']),
            $this->mcQuestion(['question' => 'Q4']),
            $this->mcQuestion(['question' => 'Q5', 'options' => ['A' => 'Ya', 'B' => 'Tidak'], 'correct' => ['A']]),
        ];

        $res = (new WordImportDiagnostics())->analyze($questions);
        $this->assertCount(1, $res['anomalies']);
        $this->assertSame('W004', $res['anomalies'][0]['code']);
    }

    public function testW005IgnoresShortTitleButFlagsLongOrphanLeadingText(): void
    {
        $diag = new WordImportDiagnostics();

        $short = $diag->analyze(
            [$this->mcQuestion()],
            [],
            [['paragraph' => 1, 'text' => 'UJIAN TENGAH SEMESTER GANJIL']]
        );
        $this->assertSame([], $short['anomalies']);

        $long = $diag->analyze(
            [$this->mcQuestion()],
            [],
            [['paragraph' => 1, 'text' => str_repeat('Paragraf wacana panjang sebelum soal pertama yang lupa diberi nomor soal. ', 3)]]
        );
        $this->assertCount(1, $long['anomalies']);
        $this->assertSame('W005', $long['anomalies'][0]['code']);
    }
}
