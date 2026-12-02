<?php
/**
 * Shared helpers: config, database, Gemini client, small utilities.
 */

declare(strict_types=1);

const ROOT = __DIR__ . '/..';

// ---------------------------------------------------------------------------
// Config (.env)
// ---------------------------------------------------------------------------
function env(string $key, ?string $default = null): ?string
{
    static $vars = null;
    if ($vars === null) {
        $vars = [];
        $file = ROOT . '/.env';
        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
                [$k, $v] = explode('=', $line, 2);
                $vars[trim($k)] = trim(trim($v), "\"'");
            }
        }
    }
    $v = getenv($key);
    if ($v !== false && $v !== '') return $v;
    return ($vars[$key] ?? '') !== '' ? $vars[$key] : $default;
}

// ---------------------------------------------------------------------------
// Database (SQLite + FTS5 for BM25 keyword search)
// ---------------------------------------------------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . ROOT . '/data.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS cases (
            id INTEGER PRIMARY KEY,
            sha256 TEXT UNIQUE NOT NULL,
            file TEXT NOT NULL,
            title TEXT,
            case_numbers TEXT,      -- JSON array of every case number in the heading
            court_below TEXT,
            impugned_date TEXT,
            bench TEXT,             -- JSON array of judges
            author TEXT,
            hearing_date TEXT,
            decision_date TEXT,
            reported INTEGER,       -- 1 approved for reporting, 0 not approved, NULL unknown
            outcome TEXT,           -- final paragraph (the operative order)
            outcome_label TEXT,
            pages INTEGER,
            words INTEGER
        );
        CREATE TABLE IF NOT EXISTS paragraphs (
            id INTEGER PRIMARY KEY,
            case_id INTEGER NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
            para_no INTEGER NOT NULL,
            page_start INTEGER NOT NULL,
            page_end INTEGER NOT NULL,
            text TEXT NOT NULL,
            UNIQUE(case_id, para_no)
        );
        CREATE VIRTUAL TABLE IF NOT EXISTS paragraphs_fts USING fts5(
            text, content='paragraphs', content_rowid='id', tokenize='porter unicode61'
        );
        CREATE TABLE IF NOT EXISTS refs (
            id INTEGER PRIMARY KEY,
            case_id INTEGER NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
            para_no INTEGER NOT NULL,
            kind TEXT NOT NULL,     -- 'statute' or 'citation'
            ref TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS briefs (
            case_id INTEGER PRIMARY KEY REFERENCES cases(id) ON DELETE CASCADE,
            json TEXT NOT NULL,
            warnings TEXT,
            model TEXT,
            created_at TEXT
        );
        CREATE TABLE IF NOT EXISTS issues (
            id INTEGER PRIMARY KEY,
            case_id INTEGER NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
            idx INTEGER NOT NULL,
            question TEXT NOT NULL,
            issue_type TEXT,
            provisions TEXT,        -- JSON array of normalised provision keys
            search_text TEXT NOT NULL
        );
        CREATE VIRTUAL TABLE IF NOT EXISTS issues_fts USING fts5(
            search_text, content='issues', content_rowid='id', tokenize='porter unicode61'
        );
        CREATE TABLE IF NOT EXISTS cache (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL,
            created_at TEXT
        );
    SQL);
    return $pdo;
}

function cache_get(string $key): ?string
{
    $s = db()->prepare('SELECT value FROM cache WHERE key = ?');
    $s->execute([$key]);
    $v = $s->fetchColumn();
    return $v === false ? null : $v;
}

function cache_put(string $key, string $value): void
{
    db()->prepare('INSERT OR REPLACE INTO cache(key, value, created_at) VALUES (?, ?, datetime("now"))')
        ->execute([$key, $value]);
}

// ---------------------------------------------------------------------------
// Gemini client (free tier, REST)
// ---------------------------------------------------------------------------
final class GeminiException extends RuntimeException {}

/**
 * Call Gemini generateContent. Returns decoded JSON when $schema is given, otherwise text.
 *
 * @param string     $system  system instruction
 * @param string     $prompt  user prompt
 * @param array|null $schema  Gemini responseSchema (OpenAPI subset) for structured JSON output
 */
