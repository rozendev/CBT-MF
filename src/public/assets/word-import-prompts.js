/* Optimized AI Prompt Builders for CBT-MF Word (.docx) Question Import.
 * Tailored per model family: Claude (XML spec), ChatGPT (Markdown + python-docx),
 * Gemini (direct command-oriented + end-anchored task), Universal (plain Markdown).
 *
 * Digital-CBT-first design: enforces standalone shuffled items (never paper-exam
 * layout), mandatory uniform `N. / ... \` stem delimiters for AI discipline,
 * zero floating passages/section headers/explanations, and strict parser compliance.
 */
(function (root) {
    'use strict';

    const DEFAULTS = {
        count: '20',
        level: 'auto',
        difficulty: 'mixed',
        composition: {
            pg: 0,
            pg_kompleks: 0,
            esai: 0,
            menjodohkan: 0,
            benar_salah: 0,
        },
        custom_notes: '',
    };

    function parseNonNegInt(val) {
        const n = parseInt(String(val ?? '0'), 10);
        return Number.isFinite(n) && n > 0 ? Math.min(n, 200) : 0;
    }

    function summarizeComposition(comp) {
        const c = comp || {};
        const counts = {
            pg:          parseNonNegInt(c.pg),
            pg_kompleks: parseNonNegInt(c.pg_kompleks),
            esai:        parseNonNegInt(c.esai),
            menjodohkan: parseNonNegInt(c.menjodohkan),
            benar_salah: parseNonNegInt(c.benar_salah),
        };
        const total = counts.pg + counts.pg_kompleks + counts.esai + counts.menjodohkan + counts.benar_salah;
        if (total <= 0) {
            return { active: false, total: 0, lines: [], excluded: [] };
        }

        const defs = [
            ['pg',          'Single Multiple Choice (PG Tunggal: 4 options A-D, exactly 1 "*" correct answer)'],
            ['pg_kompleks', 'Complex Multiple Choice (PG Kompleks: options A-D/E, 2 or more "*" correct answers)'],
            ['esai',        'Essay / Uraian (no options A-D; use "Tipe: Esai" for manual grading or "Jawaban: <key>" for short answer)'],
            ['menjodohkan', 'Matching ("Tipe: Menjodohkan" + real 2-column Word table)'],
            ['benar_salah', 'True/False ("Tipe: Benar/Salah" + real 2-column Word table with strictly "Benar" or "Salah" in column 2)'],
        ];
        const lines = [];
        const excluded = [];
        for (const [key, label] of defs) {
            if (counts[key] > 0) {
                lines.push(`- EXACTLY ${counts[key]} ${label}`);
            } else {
                excluded.push(label.split(' (')[0]);
            }
        }
        return { active: true, total, lines, excluded };
    }

    function validateComposition(comp, targetCount) {
        const summary = summarizeComposition(comp);
        if (!summary.active) {
            return { valid: true, state: 'auto', total: 0, max: null, excess: 0, message: '' };
        }
        if (!targetCount || targetCount === 'auto') {
            return { valid: true, state: 'valid', total: summary.total, max: null, excess: 0, message: '' };
        }
        const max = parseNonNegInt(targetCount);
        if (max > 0 && summary.total > max) {
            const excess = summary.total - max;
            return {
                valid: false,
                state: 'exceeds_target_count',
                total: summary.total,
                max: max,
                excess: excess,
                message: `Total komposisi Advance (${summary.total} soal) melebihi batas Jumlah Soal yang ditetapkan (${max} soal). Kurangi ${excess} soal atau naikkan Jumlah Soal.`,
            };
        }
        return { valid: true, state: 'valid', total: summary.total, max: max > 0 ? max : null, excess: 0, message: '' };
    }

    function describeCount(count, compSummary) {
        if (compSummary && compSummary.active) {
            return `EXACTLY ${compSummary.total} questions matching the mandatory teacher-specified type breakdown below (do NOT add, remove, or substitute question types)`;
        }
        if (!count || count === 'auto') {
            return 'an appropriate number of questions that thoroughly covers the attached material (typically 15-25 questions unless the attachment specifies an exact count)';
        }
        return `exactly ${count} questions (unless the attached material explicitly specifies a different number)`;
    }

    function buildTypePolicyBody(compSummary) {
        if (compSummary && compSummary.active) {
            const excludeLine = compSummary.excluded.length > 0
                ? `\n- Do NOT generate any of these unrequested types: ${compSummary.excluded.join(', ')}.`
                : '';
            return `STRICT TEACHER-SPECIFIED COMPOSITION (MANDATORY — DO NOT USE LLM JUDGMENT OR DEVIATE):
Generate EXACTLY ${compSummary.total} questions in total with this exact breakdown:
${compSummary.lines.join('\n')}${excludeLine}`;
        }
        return `Inspect the attached material and adapt question types intelligently:
- If the attachment contains or requests Essay / Uraian items -> include Essay questions.
- If the attachment contains or requests Complex Multiple Choice (PG Kompleks) or concepts with multiple valid answers -> include Complex Multiple Choice (mark 2+ correct options with "*").
- If the attachment contains matching pairs, classifications, or true/false statements -> use "Tipe: Menjodohkan" or "Tipe: Benar/Salah" with a real 2-column Word table.
- Otherwise, use Single Multiple Choice (4 options A-D, exactly 1 correct option marked with "*") as the primary format, complemented by other types where pedagogically appropriate.`;
    }

    function describeLevel(level) {
        switch (level) {
            case 'sd':  return 'Elementary School (SD/MI, ages 7-12) — age-appropriate vocabulary, concrete scenarios, clear stems';
            case 'smp': return 'Junior High School (SMP/MTs, ages 13-15) — structured reasoning, conceptual understanding, moderate complexity';
            case 'sma': return 'Senior High School (SMA/MA, ages 16-18) — rigorous academic depth, multi-step analysis, critical evaluation';
            default:    return 'Automatically inferred from the attached material (match the cognitive level, tone, and curriculum standard of the source)';
        }
    }

    function describeDifficulty(diff) {
        switch (diff) {
            case 'hots':
                return 'HOTS-focused (approx. 20% C2 comprehension, 40% C3 application, 40% C4-C5 analysis/evaluation with short case stems or multi-statement prompts)';
            case 'basic':
                return 'Foundational to Intermediate (approx. 50% C1-C2 recall/comprehension, 40% C3 application, 10% C4 analysis)';
            default:
                return 'Balanced LOTS-to-HOTS distribution (approx. 30% C2 comprehension, 40% C3 application, 30% C4-C5 analysis/evaluation)';
        }
    }

    function buildClaudePrompt(opts) {
        const compSummary = summarizeComposition(opts.composition);
        const countDesc   = describeCount(opts.count, compSummary);
        const levelDesc   = describeLevel(opts.level);
        const diffDesc    = describeDifficulty(opts.difficulty);
        const typePolicy  = buildTypePolicyBody(compSummary);
        const customNotes = String(opts.custom_notes || '').trim();
        const customBlock = customNotes
            ? `\n\n<teacher_custom_instructions>\nFollow these specific teacher requirements strictly (without violating <strict_cbt_format>):\n${customNotes}\n</teacher_custom_instructions>`
            : '';

        return `<role>
You are an expert educational assessment designer and curriculum psychometrician. Your job is to transform the user's attached study material or draft questions into a rigorous, creative, ready-to-upload Microsoft Word (.docx) exam file for a Digital Computer-Based Test (CBT-MF) platform.
</role>

<digital_cbt_context>
CRITICAL: This is a DIGITAL CBT ITEM BANK, NOT a printed paper exam sheet.
- Every question will be displayed ONE question per screen and SHUFFLED in random order.
- 100% SELF-CONTAINED RULE: Never write a floating shared passage between questions (e.g., "Read the text below for questions 5-7" / "Bacalah teks berikut untuk soal nomor 5-7"). If multiple questions use the same reading passage or data table, embed that passage or excerpt INSIDE EACH question's "/ ... \\" stem block. Never reference other question numbers.
- ZERO PAPER LAYOUT ARTIFACTS: Never include exam headers (Title, Name, Class, Instructions), section headings ("PART A", "BAGIAN B: ESAI"), divider lines ("---"), "Pembahasan:" / explanations, or a separate Answer Key section at the end. Any stray text after the last option leaks into that option!
- Target question count: ${countDesc}.
- Target student level: ${levelDesc}.
- Cognitive difficulty profile: ${diffDesc}.
</digital_cbt_context>

<language_policy>
- Detect the primary language of the attached material automatically.
- If the attachment is in Indonesian, write ALL questions, passages, options, and answers in natural, standard Indonesian (EYD/KBBI).
- If the attachment is in English, write ALL questions, passages, options, and answers in clear, natural English.
- If the attachment is in Arabic or bilingual, preserve the source language faithfully.
- IMPORTANT: Regardless of the question language, keep these exact parser keywords verbatim in Indonesian whenever used: "Jawaban:", "Tipe: Menjodohkan", "Tipe: Benar/Salah", "Tipe: Esai", and table right-column values "Benar" / "Salah".
</language_policy>

<pedagogical_standards>
1. Strict Source Grounding: Derive every factual claim, concept, and answer strictly from the attached material. Never invent unsupported facts.
2. Authentic Testing (Anti-Trivial): Do NOT copy sentences verbatim into trivial recall blanks. Craft original, creative scenarios, mini case studies, comparisons, and reasoning prompts that genuinely test student understanding.
3. Quality Distractors: For multiple choice, write plausible, homogeneous distractors of similar grammatical structure and length. Avoid giveaway cues, "all of the above", or overlapping options.
</pedagogical_standards>

<question_type_policy>
${typePolicy}
</question_type_policy>${customBlock}

<strict_cbt_format>
Follow EVERY rule below with 100% machine discipline. Any violation causes the CBT-MF parser to reject the entire file:
1. MANDATORY UNIFORM DELIMITER FOR EVERY QUESTION: Start EVERY question (short or long) with "N. /" on the opening line, write the complete self-contained stem (including any paragraphs, 1) 2) sub-points, quotes, or reference tables), and ALWAYS close the stem with a standalone "\\" line strictly BEFORE options "A." / "Tipe:" / "Jawaban:".
   - NEVER wrap options A-D inside "/ ... \\".
   - Every "/" MUST have a matching closing "\\". Never leave an unclosed "/" or an orphan "\\".
2. PLAIN TEXT PARAGRAPHS ONLY: Write explicit "1. /", "\\", "A. ", "*B. ", "C. ", "D. " as plain Normal paragraphs. NEVER use Word auto-numbering or bullet list styles (List Bullet / List Number).
3. SINGLE-LINE OPTIONS: Every multiple-choice option ("A. ", "B. ", "C. ", "D. ") must be a single paragraph with no extra lines or explanations after the last option. Mark the correct answer(s) by placing "*" directly before the letter (e.g., "*B. Correct answer"; 2+ "*" for Complex Multiple Choice).
4. ESSAY / SHORT ANSWER: After the closing "\\" line, omit options A-D and write "Tipe: Esai" (manual grading) or "Jawaban: <exact short key>" (auto-graded short answer).
5. MATCHING & TRUE/FALSE: After the closing "\\" line, write "Tipe: Menjodohkan" or "Tipe: Benar/Salah", followed immediately by a real 2-column Word table (row 1 = header, row 2+ = non-empty left & right cells; ZERO merged cells / no colspan or rowspan; never use "|::|"; for Benar/Salah, column 2 must be strictly "Benar" or "Salah"). Reference data tables inside "/ ... \\" stems MAY use merged header/group cells when needed.
6. MATH & FORMULAS (CRITICAL — Zero Raw LaTeX):
   - For simple expressions, powers, roots, units, and symbols, write clean Unicode directly (e.g., x², y³, √2, ≤, ≥, ≠, ±, ×, ÷, π, °, α, β, →).
   - For complex multi-level formulas (stacked fractions, integrals, summations, nth roots, matrices, limits) inside a generated ".docx", use valid native Microsoft Word Equation objects (OMML <m:oMath>) — never leave empty or unsupported equation boxes.
   - STRICTLY FORBIDDEN: NEVER output raw LaTeX delimiters or commands ($...$, $$...$$, \\frac, \\sqrt, \\sum, \\int, \\begin{...}) as literal text anywhere in questions, options, or "Jawaban:".
7. ZERO EXTRA TEXT: Begin the document directly with "1. /" and end immediately after the last question's last option/key/table.
</strict_cbt_format>

<examples>
1. /
Which process converts light energy into chemical energy in plants?
\\
A. Cellular respiration
*B. Photosynthesis
C. Fermentation
D. Transpiration

2. /
Read the following statements carefully:
1) Water freezes at 0 degrees Celsius at 1 atm.
2) Water boils at 100 degrees Celsius at 1 atm.
3) Ice has a higher density than liquid water.
Which statements are scientifically correct?
\\
A. 1 only
*B. 1 and 2
C. 2 and 3
D. 1, 2, and 3

3. /
Select ALL renewable energy sources from the list below:
\\
*A. Solar energy
B. Coal
*C. Wind energy
D. Natural gas

4. /
Explain in your own words why mangrove ecosystems protect coastlines from abrasion.
\\
Tipe: Esai

5. /
Determine whether each statement below is True or False!
\\
Tipe: Benar/Salah
[Real 2-column Word table: Header "Pernyataan | Jawaban", rows with "Benar" or "Salah" in column 2]
</examples>

<validation_checklist>
Before finalizing output, silently verify EVERY item:
- Document begins directly with "1. /" (zero title banner, zero section headings, zero floating passages, zero explanations/answer keys).
- EVERY single question stem is wrapped in "N. /" ... "\\" and "\\" is strictly BEFORE option "A." / "Tipe:" / "Jawaban:".
- Every question is 100% standalone (works if shuffled and shown alone on screen).
- Every Multiple Choice question has >= 2 single-line non-empty options, unique letters A-D, and >= 1 "*" marker.
- Zero Word auto-lists/bullets, zero markdown code fences, zero conversational preamble.
</validation_checklist>

<output_delivery>
If you have file-generation capability (e.g., Python / python-docx), generate and provide a downloadable ".docx" file directly using plain Normal paragraphs (no Word list styles) and native Word tables (for Menjodohkan/Benar-Salah).
If file generation is unavailable in this chat, output ONLY the raw, clean exam content ready to copy-paste directly into Microsoft Word and save as ".docx" (no intro or outro commentary).
</output_delivery>`;
    }

    function buildChatGptPrompt(opts) {
        const compSummary = summarizeComposition(opts.composition);
        const countDesc   = describeCount(opts.count, compSummary);
        const levelDesc   = describeLevel(opts.level);
        const diffDesc    = describeDifficulty(opts.difficulty);
        const typePolicy  = buildTypePolicyBody(compSummary);
        const customNotes = String(opts.custom_notes || '').trim();
        const customBlock = customNotes
            ? `\n\n### Teacher Custom Instructions\nFollow these specific teacher requirements strictly (without violating the Strict CBT-MF Format Rules):\n${customNotes}`
            : '';

        return `### Role
You are an expert educational assessment designer and curriculum specialist. Transform the attached study material or draft questions into a high-quality, ready-to-upload Microsoft Word (.docx) exam file for a **Digital Computer-Based Test (CBT-MF)** item bank.

### Critical Context: Digital CBT (NOT a Printed Paper Exam)
- **Shuffled & One-Per-Screen:** Every question will be displayed alone on a computer screen in random order.
- **100% Self-Contained:** NEVER write a floating shared passage between questions (e.g., "Bacalah teks berikut untuk soal nomor 5-7" / "Read the passage for questions 5-7") and NEVER cross-reference another question number. If multiple questions share a passage or table, embed that passage/table **inside EACH question's \`/ ... \\\` stem**.
- **Zero Paper Layout Artifacts:** NEVER output exam headers (Title, Name, Class, Instructions), section dividers (\`BAGIAN A\`, \`BAGIAN B: ESAI\`, \`---\`), \`Pembahasan:\` explanations, or a separate Answer Key at the bottom. Any text outside a numbered question will leak into the previous option!
- **Target Quantity:** ${countDesc}.
- **Student Level:** ${levelDesc}.
- **Difficulty Profile:** ${diffDesc}.

### Language & Source Fidelity
1. Automatically match the primary language of the attached material (Indonesian attachment -> standard Indonesian; English attachment -> natural English; Arabic/bilingual -> preserve source language).
2. Keep CBT-MF parser keywords strictly verbatim in Indonesian whenever used: \`Jawaban:\`, \`Tipe: Menjodohkan\`, \`Tipe: Benar/Salah\`, \`Tipe: Esai\`, and \`Benar\` / \`Salah\` in True/False table cells.
3. Ground 100% of facts in the attached material. Never hallucinate facts outside the source.

### Pedagogical & Assessment Standards
1. **Test Real Understanding:** Write creative, authentic questions (mini-scenarios, applied problems, conceptual comparisons, cause-effect reasoning) rather than verbatim sentence copy-paste.
2. **Strong Distractors:** Make all multiple-choice distractors plausible, parallel in grammar/length, and free of obvious clues or "all of the above" shortcuts.

### Question Type Policy
${typePolicy}${customBlock}

### Strict CBT-MF Format Rules (100% Mandatory AI Discipline)
1. **Mandatory \`N. / ... \\\` Wrapper for EVERY Question:** Start EVERY question (short or long) with \`1. /\`, \`2. /\`, \`3. /\`... on its own line, put the entire standalone stem inside (paragraphs, \`1)\` \`2)\` sub-points, quotes, reference tables), and close with a standalone \`\\\` line strictly **before** option \`A.\`, \`Tipe:\`, or \`Jawaban:\`.
   - NEVER wrap options A-D inside \`/ ... \\\`. Every \`/\` must have a matching \`\\\`.
2. **Plain Normal Paragraphs Only:** NEVER use Word auto-numbering or bullet styles (\`List Bullet\` / \`List Number\`). Always write explicit plain text (\`1. /\`, \`\\\`, \`A. \`, \`*B. \`, \`C. \`, \`D. \`).
3. **Single-Line Options:** Keep every option (\`A.\`-\`D.\`) on a single paragraph with zero trailing commentary after the last option. Place \`*\` directly before the correct letter (\`*B. Answer\`; 2+ \`*\` for Complex Multiple Choice).
4. **Essay:** After \`\\\`, omit options A-D and write \`Tipe: Esai\` (manual grading) or \`Jawaban: <short exact key>\`.
5. **Matching / True-False:** After \`\\\`, write \`Tipe: Menjodohkan\` or \`Tipe: Benar/Salah\`, followed immediately by a real, strictly flat 2-column Word table (row 1 = header; row 2+ = non-empty cells; **ZERO merged cells**—never merge cells in Matching/True-False tables; never include \`|::|\`; column 2 for Benar/Salah must be strictly \`Benar\` or \`Salah\`). Reference tables embedded inside \`/ ... \\\` stems may use merged header/group cells when appropriate.
6. **Math & Scientific Notation (Zero Raw LaTeX):**
   - Use clean Unicode math characters by default (\`x²\`, \`y³\`, \`√2\`, \`≤\`, \`≥\`, \`≠\`, \`±\`, \`×\`, \`÷\`, \`π\`, \`°\`, \`→\`).
   - In \`python-docx\`, prefer clean Unicode math unless your script explicitly constructs guaranteed-valid OOXML/OMML \`<m:oMath>\` elements (fractions, radicals, superscripts/subscripts, summations/integrals, matrices); never emit empty or malformed \`<m:oMath>\` nodes.
   - **NEVER** leave raw LaTeX syntax (\`$...$\`, \`$$...$$\`, \`\\frac\`, \`\\sqrt\`, \`\\sum\`, \`\\int\`) as literal text anywhere in the document.
7. **Zero Extra Text:** Start the document immediately at \`1. /\` and end immediately after the last question's last option/key/table.

### Few-Shot Examples
\`\`\`text
1. /
Which organ pumps oxygenated blood throughout the human body?
\\
A. Lungs
*B. Heart
C. Liver
D. Kidney

2. /
Read the observations below:
1) Iron rusts when exposed to moisture and oxygen.
2) Ice melts into liquid water at room temperature.
3) Paper turns to ash when burned.
Which observations represent chemical changes?
\\
A. 1 and 2
*B. 1 and 3
C. 2 and 3
D. 1, 2, and 3

3. /
Choose ALL prime numbers below:
\\
*A. 2
B. 9
*C. 11
D. 15

4. /
Summarize two impacts of deforestation on the water cycle.
\\
Tipe: Esai
\`\`\`

### Execution & .docx File Delivery
1. Silently audit every question before building the file: starts directly at \`1. /\`, zero paper headers/section dividers/floating passages/explanations, every question wrapped in \`N. / ... \\\` closed strictly before \`A.\`, every MC has >= 2 single-line non-empty options and >= 1 \`*\`, no duplicate letters, valid tables.
2. **Use Python (\`python-docx\`) to build and provide a directly downloadable \`.docx\` file** using ONLY plain \`doc.add_paragraph(...)\` (never \`style='List Bullet'\` or \`style='List Number'\`) and real \`doc.add_table()\` for Matching/True-False.
3. If Python/file export is unavailable, output ONLY the clean plain text ready to paste into Microsoft Word and save as \`.docx\`, with no introductory or closing commentary.`;
    }

    function buildGeminiPrompt(opts) {
        const compSummary = summarizeComposition(opts.composition);
        const countDesc   = describeCount(opts.count, compSummary);
        const levelDesc   = describeLevel(opts.level);
        const diffDesc    = describeDifficulty(opts.difficulty);
        const typePolicy  = buildTypePolicyBody(compSummary);
        const customNotes = String(opts.custom_notes || '').trim();
        const customBlock = customNotes
            ? `\n\n[Teacher Custom Instructions]\nFollow these specific teacher requirements strictly (without violating Strict CBT-MF Format Rules):\n${customNotes}`
            : '';

        return `[Role]
Act as an expert educational assessment author and curriculum psychometrician. Convert the attached material into a rigorous, creative, parser-ready Microsoft Word (.docx) exam for a Digital Computer-Based Test (CBT-MF) item bank.

[Critical Context: Digital CBT — NOT a Paper Exam]
- Every question is displayed ONE per screen and SHUFFLED randomly in CBT-MF.
- 100% Self-Contained: NEVER place a floating shared passage between questions (e.g., "Bacalah teks untuk soal 5-7" / "Read for questions 5-7") and NEVER refer to other question numbers. If multiple questions share a reading passage or table, embed that passage/table INSIDE EACH question's "/ ... \\" block.
- Zero Paper Layout: NEVER include exam headers (Title, Name, Class, Instructions), section dividers ("BAGIAN A/B", "---"), "Pembahasan:" explanations, or an Answer Key section at the end. Stray text after the last option leaks into that option.
- Target count: ${countDesc}.
- Target level: ${levelDesc}.
- Difficulty mix: ${diffDesc}.
- Language match: Write all questions, passages, and options in the primary language of the attached file (Indonesian -> standard Indonesian; English -> natural English; Arabic/bilingual -> preserve source language).
- Parser keywords MUST remain exact Indonesian literals whenever used: "Jawaban:", "Tipe: Menjodohkan", "Tipe: Benar/Salah", "Tipe: Esai", and table values "Benar" / "Salah".

[Pedagogical & Assessment Standards]
- Stay 100% faithful to facts in the attached material; never fabricate facts.
- Create engaging, original items (short cases, applied scenarios, analytical statements) that genuinely test comprehension and reasoning—never copy sentences verbatim as trivial blanks.
- Write plausible, balanced distractors with similar length and structure.

[Question Type Policy]
${typePolicy}${customBlock}

[Strict CBT-MF Format Rules — 100% Mandatory AI Discipline]
1. Wrap EVERY question stem (short or long) in "N. /" on the opening line and a standalone "\\" line at the end—ALWAYS place "\\" strictly BEFORE option "A.", "Tipe:", or "Jawaban:". Every "/" must close with "\\".
2. Use plain Normal text paragraphs ONLY ("1. /", "\\", "A. ", "*B. ", "C. ", "D. "). NEVER use Word auto-numbering or bullet list styles.
3. Keep every Multiple Choice option on a SINGLE paragraph with no trailing text after the last option. Prefix correct option letter(s) directly with "*" (e.g., "*B. Text"; 2+ "*" for Complex Multiple Choice).
4. Essay: After "\\", omit options A-D and add "Tipe: Esai" (manual grading) or "Jawaban: <short exact key>".
5. Matching / True-False: After "\\", put "Tipe: Menjodohkan" or "Tipe: Benar/Salah", immediately followed by a real 2-column table (row 1 = header, row 2+ = non-empty cells, ZERO merged cells, no "|::|", column 2 = "Benar" or "Salah" for Benar/Salah). Reference data tables inside "/ ... \\" stems may use merged cells if needed.
6. Math & Equations (Zero Raw LaTeX): Use clean Unicode symbols (², ³, √, ≤, ≥, ≠, ±, ×, ÷, π, °) for simple inline expressions, and native Word Equation objects (OMML) only for valid complex multi-level formulas in ".docx". NEVER leave raw LaTeX ($...$, $$...$$, \\frac, \\sqrt, \\sum, \\int) as literal text.
7. Start the document immediately with "1. /" and end immediately after the last question's last option/key/table.

[Few-Shot Examples]
1. /
Which gas do plants primarily absorb during photosynthesis?
\\
A. Oxygen
*B. Carbon dioxide
C. Nitrogen
D. Argon

2. /
Consider the following statements:
1) Sound waves require a medium to travel.
2) Light waves can travel through a vacuum.
Which statement(s) are true?
\\
A. 1 only
B. 2 only
*C. Both 1 and 2
D. Neither 1 nor 2

3. /
Select ALL states of matter that take the shape of their container:
\\
*A. Liquid
B. Solid
*C. Gas
D. Crystal

4. /
Explain why vaccines help build immunity against infectious diseases.
\\
Tipe: Esai

[Pre-Output Verification]
Silently verify: starts directly with "1. /"; zero paper headers/section headings/floating passages/explanations; EVERY stem wrapped in "N. /" ... "\\" before option "A."; every MC has >= 2 single-line options and >= 1 "*"; no duplicate letters; zero Word list styles; zero conversational filler.

[Task Directive]
Based on the attached material above, generate the complete Digital CBT exam now. Export it directly as a downloadable ".docx" (or Google Docs exportable to .docx) if supported; otherwise output ONLY the clean exam text ready to paste into Microsoft Word and save as ".docx".`;
    }

    function buildUniversalPrompt(opts) {
        const compSummary = summarizeComposition(opts.composition);
        const countDesc   = describeCount(opts.count, compSummary);
        const levelDesc   = describeLevel(opts.level);
        const diffDesc    = describeDifficulty(opts.difficulty);
        const typePolicy  = buildTypePolicyBody(compSummary);
        const customNotes = String(opts.custom_notes || '').trim();
        const customBlock = customNotes
            ? `\n\nTEACHER CUSTOM INSTRUCTIONS:\nFollow these specific teacher requirements strictly (without violating STRICT CBT-MF FORMAT RULES):\n${customNotes}`
            : '';

        return `ROLE: Expert Educational Assessment Designer
TASK: Convert the attached study material into a rigorous, creative exam formatted strictly for a Digital CBT-MF Word (.docx) item bank.

CRITICAL CONTEXT — DIGITAL CBT (NOT A PAPER EXAM):
- Each question is displayed ONE per screen and SHUFFLED randomly.
- 100% SELF-CONTAINED: NEVER write floating shared passages ("Read for questions 5-7" / "Bacalah untuk soal 5-7") or cross-question references. Embed any shared passage/table INSIDE EACH question's "/ ... \\" block.
- ZERO PAPER LAYOUT: NEVER include exam titles/headers, section dividers ("BAGIAN A/B", "---"), "Pembahasan:" explanations, or an Answer Key section at the end. Any stray text after the last option leaks into that option!

SETTINGS:
- Question Count: ${countDesc}
- Student Level: ${levelDesc}
- Difficulty: ${diffDesc}

LANGUAGE RULES:
- Match the primary language of the attached material (Indonesian -> standard Indonesian; English -> English; Arabic/bilingual -> preserve source language).
- Keep these exact parser keywords verbatim in Indonesian when used: "Jawaban:", "Tipe: Menjodohkan", "Tipe: Benar/Salah", "Tipe: Esai", and "Benar" / "Salah" (column 2 of True/False tables).

QUALITY RULES:
1. Base 100% of facts strictly on the attached material.
2. Test genuine student understanding with creative scenarios, applications, and reasoning (avoid copying raw sentences verbatim).
3. Write plausible, uniform distractors for every multiple-choice item.

QUESTION TYPE POLICY:
${typePolicy}${customBlock}

STRICT CBT-MF FORMAT RULES (100% MANDATORY AI DISCIPLINE):
1. Wrap EVERY question stem (short or long) with "N. /" on its opening line and a standalone "\\" line at the end, ALWAYS placing "\\" strictly BEFORE option "A.", "Tipe:", or "Jawaban:". Every "/" must have a matching "\\".
2. Use plain text paragraphs ONLY ("1. /", "\\", "A. ", "*B. ", "C. ", "D. ") — NEVER use Word auto-numbering or bullet list styles.
3. Keep every Multiple Choice option on a single paragraph. Mark correct answer(s) with "*" directly before the letter (e.g., "*B. Correct option").
4. Essay: After "\\", omit options A-D and add "Tipe: Esai" (manual grading) or "Jawaban: <short exact key>".
5. Matching / True-False: After "\\", write "Tipe: Menjodohkan" or "Tipe: Benar/Salah", immediately followed by a flat 2-column table (row 1 = header; row 2+ = non-empty cells; ZERO merged cells; no "|::|"; column 2 strictly "Benar" or "Salah" for Benar/Salah). Reference tables inside "/ ... \\" stems may use merged cells when needed.
6. Math & Symbols: Write clean Unicode symbols (², ³, √, ≤, ≥, ≠, ±, ×, ÷, π, °) for simple formulas and native Word Equation objects (OMML) for complex multi-level equations in ".docx". NEVER output raw LaTeX ($...$, $$...$$, \\frac, \\sqrt, \\sum, \\int) as literal text.
7. Start immediately at "1. /" and end immediately after the last question's last option/key/table. No intro/outro chatter, no markdown code fences, no blank options, no duplicate letters.

EXAMPLES:
1. /
What is the SI unit of electrical resistance?
\\
A. Volt
*B. Ohm
C. Ampere
D. Watt

2. /
Read the two statements below:
1) Metals are generally good conductors of heat.
2) Wood is a strong thermal conductor.
Which statement is correct?
\\
*A. 1 only
B. 2 only
C. Both 1 and 2
D. Neither

3. /
Select ALL primary colors of light:
\\
*A. Red
B. Yellow
*C. Green
*D. Blue

4. /
Describe two ways citizens can reduce plastic waste in daily life.
\\
Tipe: Esai

DELIVERY:
If you can generate a ".docx" file, create and provide the downloadable ".docx" file directly using plain paragraphs (no Word list styles). Otherwise, output ONLY the clean exam text ready to paste into Microsoft Word and save as ".docx".`;
    }

    function generatePrompt(provider, options) {
        const opts = Object.assign({}, DEFAULTS, options || {});
        const check = validateComposition(opts.composition, opts.count);
        if (!check.valid) {
            const err = new RangeError(check.message);
            err.code = 'ILLEGAL_COMPOSITION_EXCEEDS_COUNT';
            err.total = check.total;
            err.max = check.max;
            throw err;
        }
        switch (provider) {
            case 'claude':    return buildClaudePrompt(opts);
            case 'chatgpt':   return buildChatGptPrompt(opts);
            case 'gemini':    return buildGeminiPrompt(opts);
            case 'universal': return buildUniversalPrompt(opts);
            default:          return buildUniversalPrompt(opts);
        }
    }

    const api = { generatePrompt, summarizeComposition, validateComposition, DEFAULTS };
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        root.WordImportPrompts = api;
    }
})(typeof window !== 'undefined' ? window : globalThis);
