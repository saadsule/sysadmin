<?php
/**
 * Add one PDF to the collection (used by ingest.php on the command line and by the web "Add to collection" button).
 * Rule-based only - no AI. Building the case brief is a separate step (generate_brief()).
 */

declare(strict_types=1);

require_once __DIR__ . '/extract.php';

/**
 * @return array{status: 'added'|'exists', case_id: int, title: ?string, paragraphs?: int, pages?: int, citations?: int}
 * @throws RuntimeException when the PDF cannot be parsed (the file is not kept in that case)
 */
function ingest_pdf(string $file): array
{
    $db = db();
    $sha = hash_file('sha256', $file);

    $exists = $db->prepare('SELECT id, title FROM cases WHERE sha256 = ?');
    $exists->execute([$sha]);
    if ($row = $exists->fetch()) return ['status' => 'exists', 'case_id' => (int) $row['id'], 'title' => $row['title']];

    $doc = parse_judgment($file); // throws if it does not look like a judgment
    $m = $doc['meta'];

    // keep the original under files/<sha256>.pdf (same naming as the FCCP website)
    $dest = ROOT . '/files/' . $sha . '.pdf';
    if (!is_file($dest)) {
        if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0777, true);
        copy($file, $dest);
    }

    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO cases (sha256, file, title, case_numbers, court_below, impugned_date, bench, author,
                        hearing_date, decision_date, reported, outcome, outcome_label, pages, words)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([
                $sha, basename($dest), $m['title'], json_encode($m['case_numbers']), $m['court_below'], $m['impugned_date'],
                json_encode($m['bench'], JSON_UNESCAPED_UNICODE), $m['author'], $m['hearing_date'], $m['decision_date'],
                $m['reported'], $m['outcome'], $m['outcome_label'], $m['pages'], $m['words'],
            ]);
        $caseId = (int) $db->lastInsertId();

        $ins = $db->prepare('INSERT INTO paragraphs (case_id, para_no, page_start, page_end, text) VALUES (?,?,?,?,?)');
        $fts = $db->prepare('INSERT INTO paragraphs_fts (rowid, text) VALUES (?, ?)');
        foreach ($doc['paragraphs'] as $p) {
            $ins->execute([$caseId, $p['para_no'], $p['page_start'], $p['page_end'], $p['text']]);
            $fts->execute([(int) $db->lastInsertId(), $p['text']]);
        }
        $ref = $db->prepare('INSERT INTO refs (case_id, para_no, kind, ref) VALUES (?,?,?,?)');
        foreach ($doc['refs'] as $r) $ref->execute([$caseId, $r['para_no'], $r['kind'], $r['ref']]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }

    return ['status' => 'added', 'case_id' => $caseId, 'title' => $m['title'], 'paragraphs' => count($doc['paragraphs']),
        'pages' => $m['pages'], 'citations' => count(array_filter($doc['refs'], fn($r) => $r['kind'] === 'citation')),
        'meta' => $m];
}

/**
 * Re-parse a stored PDF (after a parser fix) and update its metadata, paragraph text and references in place.
 * The AI brief cites paragraph numbers, so the update is refused if any paragraph number or page would change.
 */
function refresh_case(int $caseId, string $file): string
{
    $db = db();
    $doc = parse_judgment($file);
    $m = $doc['meta'];
    $old = $db->prepare('SELECT id, para_no, page_start, page_end, text FROM paragraphs WHERE case_id = ? ORDER BY para_no');
    $old->execute([$caseId]);
    $old = $old->fetchAll();
    // The brief cites paragraph NUMBERS (pages are always looked up fresh), so only the numbering must stay the same.
    if (array_map(fn($p) => (int) $p['para_no'], $old) !== array_map(fn($p) => (int) $p['para_no'], $doc['paragraphs'])) {
        return 'NOT UPDATED: paragraph numbering would change - re-ingest this case and run brief.php for it';
    }
    $pageMoves = [];
    $changed = 0;
    $db->beginTransaction();
    try {
        $db->prepare('UPDATE cases SET title=?, case_numbers=?, court_below=?, impugned_date=?, bench=?, author=?, hearing_date=?,
                        decision_date=?, reported=?, outcome=?, outcome_label=?, pages=?, words=? WHERE id=?')
            ->execute([$m['title'], json_encode($m['case_numbers']), $m['court_below'], $m['impugned_date'],
                json_encode($m['bench'], JSON_UNESCAPED_UNICODE), $m['author'], $m['hearing_date'], $m['decision_date'],
                $m['reported'], $m['outcome'], $m['outcome_label'], $m['pages'], $m['words'], $caseId]);
        $upd = $db->prepare('UPDATE paragraphs SET text = ?, page_start = ?, page_end = ? WHERE id = ?');
        $ftsDel = $db->prepare('DELETE FROM paragraphs_fts WHERE rowid = ?');
        $ftsIns = $db->prepare('INSERT INTO paragraphs_fts (rowid, text) VALUES (?, ?)');
        foreach ($doc['paragraphs'] as $i => $p) {
            $o = $old[$i];
            if ($o['text'] === $p['text'] && (int) $o['page_start'] === $p['page_start'] && (int) $o['page_end'] === $p['page_end']) continue;
            if ((int) $o['page_start'] !== $p['page_start'] || (int) $o['page_end'] !== $p['page_end']) {
                $pageMoves[] = "¶{$p['para_no']} p.{$o['page_start']}-{$o['page_end']} -> p.{$p['page_start']}-{$p['page_end']}";
            }
            $changed++;
            $upd->execute([$p['text'], $p['page_start'], $p['page_end'], $old[$i]['id']]);
            $ftsDel->execute([$old[$i]['id']]);
            $ftsIns->execute([$old[$i]['id'], $p['text']]);
        }
        $db->prepare('DELETE FROM refs WHERE case_id = ?')->execute([$caseId]);
        $ref = $db->prepare('INSERT INTO refs (case_id, para_no, kind, ref) VALUES (?,?,?,?)');
        foreach ($doc['refs'] as $r) $ref->execute([$caseId, $r['para_no'], $r['kind'], $r['ref']]);
        if ($changed) $db->prepare("DELETE FROM cache WHERE key LIKE ?")->execute(["summary:%:{$caseId}:%"]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    return "updated (metadata; {$changed} paragraph(s) changed" . ($changed ? ', cached summaries cleared' : '') . ')'
        . ($pageMoves ? "\n         page ranges corrected: " . implode('; ', $pageMoves) : '');
}
