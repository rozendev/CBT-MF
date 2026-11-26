<?php

declare(strict_types=1);

namespace Tests\Resilience;

use App\Libraries\TmfImport\TmfArchiveParser;
use App\Libraries\TmfImport\TmfHtmlSanitizer;
use App\Libraries\TmfImport\TmfQuestionMapper;
use CodeIgniter\Test\CIUnitTestCase;

final class TmfMigrationUnitTest extends CIUnitTestCase
{
    public function testSanitizerDecodesEntitiesExtractsMarkersAndStripsXss(): void
    {
        $raw = '&lt;p&gt;[[TMF_CHECKBOX]][[DIFFICULTY=4]][[QTIMER=45]][[AUTONEXT]][[MAX_SEL=2]]'
            . 'Pilih &lt;b onclick=&quot;evil()&quot;&gt;semua&lt;/b&gt; bilangan prima!&lt;/p&gt;'
            . '&lt;script&gt;alert(1)&lt;/script&gt;'
            . '&lt;a href=&quot;javascript:alert(2)&quot;&gt;klik&lt;/a&gt;'
            . '&lt;img src=&quot;../../cache/images/diagram.png&quot; onerror=&quot;alert(3)&quot;&gt;';

        $res = TmfHtmlSanitizer::cleanQuestionStem($raw);

        $this->assertTrue($res['has_tmf_checkbox']);
        $this->assertSame(4, $res['difficulty']);
        $this->assertSame(45, $res['timer']);
        $this->assertTrue($res['auto_next']);
        $this->assertStringNotContainsString('<script', $res['html']);
        $this->assertStringNotContainsString('onclick', $res['html']);
        $this->assertStringNotContainsString('onerror', $res['html']);
        $this->assertStringNotContainsString('javascript:', $res['html']);
        $this->assertStringContainsString('[Gambar TMF: diagram.png]', $res['html']);
        $this->assertNotEmpty($res['warnings']);
    }

    public function testSanitizerUnescapesTripleEncodedQuotesWithoutBreakingMathInequalities(): void
    {
        $rawDialog = 'Perhatikan dialog berikut!&lt;br /&gt;'
            . 'Siswa: &amp;amp;quot;Pak, mengapa kami harus mengisi formulir yang sama tiga kali?&amp;amp;quot;&lt;br /&gt;'
            . '&amp;amp;#39;kutipan tunggal&amp;amp;#39; &amp;amp;amp; &lt;span style=&quot;background-color:transparent;color:#000000;&quot;&gt;x+5y&amp;lt;15&lt;/span&gt;';

        $res = TmfHtmlSanitizer::cleanQuestionStem($rawDialog);

        $this->assertStringNotContainsString('&amp;quot;', $res['html']);
        $this->assertStringNotContainsString('&quot;', $res['html']);
        $this->assertStringNotContainsString('&#39;', $res['html']);
        $this->assertStringNotContainsString('&amp;amp;', $res['html']);
        $this->assertStringContainsString('Siswa: "Pak, mengapa kami harus mengisi formulir yang sama tiga kali?"', $res['html']);
        $this->assertStringContainsString("'kutipan tunggal' &amp; <span>x+5y&lt;15</span>", $res['html']);
    }

