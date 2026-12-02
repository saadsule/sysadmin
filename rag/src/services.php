<?php
/**
 * The three chatbot capabilities: summaries, grounded Q&A, precedent analysis.
 * Every answer cites paragraphs, and every citation is checked against the database.
 */

declare(strict_types=1);

require_once __DIR__ . '/brief.php';
require_once __DIR__ . '/extract.php';

// ---------------------------------------------------------------------------
// Citation checking
// ---------------------------------------------------------------------------

/**
 * Find citations like [¶7], [¶7, ¶9], [C3 ¶7] in model output and check each one exists.
 * @param array<string, array> $allowed map "caseId:para" => paragraph row (with case_id/title)
 */
function check_citations(string $text, array $allowed, ?int $defaultCase = null): array
{
    $found = [];
    preg_match_all('/\[([^\]]*¶[^\]]*)\]/u', $text, $groups);
    foreach ($groups[1] as $g) {
        $case = $defaultCase;
        foreach (preg_split('/[,;]\s*/u', $g) as $part) {
            if (preg_match('/C(\d+)/u', $part, $cm)) $case = (int) $cm[1];
            if (!preg_match_all('/¶\s*(\d+)(?:\s*[-–]\s*(\d+))?/u', $part, $pm, PREG_SET_ORDER)) continue;
            foreach ($pm as $p) {
                $from = (int) $p[1];
                $to = isset($p[2]) && $p[2] !== '' ? (int) $p[2] : $from;
                for ($n = $from; $n <= min($to, $from + 30); $n++) {
                    $key = "{$case}:{$n}";
                    if (isset($found[$key])) continue;
                    $row = $allowed[$key] ?? null;
                    $found[$key] = $row
                        ? ['case_id' => $case, 'para_no' => $n, 'page' => (int) $row['page_start'], 'title' => $row['title'] ?? null, 'valid' => true]
                        : ['case_id' => $case, 'para_no' => $n, 'valid' => false];
                }
            }
        }
    }
    $invalid = array_values(array_filter($found, fn($c) => !$c['valid']));
    return ['citations' => array_values($found), 'invalid' => $invalid];
}

function allowed_map(array $rows): array
{
    $map = [];
    foreach ($rows as $r) $map["{$r['case_id']}:{$r['para_no']}"] = $r;
    return $map;
}

function case_rows_for_citation(int $caseId): array
{
    $case = get_case($caseId);
    return array_map(fn($p) => $p + ['case_id' => $caseId, 'title' => $case['title']], case_paragraphs($caseId));
}

// ---------------------------------------------------------------------------
// 1. Summaries (whole judgment, not retrieved chunks)
// ---------------------------------------------------------------------------
const PLAIN_ENGLISH = "WRITING STYLE: the reader has no legal training. Use plain, everyday English and short sentences. "
    . "When a legal term is unavoidable, keep it but explain it in brackets the first time, in a few words "
    . "(e.g. \"leave to appeal (permission to appeal)\", \"impugned judgment (the decision being challenged)\", \"writ petition (a request asking a High Court to correct an unlawful act)\").";

const SUMMARY_LENGTHS = [
    'one' => 'exactly ONE paragraph (about 120-180 words)',
    'two' => 'exactly TWO paragraphs: (1) background, parties, posture and the legal issues; (2) the reasoning, decision and the principle(s) laid down',
    'detailed' => 'a detailed structured summary with these headings: Background & Facts; Legal Issues; Arguments; Court\'s Reasoning; Decision; Legal Principles; Authorities Relied On',
];

/** The court named in the heading of the PDF (read by code, e.g. "Federal Constitutional Court of Pakistan"). */
function deciding_court(string $pdfText): ?string
{
    $head = mb_substr($pdfText, 0, 900);
    if (preg_match('/\b(Federal Constitutional Court of Pakistan|Supreme Court of Pakistan|Federal Shariat Court|[A-Za-z]+(?: [A-Za-z]+)? High Court)\b/iu', $head, $m)) {
        $name = mb_convert_case(preg_replace('/\s+/', ' ', trim($m[1])), MB_CASE_TITLE);
        return str_replace(' Of ', ' of ', $name);
    }
    return null;
}

/** The title block of the judgment (case numbers, parties, appeal details) copied verbatim: from "PRESENT" to "For the Petitioner". */
function heading_block(string $pdfText): ?string
{
    $head = str_replace("\r", '', mb_substr($pdfText, 0, 3000));
    if (!preg_match('/PRESENT\s*:.*?\n(.*?)(?=\n\s*(?:For the (?:Petitioner|Appellant|Applicant)|For (?:the )?petitioner|Date of Hearing))/isu', $head, $m)) return null;
    $lines = array_values(array_filter(array_map(fn($l) => trim(preg_replace('/\s+/', ' ', $l)), explode("\n", $m[1])), fn($l) => $l !== ''));
    return $lines ? implode("\n", array_slice($lines, 0, 14)) : null;
}

// ---------------------------------------------------------------------------
// Fact guard: details in AI text (dates, laws, amounts, court names) must exist in the source document
// ---------------------------------------------------------------------------
function canonical_dates(string $t): array
{
    $mon = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
    $out = [];
    preg_match_all('/\b(\d{1,2})\s*[.\/-]\s*(\d{1,2})\s*[.\/-]\s*(\d{4})\b/', $t, $m, PREG_SET_ORDER);
    foreach ($m as $x) $out[] = sprintf('%02d.%02d.%04d', $x[1], $x[2], $x[3]);
    preg_match_all('/\b(\d{1,2})(?:st|nd|rd|th)?\s+(?:of\s+)?([A-Za-z]{3,9}),?\s+(\d{4})\b/', $t, $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        $mo = $mon[strtolower(substr($x[2], 0, 3))] ?? null;
        if ($mo) $out[] = sprintf('%02d.%02d.%04d', $x[1], $mo, $x[3]);
    }
    return array_values(array_unique($out));
}

/**
 * Returns the details in $answer that cannot be found in $source. Checks: dates, article/section/rule numbers,
 * other numbers (amounts, counts, years) and named courts. A wrong court, date or section is therefore flagged,
 * never silently accepted. (It cannot judge meaning - only that the detail exists in the document.)
 */
