=== SEOfa ===
Contributors: hparviz
Tags: persian, farsi, seo, slug, rtl
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Makes Rank Math and Yoast SEO understand Persian (Farsi) keyphrases, and gives Persian posts clean slugs.

== Description ==

Rank Math and Yoast SEO match the focus keyphrase letter by letter. Persian text breaks that in many ways that readers never notice:

* Arabic «ي» and «ك» instead of Persian «ی» and «ک» (very common when text is pasted or typed on an Arabic keyboard),
* the zero-width non-joiner (ZWNJ, «نیم‌فاصله») typed as a space, or left out: «لپ‌تاپ», «لپ تاپ», «لپتاپ»,
* plural and ezafe forms: «ترازوهای دیجیتال» and «ترازوی دیجیتال» for the keyphrase «ترازو دیجیتال»,
* diacritics and tatweel.

In our tests a single Arabic «ي» dropped the Rank Math score of a well-optimised post from 64 to 4, and Yoast SEO did not find the keyphrase at all.

SEOfa runs next to Rank Math or Yoast SEO (it does not replace them) and fixes this:

= Persian keyphrase matching =

In the block editor, SEOfa teaches the content analysis of Rank Math and Yoast SEO that all the variants above are the same keyphrase: in the content, the introduction, subheadings, the SEO title, the meta description and (Rank Math) the URL.

Only the copy of the text that those plugins analyse is changed. **Your post content is never modified.**

= Persian-friendly slugs =

WordPress deletes the ZWNJ when it builds a slug, so «لپ‌تاپ استوک» becomes «لپتاپ-استوک». SEOfa makes it «لپ-تاپ-استوک», and writes Arabic «ي»/«ك» as Persian «ی»/«ک».

**Slugs that are already saved are never changed.** Only a slug created on first publish, or one you type yourself, is affected.

= Privacy =

SEOfa makes no external requests, stores no data and adds no database tables.

= Supported =

* Block editor (Gutenberg).
* Rank Math SEO (free) and Yoast SEO (free). Either one, or both.

Classic editor, Elementor, category pages and on-site search are planned.

Development happens on [GitHub](https://github.com/hparviz/seofa).

== Frequently Asked Questions ==

= Does SEOfa change my content? =

No. It only changes the in-memory copy of the text that Rank Math or Yoast SEO analyse while you edit.

= Will my existing URLs change? =

No. SEOfa never touches a slug that is already saved.

= Can I turn the features off? =

Yes, with filters: `add_filter( 'seofa_slugs_enabled', '__return_false' );` and `add_filter( 'seofa_analysis_enabled', '__return_false' );`.

= Yoast SEO still shows the slug check as orange =

Yoast SEO compares the keyphrase with the slug in a background worker that SEOfa cannot reach yet. This is a known limitation.

== Changelog ==

= 0.1.0 =
* First release: Persian keyphrase matching for Rank Math and Yoast SEO in the block editor, and Persian-friendly slugs for new posts.