    public function testMapperCoversAllFiveCbtMfQuestionTypes(): void
    {
        // 1. MCSA -> Type 1
        $q1 = TmfQuestionMapper::map([
            'type'        => 1,
            'description' => 'Ibu kota Indonesia adalah...',
            'answers'     => [
                ['description' => 'Jakarta', 'is_right' => true, 'enabled' => true, 'position' => 1],
                ['description' => 'Bandung', 'is_right' => false, 'enabled' => true, 'position' => 2],
            ],
        ]);
        $this->assertTrue($q1['ok']);
        $this->assertSame(1, $q1['question']['type']);
        $this->assertCount(2, $q1['question']['answers']);

        // 2. MCMA with [[TMF_CHECKBOX]] -> Type 2
        $q2 = TmfQuestionMapper::map([
            'type'        => 2,
            'description' => '[[TMF_CHECKBOX]]Manakah planet dalam?',
            'answers'     => [
                ['description' => 'Merkurius', 'is_right' => true, 'enabled' => true, 'position' => 1],
                ['description' => 'Venus', 'is_right' => true, 'enabled' => true, 'position' => 2],
                ['description' => 'Jupiter', 'is_right' => false, 'enabled' => true, 'position' => 3],
            ],
        ], 'type5');
        $this->assertTrue($q2['ok']);
        $this->assertSame(2, $q2['question']['type']);

        // 3. MCMA with [[MCMA_HEADER:=...]] -> Type 5 (Benar / Salah)
        $q5 = TmfQuestionMapper::map([
            'type'        => 2,
            'description' => '[[MCMA_HEADER:=Pernyataan|Benar|Salah]]Tentukan kebenaran pernyataan berikut:',
            'answers'     => [
                ['description' => 'Air mendidih pada 100 C', 'is_right' => true, 'enabled' => true, 'position' => 1],
                ['description' => 'Bumi berbentuk kubus', 'is_right' => false, 'enabled' => true, 'position' => 2],
            ],
        ], 'type2');
        $this->assertTrue($q5['ok']);
        $this->assertSame(5, $q5['question']['type']);
        $this->assertSame('Air mendidih pada 100 C|::|Benar', $q5['question']['answers'][0]['description']);
        $this->assertSame('Bumi berbentuk kubus|::|Salah', $q5['question']['answers'][1]['description']);

        // 4. Text Essay (manual) vs Short Answer (exact) -> Type 3
        $q3Manual = TmfQuestionMapper::map([
            'type'        => 3,
            'description' => '[[QTYPE=ESSAY]]Jelaskan proses fotosintesis!',
            'answers'     => [['description' => 'catatan guru', 'is_right' => true, 'enabled' => true, 'position' => 1]],
        ]);
        $this->assertTrue($q3Manual['ok']);
        $this->assertSame(3, $q3Manual['question']['type']);
        $this->assertSame('manual', $q3Manual['question']['answer_mode']);
        $this->assertSame([], $q3Manual['question']['answers']);

        $q3Exact = TmfQuestionMapper::map([
            'type'        => 3,
            'description' => '2 + 2 = ...',
            'answers'     => [['description' => '4[[PERC=100]]', 'is_right' => true, 'enabled' => true, 'position' => 1]],
        ]);
        $this->assertTrue($q3Exact['ok']);
        $this->assertSame(3, $q3Exact['question']['type']);
        $this->assertSame('exact', $q3Exact['question']['answer_mode']);
        $this->assertSame('4', $q3Exact['question']['answers'][0]['description']);

        // 5. Matching via <div id="tmfmatchsub"> -> Type 4
        $q4Match = TmfQuestionMapper::map([
            'type'        => 4,
            'description' => 'Pasangkan tokoh dengan penemuannya!<div id="tmfmatchsub"><ol><li>Bola Lampu</li><li>Telepon</li></ol></div>',
            'answers'     => [
                ['description' => 'Alexander Graham Bell', 'is_right' => false, 'enabled' => true, 'position' => 2],
                ['description' => 'Thomas Alva Edison', 'is_right' => false, 'enabled' => true, 'position' => 1],
            ],
        ]);
        $this->assertTrue($q4Match['ok']);
        $this->assertSame(4, $q4Match['question']['type']);
        $this->assertStringNotContainsString('tmfmatchsub', $q4Match['question']['description']);
        $this->assertSame('Alexander Graham Bell|::|Telepon', $q4Match['question']['answers'][0]['description']);
        $this->assertSame('Thomas Alva Edison|::|Bola Lampu', $q4Match['question']['answers'][1]['description']);
    }