function verify_facts(string $answer, string $source): array
{
    $answer = preg_replace('/\[[^\]]*¶[^\]]*\]|\[C\d+\]/u', ' ', $answer);
    $S = preg_replace('/[^a-z0-9]+/', '', mb_strtolower($source));
    $bad = [];

    $srcDates = canonical_dates($source);
    foreach (canonical_dates($answer) as $d) if (!in_array($d, $srcDates, true)) $bad[] = "date {$d}";
    $noDates = preg_replace(['/\b\d{1,2}\s*[.\/-]\s*\d{1,2}\s*[.\/-]\s*\d{4}\b/', '/\b\d{1,2}(?:st|nd|rd|th)?\s+(?:of\s+)?[A-Za-z]{3,9},?\s+\d{4}\b/'], ' ', $answer);

    preg_match_all('/\b(Articles?|Sections?|Rules?|Order)\s+(\d+[A-Z]?)(?:\s*-\s*([A-Z]))?/u', $noDates, $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        $core = strtolower($x[2] . ($x[3] ?? ''));
        if (!str_contains($S, $core)) $bad[] = "{$x[1]} {$x[2]}" . (isset($x[3]) && $x[3] !== '' ? "-{$x[3]}" : '');
    }
    $noProv = preg_replace('/\b(Articles?|Sections?|Rules?|Order)\s+\d+[A-Z]?(?:\s*-\s*[A-Z])?(?:\s*\([0-9a-zA-Z]+\))*/u', ' ', $noDates);
    preg_match_all('/\b\d[\d,]{2,}\b/', $noProv, $m);
    foreach (array_unique($m[0]) as $n) {
        $digits = str_replace(',', '', $n);
        if (!str_contains($S, $digits)) $bad[] = "number {$n}";
    }

    preg_match_all('/\b(?:The\s+)?((?:[A-Z][a-z]+\s+){1,2}High Court|Federal Constitutional Court(?: of Pakistan)?|Supreme Court(?: of Pakistan)?|Federal Shariat Court)\b/u', $answer, $m);
    foreach (array_unique($m[1]) as $court) {
        if (preg_match('/^((?:[A-Z][a-z]+\s+){1,2})High Court$/u', $court, $hc)) {
            $place = strtolower(trim(preg_replace('/^The\s+/', '', $hc[1])));
            foreach (preg_split('/\s+/', $place) as $w) if ($w !== '' && !str_contains($S, $w)) { $bad[] = "court {$court}"; break; }
        } elseif (!str_contains($S, preg_replace('/[^a-z0-9]+/', '', mb_strtolower($court)))) {
            $bad[] = "court {$court}";
        }
    }
    return array_values(array_unique($bad));
}

/** Text of the whole PDF of a stored case (for fact checking); falls back to the stored paragraphs. */
function source_text_for_case(array $case): string
{
    $f = ROOT . '/files/' . basename((string) $case['file']);
    if (is_file($f)) {
        try { return implode("\n", pdf_pages($f)); } catch (Throwable) {}
    }
    return implode("\n", array_column(case_paragraphs((int) $case['id']), 'text'));
}

// ---------------------------------------------------------------------------
// "At a glance": facts copied by CODE from the document (verbatim) + key facts from the stored AI brief
// ---------------------------------------------------------------------------
function at_a_glance(array $meta, ?string $court, array $paras, ?array $brief): array
{
    $last = $paras ? end($paras) : null;
    $nums = $meta['case_numbers'] ?? [];
    $pageOf = array_column($paras, 'page_start', 'para_no');
    $withPages = fn(array $items) => array_map(fn($it) => $it + ['cites' => array_map(fn($n) => ['para_no' => (int) $n, 'page' => (int) ($pageOf[$n] ?? 1)], $it['paras'] ?? [])], $items);
    return [
        'copied_from_document' => [
            'deciding_court' => $court,
            'heading_block' => $meta['heading_block'] ?? null,
            'case_numbers' => count($nums) > 6 ? array_merge(array_slice($nums, 0, 6), ['and ' . (count($nums) - 6) . ' more connected matters']) : $nums,
            'bench' => $meta['bench'] ?? [],
            'judgment_written_by' => $meta['author'] ?? null,
            'court_below' => $meta['court_below'] ?? null,
            'decision_challenged_dated' => $meta['impugned_date'] ?? null,
            'hearing_date' => $meta['hearing_date'] ?? null,
            'decision_date' => $meta['decision_date'] ?? null,
            'approved_for_reporting' => $meta['reported'] ?? null,
            'pages' => $meta['pages'] ?? null,
            'final_order' => $last ? ['para_no' => $last['para_no'], 'page' => (int) $last['page_start'], 'text' => mb_substr($last['text'], 0, 900)] : null,
        ],
        'ai_written' => $brief ? [
            'parties' => $brief['parties'] ?? null,
            'subject_area' => $brief['subject_area'] ?? null,
            'key_facts' => $withPages(array_slice($brief['key_facts'] ?? [], 0, 6)),
            'legal_questions' => array_column($brief['issues'] ?? [], 'question'),
            'principles' => $withPages(array_slice($brief['principles'] ?? [], 0, 3)),
        ] : null,
    ];
}

function summarise_paragraphs(array $paras, string $title, array $bench, ?string $courtBelow, string $length, int $caseKey, ?string $court, string $source): array
{
    $courtRule = $court
        ? "The court that decided this judgment is the {$court}. Use exactly this name for it (or 'the Court'). Do not call it any other court. "
        : '';
    $system = "You summarise a court judgment.\n"
        . "- Use ONLY the judgment text given. Do not invent or alter facts, provisions, case law or outcomes.\n"
        . "- Copy names, courts, dates, numbers, amounts and the numbers of laws EXACTLY as they appear in the text. Never rename a court or change a date.\n"
        . "- After each sentence or claim, cite the supporting paragraph(s) like [¶4] or [¶4, ¶6].\n"
        . "- Capture: material facts, legal issues, arguments, the court's reasoning, the decision, and legal principles.\n"
        . "- If something (e.g. arguments) is not stated in the judgment, say it is not stated.\n" . $courtRule . PLAIN_ENGLISH;
    $prompt = 'Write ' . SUMMARY_LENGTHS[$length] . ".\n\nCase: {$title}\nDeciding court: " . ($court ?? 'see text') . "\nBench: " . implode(', ', $bench)
        . "\nCourt below: " . ($courtBelow ?? 'see text') . "\n\nJUDGMENT TEXT:\n\n" . render_paragraphs($paras);
    $text = gemini($system, $prompt, null, 0.2);
    $rows = array_map(fn($p) => $p + ['case_id' => $caseKey, 'title' => $title], $paras);
    return ['case_id' => $caseKey, 'title' => $title, 'length' => $length, 'answer' => $text, 'unverified_details' => verify_facts($text, $source)]
        + check_citations($text, allowed_map($rows), $caseKey);
}

