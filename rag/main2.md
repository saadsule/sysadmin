


## 1. Opening (1 minute)

> "I built a legal research assistant over judgments of the Federal Constitutional Court of Pakistan. It does four things:
> 1. summarises a judgment;
> 2. answers questions, pointing to the exact paragraph and page;
> 3. finds earlier judgments that genuinely matter for a case, called precedents;
> 4. analyses a brand-new case you paste in or upload.
>
> It's completely free and runs on this laptop: PHP, a SQLite database, and Google's free Gemini AI.
> My priority was **accuracy over sounding clever**: it should never make up law, and it should say 'nothing found' when that's the truth."

---

## 2. The one idea (1 minute)

> "The hardest part is precedent. Most AI search tools find text that *sounds* similar. In law that's a trap.
> Two tax cases can have nothing to do with each other: one asks whether a province may tax imported goods, the other asks what tax a pensioner pays on bank profit. Same topic, different legal question.
> A precedent only counts if the earlier court answered **the same legal question**, under the same law, on similar key facts, or a question close enough that its reasoning carries over.
> So I didn't build a 'find similar text' tool. I built one that compares **legal questions**, and then checks the AI's work."

---

## 3. How it works (2 minutes)

> "There are four layers."

**1. Reading the PDFs (no AI).**
> "Code reads each judgment and stores the judges, case numbers, dates, the court below and the final order, and splits it into the court's numbered paragraphs, each with its page. Because these facts come from code, the AI can't change them."

**2. A case brief per judgment (AI, once per case).**
> "The AI turns each judgment into a structured summary: the legal questions, the laws applied, the key facts and what was decided, each pointing to its paragraph. Code deletes any paragraph number that doesn't exist."

**3. Finding precedents in two steps.**
> "First, plain code makes a shortlist of 8 cases by matching the legal questions and any rare laws they share. A law that appears in almost every judgment counts for nothing.
> Then the AI compares each one question by question, with a checklist: same question? same law? are the key facts present? It gives one of five ratings, from 'directly relevant' down to 'same subject only — not relevant'."

**4. Checking the AI (the most important part).**
> "Every rating has to survive three checks in code:
> - The AI must copy the earlier court's exact words, and my code looks them up in the judgment. A bare 'petition dismissed' doesn't count, because it isn't a rule.
> - The rating must agree with the AI's own checklist. If it says a key fact is missing, it can't call the case 'directly relevant'.
> - A second, independent AI check asks: is this really a rule, and would it decide the new question, or do the cases just share a theme? It can only lower a rating, never raise it.
>
> The idea is simple: **the AI suggests, code checks.**"

---

## 4. Live demo (5 minutes)

While the AI is working (15 to 60 seconds), keep talking. Each step has a line for the wait.

**Step 1: Selecting a case (15 seconds)**
- Click C6 and point at the blue highlight and the bar above the input box. Click it again to un-select.
> "It's always clear what the next question will use: one judgment, or all of them."

**Step 2: Ask a question across all judgments (1 minute)**
- Tab: *Ask a question*, nothing selected. Type:
  `Can a worker who filed his claim many years late still be declared a permanent workman?`
- While waiting:
> "It finds the 12 best-matching paragraphs by keywords and lets the AI answer from those only."
- Point at:
  - the blue citation links (click one: the PDF opens at the right page);
  - the "✓ Fact check" line;
  - the "Searched all 12 judgments" line.
- Then select **C8** (the tax case) and ask the same question.
> "Now it searches only the tax case, and it says that judgment doesn't address this. It refuses rather than guesses."

**Step 3: Summary with "Case at a glance" (1 minute)**
- Tab: *Summarise a judgment*, select C6, choose 2 paragraphs, Send. It shows instantly because you warmed it up.
- Point at the two halves of the glance box:
> "The top half is copied from the document by code: court, judges, dates, the final order word for word. The bottom half is written by AI, and every point links to its paragraph. After the summary, the program checks that every date, law number, amount and court name actually appears in the document."
- Optional: choose the `916e` PDF with the file picker and Send.
> "This judgment isn't in the collection. It's read on the spot, nothing is stored, and the links open my own file."

**Step 4: Analyse a new case, a real match (1.5 minutes)**
- Tab: *Analyse a new case*. Paste:
  > A lineman has worked for a government-owned electricity company since 2001 on regular, year-round duties but was never made a permanent workman. In 2017 he filed a grievance petition under the Standing Orders Ordinance, 1968 asking to be declared permanent. The company says the claim is time-barred after sixteen years and the labour forum cannot regularise anybody.
- While waiting:
> "First it works out the legal questions in my text. Then it shortlists 8 judgments, compares them, and checks every claim."
- Point at, in order:
  - the legal questions it found;
  - **C6 at the top as the "Most relevant case", rated "Directly relevant"**;
  - the court's own words with "✓ checked";
  - "✓ Passed a second, independent check";
  - the page link.
- Open "Show the other judgments I checked and how relevant each one is".
> "Only the most relevant case is shown in full. The rest are one click away, ordered from most to least relevant, and each says why it doesn't count."

**Step 5: Analyse a new case, a trap (1 minute)**
- Paste:
  > A bank deducted withholding tax at 20% on profit paid to a pensioner's savings account under the Income Tax Ordinance, 2001, although the pensioner says senior citizens are entitled to a reduced rate under a later notification.
> "The collection has two tax judgments. A similarity search would happily suggest them."
- Point at the amber box: **No earlier judgment in the collection is a real precedent for this case.** Below it, C10 (a tax case) is shown as the **closest judgment, marked "not a precedent"**.
> "Same topic, different legal question, so it says no. It still shows the closest one and why it doesn't count, and everything else it checked is one click away. With only 12 of about 150 judgments, 'nothing found' is often the right answer."

