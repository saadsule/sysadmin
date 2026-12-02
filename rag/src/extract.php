<?php
/**
 * PDF -> structured judgment (rule-based, no AI).
 *
 * Steps: pdftotext per page -> strip running page headers -> split header / body / footer
 * -> split numbered paragraphs (tracking page numbers) -> regex metadata and references.
 */

declare(strict_types=1);

require_once __DIR__ . '/lib.php';

const CASE_NO_RE = '/\b((?:F\.{0,2}\s?)?(?:C\.?\s?P\.?\s?L\.?\s?A|C\.?\s?R\.?\s?P|C\.?\s?M\.?\s?A|C\.?\s?As?|C\.?\s?P|Civil\s+Appeals?|Civil\s+Petitions?))\.?\s*(?:No(?:s|\(s\))?\.?\s*)?((?:\d{1,5}(?:-[A-Z])?\s*(?:,|&|and|to)\s*)*\d{1,5}(?:-[A-Z])?)\s*(?:of|\/)\s*(\d{4})/i';

/** Extract plain text pages using xpdf/poppler pdftotext (must be on PATH or set PDFTOTEXT in .env). */
function pdf_pages(string $pdf): array
{
    $bin = env('PDFTOTEXT', 'pdftotext');
    $cmd = escapeshellarg($bin) . ' -enc UTF-8 ' . escapeshellarg($pdf) . ' -';
    $out = shell_exec($cmd);
    if (!is_string($out) || trim($out) === '') {
        throw new RuntimeException("pdftotext returned no text for {$pdf} (scanned PDF? OCR not implemented)");
    }
    $pages = explode("\f", $out);
    if (trim(end($pages)) === '') array_pop($pages);
    return $pages;
}

/** Remove the running header (case number + page number) from the top of pages 2..n. */
function strip_running_headers(array $pages): array
{
    $isPageNo = fn(string $l) => (bool) preg_match('/^[\s\-:–]*\d{1,3}[\s\-:–]*$/u', $l);
    $norm = fn(string $l) => preg_replace('/[\s.]+\d{1,3}$/', '', squash($l));

    // The header text is the first non-page-number line at the top of page 2.
    $headerKey = null;
    if (count($pages) > 1) {
        foreach (preg_split('/\R/', $pages[1]) as $l) {
            if (trim($l) === '' || $isPageNo($l)) continue;
            if (mb_strlen(trim($l)) <= 90 && preg_match(CASE_NO_RE, $l)) $headerKey = $norm($l);
            break;
        }
    }
    foreach ($pages as $i => $page) {
        if ($i === 0) continue;
        $lines = preg_split('/\R/', $page);
        $removed = 0;
        foreach ($lines as $j => $l) {
            if (trim($l) === '') continue;
            if ($removed >= 2) break;
            if ($isPageNo($l) || ($headerKey !== null && $norm($l) === $headerKey)) {
                unset($lines[$j]);
                $removed++;
                continue;
            }
            break;
        }
        $pages[$i] = implode("\n", $lines);
    }
    return $pages;
}

/**
 * Parse one judgment PDF into metadata + numbered paragraphs.
 *
 * @return array{meta: array, paragraphs: list<array{para_no:int,page_start:int,page_end:int,text:string}>, refs: list<array>}
 */