function summarise_case(int $caseId, string $length = 'one', bool $refresh = false): array
{
    $length = isset(SUMMARY_LENGTHS[$length]) ? $length : 'one';
    $cacheKey = "summary:v9:{$caseId}:{$length}";
    if (!$refresh && ($c = cache_get($cacheKey))) return json_decode($c, true) + ['cached' => true];

    $case = get_case($caseId) ?? throw new InvalidArgumentException('Unknown case');
    $paras = case_paragraphs($caseId);
    $source = source_text_for_case($case);
    $court = deciding_court($source);
    $result = summarise_paragraphs($paras, $case['title'], json_decode($case['bench'] ?: '[]', true), $case['court_below'], $length, $caseId, $court, $source);
    $meta = ['case_numbers' => json_decode($case['case_numbers'] ?: '[]', true), 'bench' => json_decode($case['bench'] ?: '[]', true)] + $case;
    $meta['heading_block'] = heading_block($source);
    $result['at_a_glance'] = at_a_glance($meta, $court, $paras, get_brief($caseId));
    cache_put($cacheKey, json_encode($result, JSON_UNESCAPED_UNICODE));
    return $result;
}

/** Summarise a PDF that is NOT in the collection. Nothing is stored in the case tables. Citations use case id 0. */
function summarise_upload(string $pdfPath, string $length = 'one'): array
{
    $length = isset(SUMMARY_LENGTHS[$length]) ? $length : 'one';
    $cacheKey = 'summary:v9:upload:' . hash_file('sha256', $pdfPath) . ":{$length}";
    if ($c = cache_get($cacheKey)) return json_decode($c, true) + ['cached' => true];

    $source = implode("\n", pdf_pages($pdfPath));
    $approx = false;
    try {
        $doc = parse_judgment($pdfPath);
        $paras = $doc['paragraphs'];
        $meta = $doc['meta'];
    } catch (Throwable) { // unusual layout: split page text into blocks (true page numbers, approximate paragraph numbers)
        $paras = pdf_blocks($pdfPath);
        $meta = ['title' => null, 'bench' => [], 'court_below' => null, 'pages' => count(pdf_pages($pdfPath))];
        $approx = true;
    }
    if (!$paras) throw new InvalidArgumentException('Could not read any text from this PDF (scanned PDFs are not supported)');
    $court = deciding_court($source);
    $title = $meta['title'] ?? 'Uploaded judgment';
    $result = summarise_paragraphs($paras, $title, $meta['bench'] ?? [], $meta['court_below'] ?? null, $length, 0, $court, $source);
    $brief = null;
    try { $brief = brief_from_paragraphs($paras, $title, heading_block($source))['brief']; } catch (Throwable) {} // key facts are a bonus; the summary stands without them
    $meta['heading_block'] = heading_block($source);
    $result['at_a_glance'] = at_a_glance($meta, $court, $paras, $brief);
    $result['uploaded'] = true;
    $result['approximate_paragraphs'] = $approx;
    $result['pages'] = $meta['pages'] ?? null;
    cache_put($cacheKey, json_encode($result, JSON_UNESCAPED_UNICODE));
    return $result;
}

// ---------------------------------------------------------------------------
// 2. Grounded Q&A (BM25 retrieval over paragraphs + case catalogue)
// ---------------------------------------------------------------------------
function search_paragraphs(string $query, int $limit = 12, ?int $caseId = null): array
{
    $q = fts_query($query);
    if ($q === '') return [];
    $sql = 'SELECT p.id, p.case_id, p.para_no, p.page_start, p.page_end, p.text, c.title, bm25(paragraphs_fts) AS score
            FROM paragraphs_fts JOIN paragraphs p ON p.id = paragraphs_fts.rowid JOIN cases c ON c.id = p.case_id
            WHERE paragraphs_fts MATCH ?' . ($caseId ? ' AND p.case_id = ?' : '') . ' ORDER BY score LIMIT ?';
    $s = db()->prepare($sql);
    $s->execute($caseId ? [$q, $caseId, $limit] : [$q, $limit]);
    return $s->fetchAll();
}

function catalogue(): string
{
    $lines = [];
    foreach (db()->query('SELECT c.*, b.json AS brief FROM cases c LEFT JOIN briefs b ON b.case_id = c.id ORDER BY c.id') as $c) {
        $b = $c['brief'] ? json_decode($c['brief'], true) : [];
        $lines[] = sprintf('C%d: %s | %s | bench: %s | decided: %s | outcome: %s | reported: %s | area: %s',
            $c['id'], $c['title'], $b['parties'] ?? '', implode(', ', json_decode($c['bench'] ?: '[]', true)),
            $c['decision_date'] ?? '?', $c['outcome_label'], $c['reported'] === null ? '?' : ($c['reported'] ? 'yes' : 'no'),
            $b['subject_area'] ?? '');
    }
    return implode("\n", $lines);
}

