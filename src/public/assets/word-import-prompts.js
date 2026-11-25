/* Optimized AI Prompt Builders for CBT-MF Word (.docx) Question Import.
 * Tailored per model family: Claude (XML spec), ChatGPT (Markdown + python-docx),
 * Gemini (direct command-oriented + end-anchored task), Universal (plain Markdown).
 */
(function (root) {
    'use strict';

    const DEFAULTS = {
        count: '20',
        level: 'auto',
        difficulty: 'mixed',
    };

    function describeCount(count) {
        if (!count || count === 'auto') {
            return 'an appropriate number of questions that thoroughly covers the attached material (typically 15-25 questions unless the attachment specifies an exact count)';
        }
        return `exactly ${count} questions (unless the attached material explicitly specifies a different number)`;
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
        const countDesc = describeCount(opts.count);
        const levelDesc = describeLevel(opts.level);
        const diffDesc  = describeDifficulty(opts.difficulty);

        return `<role>
You are an expert educational assessment designer and curriculum psychometrician. Your job is to transform the user's attached study material or draft questions into a rigorous, creative, ready-to-upload Microsoft Word (.docx) exam file that passes the CBT-MF automated parser with zero errors.
</role>

<context>
Target question count: ${countDesc}.
Target student level: ${levelDesc}.
Cognitive difficulty profile: ${diffDesc}.
</context>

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
4. Self-Contained Stems: Every question must make sense on its own without referencing page numbers or unincluded figures.
</pedagogical_standards>

<adaptive_question_types>
Inspect the attached material and adapt question types intelligently:
- If the attachment contains or requests Essay / Uraian items -> include Essay questions.
- If the attachment contains or requests Complex Multiple Choice (PG Kompleks) or concepts with multiple valid answers -> include Complex Multiple Choice (mark 2+ correct options with "*").
- If the attachment contains matching pairs, classifications, or true/false statements -> use "Tipe: Menjodohkan" or "Tipe: Benar/Salah" with a real 2-column Word table.
- Otherwise, use Single Multiple Choice (4 options A-D, exactly 1 correct option marked with "*") as the primary format, complemented by other types where pedagogically appropriate.
</adaptive_question_types>

<strict_cbt_format>
Follow EVERY rule below with 100% precision. Any violation causes the CBT-MF parser to reject the entire file:
1. Number every question sequentially starting from 1: "1. ", "2. ", "3. ", etc.
2. Single Multiple Choice: options start with "A. ", "B. ", "C. ", "D. ". Mark the ONE correct option by placing "*" immediately before the letter (e.g., "*B. Correct answer").
3. Complex Multiple Choice: mark 2 or more correct options with "*" (e.g., "*A. ..." and "*C. ...").
4. Long / Multi-Paragraph / Complex Stems: Whenever a question stem has multiple paragraphs, numbered sub-statements (1), 2), 3)), bullet lists, dialogue, or an embedded reference table, wrap ONLY the question stem with "/" at the start and "\\" at the end on their own lines.
   - NEVER wrap options A-D inside "/ ... \\". Always place "\\" BEFORE option "A.".
   - Every "/" MUST have a matching closing "\\". Never leave an unclosed "/" or an orphan "\\".
5. Essay / Short Answer: Write the question with NO options A-D. Add "Tipe: Esai" for manual grading, or "Jawaban: <exact short answer>" for auto-graded short answer.
6. Matching & True/False: Place "Tipe: Menjodohkan" or "Tipe: Benar/Salah" on the line below the stem, followed immediately by a real 2-column Word table (row 1 = header, row 2+ = non-empty left & right cells; ZERO merged cells / no colspan or rowspan; never use "|::|"; for Benar/Salah, column 2 must be strictly "Benar" or "Salah"). Reference data tables inside "/ ... \\" stems MAY use merged header/group cells when needed.
7. Math & Formulas (CRITICAL — Zero Raw LaTeX):
   - For simple expressions, powers, roots, units, and symbols, write clean Unicode directly (e.g., x², y³, √2, ≤, ≥, ≠, ±, ×, ÷, π, °, α, β, →).
   - For complex multi-level formulas (stacked fractions, integrals, summations, nth roots, matrices, limits) inside a generated ".docx", use valid native Microsoft Word Equation objects (OMML <m:oMath>) — never leave empty or unsupported equation boxes.
   - STRICTLY FORBIDDEN: NEVER output raw LaTeX delimiters or commands ($...$, $$...$$, \\frac, \\sqrt, \\sum, \\int, \\begin{...}) as literal text anywhere in questions, options, or "Jawaban:".
8. Clean Document: Do NOT include a title banner longer than 1 short line, do NOT add a separate Answer Key section at the end, do NOT duplicate option letters, and do NOT leave any option blank.
</strict_cbt_format>

<examples>
1. Which process converts light energy into chemical energy in plants?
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

3. Select ALL renewable energy sources from the list below:
*A. Solar energy
B. Coal
*C. Wind energy
D. Natural gas

4. Explain in your own words why mangrove ecosystems protect coastlines from abrasion.
Tipe: Esai

5. Determine whether each statement below is True or False!
Tipe: Benar/Salah
[Real 2-column Word table: Header "Pernyataan | Jawaban", rows with "Benar" or "Salah" in column 2]
</examples>

<validation_checklist>
Before finalizing output, silently verify:
- Every question is sequentially numbered and grounded in the attached material.
- Every "/" has a matching "\\" placed strictly BEFORE options A-D.
- Every Multiple Choice question has >= 2 non-empty options, unique letters A-D, and >= 1 "*" marker.
- Zero markdown code fences, zero conversational preamble, zero trailing answer key section.
</validation_checklist>

<output_delivery>
If you have file-generation capability (e.g., Python / python-docx), generate and provide a downloadable ".docx" file directly using clean paragraphs and native Word tables (for Menjodohkan/Benar-Salah).
If file generation is unavailable in this chat, output ONLY the raw, clean exam content ready to copy-paste directly into Microsoft Word and save as ".docx" (no intro or outro commentary).
</output_delivery>`;
    }

    function buildChatGptPrompt(opts) {
        const countDesc = describeCount(opts.count);
        const levelDesc = describeLevel(opts.level);
        const diffDesc  = describeDifficulty(opts.difficulty);

        return `### Role
You are an expert educational assessment designer and curriculum specialist. Transform the attached study material or draft questions into a high-quality, ready-to-upload Microsoft Word (.docx) exam file strictly compatible with the CBT-MF automated importer.

### Objective & Configuration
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
3. **Adaptive Question Types:**
   - Include **Essay** if the attachment contains/requests essay or open-ended prompts.
   - Include **Complex Multiple Choice (PG Kompleks)** with 2+ \`*\` answers if the attachment includes multi-select concepts or requests it.
   - Include **Matching** (\`Tipe: Menjodohkan\`) or **True/False** (\`Tipe: Benar/Salah\`) when the material fits pairs or statement verification.
   - Use **Single Multiple Choice** (A-D, 1 \`*\` answer) as the core baseline.

### Strict CBT-MF Format Rules (Zero-Error Specification)
1. Start every question with sequential numbering: \`1. \`, \`2. \`, \`3. \`...
2. **Single Choice:** Options \`A. \`, \`B. \`, \`C. \`, \`D. \`. Put \`*\` right before the single correct letter (e.g., \`*B. Answer\`).
3. **Complex Choice:** Put \`*\` right before each correct letter (2+ options marked \`*\`).
4. **Long / Multi-Paragraph Questions (CRITICAL):** Whenever a question contains multiple paragraphs, numbered sub-points (\`1)\`, \`2)\`), bullets, quotes, or a data table, wrap **ONLY the question stem** between a standalone \`/\` line at the top and a standalone \`\\\` line at the bottom.
   - Place \`\\\` strictly **before** option \`A.\` — never inside options.
   - Every \`/\` must be closed with \`\\\`. Never leave stray \`\\\` outside delimited stems.
5. **Essay:** No options A-D. Add \`Tipe: Esai\` (manual grading) or \`Jawaban: <short exact key>\` (auto-graded short answer).
6. **Matching / True-False:** Write \`Tipe: Menjodohkan\` or \`Tipe: Benar/Salah\` right below the stem, followed immediately by a real, strictly flat 2-column Word table (row 1 = header; row 2+ = non-empty cells; **ZERO merged cells**—never merge cells in Matching/True-False tables; never include \`|::|\`; column 2 for Benar/Salah must be strictly \`Benar\` or \`Salah\`). Reference tables embedded inside \`/ ... \\\` stems may use merged header/group cells when appropriate.
7. **Math & Scientific Notation (Zero Raw LaTeX):**
   - Use clean Unicode math characters by default (\`x²\`, \`y³\`, \`√2\`, \`≤\`, \`≥\`, \`≠\`, \`±\`, \`×\`, \`÷\`, \`π\`, \`°\`, \`→\`).
   - In \`python-docx\`, prefer clean Unicode math unless your script explicitly constructs guaranteed-valid OOXML/OMML \`<m:oMath>\` elements (fractions, radicals, superscripts/subscripts, summations/integrals, matrices); never emit empty or malformed \`<m:oMath>\` nodes.
   - **NEVER** leave raw LaTeX syntax (\`$...$\`, \`$$...$$\`, \`\\frac\`, \`\\sqrt\`, \`\\sum\`, \`\\int\`) as literal text anywhere in the document.
8. Do NOT add an answer key section at the bottom, do NOT leave empty options, and do NOT repeat option letters.

### Few-Shot Examples
\`\`\`text
1. Which organ pumps oxygenated blood throughout the human body?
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

3. Choose ALL prime numbers below:
*A. 2
B. 9
*C. 11
D. 15

4. Summarize two impacts of deforestation on the water cycle.
Tipe: Esai
\`\`\`

### Execution & .docx File Delivery
1. First, verify every question against the Strict CBT-MF Format Rules above (balanced \`/\` and \`\\\`, every MC has >= 2 options and >= 1 \`*\`, no duplicate letters, valid tables).
2. **Use Python (\`python-docx\`) to build and provide a directly downloadable \`.docx\` file** (using plain paragraphs—avoid Word auto-numbering conflicts by writing explicit \`1. \`, \`A. \`, \`*B. \` text—and real \`doc.add_table()\` for Matching/True-False).
3. If Python/file export is unavailable, output ONLY the clean plain text ready to paste into Microsoft Word and save as \`.docx\`, with no introductory or closing commentary.`;
    }

    function buildGeminiPrompt(opts) {
        const countDesc = describeCount(opts.count);
        const levelDesc = describeLevel(opts.level);
        const diffDesc  = describeDifficulty(opts.difficulty);

        return `[Role]
Act as an expert educational assessment author and curriculum psychometrician. Convert the attached material into a rigorous, creative, parser-ready Microsoft Word (.docx) exam for CBT-MF.

[Context & Language Policy]
- Target count: ${countDesc}.
- Target level: ${levelDesc}.
- Difficulty mix: ${diffDesc}.
- Language match: Write all questions, passages, and options in the primary language of the attached file (Indonesian -> standard Indonesian; English -> natural English; Arabic/bilingual -> preserve source language).
- Parser keywords MUST remain exact Indonesian literals whenever used: "Jawaban:", "Tipe: Menjodohkan", "Tipe: Benar/Salah", "Tipe: Esai", and table values "Benar" / "Salah".

[Pedagogical & Assessment Standards]
- Stay 100% faithful to facts in the attached material; never fabricate facts.
- Create engaging, original items (short cases, applied scenarios, analytical statements) that genuinely test comprehension and reasoning—never copy sentences verbatim as trivial blanks.
- Write plausible, balanced distractors with similar length and structure.
- Adapt question types to the attachment: include Essay if essay prompts exist/are requested; include Complex Multiple Choice (2+ "*" answers) when multi-select concepts fit; use Matching / True-False tables when pairs or statement checks fit; otherwise use Single Multiple Choice (A-D, 1 "*" answer).

[Strict CBT-MF Format Rules]
1. Number questions sequentially: "1. ", "2. ", "3. "...
2. Multiple Choice: "A. ", "B. ", "C. ", "D. ". Prefix the correct letter directly with "*" (e.g., "*B. Text"). Use 2+ "*" for Complex Multiple Choice.
3. Long / Multi-Paragraph / Sub-Point Stems: Wrap ONLY the question body with "/" on its own line before the stem and "\\" on its own line after the stem—ALWAYS place "\\" BEFORE option "A.". Every "/" must close with "\\". Never leave an orphan "\\".
4. Essay: Omit options A-D. Add "Tipe: Esai" (manual grading) or "Jawaban: <short exact key>".
5. Matching / True-False: Put "Tipe: Menjodohkan" or "Tipe: Benar/Salah" under the question, immediately followed by a real 2-column table (row 1 = header, row 2+ = non-empty cells, ZERO merged cells, no "|::|", column 2 = "Benar" or "Salah" for Benar/Salah). Reference data tables inside "/ ... \\" stems may use merged cells if needed.
6. Math & Equations (Zero Raw LaTeX): Use clean Unicode symbols (², ³, √, ≤, ≥, ≠, ±, ×, ÷, π, °) for simple inline expressions, and native Word Equation objects (OMML) only for valid complex multi-level formulas in ".docx". NEVER leave raw LaTeX ($...$, $$...$$, \\frac, \\sqrt, \\sum, \\int) as literal text.
7. Prohibitions: No long intro header, no separate Answer Key section at the end, no blank options, no duplicate option letters.

[Few-Shot Examples]
Example 1 (Single Choice):
1. Which gas do plants primarily absorb during photosynthesis?
A. Oxygen
*B. Carbon dioxide
C. Nitrogen
D. Argon

Example 2 (Long Stem with / ... \\ Delimiter):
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

Example 3 (Complex Choice + Essay):
3. Select ALL states of matter that take the shape of their container:
*A. Liquid
B. Solid
*C. Gas
D. Crystal

4. Explain why vaccines help build immunity against infectious diseases.
Tipe: Esai

[Pre-Output Verification]
Silently check before outputting: all "/" closed by "\\" before option "A."; every MC has >= 2 options and >= 1 "*"; no duplicate letters; zero conversational filler.

[Task Directive]
Based on the attached material above, generate the complete exam now. Export it directly as a downloadable ".docx" (or Google Docs exportable to .docx) if supported; otherwise output ONLY the clean exam text ready to paste into Microsoft Word and save as ".docx".`;
    }

    function buildUniversalPrompt(opts) {
        const countDesc = describeCount(opts.count);
        const levelDesc = describeLevel(opts.level);
        const diffDesc  = describeDifficulty(opts.difficulty);

        return `ROLE: Expert Educational Assessment Designer
TASK: Convert the attached study material into a rigorous, creative exam formatted strictly for CBT-MF Word (.docx) import.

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
4. Adapt types to the material: include Essay if essay items fit/are present; include Complex Multiple Choice (2+ "*" answers) when multiple answers apply; use Matching or True/False tables when appropriate; otherwise use Single Multiple Choice (A-D, 1 "*" answer).

STRICT CBT-MF FORMAT RULES:
1. Start every question with "1. ", "2. ", "3. "...
2. Multiple Choice options: "A. ", "B. ", "C. ", "D. ". Mark correct answer(s) with "*" directly before the letter (e.g., "*B. Correct option").
3. Long / Multi-Paragraph / Sub-Point / Table Stems: Wrap ONLY the question body between "/" (start) and "\\" (end) on their own lines, ALWAYS closing "\\" BEFORE option "A.". Every "/" must have a matching "\\".
4. Essay: No options A-D. Optional "Tipe: Esai" (manual grading) or "Jawaban: <short exact key>".
5. Matching / True-False: Write "Tipe: Menjodohkan" or "Tipe: Benar/Salah", immediately followed by a flat 2-column table (row 1 = header; row 2+ = non-empty cells; ZERO merged cells; no "|::|"; column 2 strictly "Benar" or "Salah" for Benar/Salah). Reference tables inside "/ ... \\" stems may use merged cells when needed.
6. Math & Symbols: Write clean Unicode symbols (², ³, √, ≤, ≥, ≠, ±, ×, ÷, π, °) for simple formulas and native Word Equation objects (OMML) for complex multi-level equations in ".docx". NEVER output raw LaTeX ($...$, $$...$$, \\frac, \\sqrt, \\sum, \\int) as literal text.
7. Do NOT include intro/outro chatter, markdown code fences, blank options, duplicate letters, or an answer key section at the end.

EXAMPLES:
1. What is the SI unit of electrical resistance?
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

3. Select ALL primary colors of light:
*A. Red
B. Yellow
*C. Green
*D. Blue

4. Describe two ways citizens can reduce plastic waste in daily life.
Tipe: Esai

DELIVERY:
If you can generate a ".docx" file, create and provide the downloadable ".docx" file directly. Otherwise, output ONLY the clean exam text ready to paste into Microsoft Word and save as ".docx".`;
    }

    function generatePrompt(provider, options) {
        const opts = Object.assign({}, DEFAULTS, options || {});
        switch (provider) {
            case 'claude':    return buildClaudePrompt(opts);
            case 'chatgpt':   return buildChatGptPrompt(opts);
            case 'gemini':    return buildGeminiPrompt(opts);
            case 'universal': return buildUniversalPrompt(opts);
            default:          return buildUniversalPrompt(opts);
        }
    }

    const api = { generatePrompt, DEFAULTS };
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        root.WordImportPrompts = api;
    }
})(typeof window !== 'undefined' ? window : globalThis);