function parse_judgment(string $pdf): array
{
    $pages = strip_running_headers(pdf_pages($pdf));

    // Join pages with page markers so paragraphs can be mapped back to pages.
    $full = '';
    foreach ($pages as $i => $p) $full .= "\n⟦P" . ($i + 1) . "⟧\n" . $p;

    // --- split header / body at the JUDGMENT / ORDER heading -------------------------
    if (!preg_match('/^\s*(?:(?:J\s?U\s?D\s?G\s?E?\s?M\s?E\s?N\s?T|SHORT ORDER|ORDER)(?=\s|$)|Judgment[ \t]*$)/mu', $full, $m, PREG_OFFSET_CAPTURE)) {
        throw new RuntimeException('Could not find JUDGMENT/ORDER heading');
    }
    $header = substr($full, 0, $m[0][1]);
    $body = substr($full, $m[0][1] + strlen($m[0][0]));

    // --- split numbered paragraphs ----------------------------------------------------
    // A marker "n." must follow sentence end / line start and be the next expected number,
    // which avoids false splits on dates, sub-lists and quoted numbering.
    $starts = [0 => 0];
    $expect = 2;
    $offset = 0;
    while (preg_match('/(?:^|(?<=[.;:”"’)\]\n]))\s*(?:⟦P\d+⟧\s*)?\b' . $expect . '\.\s*(?=[A-Z“"‘(\[]|⟦)/u', $body, $mm, PREG_OFFSET_CAPTURE, $offset)) {
        $pos = $mm[0][1];
        $starts[$expect - 1] = $pos;
        $offset = $pos + strlen($mm[0][0]);
        $expect++;
    }

    // Footer starts at the signature block / announcement after the last paragraph start.
    $lastStart = end($starts);
    $footerPos = strlen($body);
    foreach ([
        '/\n\s*(?:JUDGE|CHIEF JUSTICE)\s*(?:\n|$)/u',
        '/Announced in (?:the )?open court/iu',
        '/[‘\'`"]?\s*(?:NOT\s+)?APPROVED FOR REPORTING/iu',
        '/\n\s*Islamabad[,.]?\s*(?:\n|\d)/u',
    ] as $re) {
        if (preg_match($re, $body, $fm, PREG_OFFSET_CAPTURE, $lastStart) && $fm[0][1] < $footerPos) {
            $footerPos = $fm[0][1];
        }
    }
    $footer = substr($body, $footerPos);
    $body = substr($body, 0, $footerPos);

    // Page at the start of the body = last marker in the header.
    preg_match_all('/⟦P(\d+)⟧/u', $header, $hp);
    $page = (int) (end($hp[1]) ?: 1);

    $paragraphs = [];
    $nums = array_keys($starts);
    foreach ($nums as $k => $n) {
        $from = $starts[$n];
        $to = $nums[$k + 1] ?? null;
        $chunk = $to === null ? substr($body, $from) : substr($body, $from, $starts[$to] - $from);
        $pageStart = $page;
        // page markers inside this paragraph advance the page counter
        if (preg_match_all('/⟦P(\d+)⟧/u', $chunk, $pm)) $page = (int) end($pm[1]);
        // a paragraph that begins right at a page marker starts on that page
        if (preg_match('/^\s*⟦P(\d+)⟧/u', $chunk, $first)) $pageStart = (int) $first[1];
        $text = squash(preg_replace('/⟦P\d+⟧/u', ' ', $chunk));
        $text = preg_replace('/^' . ($n + 1) . '\.\s*/', '', $text); // drop the leading "n."
        if ($text === '') continue;
        $paragraphs[] = ['para_no' => $n + 1, 'page_start' => $pageStart, 'page_end' => $page, 'text' => $text];
    }

    $headerFlat = squash(preg_replace('/⟦P\d+⟧/u', ' ', $header));
    $footerFlat = squash(preg_replace('/⟦P\d+⟧/u', ' ', $footer));

    return [
        'meta' => extract_meta($headerFlat, $footerFlat, $paragraphs, count($pages)),
        'paragraphs' => $paragraphs,
        'refs' => extract_refs($paragraphs),
    ];
}

