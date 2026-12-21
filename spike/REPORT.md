# SEOfa — Spike: Persian keyphrase matching in Rank Math and Yoast

Date: 2026-12-21 · Rank Math 1.0.285 (free) · Yoast SEO 29.1 (free) · WordPress latest, site language `fa_IR`, block editor · run locally in WordPress Playground.

## Question

Can a companion plugin make Rank Math and Yoast recognise Persian variants of the focus keyphrase, without touching the post content?

**Answer: yes, for both.** For the main checks (content, intro, density, SEO title, subheadings), the scores go from failing to the same level as an exact match. Some edge cases remain (below).

## Test posts

Each post uses the variant in the title, the first sentence, two H2s and two body paragraphs (5 times in about 460 words).

| Case | Focus keyphrase | Form written in the post | Problem |
|---|---|---|---|
| A | ترازو دیجیتال | ترازو دیجیتال | Control (exact) |
| B | ترازو دیجیتال | ترازو ديجيتال | Arabic yeh (ي) in the post |
| C | ترازو دیجیتال | ترازوهای دیجیتال | Plural + ezafe |
| D | ترازو دیجیتال | ترازوی دیجیتال | Ezafe after و |
| E | لپ‌تاپ استوک | لپ تاپ استوک | ZWNJ in keyphrase, space in post |
| F | لپ‌تاپ استوک | لپتاپ استوک | ZWNJ in keyphrase, joined in post |
| G | ترازو ديجيتال | ترازو دیجیتال | Keyphrase typed with Arabic yeh |
| H | لپ‌تاپ استوک | لپ‌تاپ استوک | Control (exact, with ZWNJ) |

## Results

Rank Math: overall SEO score (out of 100) and pass/fail of the 7 keyphrase tests.
Order of the tests: content · first 10% · density · SEO title · permalink · subheadings · title starts with keyphrase.
Yoast: introduction / density / SEO title (9 = green, 6 = orange, 2–4 = red).

| Case | Rank Math before | Rank Math after | Yoast before | Yoast after |
|---|---|---|---|---|
| A control | **64** · ✅✅✅✅✅✅✅ | **64** · ✅✅✅✅✅✅✅ | 9 / 9 / 9 | 9 / 9 / 9 |
| B Arabic yeh in post | **4** · ❌❌❌❌❌❌❌ | **59** · ✅✅✅✅❌✅✅ | 3 / 4 / 2 | 9 / 9 / 9 |
| C plural | **7** · ❌❌❌❌❌✅❌ | **59** · ✅✅✅✅❌✅✅ | 3 / 4 / 2 | 9 / 9 / 9 |
| D ezafe | **7** · ❌❌❌❌❌✅❌ | **59** · ✅✅✅✅❌✅✅ | 3 / 4 / 2 | 9 / 9 / 9 |
| E ZWNJ → space | **4** · ❌❌❌❌❌❌❌ | **18** · ✅✅✅❌❌✅❌ | 3 / 4 / 2 | 9 / 9 / 9 |
| F ZWNJ → joined | **64** · ✅✅✅✅✅✅✅ | **64** · ✅✅✅✅✅✅✅ | 3 / 4 / 2 | 9 / 9 / 9 |
| G Arabic yeh in keyphrase | **4** · ❌❌❌❌❌❌❌ | **64** · ✅✅✅✅✅✅✅ | 3 / 4 / 2 | 9 / 9 / 9 |
| H control with ZWNJ | **61** · ✅✅✅✅✅❌✅ | **64** · ✅✅✅✅✅✅✅ | 9 / 9 / 9 | 9 / 9 / 9 |

The post content in the database was not changed. Checked: post C still contains «ترازوهای دیجیتال» after being opened in the editor.

## What we learned about each plugin

### Rank Math
- **No Persian normalization at all.** One Arabic «ي» drops the score from 64 to 4. Plural and ezafe forms are not recognised.
- It removes ZWNJ from the keyphrase, but not from subheadings. So even a correctly written «لپ‌تاپ» fails the subheading test (case H). This is a bug in Rank Math.
- **Extension points that worked:**
  - PHP filter `rank_math/metabox/diacritics`: a map of `replacement => regex` that Rank Math applies to the **keyphrase, SEO title and content** before every test. This fixed letters, plural/ezafe in the title, and the ZWNJ bug.
  - JS filter `rank_math_content` (wp.hooks): changes the copy of the content that gets analysed. Used to rewrite variants into the exact keyphrase.
  - There are also `rankMath_analysis_*` JS filters for each test's score and thresholds (not needed here).