**Optional: adding a judgment.** Mention the "+ Add a judgment PDF" button, but don't click it live: it adds the file permanently.

---

## 5. How I made sure it's accurate (2 minutes; this is your strongest part)

> "I didn't judge it by whether the answers sounded good. I wrote an exam with known answers:
> - 30 precedent tests:
>   - 9 where I rewrote a stored case's facts in my own words with no outcome, so it should find that case;
>   - traps with the same topic but a different question;
>   - a case with the key facts removed;
>   - criminal bail and child custody, where nothing applies;
>   - a hidden instruction telling the AI to rate everything relevant;
>   - Urdu input;
>   - every stored case compared with the others.
> - 8 question tests, including a false-premise question.
> - A browser test that clicks through the real page."

> "The tests found real problems:
> - **The AI contradicted itself.** Its notes said key facts were missing, but it still said 'directly relevant'.
> - **It matched on themes.** It linked two employment cases about 'protecting workers' that the court itself says are legally different.
>
> So I added the checks I described. Then my first fix went too far: it threw away a correct precedent because the precedent went *against* the person bringing the case. I fixed that too, re-ran everything, and repeated until it was stable."

The table shows how the results changed across the four runs:

| | Run 1 | Final (run 4) |
|---|---|---|
| Wrong matches shown as relevant (checked by hand) | 8 | 0 |
| "Should find it" tests passed | 9 / 9 | 9 / 9 |
| Traps, trick inputs, Urdu | all passed | all passed |
| Browser test | — | 28 / 28 |

> "In every run, the right case made the shortlist of 8. Testing also caught a bug in reading one PDF (wrong case numbers and page headers mixed into the text), which I fixed without rebuilding anything."

---

## 6. Honest limits (1 minute; say these before they ask)

> "A few honest limits:
> - **I'm not a lawyer.** I checked every match by reading the paragraphs myself, but a lawyer should review a sample.
> - **Small collection:** 12 of about 150 judgments, and half are 2–3 page refusal orders with little reasoning.
> - **Small exam:** good for finding bugs, too small to quote as an accuracy percentage. The AI also varies between runs, so I re-run the full exam after every change.
> - **Caution costs a little:** it misses a couple of borderline links, and borderline ones go into a 'possible weaker links' section rather than being claimed as precedents.
> - **The free AI service** may use the text it's sent, and it can be slow or busy. Scanned PDFs aren't supported.
> - **It isn't legal advice.** It shows evidence and reasoning, not verdicts."

---

## 7. Close (20 seconds)

> "So: four features, one principle. A precedent means the same legal question, not the same topic. Facts come from code, the AI's claims are checked against the court's own words, and I tested it like an exam and fixed what the exam found. When nothing applies, it says so. Happy to take questions."

---

## 8. Likely questions

**"How do you know a match is right?"**
It has to come with the earlier court's own sentence, which code finds in the judgment. The rating has to agree with the AI's own checklist, and a second check confirms the rule would decide the new question. Then anyone can click the link and read the page.

**"Why not embeddings / vector search?"**
They find similar *topics*. That's exactly the mistake I'm avoiding, and my trap tests check that topic-only matches are rejected. With 150 or more judgments I'd use them only to help build the shortlist, never to decide relevance.

**"How does the shortlist work?"**
Keyword scoring (BM25) on each judgment's legal questions, with law names left out because some laws appear everywhere. Plus credit for sharing a *rare* law, and small bonuses for the same type of question and the same area of law. The right case was in the top 8 in every test.

**"What if the AI makes something up?"**
- An invented paragraph number is shown in red and rejected.
- An invented quote isn't found, so the rating is lowered.
- A wrong date, court or section number in a summary is flagged.
- A hidden instruction to rate everything relevant was ignored in testing, and the checks would have caught it anyway.

**"Where do the judges, dates and case numbers come from?"**
From code reading the PDF layout, not the AI. The judgments have a regular layout: "Present:", the case number, "against the judgment dated...". I tested that every one of the 222 paragraphs sits on the right page.

**"Why PHP?"**
The brief asked for a PHP backend. It's a thin layer: SQLite, a PDF-to-text tool, and calls to the AI. The design doesn't depend on the language.

**"How would it scale to all 150, or 10,000?"**
- Adding a judgment is already one click.
- The shortlist would move to a proper search engine.
- The question-by-question comparison and the checks stay the same.
- Cost: one AI call per judgment for its brief, plus about two per analysis.

**"What would you do with more time?"**
- Have a lawyer label a bigger test set, to get real accuracy numbers.
- Improve how laws are matched (the AI writes the same law in different ways).
- Track which cases the court itself cites or overrules.
- Use a stronger AI model for the comparison step.
- Add support for scanned PDFs.

**"What does it cost?"**
Nothing. Everything runs locally, and the AI is on Google's free tier.

**"Is the client's data safe?"**
These are public judgments. Confidential client facts would need a paid or private AI deployment, because the free tier may use what it's sent.

---

## 9. If you only get 2 minutes

> "It's a legal assistant over the Federal Constitutional Court's judgments: summaries, cited answers, precedents, and analysis of new cases. Free, and running locally.
> The key idea: a precedent means the same legal question, not the same topic. So code reads the facts from the PDFs, the AI compares legal questions, and code then checks every claim against the court's exact words, against the AI's own checklist, and with a second independent check.
> I tested it with 30 known-answer cases including traps and trick inputs. Testing found the AI matching on themes; I fixed it, and wrong matches went from 8 to 0 while it still found every case it should. When nothing applies, it says so."

---

**After the interview:** rotate the Gemini API key, because it was pasted into a chat.
