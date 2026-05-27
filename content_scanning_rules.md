# Content & Brand Values Scanning Rules

This document outlines the rules, metrics, and heuristics used by the **Content Insights** and **Brand Values** engines. Use this as a reference or prompt guide to write copy that deliberately passes or fails these checks.

## 1. Reading Level & Complexity
The scanner calculates the overall reading complexity using the **Flesch-Kincaid Grade Level** formula, alongside NLP heuristics for sentence and word complexity.

* **High Reading Level** (`reading-level-high`):
  * **Rule:** If the overall Flesch-Kincaid grade level exceeds **9** (roughly equivalent to lower secondary education).
  * **Failure Example:** Long, winding sentences packed with multi-syllable words. ("The obfuscation of the methodology necessitates an amalgamation of multidisciplinary paradigms.")
  * **Pass Example:** Short sentences. Common words. ("We use different methods to solve this problem.")

* **Sentence Readability** (`coga-readability`):
  * **Rule:** Flags sentences that are structurally too hard to read (e.g., too many clauses, overly long).

* **Complex Vocabulary** (`coga-simplify`):
  * **Rule:** Flags jargon and unnecessarily complex words, suggesting simpler alternatives.
  * **Failure Example:** "utilize", "facilitate", "in close proximity to"
  * **Pass Example:** "use", "help", "near"

## 2. Clarity & Style
These rules enforce clear, direct, and engaging copywriting.

* **Passive Voice** (`coga-passive`):
  * **Rule:** Flags instances of passive voice, recommending active voice.
  * **Failure Example:** "The report was written by the team."
  * **Pass Example:** "The team wrote the report."

* **Intensifiers & Weasel Words** (`coga-intensify`):
  * **Rule:** Flags weak, mitigating, or filler words that dilute the impact of a sentence.
  * **Failure Example:** "We *actually* think this is *very* good, *basically*."

* **Clichés** (`coga-cliches`):
  * **Rule:** Detects overused phrases and idioms that harm clarity.
  * **Failure Example:** "At the end of the day", "low-hanging fruit", "think outside the box".

* **Word Overuse** (`coga-overuse`):
  * **Rule:** Flags repetitive use of the same word within close proximity.

## 3. Inclusivity & Safety
Ensures the copy is appropriate and accessible to a diverse audience.

* **Inclusive Language** (`coga-equality`):
  * **Rule:** Flags insensitive, non-inclusive, or potentially offensive language (gendered terms, ableist language).
  * **Failure Example:** "businessman", "crazy", "man-hours"
  * **Pass Example:** "business person", "wild", "work hours"

* **Profanity** (`coga-profane`):
  * **Rule:** Flags inappropriate or profane language.

* **Language Mismatch** (`language-mismatch`):
  * **Rule:** Detects the primary language of the text and compares it to the declared `<html lang="...">` attribute.
  * **Failure Example:** Writing Spanish text on a page with `<html lang="en">`. 

## 4. Brand Values Resonance
The scanner measures how well your copy aligns with specific brand values using a custom dictionary and thesaurus (stemming).

* **Core Keyword Match**:
  * **Rule:** Flags exact dictionary matches for your brand value keywords. 
  * **Example:** If a core value is "Innovation", using the exact word "innovation" counts as a direct hit and raises the resonance score.

* **Synonym / Upgrade Opportunity**:
  * **Rule:** Flags words that are *synonyms* or related terms to your core brand values.
  * **Example:** If a core value is "Innovation", writing "creative" or "inventive" will be flagged. The system suggests upgrading these words to your actual core brand value to strengthen thematic resonance.
