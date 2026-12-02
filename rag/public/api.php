<?php
/**
 * JSON API used by index.html.
 *
 *   GET  api.php?action=cases                       list cases (+ brief if available)
 *   GET  api.php?action=case&id=3                   one case with brief and paragraphs
 *   GET  api.php?action=pdf&id=3                    the original PDF (append #page=N to jump)
 *   POST api.php?action=summarise  {id, length}     length: one | two | detailed
 *   POST api.php?action=ask        {question, id?}
 *   POST api.php?action=precedents {id}             leave-one-out: stored case vs the rest
 *   POST api.php?action=analyse    text=... and/or file=<pdf> (multipart)
 *   POST api.php?action=summarise_upload  file=<pdf>, length=one|two|detailed (multipart; file is NOT stored)
 *   POST api.php?action=add_case   file=<pdf> (multipart): stores the PDF, ingests it and builds its case brief
 */

declare(strict_types=1);

require __DIR__ . '/../src/services.php';
require __DIR__ . '/../src/ingest.php';

set_time_limit(300);
$action = $_GET['action'] ?? '';
$input = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];

function respond(mixed $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** The uploaded PDF's temp path, after checking it really is a PDF. */
function uploaded_pdf(): string
{
    $f = $_FILES['file']['tmp_name'] ?? '';
    if (!$f || !is_uploaded_file($f)) respond(['error' => 'Choose a PDF file first'], 400);
    if (mime_content_type($f) !== 'application/pdf') respond(['error' => 'Only PDF files are supported'], 400);
    return $f;
}

try {
    switch ($action) {
        case 'cases':
            $rows = db()->query('SELECT c.id, c.title, c.bench, c.author, c.court_below, c.decision_date, c.reported,
                                        c.outcome_label, c.pages, b.json AS brief
                                 FROM cases c LEFT JOIN briefs b ON b.case_id = c.id ORDER BY c.id')->fetchAll();
            respond(array_map(function ($r) {
                $b = $r['brief'] ? json_decode($r['brief'], true) : null;
                $r['bench'] = json_decode($r['bench'] ?: '[]', true);
                $r['parties'] = $b['parties'] ?? null;
                $r['subject_area'] = $b['subject_area'] ?? null;
                $r['has_brief'] = (bool) $b;
                unset($r['brief']);
                return $r;
            }, $rows));

        case 'case':
            $id = (int) ($_GET['id'] ?? 0);
            $case = get_case($id) ?? respond(['error' => 'Unknown case'], 404);
            $case['bench'] = json_decode($case['bench'] ?: '[]', true);
            $case['case_numbers'] = json_decode($case['case_numbers'] ?: '[]', true);
            $case['brief'] = get_brief($id);
            $case['paragraphs'] = case_paragraphs($id);
            $refs = db()->prepare('SELECT para_no, kind, ref FROM refs WHERE case_id = ? ORDER BY para_no');
            $refs->execute([$id]);
            $case['refs'] = $refs->fetchAll();
            respond($case);

        case 'pdf':
            $case = get_case((int) ($_GET['id'] ?? 0));
            $path = $case ? ROOT . '/files/' . basename($case['file']) : null;
            if (!$path || !is_file($path)) respond(['error' => 'Not found'], 404);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . preg_replace('/[^\w.\- ]/', '_', $case['title']) . '.pdf"');
            readfile($path);
            exit;

        case 'summarise':
            respond(summarise_case((int) ($input['id'] ?? 0), (string) ($input['length'] ?? 'one'), !empty($input['refresh'])));

        case 'ask':
            $q = trim((string) ($input['question'] ?? ''));
            if ($q === '') respond(['error' => 'Empty question'], 400);
            respond(answer_question($q, !empty($input['id']) ? (int) $input['id'] : null));

        case 'precedents':
            respond(precedents_for_existing((int) ($input['id'] ?? 0)));

        case 'analyse':
            $text = $_POST['text'] ?? ($input['text'] ?? null);
            $pdf = null;
            if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
                if (mime_content_type($_FILES['file']['tmp_name']) !== 'application/pdf') respond(['error' => 'Only PDF uploads are supported'], 400);
                $pdf = $_FILES['file']['tmp_name'];
            }
            if (!$pdf && trim((string) $text) === '') respond(['error' => 'Paste case details or upload a PDF'], 400);
            respond(analyse_new_case($text, $pdf));

        case 'summarise_upload':
            $pdf = uploaded_pdf();
            respond(summarise_upload($pdf, (string) ($_POST['length'] ?? 'one')));

        case 'add_case':
            $pdf = uploaded_pdf();
            try {
                $r = ingest_pdf($pdf);
            } catch (RuntimeException $e) {
                respond(['error' => 'This PDF does not look like an FCCP judgment, so it was not added (' . $e->getMessage() . ')'], 400);
            }
            if ($r['status'] === 'exists') respond(['status' => 'exists', 'case_id' => $r['case_id'], 'title' => $r['title']]);
            $b = generate_brief($r['case_id']);
            respond(['status' => 'added', 'case_id' => $r['case_id'], 'title' => $r['title'], 'paragraphs' => $r['paragraphs'],
                'pages' => $r['pages'], 'issues' => count($b['brief']['issues'] ?? []), 'warnings' => $b['warnings']]);

        default:
            respond(['error' => 'Unknown action'], 400);
    }
} catch (GeminiException $e) {
    respond(['error' => 'AI service error: ' . $e->getMessage()], 502);
} catch (Throwable $e) {
    respond(['error' => $e->getMessage()], 500);
}
