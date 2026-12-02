<?php
/**
 * Step 2: build the structured case brief for every ingested case (uses Gemini, run once).
 *
 *   php brief.php             brief cases that have none yet
 *   php brief.php --force     rebuild all briefs
 *   php brief.php 7           (re)build the brief for case #7 only
 */

declare(strict_types=1);

require __DIR__ . '/src/brief.php';

$force = in_array('--force', $argv, true);
$only = array_values(array_filter(array_slice($argv, 1), 'ctype_digit'));

$ids = db()->query('SELECT id, title FROM cases ORDER BY id')->fetchAll();
foreach ($ids as $c) {
    $id = (int) $c['id'];
    if ($only && !in_array((string) $id, $only, true)) continue;
    if (!$force && !$only && get_brief($id)) {
        echo "  skip #{$id} (brief exists)\n";
        continue;
    }
    echo "  #{$id} {$c['title']} ... ";
    try {
        $t = microtime(true);
        $r = generate_brief($id);
        printf("%d issues, %d warnings (%.0fs)\n", count($r['brief']['issues'] ?? []), count($r['warnings']), microtime(true) - $t);
        foreach ($r['warnings'] as $w) echo "      ! {$w}\n";
    } catch (Throwable $e) {
        echo 'FAILED: ' . $e->getMessage() . "\n";
    }
    sleep(4); // stay under the free-tier requests-per-minute limit
}
