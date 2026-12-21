# SEOfa · سئوفا

Makes **Rank Math** and **Yoast SEO** understand Persian (Farsi). A companion plugin, not a replacement.

- **Persian keyphrase matching** in the block editor: Arabic «ي/ك» vs Persian «ی/ک», ZWNJ / space / joined («لپ‌تاپ»، «لپ تاپ»، «لپتاپ»), plural and ezafe («ترازوهای»، «ترازوی»), diacritics and tatweel. Only the analysed copy changes, never your content.
- **Persian-friendly slugs**: «لپ‌تاپ استوک» → `لپ-تاپ-استوک` instead of `لپتاپ-استوک`. Saved slugs are never changed.

## Results

Eight test posts, each using one Persian variant of the focus keyphrase five times (details in [spike/REPORT.md](spike/REPORT.md)):

| Variant in the post | Rank Math without → with SEOfa | Yoast (intro / density / title) without → with |
|---|---|---|
| Arabic «ي» | 4 → 64 | red → green |
| Plural «ترازوهای» | 7 → 64 | red → green |
| Ezafe «ترازوی» | 7 → 64 | red → green |
| ZWNJ typed as space | 4 → 64 | red → green |
| Keyphrase typed with Arabic «ي» | 4 → 64 | red → green |

64 is the score of the exact-match control post. Rank Math (free) and Yoast SEO (free), WordPress 7.2, `fa_IR`.

## Development

```bash
node tests/js/run.js          # matcher unit tests
php tests/php/run.php         # normalizer unit tests (same fixtures as JS)
composer install && vendor/bin/phpcs
```

End-to-end: `tests/e2e/blueprint.json` starts WordPress Playground with Rank Math, Yoast, SEOfa and the test posts, and runs the slug tests (`tests/e2e/slugs.php`).

Product document (Persian): [docs/PRD.md](docs/PRD.md).

## License

GPL-2.0-or-later.
