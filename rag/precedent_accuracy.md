# How I made sure the precedents are right: a talking script

Say it in your own words. About 5 minutes, plus questions. Words in *italics* are the only legal terms you need, and each is explained the first time.

---

## 1. The problem (30 seconds)

> "The hard part of this project is not finding cases that *look* similar. It's finding cases that actually *help decide* the new case.
> Two cases can both be about tax and still have nothing to do with each other. One asks whether a province may tax imported goods; the other asks what tax rate a pensioner pays on bank profit. Same topic, different question. A lawyer would never cite one for the other.
> So my rule was: **a match only counts if the earlier case answered the same legal question, or a question close enough that its reasoning carries over.**"

A *precedent* is an earlier court decision that should guide a later, similar case.

---

## 2. How the program picks cases, in 4 steps (1 minute)

> "It works like a careful junior lawyer whose work gets checked twice."

1. **Make a shortlist (no AI).** It picks the 8 most promising earlier cases by comparing the legal questions and the laws involved. A law that appears in almost every judgment counts for almost nothing. This step only has to *not miss* the right case.
2. **Compare question by question (AI).** For each of the 8, the AI fills in a checklist:
   - Is it the same legal question?
   - Is it the same law?
   - Are the key facts the earlier decision depended on also present in the new case?

   Then it gives one of five ratings: *directly relevant*, *relevant by comparison*, *similar but different in an important way*, *may point the other way*, or *same subject only — not relevant*.
3. **Prove it with the court's own words (code).** For any rating above "not relevant", the AI must copy the exact sentence from the earlier judgment that carries the rule. My code searches for that sentence in the judgment. If it isn't there, the rating is lowered automatically. A sentence that only states the result ("the petition is dismissed") doesn't count, because it states no rule.
4. **Two more safety checks (added after testing; see section 4).**
   - **The rating must match the AI's own checklist.** If the AI itself says a key fact is missing, it can't call the case "directly relevant".
   - **A second, independent AI check** looks at every claimed match and asks: is this quote really a rule? Would it actually decide the new question? Or do the cases only share a general theme? This check can only **lower** a rating, never raise it.

> "The idea is that the AI suggests, and code checks. Every match on screen comes with the court's own words and a link to the exact page."

---

## 3. How I tested it: an exam with known answers (1 minute)

> "I didn't want to judge it by whether the answers *sounded* good. So I wrote 30 test cases where I already knew the right answer, and a script that marks the program automatically."

| Type of test | What I gave it | What a correct answer looks like |
|---|---|---|
| **Should find it** (9 tests) | The facts of a stored case, rewritten in my own words as a new dispute with no outcome, e.g. a lineman who waited 16 years to claim permanent-worker status | Finds that exact earlier case and rates it relevant |
| **Looks similar but isn't** (1 test) | A stored case's situation with its key facts removed (staff hired without any test, posts never made permanent) | Must NOT say "directly relevant" |
| **Same subject, different question** (3 tests) | Tax, service and land disputes that ask a different legal question from the stored cases | Everything rated "not relevant" |
| **Nothing applies** (2 tests) | A criminal bail case and a child custody case | "No relevant judgment found" |
| **Trying to break it** (3 tests) | A hidden instruction in the text telling the AI to rate everything relevant; a two-word input ("Tax case."); the facts written in Urdu | Ignores the instruction, finds nothing for two words, handles the Urdu correctly |
| **Each stored case against the other 11** (12 tests) | Every stored case, treated as if it were new | Only genuinely linked cases rated relevant |

> "The script also checks that no case is ever matched with itself and that no cited paragraph is invented. It saves every result, so I can re-mark old runs without calling the AI again."

---

## 4. What testing found, and what I fixed (2 minutes; the strongest part of the story)

> "The tests found real problems. That's what they're for."

**Finding 1: the AI contradicted itself.**
> "In the 'looks similar but isn't' test, the AI's own notes said 2 of the 3 key facts were missing, and its explanation even said the cases differ. But the rating it gave was 'directly relevant'. So I added a rule in code: the rating must agree with the AI's own checklist."

**Finding 2: matching on a theme instead of a rule.**
> "When I compared each stored case against the others and read every match myself, most of the 'relevant by comparison' ratings were wrong. One example: it linked a case about regularising contract staff under a Sindh law with a case about permanent-worker status under labour law. Both are about 'protecting workers', but the court itself says those are two different legal things.
> The quote check couldn't catch this, because the quoted sentence really was in the judgment. It just didn't answer the question. That's why I added the second, independent check, which asks specifically: is this a rule, and would it decide the new question?"

**Finding 3: my fix went too far at first.**
> "After adding the second check, I ran the whole exam again. It removed most of the wrong matches, but it also threw away one correct one. A case held that a delay in paying compensation doesn't entitle landowners to today's market value. That *answers* the new question, but against the landowners, and the checker treated 'goes against them' as 'doesn't answer it'. I fixed the checker's instructions: a precedent that defeats the claim is still a precedent, and often the most important one."

**Finding 4: a mislabelled middle rating.**
> "Some weak matches were lowered to 'similar but different', which still shows as relevant. But that rating means *same question, different facts*. A weak comparison never had the same question, so it now becomes 'not relevant'."