### Yoast
- **Yoast has a Persian language bundle** (`languages/fa.js`): function words, transition words, sentence length, passive voice, and a suffix-based word-form generator. But in the free version the word forms are **not** used for keyphrase matching. Every variant failed.
- It does not treat «ي» and «ی» as the same letter, or ZWNJ and space.
- **Extension point that worked:** the old but still supported `YoastSEO.app.registerPlugin` + `registerModification()` for the `content`, `title` and `data_page_title` fields. Everything (intro, density, SEO title) went green.

## How the spike works

- `seofa-spike/assets/seofa-matcher.js`: builds a regex from the keyphrase that accepts all variants and rewrites them, **in the analysis copy only**, to the keyphrase as the user typed it. Variants accepted:
  - ي/ى ↔ ی and ك ↔ ک
  - ZWNJ, space or nothing inside a word
  - plural «ها» and the suffixes ی، یی، ای، ام، اش، ات، مان، تان، شان، م، ت، ش
  - harakat and tatweel
  - With word boundaries, so «کتاب» does not match «کتابخانه».
  - 14/14 unit tests: `node spike/test-matcher.js`.
- `seofa-spike/assets/seofa-integrations.js`: registers the matcher with Rank Math (`rank_math_content`) and Yoast (`registerModification`).
- `seofa-spike/seofa-spike.php`: adds the Arabic→Persian letter map and a light, uniform stemmer (plural, ezafe after و/ا, ZWNJ) to Rank Math's diacritics map.

## Limitations and open issues

1. **Rank Math SEO title with a space variant (case E):** the title has no content filter, and a global map cannot merge «لپ تاپ» into «لپتاپ» without knowing the keyphrase. Possible fix: a JS map entry rebuilt whenever the keyphrase changes. Needs another spike, because Rank Math compiles the map once at load.
2. **Permalink/slug checks still fail for B–E.** This is partly correct: a slug with Arabic «ي» really is a different URL. But it shows a real product feature: **WordPress removes ZWNJ when it builds a slug** («لپ‌تاپ» → «لپتاپ»), so Yoast marks even case H's slug orange. SEOfa could fix slug generation, for example ZWNJ → «-».
3. **The light stemmer in the Rank Math map applies to all words**, not just the keyphrase. For example «قوی» → «قو» and «تنها» is protected only by the 3-letter rule. Matching stays consistent because both sides are stemmed, but there may be rare false matches. A word list or exceptions are needed before production.
4. **Over-matching risk in the matcher:** for example, keyphrase «کتاب» also accepts «کتابی» (adjective). This is acceptable for SEO scoring, but should be configurable.
5. **Fragility:**
   - Yoast's `registerModification` is a legacy API. It still works in 29.1, but Yoast may remove it.
   - Rank Math's `metabox/diacritics` filter is undocumented: it is visible in the code, but not a public contract.
   - Both need a version-matrix CI test.
6. **Not tested:** Classic editor, Elementor, Rank Math/Yoast Premium, the Yoast readability tab, term (category) pages, multiple Rank Math keywords.
7. **The content Rank Math sends to its server** (`updateMeta` → `rank_math/pre_update_metadata`) also passes through `rank_math_content`. The free version has no listener for it; Rank Math Pro should be checked.

## Decision

The core idea is **technically feasible** with no hacks into the other plugins' code, only their extension points. Recommended for the MVP:
- Rank Math: diacritics map (PHP) + `rank_math_content` (JS).
- Yoast: `registerModification` on `content`, `title` and `data_page_title`.
- A shared matcher with tests.
- Extra MVP features suggested by the spike: fixing Persian slug generation (ZWNJ).

## Reproduce

```bash
cd <scratch>/tools && npx wp-playground-cli server --port 9410 --login \
  --blueprint=SEOFa/spike/fixtures/blueprint.json \
  --mount=<rank-math>:/wordpress/wp-content/plugins/seo-by-rank-math \
  --mount=<yoast>:/wordpress/wp-content/plugins/wordpress-seo \
  --mount=SEOFa/spike/seofa-spike:/wordpress/wp-content/plugins/seofa-spike \
  --mount=SEOFa/spike:/spike
```

Open a test post (IDs 4–11 = cases A–H), open the Rank Math sidebar, and run `spike/measure.js` in the console. Activate «SEOfa Spike» to get the after numbers.