function answer_question(string $question, ?int $caseId = null): array
{
    $hits = search_paragraphs($question, 12, $caseId);
    $context = [];
    foreach ($hits as $h) {
        $pages = $h['page_start'] == $h['page_end'] ? "p.{$h['page_start']}" : "pp.{$h['page_start']}-{$h['page_end']}";
        $context[] = "[C{$h['case_id']} ¶{$h['para_no']} | {$h['title']} | {$pages}] {$h['text']}";
    }
    $system = "You answer legal questions using ONLY the judgments of the Federal Constitutional Court of Pakistan provided.\n"
        . "- Cite every legal statement with the case and paragraph exactly as shown, e.g. [C3 ¶7].\n"
        . "- You may use the CASE CATALOGUE for questions about which cases exist, judges, dates and outcomes (cite as [C3]).\n"
        . "- If the excerpts do not answer the question, say clearly that the available judgments do not address it. Do not use outside knowledge.\n"
        . "- Never cite a case or reported citation that is not in the excerpts.
" . PLAIN_ENGLISH;
    $prompt = "CASE CATALOGUE:\n" . catalogue() . "\n\nRELEVANT EXCERPTS:\n\n" . ($context ? implode("\n\n", $context) : '(no matching paragraphs found)')
        . "\n\nQUESTION: {$question}";
    $text = gemini($system, $prompt, null, 0.2);
    $check = check_citations($text, allowed_map($hits)) + ['unverified_details' => verify_facts($text, implode("\n", array_column($hits, 'text')) . "\n" . catalogue()
        . "\nFederal Constitutional Court of Pakistan")]; // every judgment is the FCCP's, though the paragraphs rarely repeat the name
    $scopeCases = array_values(array_unique(array_map(fn($h) => $h['title'], $hits)));
    $total = (int) db()->query('SELECT COUNT(*) FROM cases')->fetchColumn();
    $scope = $caseId ? ['mode' => 'one', 'label' => 'Searched only ' . (get_case($caseId)['title'] ?? "case {$caseId}")]
        : ['mode' => 'all', 'label' => "Searched all {$total} judgments; the answer drew on " . count($scopeCases) . ' of them'];
    return ['scope' => $scope, 'answer' => $text, 'retrieved' => array_map(fn($h) => ['case_id' => $h['case_id'], 'para_no' => $h['para_no'], 'title' => $h['title'], 'page' => $h['page_start']], $hits)] + $check;
}

// ---------------------------------------------------------------------------
// 3. Precedent analysis
// ---------------------------------------------------------------------------

/** Turn pasted text or an uploaded PDF into numbered paragraphs. */
function paragraphs_from_input(?string $text, ?string $pdfPath): array
{
    if ($pdfPath) {
        try {
            return parse_judgment($pdfPath)['paragraphs'];
        } catch (Throwable) {
            return pdf_blocks($pdfPath);
        }
    }
    $chunks = preg_split('/\n\s*\n/u', trim((string) $text));
    if (count($chunks) < 3) $chunks = preg_split('/(?<=[.!?])\s+(?=[A-Z])/u', trim((string) $text)); // one blob -> sentences
    $paras = [];
    foreach (array_values(array_filter(array_map('squash', $chunks))) as $i => $c) {
        $paras[] = ['para_no' => $i + 1, 'page_start' => 1, 'page_end' => 1, 'text' => $c];
    }
    return $paras;
}

/**
 * Stage 1 - candidate generation (recall): issue-level BM25 + weighted overlap of specific provisions.
 * Provisions found in most judgments (e.g. Art. 185(3)/175-F) get almost no weight.
 */
