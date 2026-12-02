<?php
/**
 * Case brief: a structured, issue-level representation of a judgment, extracted by Gemini
 * once per case and stored. This is what precedent matching compares (not raw text).
 */

declare(strict_types=1);

require_once __DIR__ . '/lib.php';

const ISSUE_TYPES = ['interpretation_of_statute', 'constitutional_validity', 'legislative_competence', 'jurisdiction',
    'maintainability', 'limitation', 'service_law_entitlement', 'land_revenue_property', 'compensation',
    'election_law', 'tax_fiscal', 'procedure', 'appreciation_of_facts', 'other'];

function brief_schema(): array
{
    $paras = ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER'], 'description' => 'Paragraph numbers (¶) that support this item'];
    $strings = ['type' => 'ARRAY', 'items' => ['type' => 'STRING']];
    return [
        'type' => 'OBJECT',
        'properties' => [
            'parties' => ['type' => 'STRING', 'description' => 'Lead parties, e.g. "Province of Sindh v. Junaid Khalil"'],
            'subject_area' => ['type' => 'STRING', 'description' => 'Broad area of law, e.g. "service law", "tax"'],
            'procedural_posture' => ['type' => 'STRING', 'description' => 'How the case reached the court and what was challenged'],
            'outcome' => ['type' => 'STRING', 'description' => 'What the court finally ordered'],
            'precedential_weight' => ['type' => 'STRING', 'enum' => ['reasoned_judgment', 'brief_order']],
            'weight_reason' => ['type' => 'STRING'],
            'summary_one_paragraph' => ['type' => 'STRING'],
            'key_facts' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'fact' => ['type' => 'STRING'], 'paras' => $paras], 'required' => ['fact', 'paras']]],
            'issues' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'question' => ['type' => 'STRING', 'description' => 'The precise legal question, phrased as "Whether ..." and specific to the provision and facts'],
                'issue_type' => ['type' => 'STRING', 'enum' => ISSUE_TYPES],
                'provisions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'],
                    'description' => 'Provisions in canonical form, e.g. "Constitution 1973 Art. 25", "Land Acquisition Act 1894 s. 23"'],
                'material_facts' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'Facts the answer depended on'],
                'arguments' => $strings,
                'holding' => ['type' => 'STRING', 'description' => "The court's answer to the question"],
                'reasoning' => ['type' => 'STRING'],
                'applies_when' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'Conditions under which the holding applies'],
                'ratio_or_obiter' => ['type' => 'STRING', 'enum' => ['ratio', 'obiter']],
                'paras' => $paras,
            ], 'required' => ['question', 'issue_type', 'provisions', 'material_facts', 'arguments', 'holding', 'reasoning', 'applies_when', 'ratio_or_obiter', 'paras']]],
            'principles' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'principle' => ['type' => 'STRING'], 'paras' => $paras], 'required' => ['principle', 'paras']]],
            'authorities' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'name_or_citation' => ['type' => 'STRING'],
                'treatment' => ['type' => 'STRING', 'enum' => ['relied_on', 'followed', 'distinguished', 'not_followed', 'referred']],
                'paras' => $paras], 'required' => ['name_or_citation', 'treatment', 'paras']]],
        ],
        'required' => ['parties', 'subject_area', 'procedural_posture', 'outcome', 'precedential_weight', 'weight_reason',
            'summary_one_paragraph', 'key_facts', 'issues', 'principles', 'authorities'],
    ];
}

const BRIEF_SYSTEM = <<<TXT
You are a careful legal analyst preparing a case brief of a judgment of the Federal Constitutional Court of Pakistan.
Rules:
- Use ONLY the judgment text provided. Never add facts, provisions, holdings or case law that are not in the text.
- Every item must cite the paragraph numbers (the ¶ numbers in the text) that support it.
- Frame each issue as a precise legal question tied to the specific provision and facts, not as a topic
  (bad: "Tax matter"; good: "Whether a provincial cess on imported goods measured by their value falls within provincial legislative competence").
- Separate distinct legal questions into separate issues. A short order refusing leave usually has one issue; say so plainly.
- Mark as obiter anything the court said that was not necessary for its decision.
- precedential_weight is "brief_order" for short leave-refusal orders with little reasoning.
- If the judgment gives no reasoning for something, write "No reasons given in the judgment" instead of guessing.
- 'parties' must use the party names exactly as printed in the title block (the petitioner/appellant versus the respondent). A judge is never a party. If the parties are not shown, write "Not stated".
TXT;