function extract_meta(string $header, string $footer, array $paras, int $pageCount): array
{
    // Case numbers in the heading (connected matters are listed together).
    preg_match_all(CASE_NO_RE, $header, $m, PREG_SET_ORDER);
    $numbers = [];
    foreach ($m as $x) {
        $type = strtoupper(preg_replace('/[\s.]/', '', $x[1]));
        $type = ['CIVILAPPEAL' => 'CA', 'CIVILAPPEALS' => 'CA', 'CAS' => 'CA', 'CIVILPETITION' => 'CP', 'CIVILPETITIONS' => 'CP'][$type] ?? $type;
        $pretty = implode('.', str_split($type)) . '.';
        // "35 to 43" is a range: list every number in it (small ranges only)
        $list = preg_replace_callback('/\b(\d{1,5})\s+to\s+(\d{1,5})\b/i', fn($r) => ($r[2] > $r[1] && $r[2] - $r[1] <= 60)
            ? implode(', ', range((int) $r[1], (int) $r[2])) : $r[0], $x[2]);
        foreach (preg_split('/\s*(?:,|&|and|to)\s*/i', $list) as $n) {
            // the running page header repeats numbers in other spellings: keep the first one only
            $numbers["{$n}/{$x[3]}"] ??= "{$pretty} No. {$n} of {$x[3]}";
        }
    }
    $numbers = array_values($numbers);
    $title = $numbers ? $numbers[0] . (count($numbers) > 1 ? ' etc.' : '') : null;

    // Bench: the judges listed after "Present:" (cut before the case number block).
    $bench = [];
    if (preg_match('/Present\s*:?\s*(.{0,250})/isu', $header, $pm)) {
        $b = preg_split('/\s(?:FCPLA|CPLA|F\.C\.|C\.|Civil|Crl|Constitution|SMC|No\.)|\[|[.…]{2,}/u', $pm[1])[0];
        $b = preg_replace('/,?\s*CHIEF\s+JUSTICE/iu', ' (CJ)', $b);
        foreach (preg_split('/\b(?:Mr\.?\s+)?JUSTICE\b/iu', $b) as $j) {
            $j = trim(squash($j), " ,");
            if ($j !== '') $bench[] = 'Justice ' . str_replace('(Cj)', '(CJ)', mb_convert_case($j, MB_CASE_TITLE));
        }
    }

    $courtBelow = $impugned = null;
    if (preg_match('/against the (?:impugned )?(?:judgments?|orders?)(?:\/orders?)? dated\s*([\d.\/-]+)\s*passed by (?:the |a )?(?:learned )?(?:Division Bench of |Single Bench of )?(?:the )?(.+?)(?:,|\s+in\s+|\])/iu', $header . ' ' . ($paras[0]['text'] ?? ''), $cm)) {
        $impugned = $cm[1];
        $courtBelow = trim($cm[2]);
    } elseif (preg_match('/against the (?:impugned )?(?:judgments?|orders?).{0,40}?dated\s*([\d.\/-]+).{0,300}?\b(?:passed by|of) (?:the )?((?:[A-Z][a-z]+ ){0,3}High Court(?: of [A-Z][a-z]+)?)/isu', $header, $cm)) {
        $impugned = $cm[1];
        $courtBelow = trim($cm[2]);
    }

    $hearing = preg_match('/Date of Hearings?\b.*?((?:\d{1,2},?\s*(?:and\s*)?)*[0-3]?\d[.\/-][01]?\d[.\/-]\d{4})/isu', $header, $hm) ? trim($hm[1]) : null;

    $decision = null;
    if (preg_match('/Announced in (?:the )?open court.*?([0-3]?\d[.\/-][01]?\d[.\/-]\d{4})/isu', $footer, $dm)) $decision = $dm[1];
    elseif (preg_match('/([0-3]?\d[.\/-][01]?\d[.\/-]\d{4})/u', $footer, $dm)) $decision = $dm[1];

    $reported = null;
    if (preg_match('/NOT\s+APPROVED\s+FOR\s+REPORTING/iu', $footer)) $reported = 0;
    elseif (preg_match('/APPROVED\s+FOR\s+REPORTING/iu', $footer)) $reported = 1;

    $author = null;
    if ($paras && preg_match('/^([A-Z][A-Za-z.\- ]{3,60}?),\s*(CJ|J)\b\.?/u', $paras[0]['text'], $am)) {
        $author = mb_convert_case(trim($am[1]), MB_CASE_TITLE) . ($am[2] === 'CJ' ? ' (CJ)' : ', J.');
    }

    $outcome = $paras ? end($paras)['text'] : null;
    $o = mb_strtolower((string) $outcome);
    $label = match (true) {
        str_contains($o, 'leave') && (str_contains($o, 'refused') || str_contains($o, 'declined')) => 'leave refused / dismissed',
        str_contains($o, 'converted into appeal') && str_contains($o, 'allowed') => 'leave granted, appeal allowed',
        str_contains($o, 'partly allowed') || str_contains($o, 'partially allowed') => 'partly allowed',
        str_contains($o, 'remand') => 'remanded',
        (bool) preg_match('/appeals? (?:are|is) allowed|allowed in the above terms|are allowed|is allowed/', $o) => 'allowed',
        (bool) preg_match('/(?:are|is) dismissed|stand dismissed/', $o) => 'dismissed',
        str_contains($o, 'upheld') => 'impugned order upheld',
        str_contains($o, 'disposed of') => 'disposed of',
        default => 'see operative paragraph',
    };

    $words = array_sum(array_map(fn($p) => str_word_count($p['text']), $paras));

    return [
        'title' => $title,
        'case_numbers' => $numbers,
        'court_below' => $courtBelow,
        'impugned_date' => $impugned,
        'bench' => $bench,
        'author' => $author,
        'hearing_date' => $hearing,
        'decision_date' => $decision,
        'reported' => $reported,
        'outcome' => $outcome,
        'outcome_label' => $label,
        'pages' => $pageCount,
        'words' => $words,
    ];
}