    public function testFingerprintMatchesBeforeAndAfterBase64ImageExtraction(): void
    {
        $rawPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
        $b64Uri = 'data:image/png;base64,' . base64_encode((string) $rawPng);
        $fileUri = '/uploads/questions/q_' . hash('sha256', (string) $rawPng) . '.png';

        $before = [
            'type'        => 1,
            'answer_mode' => 'exact',
            'description' => '<p>Perhatikan gambar <img src="' . $b64Uri . '"></p>',
            'answers'     => [['description' => 'Opsi A', 'is_correct' => 1]],
        ];
        $after = [
            'type'        => 1,
            'answer_mode' => 'exact',
            'description' => '<p>Perhatikan gambar <img src="' . $fileUri . '"></p>',
            'answers'     => [['description' => 'Opsi A', 'is_correct' => 1]],
        ];

        $this->assertSame(TmfQuestionMapper::fingerprint($before), TmfQuestionMapper::fingerprint($after));
    }

    public function testArchiveParserRejectsXxeAndTokenizesSqlReadOnly(): void
    {
        $parser = new TmfArchiveParser();

        $xxeTmp = tempnam(sys_get_temp_dir(), 'tmf_xxe_');
        file_put_contents($xxeTmp, "<?xml version=\"1.0\"?>\n<!DOCTYPE foo [<!ENTITY xxe SYSTEM \"file:///etc/passwd\">]>\n<tcexamquestions><body></body></tcexamquestions>");
        try {
            $this->expectException(\RuntimeException::class);
            $parser->parseFile($xxeTmp, 'xml');
        } finally {
            @unlink($xxeTmp);
        }
    }