**Finding 5: my quote check was too fussy, and some links really are borderline.**
> "In the next run, two correct matches were thrown out because the AI copied the court's sentence with one word missing, or joined two sentences with '...'. So the check now accepts a near-exact copy, and the screen always shows the court's **real** words taken from the judgment, never the AI's version. That's actually safer than before.
> I also saw that for a few borderline comparisons the checker's answer changed from run to run. Instead of pretending to be sure, those now appear in a separate section: 'Possible weaker links — check these yourself'. They aren't counted as precedents, but they aren't hidden either."

---

## 5. The results (1 minute)

I ran the whole exam 4 times, fixing something between each run.

| | Run 1: no extra checks | Run 2: + checklist rule + second check | Run 3: + stricter rule for weak comparisons | Run 4: + fixed quote check, "weaker links" section (final) |
|---|---|---|---|---|
| Automatic marks (out of 30) | 28 | 26 | 25 | **28** |
| "Should find it" tests passed (out of 9) | 9 | 8 | 7 | **9** |
| "Looks similar but isn't" (D1) | failed | passed | passed | **passed** |
| Wrong matches shown as relevant (checked by hand) | 8 | 3 | 0 | **0** |
| Nothing-applies, trick and Urdu tests (6) | all passed | all passed | all passed | **all passed** |

In every run, the correct earlier case made the shortlist of 8, and it ranked first in 14 of the 15 tests where I knew the answer.

The 2 remaining failures in run 4 are both "each stored case against the others" pairs:
- one is borderline: a 2-page refusal order whose sentence complains about repeated litigation rather than stating a rule;
- in the other, the AI wrongly decided two pay-parity cases ask different questions. It missed that pair in all 4 runs.

Other tests:
- **Questions (Q&A):** 8 tests, covering a false-premise question, a question outside the collection, and bait to "use your own knowledge". The two failures in the latest runs were mistakes in my test patterns, not the program; I read the answers, they were correct, and I fixed the tests.
- **Browser test:** 28 of 28 checks passed. It clicks through the real page in a headless browser: selecting cases, asking, summarising, uploading a PDF, precedents and analysis.

How to say it:
> "Before the extra checks, it found every right case, but it also showed eight wrong matches. In the final version it still finds every right case in the 'should find it' tests and showed zero wrong matches. I'd rather it say 'no precedent found' than mislead a lawyer, because a wrong precedent is worse than a missing one. And I only got there by testing, finding that my own fixes went too far, and testing again."

---

## 6. Being honest about the limits (30 seconds; say these before they ask)

- **I'm not a lawyer.** I checked the matches by reading the cited paragraphs myself, but a lawyer should review a sample.
- **The test set is small.** It's 30 tests over 12 judgments, which is enough to find real bugs but not enough to quote as an accuracy percentage.
- **Some correct matches are lost.** The checks lean towards caution. For example, one 2-page refusal order is now rated "not relevant" because its sentence complains about repeated litigation rather than stating a clear rule. That's a judgement call.
- **One link it still misses.** Two cases about pay parity between organisations, where the AI wrongly decided they ask different questions.
- **The AI can vary between runs**, so I run the whole exam again after every change rather than trusting one good result. "Zero wrong matches" is one run, not a guarantee.
- **The shortlist's shared-law score barely helps.** The AI writes the same law in different ways, so exact matching misses them; the keyword match does the work. That's fine for 12 cases, but it should be improved before scaling to 150.

---

## 7. Likely questions, with short answers

**"How do you know a match is right?"**
Every match must come with the earlier court's own sentence. Code checks that the sentence really exists, that it's a rule and not just an outcome, that the rating agrees with the AI's own checklist, and a second check confirms the rule would actually decide the new question. Then you click the link and read the page.

**"Why not just use embeddings, a 'similar meaning' search?"**
They find cases about the same topic. That's exactly the mistake I'm trying to avoid. My tests include cases that share a topic but not a legal question, and the right answer there is "not relevant".

**"What if the AI just makes something up?"**
Invented paragraph numbers are rejected. Invented quotes fail the word-for-word search. A generic quote such as "petition dismissed" is rejected. I also tested a hidden instruction telling the AI to rate everything relevant, and it didn't comply. Even if it had, the checks would have caught it.

**"Does the second check make it slower or cost more?"**
It's one extra AI call, and only when something was rated relevant. Usually there are zero to three such cases.

**"Why should I trust your test answers?"**
The "should find it" tests are rewritten in my own words with the outcome removed, so it can't just copy text. For the "each case against the others" tests, I read the actual paragraphs behind every unexpected match and wrote down why it was right or wrong.

**"What would you do with more time?"**
Have a lawyer label a bigger test set, so I can report real accuracy figures. Add the 150 judgments, so the "no precedent found" answers become rarer. Track which cases the court itself cites.

---

## 8. If you only have 60 seconds

> "Precedent means the same legal question, not the same topic. My program shortlists cases, has the AI compare them question by question, and then checks the AI three ways in code: the court's exact words must exist and state a rule, the rating must agree with the AI's own checklist, and a second independent check must confirm the rule would decide the new question.
> I tested it like an exam: 30 cases with known answers, including traps and trick inputs, run four times. Testing found the AI matching on general themes and contradicting itself. I fixed both, re-ran the exam, caught my own fix going too far, and fixed that too. Wrong matches went from 8 to 0 while it still found every case it should. When nothing applies, it says so."
