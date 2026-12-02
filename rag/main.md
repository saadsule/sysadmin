# main: how to talk about this project

A script, not a lecture. Say it in your own words. Times are rough; the whole thing fits in 10 to 12 minutes plus questions.

---

## 1. Opening (30 seconds)

> "I built a legal assistant over judgments of the Federal Constitutional Court of Pakistan. It does four things: summarises a judgment, answers questions with paragraph and page citations, finds *real* precedents for a case, and analyses a new case you paste or upload.
> The hardest part is precedent. Two cases being about the same topic doesn't make one a precedent for the other, so I designed the whole system around that, and around never making up law.
> It runs entirely on my laptop for free: PHP, SQLite and Gemini's free tier."

---

## 2. The one idea to land (1 minute)

> "A normal chatbot (embeddings plus 'chat with your documents') finds text that *sounds similar*. In law that's the trap. A tax case about a provincial cess and a tax case about income tax are both 'tax', but neither helps the other.
> A precedent is about the **legal question, the law applied, and the facts the decision depended on**. So instead of searching raw text, I first turn each judgment into a structured **case brief**: the legal questions, the provisions, the material facts, the holding, and whether it's ratio or obiter. Then I compare **briefs issue by issue**, not paragraphs."

If asked "why no embeddings?": *"They measure topical similarity, which is exactly the failure I'm trying to avoid. I'd use them only as a recall helper, and keyword search with legal-specific weighting did the job for 12 cases."*

---

## 3. Walk through the architecture (2 minutes)

Draw or say this chain:

**PDF → rules (no AI) → database → Gemini brief (once per case) → search and compare → verify → show**

1. **Ingest, no AI.** `pdftotext`, then patterns read the judges, case numbers, dates, court below, outcome, reported or not, and split numbered paragraphs with page numbers. *"Facts like the court, judges and dates come from code, so they can't be hallucinated."*
2. **Case brief, one Gemini call per case**, stored. Every item cites paragraph numbers, and code deletes any paragraph number that doesn't exist.
3. **Retrieval.** SQLite FTS5 (BM25 keyword search) for questions; for precedents, a shortlist from the briefs' legal questions plus shared **specific** laws (a law that's in nearly every judgment, such as Art. 185(3), counts for almost nothing, using IDF weighting).
   *Shortlist, if asked how:* BM25 over each case's legal-question text (law names excluded on purpose), plus overlap of **shared specific laws weighted by rarity (IDF)**, merged by reciprocal rank fusion, plus small bonuses for the same issue type and area of law. Top 8 go forward. Details in `WHAT_WE_BUILT.md` section 17.
