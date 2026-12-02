# What we built, in simple terms

This file explains the project from scratch. You don't need a law or programming background to follow it.

---

## 1. The goal

Your supervisor wants a chatbot that knows judgements of the **Federal Constitutional Court of Pakistan (FCCP)**. It should do four things:

1. **Summarise** any judgement (short, medium, or detailed).
2. **Find precedents.** If a new case looks like an old one, say whether the old one *really* matters, and why.
3. **Analyse a new case** that the user pastes or uploads.
4. **Answer questions**, only from the real judgements, with references to the paragraph and the PDF page. It must never invent anything.

The supervisor cares most about point 2.

**What is a precedent?** A past decision a court should follow when a new case raises the same legal question on similar key facts. It is not enough that two cases are "about tax" or "about land". Example: one tax case asks whether a province may charge a fee on goods entering it. Another asks whether a company gets a customs discount on imported steel buildings. Both are "tax", but the legal questions are different, so neither helps decide the other. The chatbot has to know this.

---

## 2. The constraints you set

- Everything must be **free**.
- It must run from **your laptop** (8 GB RAM, no graphics card).
- It should take **a few hours**, because it's an interview project, so it's small but real.
- It's written in **PHP**.

That is why we use: PHP (free), SQLite (a free database inside one file), and the **Gemini free tier** as the AI brain. A big AI model can't run on your laptop, so Gemini does the reading and reasoning online.

---

## 3. What we found when we looked at the documents