function precedent_candidates(array $newBrief, ?int $excludeCaseId, int $k = 8): array
{
    $db = db();
    $cases = $db->query('SELECT c.id, c.title FROM cases c JOIN briefs b ON b.case_id = c.id')->fetchAll();
    $n = max(1, count($cases));

    // provision document frequency -> IDF weights
    $caseProvs = [];
    foreach ($db->query('SELECT case_id, provisions FROM issues') as $r) {
        foreach (json_decode($r['provisions'], true) as $p) $caseProvs[$r['case_id']][$p] = true;
    }
    $df = [];
    foreach ($caseProvs as $set) foreach ($set as $p => $_) $df[$p] = ($df[$p] ?? 0) + 1;
    $idf = fn(string $p) => log(($n + 1) / (($df[$p] ?? 0) + 0.5));

    $newProvs = [];
    foreach ($newBrief['issues'] ?? [] as $iss) foreach ($iss['provisions'] ?? [] as $p) $newProvs[provision_key($p)] = true;
    $newWeight = array_sum(array_map($idf, array_keys($newProvs))) ?: 1;

    // issue-level BM25
    $query = fts_query(implode(' ', array_map('issue_search_text', $newBrief['issues'] ?? [])), 60);
    $bm = [];
    if ($query !== '') {
        $s = $db->prepare('SELECT i.case_id, bm25(issues_fts) AS score FROM issues_fts JOIN issues i ON i.id = issues_fts.rowid
                           WHERE issues_fts MATCH ?');
        $s->execute([$query]);
        foreach ($s->fetchAll() as $r) { // bm25() is negative; flip so higher = better, keep the best issue per case
            $bm[$r['case_id']] = max($bm[$r['case_id']] ?? 0, -$r['score']);
        }
    }
    $bmMax = $bm ? max($bm) : 1;
    // Same kind of legal question / same area of law is strong evidence; cheap to compare from the briefs.
    $newTypes = array_unique(array_column($newBrief['issues'] ?? [], 'issue_type'));
    $newArea = mb_strtolower($newBrief['subject_area'] ?? '');
    $caseInfo = [];
    foreach ($db->query('SELECT case_id, issue_type FROM issues') as $r) $caseInfo[$r['case_id']]['types'][] = $r['issue_type'];
    foreach ($db->query('SELECT case_id, json FROM briefs') as $r) $caseInfo[$r['case_id']]['area'] = mb_strtolower(json_decode($r['json'], true)['subject_area'] ?? '');

    $rank = function (array $scores): array { // 1-based rank, ties share the better rank
        arsort($scores);
        $out = [];
        $i = 0;
        foreach ($scores as $id => $v) { $i++; $out[$id] = $v > 0 ? $i : null; }
        return $out;
    };
    $textScores = $provScores = [];
    foreach ($cases as $c) {
        if ((int) $c['id'] === $excludeCaseId) continue;
        $shared[$c['id']] = array_keys(array_intersect_key($newProvs, $caseProvs[$c['id']] ?? []));
        $provScores[$c['id']] = array_sum(array_map($idf, $shared[$c['id']])) / $newWeight;
        $textScores[$c['id']] = $bm[$c['id']] ?? 0;
    }
    $tr = $rank($textScores);
    $pr = $rank($provScores);

    $scored = [];
    foreach ($cases as $c) {
        $id = (int) $c['id'];
        if ($id === $excludeCaseId) continue;
        $typeMatch = (bool) array_intersect($newTypes, $caseInfo[$id]['types'] ?? []);
        // area words such as "tax", "land", "service" (filler like "law" or "and" would make every area match)
        $areaOf = fn(string $t) => array_filter(preg_split('/[^a-z]+/', $t), fn($w) => strlen($w) > 2 && !in_array($w, ['law', 'and', 'the', 'for', 'legal', 'other', 'matters'], true));
        $areaWords = $areaOf($newArea);
        $areaMatch = $areaWords && array_intersect($areaWords, $areaOf($caseInfo[$id]['area'] ?? ''));
        // reciprocal-rank fusion of the two retrieval signals + bonuses for same issue type / area of law
        $score = ($tr[$id] ? 1 / (10 + $tr[$id]) : 0) + ($pr[$id] ? 0.5 / (10 + $pr[$id]) : 0)
            + ($typeMatch ? 0.04 : 0) + ($areaMatch ? 0.04 : 0);
        $scored[] = ['case_id' => $id, 'title' => $c['title'], 'retrieval_score' => round($score, 4),
            'text_score' => round($textScores[$id] / ($bmMax ?: 1), 3), 'provision_score' => round($provScores[$id], 3),
            'same_issue_type' => $typeMatch, 'same_area' => (bool) $areaMatch, 'shared_provisions' => $shared[$id]];
    }
    usort($scored, fn($a, $b) => $b['retrieval_score'] <=> $a['retrieval_score']);
    return array_slice($scored, 0, $k);
}

function assessment_schema(): array
{
    $paras = ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER']];
    return ['type' => 'OBJECT', 'properties' => [
        'assessments' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
            'candidate_id' => ['type' => 'INTEGER'],
            'label' => ['type' => 'STRING', 'enum' => ['directly_applicable', 'applicable_by_analogy', 'distinguishable', 'topically_related_only', 'potentially_conflicting']],
            'new_issue' => ['type' => 'STRING', 'description' => 'The issue of the new case being compared'],
            'precedent_issue' => ['type' => 'STRING', 'description' => 'The closest issue decided in the precedent'],
            'same_legal_question' => ['type' => 'STRING', 'enum' => ['identical', 'narrower', 'broader', 'analogous', 'different']],
            'provision_match' => ['type' => 'STRING', 'description' => 'Same provision, related provision, or no common provision - and which'],
            'material_facts_check' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'precedent_fact' => ['type' => 'STRING'],
                'in_new_case' => ['type' => 'STRING', 'enum' => ['present', 'absent', 'unknown']]], 'required' => ['precedent_fact', 'in_new_case']]],
            'applicable_principles' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'principle' => ['type' => 'STRING'], 'paras' => $paras], 'required' => ['principle', 'paras']]],
            'similarities' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            'distinctions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            'supporting_quote' => ['type' => 'STRING', 'description' => 'For any label other than topically_related_only: the EXACT words copied from the precedent paragraph(s) that carry the rule being relied on. Empty string for topically_related_only.'],
            'weight_note' => ['type' => 'STRING', 'description' => 'Precedential weight: reasoned judgment vs brief leave-refusal order, ratio vs obiter'],
            'explanation' => ['type' => 'STRING'],
            'paras' => $paras,
        ], 'required' => ['candidate_id', 'label', 'new_issue', 'precedent_issue', 'same_legal_question', 'provision_match',
            'material_facts_check', 'applicable_principles', 'similarities', 'distinctions', 'supporting_quote', 'weight_note', 'explanation', 'paras']]],
        'facts_needed' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'],
            'description' => 'Missing facts about the new case that would change the assessment'],
        'overall' => ['type' => 'STRING'],
    ], 'required' => ['assessments', 'facts_needed', 'overall']];
}

const PRECEDENT_SYSTEM = <<<TXT
You are a senior Pakistani lawyer deciding whether earlier judgments of the Federal Constitutional Court are genuine precedents for a new case.
Being in the same area of law (e.g. both tax, both service law) is NOT enough. Assess at the level of legal issues:
1. Is the legal question the same (identical / narrower / broader / analogous / different)?
2. Is the same statutory or constitutional provision being applied or interpreted?
3. For each material fact the precedent's holding depended on, is it present, absent or unknown in the new case?
4. Is the relevant statement ratio or obiter? Is the precedent a reasoned judgment or a brief leave-refusal order (low weight)?
Labels:
- directly_applicable: same legal question, same provision, material facts present.
- applicable_by_analogy: a DIFFERENT provision or context, but the precedent decided the same kind of legal question and its reasoning would logically carry over. Sharing a general theme (fairness, service law, "no fault of the employee", finality of litigation, discouraging repeated litigation, the general method of interpreting statutes) is NOT enough: you must state the specific legal rule from the precedent that transfers, and that rule must help answer the new case's legal question. Cite its paragraph(s).
- distinguishable: same or similar question but a material fact or condition differs, so the outcome may differ. Name the difference.
- topically_related_only: same subject area but a different legal question - NOT a precedent. Say why.
- potentially_conflicting: the precedent's reasoning points the opposite way to how the new case would need to be decided.
Be conservative: when unsure between applicable_by_analogy and topically_related_only, choose topically_related_only. Cite only the 1-3 paragraphs that actually carry the point, never every paragraph. For every label except topically_related_only you MUST copy, word for word, the sentence(s) from the precedent that carry the rule you rely on into supporting_quote; if you cannot find such words in the precedent, the label must be topically_related_only. Words that only describe the facts of that case, its bare outcome ("leave is refused"), or the parties' conduct are not a rule and cannot support any label.
The label must agree with your own checklist: if the legal question is "different", the label is topically_related_only; directly_applicable requires every material fact to be present or unknown, never absent.
Use ONLY the briefs and paragraphs supplied. Cite precedent paragraph numbers in 'paras' and 'applicable_principles'. Do not invent law.
Assess every candidate supplied, using its candidate_id.
Write 'explanation' as 2-3 plain sentences saying why this case is or is not a precedent. Write 'similarities' and 'distinctions' as short plain sentences.
TXT;