4. **Gemini as the judge**, on the shortlist only, using a fixed checklist: same legal question? same provision? are the key facts present or absent? ratio or obiter? reasoned judgment or a thin order? It gives one of five labels.
5. **Verification layer** (this is what I'm proudest of): see section 5.

---

## 4. Live demo (4 minutes), in this order

1. **Selected-case clarity.** Click a case; point at the blue "✓ SELECTED" tag and the bar saying what Send will use. Click again to unselect.
2. **Summary + Case at a glance.** Pick a case, "two paragraphs". Show: the *copied from the document* box (court, judges, dates, final order word for word) vs the *AI-written* key facts. Click a ¶ link: the PDF opens at the right page. Point at the "✓ fact check" line.
3. **Unseen file.** Summarise tab, choose a PDF that's *not* in the collection. Same output; nothing is stored.
4. **Ask a question with nothing selected**, e.g. *"Can someone with a minor criminal conviction be refused a government job?"* Show the scope line ("Searched all N judgments; drew on 7"). Then ask the same with an unrelated case selected: it says the judgment doesn't address it. *"It refuses rather than guesses."*
5. **Precedents.** Pick a case → Precedents. Show "most relevant first", then open "Show the other judgments I checked". Open one card: the verified quote and the ¶ links.
6. **Analyse a new case with facts only.** Paste the land-surrender example (below). Show the one analogy with its quote, and the "facts I'd need to know" list.
7. **Add to collection.** The "+ Add a judgment PDF" button; the new case appears and is selected.

Facts-only example to paste:
> *Our client's grandfather surrendered surplus land under the Land Reforms Act 1977 in 1978. The land was resumed and allotted to tenants. Forty years later the grandson asks to reopen the surrender and recalculate the produce index units. The Land Commissioner refused and the Lahore High Court dismissed his writ petition. Can he still challenge it, and does the delay matter?*

---

## 5. The "don't trust the AI" layer (2 minutes). This is your differentiator.

Say: *"Every place the AI could make something up, code checks it."*

| AI could... | Code does... |
|---|---|
| cite a paragraph that doesn't exist | looks every citation up in the database; invalid ones are shown in red |
| claim a precedent applies for a made-up reason | the model must give a **word-for-word quote**; PHP searches for it in the cited paragraphs; if absent, the label is **automatically downgraded** to "same subject only" |
| change a date, court, amount or section | the court is read from the PDF by code and handed to the model; afterwards every date, law number, amount and court in the answer is checked against the document and flagged if not found |
| write an overall summary that contradicts its own ratings | the "overall" line is written by code from the final labels |
| answer outside the corpus | prompt: "ONLY the text provided"; if excerpts don't answer, it says so |

A good story to tell (it's true): *"I caught the model giving a convincing but false reason for an analogy: real paragraph numbers, wrong reasoning. Citation checking alone didn't catch it. That's why I added the verified quote."*

---

## 5b. How I tested it (1 minute; details and script in `precedent_accuracy.md`)

> "I tested it like an exam: 30 precedent cases with known answers (including traps, a hidden instruction and Urdu input), 8 question tests, and a browser test that clicks through the real page. The tests caught the AI matching on general themes and contradicting its own checklist, so I added code checks and a second, independent AI review. Over four runs, wrong matches went from 8 to 0, while it still found every case it should."

## 6. Honest limitations (say them before they ask)

- **Only 12 of about 150 judgments**, so "no relevant precedent in the corpus" is often the right answer.
- **Half of the 12 are 2 to 3 page leave-refused orders**: low precedential weight. The system labels them that way.
- **The quote check is strict**: it favours precision over recall, so a genuine analogy can be downgraded.
- **Not legal advice.** The UI shows evidence and reasoning, not verdicts. A lawyer must check the labelled precedents.
- **Only one label was hand-verified against the source text**; I'd want a lawyer to review a sample.
- **The fact guard checks that a detail exists in the document, not that it's attached to the right event.** That's what the clickable paragraph citations are for.
- **Free-tier Gemini** may use submitted text and has rate limits and availability swings (I hit overload errors on stronger models).
- **Scanned PDFs** aren't supported (no OCR). Odd layouts fall back to page blocks with approximate paragraph numbers, and the screen says so.

---

## 7. Likely questions and good answers

**"How do you know it's accurate?"**
Three layers: paragraph citations verified in the database; verified quotes for precedents; a fact guard on dates, courts, amounts and sections. And honest labels (ratio vs obiter, reported vs not). I also tested with unseen judgments and with facts-only input.

**"Is comparing judgments with judgments a fair test?"**
For the *collection*, yes: precedent lives in the reasoning, which only a judgment has. For the *new case*, a finished judgment gives the system extra help (the court's own sharpened issues and the outcome), so it's an optimistic test. The fairer test is facts plus question with no outcome, which the tool supports and I ran.

**"Why PHP?"**
The brief asked for a PHP backend. It's a thin layer: SQLite, `pdftotext`, one REST call to Gemini. The design doesn't depend on it.

**"How would you scale to all 150, or 10,000?"**
Ingest and briefs are per-document and incremental (the "add a PDF" button already does it). Retrieval would move to a proper search engine with embeddings as a *recall* stage only; the issue-level comparison and the verification stay. Cost is about one model call per case for the brief, plus one per comparison.

**"What would you do with more time?"**
(1) A small gold set of cases with lawyer-labelled precedents to measure precision and recall. (2) Citation-graph signals: which cases the court itself cites or follows. (3) A stronger model for stage 2 (the free tier limited me). (4) Overruled or distinguished tracking. (5) Urdu and scanned-PDF support.

**"What if Gemini is down?"**
Retries on 429 and 503. Ingest and keyword search don't need it, and stored briefs and cached summaries still work.

**"Where does your data go?"**
Judgment text is sent to Gemini's free tier. These are public judgments, but for confidential client facts I'd use a paid or private deployment.

**"How does it know which court / judge / date?"**
Code, not AI. The judgment layout is regular, so patterns read the heading and footer. The AI is only used for reading comprehension.

**"Walk me through the precedent labels."**
Directly applicable (same question, same law, facts match); applicable by analogy (different law, same kind of question, a specific rule transfers); distinguishable (a material fact differs); same subject only (not a precedent); potentially conflicting (points the other way).

---

## 8. Things to avoid saying

- Don't say it "understands the law". Say it *structures, retrieves and checks*.
- Don't claim 100% accuracy. Claim *every claim is traceable and checkable*.
- Don't hide the 12-case limit. It's the single biggest caveat; naming it first builds trust.
- Don't call the FCCP "the Supreme Court".
- Don't show the API key or `.env`. Rotate the key after the interview, since it was pasted into a chat.

---

## 9. If you only have 2 minutes

> "Four features, one principle: precedent means the same *legal question*, not the same topic. So I turn each judgment into a structured brief, shortlist candidates cheaply, let Gemini judge issue by issue with a checklist, and then verify everything the AI says: paragraph citations against the database, quoted rules against the source text, dates and courts against the document. Facts like judges and dates come from code, not AI. It's free, local, and it says 'no precedent found' when that's true."