function gemini(string $system, string $prompt, ?array $schema = null, float $temperature = 0.1): mixed
{
    $key = env('GEMINI_API_KEY');
    if (!$key) throw new GeminiException('GEMINI_API_KEY is not set in .env');
    $model = env('GEMINI_MODEL', 'gemini-2.5-flash');
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

    $config = ['temperature' => $temperature, 'maxOutputTokens' => 16384];
    if ($schema) {
        $config['responseMimeType'] = 'application/json';
        $config['responseSchema'] = $schema;
    }
    $body = json_encode([
        'systemInstruction' => ['parts' => [['text' => $system]]],
        'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
        'generationConfig' => $config,
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    for ($attempt = 1; ; $attempt++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "x-goog-api-key: {$key}"],
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_TIMEOUT => 240,
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) throw new GeminiException("Network error: {$err}");
        $res = json_decode($raw, true);

        // Free tier is rate limited: back off and retry on 429 / 503.
        if (in_array($code, [429, 500, 503], true) && $attempt < 4) {
            $wait = 20 * $attempt;
            foreach ($res['error']['details'] ?? [] as $d) {
                if (isset($d['retryDelay'])) $wait = max($wait, (int) $d['retryDelay'] + 1);
            }
            if (PHP_SAPI === 'cli') fwrite(STDERR, "  Gemini {$code}, retrying in {$wait}s...\n");
            sleep(min($wait, 90));
            continue;
        }
        if ($code !== 200) {
            throw new GeminiException("Gemini HTTP {$code}: " . ($res['error']['message'] ?? substr((string) $raw, 0, 300)));
        }
        $cand = $res['candidates'][0] ?? null;
        $text = '';
        foreach ($cand['content']['parts'] ?? [] as $p) {
            if (empty($p['thought'])) $text .= $p['text'] ?? '';
        }
        if ($text === '') {
            throw new GeminiException('Empty response (finishReason: ' . ($cand['finishReason'] ?? 'unknown') . ')');
        }
        if (!$schema) return $text;
        $json = json_decode($text, true);
        if (!is_array($json)) throw new GeminiException('Model did not return valid JSON');
        return $json;
    }
}

// ---------------------------------------------------------------------------
// Utilities
// ---------------------------------------------------------------------------
function squash(string $s): string
{
    return trim(preg_replace('/\s+/u', ' ', $s));
}

/** Render paragraphs as "[¶n | p.x] text" lines for prompts. */
function render_paragraphs(array $paras, string $prefix = ''): string
{
    $out = [];
    foreach ($paras as $p) {
        $pages = $p['page_start'] == $p['page_end'] ? "p.{$p['page_start']}" : "pp.{$p['page_start']}-{$p['page_end']}";
        $out[] = "[{$prefix}¶{$p['para_no']} | {$pages}] {$p['text']}";
    }
    return implode("\n\n", $out);
}

function case_paragraphs(int $caseId): array
{
    $s = db()->prepare('SELECT para_no, page_start, page_end, text FROM paragraphs WHERE case_id = ? ORDER BY para_no');
    $s->execute([$caseId]);
    return $s->fetchAll();
}

function get_case(int $caseId): ?array
{
    $s = db()->prepare('SELECT * FROM cases WHERE id = ?');
    $s->execute([$caseId]);
    return $s->fetch() ?: null;
}

function get_brief(int $caseId): ?array
{
    $s = db()->prepare('SELECT json FROM briefs WHERE case_id = ?');
    $s->execute([$caseId]);
    $j = $s->fetchColumn();
    return $j ? json_decode($j, true) : null;
}

/** Normalise a provision string to a comparable key, e.g. "Article 199(1)(c)" -> "art199(1)(c)". */
function provision_key(string $p): string
{
    $p = mb_strtolower($p);
    $p = preg_replace('/\b(articles?|art)\b\.?/', 'art', $p);
    $p = preg_replace('/\b(sections?|sec|s)\b\.?/', 's', $p);
    $p = preg_replace('/\b(order)\b/', 'o', $p);
    $p = preg_replace('/\b(rules?|r)\b\.?/', 'r', $p);
    $p = preg_replace('/\bthe\b|\bof\b|islamic republic|pakistan|[,.]/', '', $p);
    return preg_replace('/\s+/', '', $p);
}

/** Turn free text into a safe FTS5 OR query of meaningful words. */
function fts_query(string $text, int $maxTerms = 40): string
{
    static $stop = null;
    $stop ??= array_flip(explode(' ', 'a an and are as at be been by can could did do does for from had has have he her his i if in into is it its may might must no not of on or our shall should so such than that the their them then there these they this those to under upon was we were what when where whether which while who whom why will with would you your court learned counsel petitioner petitioners respondent respondents case matter judgment order high also said any all being made other constitution constitutional islamic republic pakistan art article articles section sections act ordinance rules rule leave appeal petition writ whether held federal provincial government authority impugned respondent'));
    preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\-]{1,}/u', mb_strtolower($text), $m);
    $terms = [];
    foreach ($m[0] as $w) {
        $w = trim($w, '-');
        if (mb_strlen($w) < 3 || isset($stop[$w])) continue;
        $terms[$w] = true;
        if (count($terms) >= $maxTerms) break;
    }
    return implode(' OR ', array_map(fn($t) => '"' . str_replace('"', '', (string) $t) . '"', array_keys($terms)));
}