/**
 * Find the AI's quote in the cited paragraphs. A quote may join several passages with "..." - each passage must be found.
 * A passage that differs by about 1 word in 10 (a copying slip) is accepted, and the court's real wording is returned,
 * so what the user reads is always genuine text. Returns null when the words are not in the judgment.
 *
 * @param list<string> $texts the cited paragraphs
 * @return array{text: string, exact: bool}|null
 */
function locate_quote(string $quote, array $texts): ?array
{
    $norm = fn(string $t) => trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($t))));
    $pieces = array_values(array_filter(array_map($norm, preg_split('/\.{3,}|…|\[\s*\.+\s*\]/u', $quote)),
        fn($p) => $p !== '' && substr_count($p, ' ') >= 3)); // passages of 4+ words
    if (!$pieces) return null;

    // every paragraph as normalised words, each remembering which original word it came from
    $paras = [];
    foreach ($texts as $t) {
        $orig = preg_split('/\s+/u', trim($t), -1, PREG_SPLIT_NO_EMPTY);
        $nw = $owner = [];
        foreach ($orig as $i => $w) foreach (explode(' ', $norm($w)) as $part) if ($part !== '') { $nw[] = $part; $owner[] = $i; }
        $paras[] = ['orig' => $orig, 'nw' => $nw, 'owner' => $owner];
    }
    $span = fn(array $p, int $s, int $len) => implode(' ', array_slice($p['orig'], $p['owner'][$s], $p['owner'][$s + $len - 1] - $p['owner'][$s] + 1));

    $found = [];
    $exact = true;
    $total = 0;
    foreach ($pieces as $piece) {
        $q = explode(' ', $piece);
        $n = count($q);
        $best = null;
        foreach ($paras as $p) { // 1) exact match
            $hay = ' ' . implode(' ', $p['nw']) . ' ';
            if (($pos = strpos($hay, " {$piece} ")) !== false) {
                $best = ['score' => 1.0, 'text' => $span($p, substr_count(substr($hay, 0, $pos + 1), ' ') - 1, $n)];
                break;
            }
        }
        if (!$best && $n >= 10 && $n <= 120) { // 2) near-exact: tolerate a few slipped words
            foreach ($paras as $p) {
                $m = count($p['nw']);
                for ($len = $n - 2; $len <= $n + 2; $len++) {
                    for ($s = 0; $s + $len <= $m; $s++) {
                        $dict = [];
                        $enc = function (array $ws) use (&$dict) { $o = ''; foreach ($ws as $w) $o .= chr(1 + ($dict[$w] ??= count($dict))); return $o; };
                        $score = 1 - levenshtein($enc($q), $enc(array_slice($p['nw'], $s, $len))) / max($n, $len);
                        if (!$best || $score > $best['score']) $best = ['score' => $score, 'text' => $span($p, $s, $len)];
                    }
                }
            }
        }
        if (!$best || $best['score'] < 0.88) return null;
        $exact = $exact && $best['score'] === 1.0;
        $found[] = $best['text'];
        $total += $n;
    }
    return $total >= 6 ? ['text' => implode(' … ', $found), 'exact' => $exact] : null;
}

const REVIEW_SYSTEM = <<<TXT
You are a strict senior reviewer checking another lawyer's claimed precedents for a new case. Your job is to catch weak matches.
A false precedent misleads a lawyer more than a missed one, so be strict. Use ONLY the text given.
For each claimed precedent decide:
1. quote_is - what the quoted words from the earlier judgment actually are:
   legal_rule_or_holding = they state a rule of law, or the court's answer to a legal question, that could be applied to another case;
   fact_or_background = they describe what happened in that case; outcome_only = the bare result (e.g. "leave is refused");
   remark_on_conduct = a comment about the parties or their litigation behaviour; procedural_detail = what happens next procedurally.
2. rule_would_decide_new_question - if that rule were applied, would it decide or substantially guide the answer to one of the
   NEW case's legal questions? yes / partly (decides one element) / no.
   Direction does not matter: a rule that decides the new question AGAINST the person bringing it still decides it, so answer
   "yes" and keep the label. A precedent that defeats the new claim is often the most important one to find.
3. shared_only_a_theme - true if the connection is only a general theme or value (finality of litigation, fairness, protecting
   employees, how to interpret fiscal laws, discouraging repeated litigation, deference to the executive), not the same legal rule.
4. verdict - keep the label, or lower it to distinguishable or topically_related_only. Never raise a label.
Write 'reason' as one plain sentence a non-lawyer can understand.
TXT;

/**
 * Second, independent check of every claimed precedent (one extra Gemini call, only when something was rated relevant).
 * The reviewer can only lower labels, and code applies the rules - the reviewer's own verdict is one input, not the decision.
 */
