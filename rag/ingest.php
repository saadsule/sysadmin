<?php
/**
 * Step 1: parse every PDF in files/ into the SQLite database (no AI involved).
 *
 *   php ingest.php            ingest new PDFs
 *   php ingest.php --fresh    rebuild from scratch (keeps nothing)
 */

declare(strict_types=1);

require __DIR__ . '/src/ingest.php';

if (in_array('--fresh', $argv, true) && is_file(ROOT . '/data.sqlite')) {
    unlink(ROOT . '/data.sqlite');
}

// --refresh: re-read the stored PDFs after a parser fix, without losing the AI briefs.
if (in_array('--refresh', $argv, true)) {
    foreach (db()->query('SELECT id, file, title FROM cases ORDER BY id')->fetchAll() as $c) {
        $r = refresh_case((int) $c['id'], ROOT . '/files/' . $c['file']);
        printf("  C%-3d %-32s %s\n", $c['id'], $c['title'], $r);
    }
    exit("Done.\n");
}

$files = glob(ROOT . '/files/*.pdf');
echo 'Found ' . count($files) . " PDFs\n";

foreach ($files as $file) {
    try {
        $r = ingest_pdf($file);
    } catch (Throwable $e) {
        echo '  FAILED ' . basename($file) . ': ' . $e->getMessage() . "\n";
        continue;
    }
    if ($r['status'] === 'exists') {
        echo '  skip (already ingested) ' . basename($file) . "\n";
        continue;
    }
    $m = $r['meta'];
    printf("  #%d %-32s %2d pages, %3d paras, %3d citations, outcome: %s, reported: %s\n",
        $r['case_id'], $m['title'] ?? '(no title)', $r['pages'], $r['paragraphs'], $r['citations'],
        $m['outcome_label'], $m['reported'] === null ? '?' : ($m['reported'] ? 'yes' : 'no'));
}

echo "Done. Next: php brief.php (needs GEMINI_API_KEY in .env)\n";