- The FCCP website lists **150 judgements**. It has a hidden data feed, which is how I got the list and checked the file details.
- You gave me **12 PDFs**. All have real selectable text, so no scanning (OCR) is needed.
- The files are named with long random-looking codes (the website's own ID), so the real case number has to be read from inside each PDF.
- **Six of the 12 are tiny 2–3 page orders** that just say "leave refused" (the court won't hear the appeal). They carry little legal weight because they give almost no reasoning.
- The judgements cite many older Supreme Court cases, and **none of those are in our collection**. So the system can only say a case was cited, never what it decided.
- With only 12 cases, **most new cases won't have a true precedent**. "No relevant precedent in the collection" is often the correct answer.

---

## 4. How the system works, step by step

### Step 1: Read the PDFs (`ingest.php`): no AI

A program reads each PDF and stores in a database:
- case number(s), judges, dates, the court below, the outcome, and whether it's "approved for reporting";
- **each numbered paragraph with its page number**, which is what lets us say "see paragraph 4, page 2";
- laws mentioned (for example "Article 199" or "section 32-A") and older cases cited.

This is plain pattern-matching. The difficult parts were:
- headings laid out in two columns (some judgements list 30+ connected cases side by side);
- the repeating header on every page that must be stripped out;
- paragraph numbers that restart inside lists.

All 12 now split correctly.

### Step 2: Make a "case brief" for each judgement (`brief.php`): AI

This is the central idea. Instead of comparing raw text, the AI reads each whole judgement once and fills in a structured form:

- **The legal issues**, each written as a precise question: *"Whether a province can charge a cess on goods entering from outside Pakistan"*, not just "tax".
- Which **laws** the issue involves.
- The **key facts** the decision depended on.
- What the **court decided**, and its **reasoning**.
- When the decision applies (**the conditions**).
- Whether it is a **main reason** for the decision (*ratio*) or a **side remark** (*obiter*).
- The **paragraph numbers** that support each item.

Think of it as a lawyer's index card for each case. It's saved, so the AI doesn't need to re-read everything each time.

**Safety check:** if the AI cites a paragraph that doesn't exist (this happened once: paragraph 114 in a 106-paragraph judgement), the code removes it and records a warning.

### Step 3: What the chatbot can do (`services.php`)

| Feature | How it works |
|---|---|
| **Summaries** | The AI reads the **entire** judgement, not snippets, and writes 1 paragraph, 2 paragraphs, or a detailed version. Each claim carries a paragraph reference like `[¶4]`. |
| **Ask a question** | A keyword search finds the most relevant paragraphs. The AI answers using only those and must cite them. If the answer isn't there, it says so. |
| **Precedents for a stored case** | Treats one of the 12 as "new" and compares it with the other 11. |
| **Analyse a new case** | The user pastes the facts or uploads a PDF. The AI builds a brief for it, then compares it with the stored briefs. |

### Step 4: How precedent matching works (the main feature)

**Stage 1: find candidates (cheap and wide).** The system searches the stored briefs for possible matches using:
- keyword overlap between the legal *issues* (not the whole text);
- shared **specific** laws. A law that appears in nearly every case (for example, the rule that lets people ask the court to hear an appeal) counts for almost nothing, while a rare law counts for a lot;
- a small bonus if the case is in the same area (service law, land, tax) or asks the same *type* of question.

This is deliberately generous, because it only decides who gets a closer look.

**Stage 2: judge relevance (careful).** The AI compares the new case against each candidate, issue by issue, using a checklist:
1. Is it the *same legal question*?
2. Is the *same law* being applied?
3. Are the *key facts* of the old case present in the new one?
4. Is the old case a real reasoned judgement or a thin "leave refused" order?

Each candidate then gets a label:

| Label | Plain meaning |
|---|---|
| **Directly applicable** | Same question, same law, same key facts. The old decision should guide the new one. |
| **Applicable by analogy** | Different law or setting, but the same line of reasoning would carry over. |
| **Distinguishable** | Looks similar, but one important fact or rule differs, so the result might differ. The system says what differs. |
| **Topically related only** | Same subject, but a different legal question. **Not a precedent.** |
| **Potentially conflicting** | The old case's reasoning points the opposite way. |

**Stage 3: don't trust the AI blindly.** After the AI answers, the code checks it:
- every paragraph reference must exist;
- for any label better than "topically related only", the AI **must copy the exact words** from the old judgement that support the match. The code searches those paragraphs, and if the words aren't there, the label is **automatically downgraded** and the page says "model first claimed X but couldn't back it up".

### Step 5: The web page (`public/index.html`)

A single page with:
- a **list of the 12 cases** on the left;
- **four tabs**: Ask a question, Summarise a case, Precedents for a stored case, Analyse a new case;
- **clickable references**: clicking `C6 ¶4` opens the original PDF at the right page. Invalid references show in red;
- for precedents, each result shows a coloured label, the two issues side by side, which key facts match, the quoted words, and a collapsible panel with the Stage 1 scores.

---

## 5. What we tested, and what we found wrong

### Test A: your supervisor's example
We treated C.A. 567/2011 (a customs discount on imported steel structures) as "new". The tax case C.A. 80/2020 (provinces charging a cess on goods) came back as **"topically related only"**, with the reason that the legal questions differ and no law is shared. That is the behaviour your supervisor wants.

### Test B: five judgements the system had never seen
We put new PDFs into `unseen_files/` and found two problems.

**Problem 1: bad shortlist.** Land cases were ranking above service-law cases for a service-law question.
*Cause:* the search text for every issue contained long law names that appear in almost every judgement, so everything looked alike.
*Fix:* we removed those words from the text search and added the "same area" bonus. We also widened the shortlist from 6 to 8.

**Problem 2: an invented reason.** The system claimed an old land case (C4) "applies by analogy" to a new case about reopening old land matters, because C4 supposedly says finished matters can't be re-argued. I read C4's full text: it only says a land decree can be carried out. It never mentions finality. The AI invented the reason and pinned it to real paragraph numbers.
*Fix:* the quote-verification step above. It now catches this.

**Results after the fixes:**
- **Access-to-information case** and **police constable case:** correctly "no precedent in the collection".
- **Land resumption case:** matched with an earlier compensation-award case (C2), which really does say "the principle of finality binds both sides". That's a fair analogy.
- **Two service-law cases:** the AI suggested analogies but couldn't back them with quotes, so they were downgraded. The system leans toward **being careful rather than claiming too much**.

---

## 6. Honest limitations (good to say in the interview)

- **Only 12 of 150 judgements.** True precedents will be rare. More judgements make the system more useful.
- **Older Supreme Court cases are missing**, so we can't say what they decided.
- **The AI can still make mistakes.** The checks catch fake paragraph numbers and unsupported reasons, but not every error. A lawyer should review the results.
- **The quote check is strict.** It sometimes rejects a good analogy because the AI paraphrased instead of copying. We chose that on purpose: a false "this applies" is worse than a missed one.
- **Small, free AI model** (`gemini-3.5-flash-lite`). Stronger ones were overloaded when we tried. Swap it in `.env` if that changes.
- **This is not legal advice.** The tool shows evidence and reasoning, not verdicts.
- We checked **one** wrong label by hand against the original text. We have not checked every output.

---

## 7. Why no "embeddings"?

Many AI search systems turn text into numbers that capture "what it's about" (embeddings). That's good at finding *similar topics*, but it can't tell "both about tax" from "same legal question". That is exactly the trap your supervisor described, so we compare structured legal issues and rely on keywords only to shortlist.

---

## 8. Where everything is

| What | Where |
|---|---|
| The 12 judgements | `files/` |
| New judgements to test with | `unseen_files/` |
| Reads PDFs into the database | `ingest.php`, `src/extract.php` |
| Builds the case briefs | `brief.php`, `src/brief.php` |
| Summaries, Q&A, precedent matching, checks | `src/services.php` |
| Shared tools (database, AI connection) | `src/lib.php` |
| The web page and its data feed | `public/index.html`, `public/api.php` |
| The database | `data.sqlite` (can be deleted and rebuilt) |
| Settings (AI key, model) | `.env` (keep private) |
| Notes for me (Claude) | `CLAUDE.md` |

**To run it:**
```
C:\php\php.exe ingest.php
C:\php\php.exe brief.php
C:\php\php.exe -S 127.0.0.1:8123 -t public
```
Then open http://127.0.0.1:8123/

---

## 9. Words you may need

- **Judgement / judgment:** the court's written decision.
- **Petition:** a written request to the court.
- **CPLA / leave to appeal:** asking the court for permission to appeal. "Leave refused" means no.
- **Impugned:** the decision being challenged.
- **Writ petition:** asking a High Court to correct an unlawful act by a government body.
- **High Court:** the main court in each province.
- **Bench:** the judges who heard the case.
- **Precedent:** an earlier decision that should guide a later, similar case.
- **Ratio:** the reasoning the decision depends on. **Obiter:** a side remark.
- **Distinguish:** to explain why an earlier case doesn't apply because of a key difference.
- **Statute / provision / section / article:** a law, or a numbered part of one.
- **Approved for reporting:** the court considers the judgement important enough to publish in law reports.

---

## 10. The pipeline of each feature (updated)

Notation: **[code]** = plain PHP, no AI. **[AI]** = a Gemini call. **[check]** = PHP verifies the AI's output.

### Feature 1: Summarise a judgment
Two entry points, same engine.

**A. A judgment already in the collection**
1. You click a case on the left, pick 1 paragraph / 2 paragraphs / detailed.
2. **[code]** Load all its numbered paragraphs (each with its page) from the database.
3. **[AI]** Gemini reads the **whole** judgment and writes the summary, citing `[¶n]` after each claim, in plain English.
4. **[check]** Every `¶n` must exist. Each becomes a link that opens the PDF at that page.
5. The summary is saved, so asking again is instant.

**B. A file that is NOT in the collection (new)**
1. In the *Summarise* tab, choose a PDF with the file picker (this overrides any selected case).
2. **[code]** The PDF is read on the spot: text → pages → the court's numbered paragraphs.
   If the layout is unusual, it falls back to page blocks (page numbers stay correct, the ¶ numbers are then labelled approximate).
3. **[AI]** → **[check]** Same as steps 3–4 above.
4. Nothing is added to the collection. The ¶ links open **your uploaded file** at the right page.

### Feature 2: Ask a question
1. **[code]** Keyword search (BM25) finds the 12 best-matching paragraphs.
   - **No case selected → it searches ALL judgments.** The answer can combine several cases.
   - **A case selected → it searches only that case.** If that case doesn't cover the question, it says so.
   The answer box says which: "Searched all 13 judgments; the answer drew on 7 of them" or "Searched only C6...".
2. **[code]** A catalogue of every case (number, judges, dates, outcome) is also supplied, so questions like "which cases did Justice X decide?" work.
3. **[AI]** Gemini answers using only those paragraphs, citing `[C3 ¶7]`, in plain English. If the paragraphs don't answer it, it says "the available judgments do not address this".
4. **[check]** Every citation must be a paragraph that was actually given to the model; otherwise it is shown in red.

### Feature 3: Precedents for a stored case
1. You select a case. It is treated as "new" and compared with all the **other** cases.
2. **[code]** Load its stored **case brief** (legal questions, laws, key facts, decision).
3. **Stage 1, shortlist [code]:** score the other cases by keyword overlap of the legal questions, shared *specific* laws (common laws count for almost nothing), same area of law, same type of question. Keep the top 8.
4. **Stage 2, judge [AI]:** for each of the 8, Gemini answers a checklist (same legal question? same law? key facts present? real reasoning or a thin order?) and gives a rating, with the **exact words** from the old judgment that support it.
5. **[check]** Paragraph numbers must exist. The quoted words must really appear in the cited paragraphs, otherwise the rating is lowered to "same subject only — not relevant".
6. **Display:** the **most relevant cases first**. Everything else is hidden behind "Show the other N judgments I checked".

### Feature 4: Analyse a new case
Same as feature 3, with one extra step at the start:
1. You paste the facts, or upload a PDF.
2. **[code]** PDF → numbered paragraphs (same reader as above).
3. **[AI]** Gemini builds a case brief for it (legal questions, laws, facts). The brief is checked for fake paragraph numbers. Nothing is stored.
4. Steps 3–6 of feature 3.
5. Extra output: older cases the new judgment itself relies on (not in the collection, so not checked).

### Adding a file to the collection (new)
1. Click **+ Add a judgment PDF to the collection** (top of the left panel).
2. **[code]** Check it is a PDF and looks like a judgment. Reject it otherwise. If it's already there (same file fingerprint), say so.
3. **[code]** Save it in `files/`, read its metadata and paragraphs, store them.
4. **[AI]** Build its case brief (about 15-30 seconds).
5. It appears in the list, selected, and is immediately searchable and usable as a precedent.

---

## 11. Changes made after your feedback

- **Selected case is obvious:** the chosen case gets a blue highlight with a "✓ SELECTED" tag, and a bar above the input box always says what the next action will use, e.g. "No case selected. Your question will search all 12 judgments."
- **Most relevant first:** precedent results show only the relevant cases up front; all the others are collapsed (each one opens to its full comparison). If nothing is relevant, it says so clearly.
- **Easier legal language:** the AI is told to write in plain English and explain legal terms in brackets; ratings have plain names ("Same subject only — not relevant" instead of "topically related only"); about 40 legal terms have dotted underlines that explain them when you hover.
- **A bug found and fixed:** one of the new PDFs spaced its heading ("J U D G M E N T"), so it fell back to a crude reader with wrong paragraph numbers. All 17 PDFs now parse properly.
- **A small accuracy fix:** a summary called the FCCP "the Supreme Court". The prompt now forbids that.


---

## 12. Without AI: how the case numbers, judges, dates etc. are stored (what happens in the code)

Short version: a judgment PDF has a **very regular layout** (court name, "Present: judges", case number, "against the judgment dated ...", numbered paragraphs 1. 2. 3., signature, "Announced in open court"). Plain pattern matching ("regular expressions") can read all of that. No AI is involved, so nothing can be invented.

The code is in `src/extract.php` and `src/ingest.php`. Step by step, for one PDF:

1. **PDF to text.** `pdf_pages()` runs the free tool `pdftotext` and splits its output into pages (the tool separates pages with a hidden "form-feed" character). Page number = position in that list.
2. **Remove the running header.** Pages 2, 3, ... repeat the case number and a page number at the top. `strip_running_headers()` finds that repeated line on page 2 and deletes it from every page, so it does not pollute paragraphs.
3. **Put page markers in the text.** The pages are glued into one long text with markers like `⟦P7⟧` at each page start. This is the trick that later tells us which page every paragraph is on.
4. **Cut the document in three parts:**
   - **Header**: everything before the word JUDGMENT / ORDER (a pattern that also accepts "J U D G M E N T").
   - **Body**: the numbered paragraphs.
   - **Footer**: starts at the signature block ("JUDGE", "Announced in open court", "APPROVED FOR REPORTING").
5. **Split the body into paragraphs.** The code looks for "2." then "3." then "4." ... in order. It only accepts the **next expected number**, so a date like "12. 2023" or a list "(a) 5." cannot create a false paragraph. Each paragraph gets the page it starts on and the page it ends on (using the markers from step 3).
6. **Read the details from the header and footer using patterns:**

| What | How the code finds it |
|---|---|
| Case numbers | a pattern for "C.P.L.A. No. 123 of 2024", "Civil Appeals 35 to 43 of 2015", etc. All numbers in the heading are kept (connected cases are listed together). The first one becomes the title. |
| Judges | the words after "Present:" up to the case-number block, split on the word "Justice" |
| Court below, date of the challenged decision | the sentence "against the impugned judgment dated 24.10.2023 passed by the Islamabad High Court" |
| Hearing date | the date after "Date of Hearing" |
| Decision date | the date after "Announced in open court" in the footer |
| Approved for reporting? | the footer text "APPROVED FOR REPORTING" vs "NOT APPROVED FOR REPORTING" |
| Who wrote it | the first paragraph usually starts "Amin-ud-Din Khan, CJ.:" |
| Outcome | the **last paragraph** is the operative order. Simple keyword rules label it: "leave refused", "allowed", "dismissed", "remanded", "partly allowed", "disposed of" |
| Laws and cases mentioned | patterns for "Article 25", "Section 23", "Land Acquisition Act, 1894", and citation shapes like "PLD 2020 SC 123", "2019 SCMR 45". Saved per paragraph. |

7. **Save to SQLite** (`ingest_pdf()`), inside one transaction (all or nothing):
   - table `cases`: one row per judgment (title, case numbers as JSON, judges as JSON, dates, outcome, pages ...)
   - table `paragraphs`: one row per paragraph (case, paragraph number, page start, page end, text)
   - table `paragraphs_fts`: a **full-text search index** over the paragraph text (SQLite FTS5). This is what makes keyword search (BM25) fast.
   - table `refs`: laws and citations mentioned, per paragraph.
8. **Duplicate protection.** The SHA-256 fingerprint of the file is stored; adding the same file twice is detected and skipped.

Why this matters: facts such as the **court, judges, dates and case numbers come from this code, never from Gemini**. Gemini only does the part that needs reading comprehension (the "case brief": legal questions, reasoning, principles), which is done once per case and stored in the tables `briefs` and `issues`.

The limit: if a PDF has an unusual layout, a pattern may miss something (we saw this with "J U D G M E N T"). That is why a bad parse fails loudly or falls back to page blocks, instead of guessing.

---

## 13. "Facts in the document must not be changed" (the fact guard)

Two protections were added, both in `src/services.php`:

1. **Prevention (in the prompt).** The summary prompt now says: copy names, courts, dates, numbers, amounts and law numbers **exactly** as they appear; never rename a court or change a date. The court name is **read from the PDF heading by code** (`deciding_court()`) and given to Gemini as a fixed fact ("The court that decided this judgment is the Federal Constitutional Court of Pakistan. Use exactly this name"). This works for any court name in the heading, not only the FCCP.
2. **Detection (after the answer).** `verify_facts()` pulls every **date, Article/Section/Rule number, amount or other number, and court name** out of Gemini's text and checks that each one exists in the source document. Anything not found is shown in an amber box: "Check these before relying on them". If everything is found, the page says "✓ Fact check passed".

Tested: a correct sample summary passed with nothing flagged; a deliberately wrong one (Lahore High Court instead of Islamabad, wrong date, an invented Section 77, an invented amount, "Supreme Court") had **all six** wrong details flagged.

It also caught a real error during testing: a summary of an uploaded file said "Supreme Court" when the document says Federal Constitutional Court. Because the court is now read from the heading, that no longer happens.

What it cannot do: it checks that a detail **exists** in the document, not that it is attached to the right event. Meaning errors (e.g. "dismissed" vs "allowed") are not caught by it; that is what the paragraph citations are for, so you can click and read the source.

**The new "Case at a glance" box** (shown with every summary) has two clearly separated parts:
- *Copied from the document by the program (not AI)*: deciding court, case numbers, judges, who wrote it, court below and its date, hearing and decision dates, reported or not, page count, the title block exactly as printed (parties etc.), and the final order word for word with a link to its page.
- *Written by AI*: area of law, key facts (each with links to the paragraphs they come from), and the legal questions.

---

## 14. The prompts we send to Gemini, stage by stage

All prompts live in the code (`src/brief.php`, `src/services.php`). Every call uses temperature 0.2 or lower (low creativity). The text in `{braces}` is filled in by the code.

**Shared style rule (added to every user-facing prompt), `PLAIN_ENGLISH`:**
> WRITING STYLE: the reader has no legal training. Use plain, everyday English and short sentences. When a legal term is unavoidable, keep it but explain it in brackets the first time, in a few words (e.g. "leave to appeal (permission to appeal)", "impugned judgment (the decision being challenged)", "writ petition (a request asking a High Court to correct an unlawful act)").

### A. Building the case brief (once per judgment, stored; also used for pasted/uploaded new cases)
System prompt (`BRIEF_SYSTEM`):
> You are a careful legal analyst preparing a case brief of a judgment of the Federal Constitutional Court of Pakistan.
> - Use ONLY the judgment text provided. Never add facts, provisions, holdings or case law that are not in the text.
> - Every item must cite the paragraph numbers (the ¶ numbers in the text) that support it.
> - Frame each issue as a precise legal question tied to the specific provision and facts, not as a topic (bad: "Tax matter"; good: "Whether a provincial cess on imported goods measured by their value falls within provincial legislative competence").
> - Separate distinct legal questions into separate issues. A short order refusing leave usually has one issue; say so plainly.
> - Mark as obiter anything the court said that was not necessary for its decision.
> - precedential_weight is "brief_order" for short leave-refusal orders with little reasoning.
> - If the judgment gives no reasoning for something, write "No reasons given in the judgment" instead of guessing.
> - 'parties' must use the party names exactly as printed in the title block. A judge is never a party. If the parties are not shown, write "Not stated".

For a **new case** (pasted or uploaded) this is added: *"The text may be a new judgment or a user's description of a new case. If it describes a dispute that is not yet decided, put the questions the court will have to decide in 'issues' and write 'Undecided' as the holding."*

User prompt: `Case: {title}` + (for uploads) `TITLE BLOCK (as printed on the first page): {heading}` + `JUDGMENT TEXT:` + all paragraphs, each labelled `[¶n | p.x]`.
The reply is forced into a fixed JSON shape (parties, subject area, procedural posture, outcome, key facts, issues with question / provisions / material facts / holding / reasoning / when it applies / ratio or obiter, principles, authorities, each with paragraph numbers). PHP then removes any paragraph number that does not exist (`validate_brief()`).

### B. Feature 1: Summary
System prompt:
> You summarise a court judgment.
> - Use ONLY the judgment text given. Do not invent or alter facts, provisions, case law or outcomes.
> - Copy names, courts, dates, numbers, amounts and the numbers of laws EXACTLY as they appear in the text. Never rename a court or change a date.
> - After each sentence or claim, cite the supporting paragraph(s) like [¶4] or [¶4, ¶6].
> - Capture: material facts, legal issues, arguments, the court's reasoning, the decision, and legal principles.
> - If something (e.g. arguments) is not stated in the judgment, say it is not stated.
> - The court that decided this judgment is the {court read from the PDF}. Use exactly this name for it (or 'the Court'). Do not call it any other court.
> - + PLAIN_ENGLISH

User prompt: `Write {length instruction}.` + case title, deciding court, bench, court below + `JUDGMENT TEXT:` (the whole judgment, every paragraph with its number and page).
Length instructions: **one** = "exactly ONE paragraph (about 120-180 words)"; **two** = "exactly TWO paragraphs: (1) background, parties, posture and the legal issues; (2) the reasoning, decision and the principle(s) laid down"; **detailed** = "a detailed structured summary with these headings: Background & Facts; Legal Issues; Arguments; Court's Reasoning; Decision; Legal Principles; Authorities Relied On".

### C. Feature 2: Asking a question
System prompt:
> You answer legal questions using ONLY the judgments of the Federal Constitutional Court of Pakistan provided.
> - Cite every legal statement with the case and paragraph exactly as shown, e.g. [C3 ¶7].
> - You may use the CASE CATALOGUE for questions about which cases exist, judges, dates and outcomes (cite as [C3]).
> - If the excerpts do not answer the question, say clearly that the available judgments do not address it. Do not use outside knowledge.
> - Never cite a case or reported citation that is not in the excerpts.
> - + PLAIN_ENGLISH

User prompt: `CASE CATALOGUE:` (one line per case: number, title, parties, judges, decision date, outcome, reported?, area) + `RELEVANT EXCERPTS:` (the 12 paragraphs found by keyword search, each as `[C3 ¶7 | title | p.12] text`) + `QUESTION: {your question}`.
After the answer, PHP checks every `[C3 ¶7]` really was one of the supplied paragraphs and runs the fact guard against the supplied text.

### D. Features 3 and 4: Precedent comparison (stage 2)
System prompt (`PRECEDENT_SYSTEM`):
> You are a senior Pakistani lawyer deciding whether earlier judgments of the Federal Constitutional Court are genuine precedents for a new case.
> Being in the same area of law (e.g. both tax, both service law) is NOT enough. Assess at the level of legal issues:
> 1. Is the legal question the same (identical / narrower / broader / analogous / different)?
> 2. Is the same statutory or constitutional provision being applied or interpreted?
> 3. For each material fact the precedent's holding depended on, is it present, absent or unknown in the new case?
> 4. Is the relevant statement ratio or obiter? Is the precedent a reasoned judgment or a brief leave-refusal order (low weight)?
> Labels:
> - directly_applicable: same legal question, same provision, material facts present.
> - applicable_by_analogy: a DIFFERENT provision or context, but the precedent decided the same kind of legal question and its reasoning would logically carry over. Sharing a general theme (fairness, service law, "no fault of the employee") is NOT enough: you must state the specific legal rule from the precedent that transfers, and cite its paragraph(s).
> - distinguishable: same or similar question but a material fact or condition differs, so the outcome may differ. Name the difference.
> - topically_related_only: same subject area but a different legal question - NOT a precedent. Say why.
> - potentially_conflicting: the precedent's reasoning points the opposite way to how the new case would need to be decided.
> Be conservative: when unsure between applicable_by_analogy and topically_related_only, choose topically_related_only. Cite only the 1-3 paragraphs that actually carry the point, never every paragraph. For every label except topically_related_only you MUST copy, word for word, the sentence(s) from the precedent that carry the rule you rely on into supporting_quote; if you cannot find such words in the precedent, the label must be topically_related_only.
> Use ONLY the briefs and paragraphs supplied. Cite precedent paragraph numbers in 'paras' and 'applicable_principles'. Do not invent law.
> Assess every candidate supplied, using its candidate_id.
> Write 'explanation' as 2-3 plain sentences saying why this case is or is not a precedent. Write 'similarities' and 'distinctions' as short plain sentences.
> + PLAIN_ENGLISH

User prompt: `NEW CASE (structured):` (the new case's parties, area, posture, key facts and issues as JSON) + `CANDIDATE PRECEDENTS:` then, for each of the 8 shortlisted cases, a block with its title, outcome, whether reported, its stored brief (as JSON) and **its supporting paragraphs** (the paragraphs the brief's issues rely on, or the whole text for short orders).
The reply is forced into a fixed JSON shape (label, issue-by-issue comparison, material facts present/absent/unknown, paragraphs, supporting quote, explanation, facts still needed).
After the reply, PHP: (1) drops paragraph numbers that do not exist, (2) checks the quote really appears in the cited paragraphs and **downgrades** the label if not, (3) writes the "overall" line itself from the final labels.

The only step with **no** prompt is stage 1 (the shortlist of 8): it is plain keyword scoring in code.

---

## 15. Is comparing judgments with judgments a fair comparison? Is the full case needed?

Two different questions:

**1. The old cases (the collection) must be full judgments.** A precedent is the court's *reasoning and decision*. That exists only in the judgment. A petition or a list of facts does not contain a "ratio". So the collection side is right.

**2. The new case you test with is where it gets unfair.** A real lawyer's new case is **facts + a question + the law**, with **no decision yet**. If we feed in a finished unseen judgment, the program gets extra help that a real user would never have: the court's own sharpened legal questions, its reasoning, even the answer. That makes matching look *easier* than real life. It is still a useful test (the unseen judgments are the only ones with a known answer to compare with) but it is **optimistic**.

So the fairer test, which we also ran, is to give only the **facts and the question**, nothing about the outcome (see section 16). The tool supports this: "Analyse a new case" accepts pasted facts.

A second fairness point: the **collection only has 12 of about 150 judgments**, so "nothing relevant found" is very often the correct answer, not a failure.

---

## 16. Test of "Analyse a new case"

| Test | Input | Result |
|---|---|---|
| 1 | Unseen judgment: Text Book Board, service seniority / upgradation (70a1) | 8 candidates checked, **all "same subject only"**. Correct: none of the 12 collection cases is about cadre/seniority after an upgradation benefit. |
| 2 | Unseen judgment: Pakistan Information Commission, is a company a "public body" (d3c3) | 8 checked, **all "same subject only"**. Correct: nothing in the collection is about access to information. It also listed a missing fact the program would need (whether the company gets government funding). |
| 3 | **Facts only** (no outcome): grandson wants to reopen a 1978 land surrender after 40 years | One **"applicable by analogy"**: a land-acquisition case in the collection (C2) that held that delay cannot reopen a finalised land valuation. The exact sentence quoted was **verified by PHP in the source paragraph**. The other 7 were correctly "same subject only". Two missing facts were listed (was there fraud or lack of authority? does the Act allow reopening?). |

What this shows: the tool does not force a match when there is none, and when it does find an analogy it names the specific rule and proves it with a verified quote.

What is **not** proved: only one label (C4 earlier) has been checked by hand against the text; a lawyer should still check the analogy in test 3. The strict quote check can also hide some genuine analogies (it favours precision over recall).

Bugs found and fixed in this round:
- The court name was not detected for a file whose heading was in normal capitals ("In the Federal Constitutional Court of Pakistan"). Now case-insensitive.
- The AI brief once named a **judge as the petitioner** because the title block was not shown to it. Now the title block is given to it, and the prompt forbids a judge as a party. The title block is also shown verbatim on screen.
- AI explanations said "Candidate 2"; they now say "C2" to match the screen.

---

## 17. How candidates are shortlisted for precedent (stage 1, plain code, no AI)

**Why a shortlist at all?** Stage 2 asks Gemini to compare the new case with each candidate in depth. That is slow, uses the free quota and gets worse when too much is sent at once. So cheap code first picks the **8 most promising** cases (`precedent_candidates()` in `src/services.php`). Stage 1 is built for **recall**: it must not miss a real precedent. It is allowed to include wrong ones, because stage 2 and the quote check remove them.

**What it compares:** the new case's **brief** (its legal questions, laws and facts) against the **stored briefs** of the other cases, never raw judgment text. For a stored case used as the "new" case, that case is excluded (leave-one-out).

It uses four signals:

**Signal 1: the legal question (keyword search over issues, BM25).**
- For each legal issue of the new case the code builds a search text from: the question + the material facts + the holding + "applies when" conditions (`issue_search_text()`).
- **The names of the laws are deliberately left out.** "Constitution Art. 185(3)" appears in almost every judgment, so including it would make unrelated cases look alike (we saw irrelevant land cases ranked first before this fix).
- Boilerplate words (court, appeal, petition, leave, respondent, government ...) are removed (the stopword list).
- The remaining words are searched against every stored issue using SQLite's BM25 ranking (a standard keyword score that rewards rare words matching many times). A case's score is its **best single issue**, so one strongly matching issue is enough.

**Signal 2: shared specific laws (weighted by rarity).**
- Every law is normalised to one spelling (`provision_key()`: "Article 25", "Art. 25", "article 25" all become `art25`).
- Each law gets a weight by how rare it is in the collection (**IDF**): `log((N+1) / (cases containing it + 0.5))`. A law in nearly every case weighs close to nothing; a law in 1 or 2 cases weighs a lot.
- A candidate's score = total weight of the laws it shares with the new case, divided by the total weight of all the new case's laws. So sharing a rare, specific law counts; sharing Art. 185(3) does not.

**Signal 3: same kind of question.** Each issue is tagged with a type (e.g. limitation, jurisdiction, service-law entitlement, tax, compensation). Sharing a type with the new case earns a small bonus.

**Signal 4: same area of law.** The brief's "subject area" words (longer than 3 letters) are compared; a shared word earns the same small bonus.

**Combining them (reciprocal rank fusion).** Signals 1 and 2 are on different scales, so they are not added directly. Each candidate is **ranked** on each, and the rank is turned into points:

```
score =  1   / (10 + rank on question-text)        (full weight)
      +  0.5 / (10 + rank on shared-law score)     (half weight: laws help but are easier to share by accident)
      +  0.04 if same issue type
      +  0.04 if same area of law
```

A case with no keyword match or no shared laws gets 0 for that part. Example: rank 1 on text and rank 1 on laws, same type and area gives 0.091 + 0.045 + 0.04 + 0.04 = about 0.216. The top **8** by score go to stage 2.

**What you see on screen:** under "How the shortlist was chosen (technical)" each candidate shows its text score, law score, same-type and same-area flags, and the shared laws. That table is only a first filter, not the verdict.

**Honest limits**
- It is keyword-based: a candidate that expresses the same idea in different words (synonyms) can rank low. That is the cost of avoiding embeddings, which would find "similar topic" cases, the very trap we avoid.
- It depends on the quality of the stored briefs.
- With only 12 cases, 8 of the 11 others make the shortlist, so it filters little. It matters when the collection grows to 150 or more.
- It only considers cases that have a brief.

---

## 18. Testing (the full story is in `precedent_accuracy.md`)

**The tests (in the `tests/` folder):**
- `C:\php\php.exe tests\precedent_eval.php` runs 30 precedent / new-case tests with known answers: 9 "should find it", 1 "looks similar but isn't", 3 "same subject, different question", 2 "nothing applies", 3 trick inputs (hidden instruction, two-word input, Urdu), and 12 "each stored case against the others". Add `--report` to re-mark saved results without calling the AI.
- `C:\php\php.exe tests\qa_eval.php` runs 8 question tests (normal, false premise, outside the collection, one-case scope, "use your own knowledge" bait).
- `node tests\ui_e2e.mjs` clicks through the real page in a headless browser (28 checks) and saves screenshots to `tests\screens\`.

Run them one at a time: together they hit the free-tier rate limit.

**What testing changed in the precedent step**, after the AI's comparison and before anything is shown:
1. **The rating must agree with the AI's own checklist.** "Different question" means not a precedent; a missing key fact means it can't be "directly relevant".
2. **The quoted court words must exist in the cited paragraphs.** Near-exact copies are accepted, and the screen always shows the court's real words. A bare "petition dismissed" doesn't count as a rule.
3. **A second, independent AI check** asks: is the quote a rule, would it decide the new question, or is it just a shared theme? It can only lower a rating. Borderline rules go to a "Possible weaker links" section.

**Final results (run 4):**
- 28 of 30 precedent tests passed, with 0 wrong matches by hand-check (down from 8 in run 1);
- 9 of 9 "should find it" tests passed;
- browser: 28 of 28;
- Q&A: correct in all 8 when I read the answers (two automatic failures were mistakes in my test patterns, now fixed).

**Also found and fixed by testing:**
- C7's case numbers, hearing date and court below, plus page headers stuck inside 41 of its paragraphs. `php ingest.php --refresh` applied the fix without losing the AI briefs. All 222 paragraphs were then confirmed to sit on the right page.