/** Statutory provisions and reported-case citations mentioned in each paragraph. */
function extract_refs(array $paras): array
{
    $refs = [];
    $statuteRe = '/\b(?:Articles?|Sections?|Order|Rules?)\s+\d+[A-Z]?(?:-[A-Z])?(?:\s*\(\s*[0-9a-zA-Z]+\s*\))*/u';
    $actRe = '/\b(?:the\s+)?((?:[A-Z][\w\'()&\-]*\s+){1,9}(?:Act|Ordinance|Order|Rules|Regulations|Code)),?\s+(1[89]\d\d|20\d\d)\b/u';
    $citeRe = '/\b(?:PLD\s+\d{4}\s+(?:SC|FSC|[A-Z][a-z]+)\s+\d+|\d{4}\s+(?:SCMR|PTD|CLC|YLR|MLD|PLC(?:\s*\(C\.S\.\))?|PCr\.?\s?LJ|CLD|SBLR|PTCL|CLR)\s+\d+|\(\d{4}\)\s+\d+\s+SCC\s+\d+|AIR\s+\d{4}\s+SC\s+\d+|\[\d{4}\]\s+\d+\s+[A-Z]{2,5}\s+\d+)/u';
    foreach ($paras as $p) {
        $seen = [];
        foreach ([['statute', $statuteRe, 0], ['statute', $actRe, 0], ['citation', $citeRe, 0]] as [$kind, $re, $g]) {
            preg_match_all($re, $p['text'], $m);
            foreach ($m[$g] as $r) {
                $r = squash(preg_replace('/^the\s+/i', '', $r));
                if (isset($seen[$kind . $r])) continue;
                $seen[$kind . $r] = true;
                $refs[] = ['para_no' => $p['para_no'], 'kind' => $kind, 'ref' => $r];
            }
        }
    }
    return $refs;
}


/**
 * Fallback when a PDF does not follow the usual judgment layout: split each page into blocks of about 1,200 characters.
 * Block numbers are NOT the court's paragraph numbers, but every block keeps its true page number.
 */
function pdf_blocks(string $pdf): array
{
    $paras = [];
    $n = 0;
    foreach (strip_running_headers(pdf_pages($pdf)) as $i => $page) {
        $text = squash($page);
        if ($text === '') continue;
        $buf = '';
        foreach (preg_split('/(?<=[.!?])\s+/u', $text) as $sentence) {
            $buf .= ($buf === '' ? '' : ' ') . $sentence;
            if (mb_strlen($buf) >= 1200) { $paras[] = ['para_no' => ++$n, 'page_start' => $i + 1, 'page_end' => $i + 1, 'text' => $buf]; $buf = ''; }
        }
        if ($buf !== '') $paras[] = ['para_no' => ++$n, 'page_start' => $i + 1, 'page_end' => $i + 1, 'text' => $buf];
    }
    return $paras;
}