function review_precedents(array $newBrief, array $assessments): array
{
    $claims = array_filter($assessments, fn($a) => $a['label'] !== 'topically_related_only');
    if (!$claims) return $assessments;
    $lines = [];
    foreach ($claims as $a) {
        $lines[] = "candidate_id={$a['candidate_id']} | proposed label: {$a['label']}\n  earlier judgment's legal question: {$a['precedent_issue']}\n"
            . "  quoted words: \"{$a['supporting_quote']}\"\n  claimed reason: {$a['explanation']}";
    }
    $questions = implode("\n", array_map(fn($i) => '- ' . $i['question'], $newBrief['issues'] ?? []));
    $schema = ['type' => 'OBJECT', 'properties' => ['reviews' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
        'candidate_id' => ['type' => 'INTEGER'],
        'quote_is' => ['type' => 'STRING', 'enum' => ['legal_rule_or_holding', 'fact_or_background', 'outcome_only', 'remark_on_conduct', 'procedural_detail']],
        'rule_would_decide_new_question' => ['type' => 'STRING', 'enum' => ['yes', 'partly', 'no']],
        'shared_only_a_theme' => ['type' => 'BOOLEAN'],
        'verdict' => ['type' => 'STRING', 'enum' => ['keep', 'distinguishable', 'topically_related_only']],
        'reason' => ['type' => 'STRING'],
    ], 'required' => ['candidate_id', 'quote_is', 'rule_would_decide_new_question', 'shared_only_a_theme', 'verdict', 'reason']]]], 'required' => ['reviews']];
    try {
        $res = gemini(REVIEW_SYSTEM . "\n" . PLAIN_ENGLISH, "NEW CASE - legal questions:\n{$questions}\n\nCLAIMED PRECEDENTS:\n" . implode("\n\n", $lines), $schema, 0.0);
    } catch (Throwable $e) {
        foreach ($assessments as &$a) if ($a['label'] !== 'topically_related_only') $a['review'] = ['error' => 'The second check could not run: ' . $e->getMessage()];
        unset($a);
        return $assessments;
    }
    $byId = [];
    foreach ($res['reviews'] ?? [] as $r) $byId[(int) $r['candidate_id']] ??= $r;
    $rank = ['directly_applicable' => 3, 'applicable_by_analogy' => 2, 'potentially_conflicting' => 2, 'distinguishable' => 1, 'topically_related_only' => 0];
    foreach ($assessments as &$a) {
        if ($a['label'] === 'topically_related_only') continue;
        $r = $byId[(int) $a['candidate_id']] ?? null;
        if (!$r) { $a['review'] = ['error' => 'The second check did not return a result for this case.']; continue; }
        $a['review'] = $r;
        $new = match (true) {
            $r['quote_is'] !== 'legal_rule_or_holding', $r['shared_only_a_theme'], $r['rule_would_decide_new_question'] === 'no' => 'topically_related_only',
            // "distinguishable" means the SAME question with a different key fact; an analogy the reviewer will not keep is no
            // precedent. If it is a real rule that "partly" helps, it is shown separately as a weaker link (see below).
            $a['label'] === 'applicable_by_analogy' && $r['verdict'] !== 'keep' => 'topically_related_only',
            $r['verdict'] === 'distinguishable' => 'distinguishable',
            $r['verdict'] === 'topically_related_only' => 'topically_related_only',
            default => $a['label'],
        };
        if (($rank[$new] ?? 0) < ($rank[$a['label']] ?? 0)) { // only ever lower
            // Tests showed the reviewer's answer for these varies between runs: a genuine rule that "partly" helps.
            // Do not call it a precedent, but do not bury it either.
            $a['weaker_link'] = $new === 'topically_related_only' && $r['quote_is'] === 'legal_rule_or_holding'
                && !$r['shared_only_a_theme'] && $r['rule_would_decide_new_question'] === 'partly';
            $a['original_label'] ??= $a['label'];
            $a['label'] = $new;
            $a['adjusted_reason'] = 'Changed by a second, independent check: ' . $r['reason'];
        }
    }
    unset($a);
    return $assessments;
}