/** Build (or rebuild) the brief for one stored case. */
function generate_brief(int $caseId): array
{
    $case = get_case($caseId) ?? throw new RuntimeException("No case {$caseId}");
    $paras = case_paragraphs($caseId);
    $prompt = "Case: {$case['title']}\nBench: " . implode(', ', json_decode($case['bench'] ?: '[]', true))
        . "\nCourt below: " . ($case['court_below'] ?? 'unknown') . "\n\nJUDGMENT TEXT:\n\n" . render_paragraphs($paras);

    $brief = gemini(BRIEF_SYSTEM, $prompt, brief_schema());
    $warnings = validate_brief($brief, array_column($paras, 'para_no'));
    store_brief($caseId, $brief, $warnings);
    return ['brief' => $brief, 'warnings' => $warnings];
}

/** Brief for text the user supplied (facts or an uploaded judgment) - not stored in the corpus. */
function brief_from_paragraphs(array $paras, string $label, ?string $titleBlock = null): array
{
    $system = BRIEF_SYSTEM . "\nThe text may be a new judgment or a user's description of a new case. If it describes a dispute that "
        . "is not yet decided, put the questions the court will have to decide in 'issues' and write \"Undecided\" as the holding.";
    $brief = gemini($system, "Case: {$label}\n" . ($titleBlock ? "TITLE BLOCK (as printed on the first page):\n{$titleBlock}\n" : '') . "\nTEXT:\n\n" . render_paragraphs($paras), brief_schema());
    $warnings = validate_brief($brief, array_column($paras, 'para_no'));
    return ['brief' => $brief, 'warnings' => $warnings];
}

/**
 * Grounding check: drop any paragraph reference that does not exist in the judgment and
 * flag issues/principles that are left without any supporting paragraph.
 */
function validate_brief(array &$brief, array $validParas): array
{
    $valid = array_flip($validParas);
    $warnings = [];
    foreach (['key_facts', 'issues', 'principles', 'authorities'] as $section) {
        foreach ($brief[$section] ?? [] as $i => $item) {
            $paras = array_values(array_unique(array_map('intval', $item['paras'] ?? [])));
            $bad = array_values(array_filter($paras, fn($p) => !isset($valid[$p])));
            $good = array_values(array_filter($paras, fn($p) => isset($valid[$p])));
            if ($bad) $warnings[] = "{$section}[{$i}]: removed non-existent paragraph(s) " . implode(', ', $bad);
            $brief[$section][$i]['paras'] = $good;
            if (!$good) {
                $brief[$section][$i]['unsupported'] = true;
                $warnings[] = "{$section}[{$i}]: no supporting paragraph - treat with caution";
            }
        }
    }
    return $warnings;
}

function store_brief(int $caseId, array $brief, array $warnings): void
{
    $db = db();
    $db->beginTransaction();
    $db->prepare('INSERT OR REPLACE INTO briefs (case_id, json, warnings, model, created_at) VALUES (?,?,?,?,datetime("now"))')
        ->execute([$caseId, json_encode($brief, JSON_UNESCAPED_UNICODE), json_encode($warnings), env('GEMINI_MODEL', 'gemini-2.5-flash')]);

    // index issues for candidate search
    $old = $db->prepare('SELECT id, search_text FROM issues WHERE case_id = ?');
    $old->execute([$caseId]);
    foreach ($old->fetchAll() as $o) {
        $db->prepare("INSERT INTO issues_fts (issues_fts, rowid, search_text) VALUES ('delete', ?, ?)")->execute([$o['id'], $o['search_text']]);
    }
    $db->prepare('DELETE FROM issues WHERE case_id = ?')->execute([$caseId]);
    foreach ($brief['issues'] ?? [] as $i => $issue) {
        $search = issue_search_text($issue);
        $db->prepare('INSERT INTO issues (case_id, idx, question, issue_type, provisions, search_text) VALUES (?,?,?,?,?,?)')
            ->execute([$caseId, $i, $issue['question'], $issue['issue_type'],
                json_encode(array_map('provision_key', $issue['provisions'] ?? [])), $search]);
        $db->prepare('INSERT INTO issues_fts (rowid, search_text) VALUES (?, ?)')->execute([(int) $db->lastInsertId(), $search]);
    }
    $db->commit();
}

function issue_search_text(array $issue): string
{
    // Provision names are deliberately excluded: "Constitution of Pakistan Art. 185(3)" is in almost every judgment
    // and would make unrelated cases look similar. Provisions are matched separately, weighted by rarity.
    return implode(' ', [$issue['question'], implode(' ', $issue['material_facts'] ?? []),
        $issue['holding'] ?? '', implode(' ', $issue['applies_when'] ?? [])]);
}