    public function testArchiveParserSqlExtractsQuestionsAndFiltersStudents(): void
    {
        $bcrypt = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        $sql = <<<SQL
-- TMF Dump
CREATE TABLE `tce_modules` (
  `module_id` bigint(20) NOT NULL,
  `module_name` varchar(255) NOT NULL,
  `module_enabled` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;
INSERT INTO `tce_modules` VALUES (10, 'Matematika Dasar', 1);
INSERT INTO `tce_subjects` (`subject_id`, `subject_module_id`, `subject_name`, `subject_description`, `subject_enabled`) VALUES
(20, 10, 'Aljabar ''Linear''', 'Bab 1\\nDasar', 1);
INSERT INTO `tce_questions` (`question_id`, `question_subject_id`, `question_description`, `question_explanation`, `question_type`, `question_difficulty`, `question_enabled`, `question_position`, `question_timer`, `question_auto_next`) VALUES
(300, 20, 'Hasil dari 3x = 12 adalah...', 'x = 4', 1, 2, 1, 1, 0, 0);
INSERT INTO `tce_answers` (`answer_id`, `answer_question_id`, `answer_description`, `answer_explanation`, `answer_isright`, `answer_enabled`, `answer_position`) VALUES
(1, 300, '4', '', 1, 1, 1),
(2, 300, '5', '', 0, 1, 2);
INSERT INTO `tce_user_groups` (`group_id`, `group_name`) VALUES (7, 'XII-IPA-1');
INSERT INTO `tce_users` (`user_id`, `user_name`, `user_password`, `user_email`, `user_firstname`, `user_lastname`, `user_regnumber`, `user_ssn`, `user_level`) VALUES
(1, 'anonymous', 'x', NULL, 'Anon', '', NULL, NULL, 0),
(2, 'admin', '{$bcrypt}', 'admin@school.id', 'Super', 'Admin', NULL, 'c2VjcmV0', 10),
(3, 'siswa001', '{$bcrypt}', 'siswa1@school.id', 'Budi', 'Santoso', 'NIS001', 'c2VjcmV0', 1);
INSERT INTO `tce_usrgroups` (`usrgrp_user_id`, `usrgrp_group_id`) VALUES (3, 7);
SQL;

        $sqlTmp = tempnam(sys_get_temp_dir(), 'tmf_sql_');
        file_put_contents($sqlTmp, $sql);
        try {
            $parsed = (new TmfArchiveParser())->parseFile($sqlTmp, 'sql');
            $this->assertSame('sql', $parsed['format']);
            $this->assertCount(1, $parsed['modules']);
            $this->assertSame("Aljabar 'Linear'", $parsed['modules'][0]['subjects'][0]['name']);
            $this->assertCount(1, $parsed['modules'][0]['subjects'][0]['questions']);

            // Only siswa001 (level=1) must be extracted; admin (level=10) & anonymous & user_ssn excluded
            $this->assertCount(1, $parsed['students']);
            $this->assertSame('siswa001', $parsed['students'][0]['username']);
            $this->assertSame($bcrypt, $parsed['students'][0]['password_hash']);
            $this->assertSame(['XII-IPA-1'], $parsed['students'][0]['groups']);
            $this->assertArrayNotHasKey('user_ssn', $parsed['students'][0]);
        } finally {
            @unlink($sqlTmp);
        }
    }

    public function testJsonSingleScalarGroupTeachersAndCardPasswordAndCrossModeDedup(): void
    {
        $jsonPayload = json_encode([
            'body' => [
                'user' => [
                    [
                        '@attributes' => ['id' => '6'],
                        'name'        => '199611272025211015',
                        'password'    => new \stdClass(),
                        'firstname'   => 'ABDI ESAWAN, S.Pd.',
                        'ssn'         => 'MTk5NjExMjcyMDI1MjExMDE1',
                        'level'       => '7',
                        'group'       => 'MBMP BK"',
                    ],
                    [
                        '@attributes' => ['id' => '469'],
                        'name'        => 'SAS202612430',
                        'password'    => new \stdClass(),
                        'firstname'   => 'ABDILLAH AL ASADHI',
                        'ssn'         => 'TUxQNjMz', // MLP633
                        'level'       => '1',
                        'group'       => 'KELAS  XII TKR',
                    ],
                    [
                        '@attributes' => ['id' => '31'],
                        'name'        => 'livescore',
                        'level'       => '1',
                        'group'       => ['@attributes' => ['id' => '18']],
                    ],
                    [
                        '@attributes' => ['id' => '39'],
                        'name'        => 'operator@school.id',
                        'level'       => '10',
                        'group'       => 'default',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $tmp = tempnam(sys_get_temp_dir(), 'tmf_usr_');
        file_put_contents($tmp, $jsonPayload);
        try {
            $parsed = (new TmfArchiveParser())->parseFile($tmp, 'json');
            $this->assertSame(4, $parsed['users_total_raw']);
            $this->assertSame(2, $parsed['users_skipped_system']); // livescore + level 10
            $this->assertCount(1, $parsed['students']);
            $this->assertCount(1, $parsed['teachers']);
            $this->assertSame(['KELAS XII TKR'], $parsed['students'][0]['groups']);
            $this->assertSame(['KELAS XII TKR'], $parsed['groups']);
            $this->assertSame('MLP633', $parsed['students'][0]['tmf_card_password']);
        } finally {
            @unlink($tmp);
        }

        // Cross-mode deduplication signature matches between Type 2 and Type 5 for same untagged MCMA
        $rawMcma = [
            'type'        => 2,
            'description' => 'Perhatikan pernyataan berikut:',
            'answers'     => [
                ['description' => 'Pernyataan A', 'is_right' => true, 'enabled' => true, 'position' => 1],
                ['description' => 'Pernyataan B', 'is_right' => false, 'enabled' => true, 'position' => 2],
            ],
        ];
        $asType2 = TmfQuestionMapper::map($rawMcma, 'type2')['question'];
        $asType5 = TmfQuestionMapper::map($rawMcma, 'type5')['question'];
        $this->assertSame(2, $asType2['type']);
        $this->assertSame(5, $asType5['type']);
        $this->assertSame(TmfQuestionMapper::contentSignature($asType2), TmfQuestionMapper::contentSignature($asType5));
    }
}