function find_precedents(array $newBrief, ?int $excludeCaseId = null, int $k = 8): array
{
    $cands = precedent_candidates($newBrief, $excludeCaseId, $k);
    $blocks = [];
    $allowed = [];
    foreach ($cands as $c) {
        $brief = get_brief($c['case_id']);
        $case = get_case($c['case_id']);
        $paras = case_rows_for_citation($c['case_id']);
        foreach ($paras as $p) $allowed["{$c['case_id']}:{$p['para_no']}"] = $p;
        // include the paragraphs the brief's issues rely on, so the model can check the brief against the text
        $want = [];
        foreach ($brief['issues'] ?? [] as $iss) foreach ($iss['paras'] as $p) $want[$p] = true;
        $support = array_values(array_filter($paras, fn($p) => isset($want[$p['para_no']])));
        if (array_sum(array_map(fn($p) => mb_strlen($p['text']), $paras)) < 9000) $support = $paras; // short orders: send everything
        $supportText = mb_substr(render_paragraphs($support), 0, 12000);
        $blocks[] = "=== CANDIDATE candidate_id={$c['case_id']}: {$case['title']} (outcome: {$case['outcome_label']}; reported: "
            . ($case['reported'] ? 'yes' : 'no') . ")\nBRIEF: " . json_encode(array_intersect_key($brief, array_flip(
                ['parties', 'subject_area', 'procedural_posture', 'outcome', 'precedential_weight', 'issues', 'principles'])), JSON_UNESCAPED_UNICODE)
            . "\nSUPPORTING PARAGRAPHS:\n{$supportText}";
    }
    if (!$blocks) return ['candidates' => [], 'assessments' => [], 'overall' => 'No briefed cases available to compare.', 'facts_needed' => []];

    $newPart = json_encode(array_intersect_key($newBrief, array_flip(['parties', 'subject_area', 'procedural_posture', 'key_facts', 'issues'])), JSON_UNESCAPED_UNICODE);
    $result = gemini(PRECEDENT_SYSTEM . "
" . PLAIN_ENGLISH, "NEW CASE (structured):\n{$newPart}\n\nCANDIDATE PRECEDENTS:\n\n" . implode("\n\n", $blocks), assessment_schema());

    // grounding check on cited paragraphs + attach retrieval scores
    $byId = array_column($cands, null, 'case_id');
    $order = ['directly_applicable' => 0, 'applicable_by_analogy' => 1, 'distinguishable' => 2, 'potentially_conflicting' => 3, 'topically_related_only' => 4];
    $out = [];
    $seen = [];
    foreach ($result['assessments'] ?? [] as $a) {
        $id = (int) $a['candidate_id'];
        if (!isset($byId[$id]) || isset($seen[$id])) continue; // a case we did not supply, or a duplicate
        $seen[$id] = true;

        // Consistency: the label must agree with the checklist the model itself filled in (a test caught a case
        // marked "directly applicable" although the model had found 2 of its 3 key facts absent).
        $absent = array_filter($a['material_facts_check'] ?? [], fn($f) => ($f['in_new_case'] ?? '') === 'absent');
        $fix = match (true) {
            ($a['same_legal_question'] ?? '') === 'different' && $a['label'] !== 'topically_related_only'
                => ['topically_related_only', 'the AI itself found that the legal question is different'],
            $a['label'] === 'directly_applicable' && $absent
                => ['distinguishable', 'the AI itself found that ' . count($absent) . ' key fact(s) of the old case are missing in the new one'],
            $a['label'] === 'directly_applicable' && ($a['same_legal_question'] ?? '') === 'analogous'
                => ['applicable_by_analogy', 'the AI itself found the legal question only analogous, not the same'],
            default => null,
        };
        if ($fix) {
            $a['original_label'] = $a['label'];
            $a['label'] = $fix[0];
            $a['adjusted_reason'] = "Changed automatically: {$fix[1]}.";
        }

        $citations = [];
        $invalid = [];
        $paraList = $a['paras'];
        foreach ($a['applicable_principles'] as $pr) $paraList = array_merge($paraList, $pr['paras']);
        foreach (array_unique($paraList) as $p) {
            $row = $allowed["{$id}:{$p}"] ?? null;
            if ($row) $citations[] = ['case_id' => $id, 'para_no' => (int) $p, 'page' => (int) $row['page_start']];
            else $invalid[] = (int) $p;
        }
        // Verify the quoted rule really appears in the cited paragraphs of that precedent; otherwise downgrade.
        $a['quote_verified'] = null;
        if ($a['label'] !== 'topically_related_only') {
            $texts = [];
            foreach (array_unique(array_merge($a['paras'], ...array_map(fn($pr) => $pr['paras'], $a['applicable_principles']))) as $p) {
                if (isset($allowed["{$id}:{$p}"])) $texts[] = $allowed["{$id}:{$p}"]['text'];
            }
            $found = locate_quote((string) ($a['supporting_quote'] ?? ''), $texts);
            // A bare operative order ("leave is refused and the petition is dismissed") appears in many judgments but
            // states no legal rule, so it cannot support a match.
            $quote = $found ? mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $found['text'])) : '';
            $boilerplate = mb_strlen($quote) < 140 && preg_match('/^(?:\w+\s+){0,6}?(?:leave(?: to appeal)? (?:is |stands )?(?:refused|declined|granted)|(?:petition|appeal)s? (?:is |are |stands? )?(?:accordingly )?(?:dismissed|allowed|disposed of))\b/u', $quote)
                && !preg_match('/\b(?:because|since|as|unless|where|when|cannot|must|not)\b/u', $quote);
            $a['quote_verified'] = $found && !$boilerplate;
            if ($found) {
                // Always show the court's real words, never the model's copy of them.
                if (!$found['exact']) $a['quote_as_given_by_ai'] = $a['supporting_quote'];
                $a['supporting_quote'] = $found['text'];
            }
            if (!$a['quote_verified']) {
                $a['original_label'] ??= $a['label'];
                $a['label'] = 'topically_related_only';
                $a['adjusted_reason'] = 'Changed automatically: the AI could not quote words from the cited paragraphs that support this match.';
            }
        }
        // The model sometimes says "Candidate 7"; the screen says "C7". Never touch the verified quote.
        $fixName = function ($v) use (&$fixName) {
            if (is_string($v)) return preg_replace('/\bCandidate[_ ]?(?:id[ =]?)?(\d+)\b/i', 'C$1', $v);
            return is_array($v) ? array_map($fixName, $v) : $v;
        };
        foreach ($a as $f => $v) if ($f !== 'supporting_quote') $a[$f] = $fixName($v);
        $out[] = $a + ['title' => $byId[$id]['title'], 'retrieval' => $byId[$id], 'citations' => $citations, 'invalid_paras' => $invalid];
    }
    $out = review_precedents($newBrief, $out);

    // A shortlisted case the model skipped is still shown, clearly marked, instead of silently disappearing.
    foreach ($cands as $c) {
        if (isset($seen[$c['case_id']])) continue;
        $out[] = ['candidate_id' => $c['case_id'], 'label' => 'topically_related_only', 'not_assessed' => true,
            'explanation' => 'The AI did not return an assessment for this case, so it was not checked. Run the comparison again if it matters.',
            'new_issue' => '', 'precedent_issue' => '', 'same_legal_question' => '', 'provision_match' => '', 'material_facts_check' => [],
            'applicable_principles' => [], 'similarities' => [], 'distinctions' => [], 'supporting_quote' => '', 'weight_note' => '', 'paras' => [],
            'quote_verified' => null, 'title' => $c['title'], 'retrieval' => $c, 'citations' => [], 'invalid_paras' => []];
    }
    usort($out, fn($x, $y) => ($order[$x['label']] ?? 9) <=> ($order[$y['label']] ?? 9));
    // The summary is built from the FINAL labels (after verification), not from the model's own overall text.
    $names = ['directly_applicable' => 'directly applicable', 'applicable_by_analogy' => 'applicable by analogy', 'distinguishable' => 'distinguishable',
        'potentially_conflicting' => 'potentially conflicting', 'topically_related_only' => 'topically related only (not a precedent)'];
    $groups = [];
    foreach ($out as $a) $groups[$a['label']][] = 'C' . $a['candidate_id'];
    $parts = [];
    foreach ($names as $k => $n) if (!empty($groups[$k])) $parts[] = implode(', ', $groups[$k]) . ': ' . $n;
    $relevant = array_diff(array_keys($groups), ['topically_related_only']);
    $overall = ($relevant ? '' : 'No verified precedent found in the corpus. ') . 'Final labels after quote verification - ' . implode('; ', $parts) . '.';
    return ['candidates' => $cands, 'assessments' => $out, 'facts_needed' => $result['facts_needed'] ?? [], 'overall' => $overall];
}

/** Full pipeline for a new case: text/PDF -> brief -> candidates -> issue-level assessment. */
function analyse_new_case(?string $text, ?string $pdfPath, string $label = 'New case'): array
{
    $paras = paragraphs_from_input($text, $pdfPath);
    if (!$paras) throw new InvalidArgumentException('No text supplied');
    $b = brief_from_paragraphs($paras, $label);
    return ['new_case_brief' => $b['brief'], 'brief_warnings' => $b['warnings']] + find_precedents($b['brief']);
}

/** Leave-one-out: treat a stored case as if it were new, and search the rest of the corpus. */
function precedents_for_existing(int $caseId): array
{
    $brief = get_brief($caseId) ?? throw new InvalidArgumentException('Case has no brief yet - run php brief.php');
    return ['new_case_brief' => $brief, 'brief_warnings' => []] + find_precedents($brief, $caseId);
}
