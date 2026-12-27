=== SEOfa ===
Contributors: hparviz
Tags: persian, farsi, seo, search, slug
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.9.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Persian (Farsi) for Rank Math and Yoast SEO: keyphrase matching, clean slugs, better site search, and Persian writing fixes for the whole site.

== Description ==

Rank Math and Yoast SEO match the focus keyphrase letter by letter. Persian text breaks that in many ways that readers never notice:

* Arabic «ي» and «ك» instead of Persian «ی» and «ک» (very common when text is pasted or typed on an Arabic keyboard),
* the zero-width non-joiner (ZWNJ, «نیم‌فاصله») typed as a space, or left out: «لپ‌تاپ», «لپ تاپ», «لپتاپ»,
* plural and ezafe forms: «ترازوهای دیجیتال» and «ترازوی دیجیتال» for the keyphrase «ترازو دیجیتال»,
* diacritics and tatweel.

In our tests a single Arabic «ي» dropped the Rank Math score of a well-optimised post from 64 to 4, and Yoast SEO did not find the keyphrase at all.

The WordPress site search (and the WooCommerce product search) has the same problem: a visitor who types «کتاب» does not find a product written «كتاب», and «لپتاپ» does not find «لپ‌تاپ».

SEOfa runs next to Rank Math or Yoast SEO (it does not replace them) and fixes this:

= Persian keyphrase matching =

In the block editor, the classic editor, Elementor and the edit page of categories and tags, SEOfa teaches the content analysis of Rank Math and Yoast SEO that all the variants above are the same keyphrase: in the content, the introduction, subheadings, the SEO title, the meta description and (Rank Math) the URL.

Only the copy of the text that those plugins analyse is changed. This part never modifies your posts.

= Persian-friendly slugs =

WordPress deletes the ZWNJ when it builds a slug, so «لپ‌تاپ استوک» becomes «لپتاپ-استوک». SEOfa makes it «لپ-تاپ-استوک», and writes Arabic «ي»/«ك» as Persian «ی»/«ک».

**Slugs that are already saved are never changed.** Only a slug created on first publish, or one you type yourself, is affected. New categories and tags get the same clean slugs.

= Persian site search =

The search box of your site, the WooCommerce product search and the admin post lists find every spelling of a Persian word:

* «کتاب» and «كتاب», «دیجیتال» and «ديجيتال»,
* «لپ‌تاپ», «لپ تاپ» and «لپتاپ»,
* «ترازوهای» and «ترازوی» also find «ترازو»,
* «مثلا» finds «مثلاً»,
* «اشپزخانه» finds «آشپزخانه»,
* «۱۴۳» finds «143».

Searches in English or other languages are not touched. No index table is created: the comparison is done in the database query itself.

**Wrong keyboard:** a visitor who types «jvhc,» because the keyboard was set to English gets the results for «ترازو», and «هحاخدث» finds "iphone". This is tried when a search finds nothing, or when it has signs that English words do not have, such as «;jhf» for «کتاب».

**Synonyms:** write words that mean the same on one line in the settings, such as «موبایل، گوشی، تلفن همراه», and a search for one also finds the others.

= Report of site searches =

SEOfa > Site searches shows what visitors look for in the last 7, 30 or 90 days, and which searches found nothing: ideas for synonyms, new pages and new products. Only the search text, the day, the number of times and the number of results are stored.

= Persian writing checker =

A "Persian writing (SEOfa)" panel lists common writing mistakes in the title and the text, each with the text before and after the fix:

* a space instead of a zero-width non-joiner after «می» and «نمی»: «می شود» → «می‌شود», also «میشود» → «می‌شود»,
* a space instead of a zero-width non-joiner before «ها» and «ترین»: «کتاب ها» → «کتاب‌ها», «بزرگ ترین» → «بزرگ‌ترین»,
* the same before «ای», «ی» and «تر»: «حرفه ای» → «حرفه‌ای», «کرده اند» → «کرده‌اند», «دقیق تر» → «دقیق‌تر»,
* Arabic «ي» and «ك»: «كتاب» → «کتاب»,
* a space before «،», «؛», «؟», «.» or a missing space after them,
* straight quotes around Persian text: "سلام" → «سلام».

It is in the Post sidebar of the block editor, in a box in the sidebar of the classic editor, and behind a "Persian writing (SEOfa)" button in the corner of the Elementor editor (it checks the page title and the text of every widget). On the edit page of a category, tag or product category it is under the description.

Nothing is changed until you click "Fix" on a suggestion or "Fix all". Code blocks, spreadsheet formulas, shortcodes, links and HTML are never touched, and fixes in the content can be undone with the editor's Undo. The SEO title and meta description are not part of the editor's Undo history: check them before you save.

**Correct on saving:** in the settings you can let SEOfa make the sure corrections by itself when you save a post in the block editor, the classic editor or Elementor. This is off until you turn it on, and never happens on an autosave.

= Check and fix the whole site =

SEOfa > Check and fix the site looks for these mistakes in all posts, pages, products, categories and tags at once: titles and names, texts, short descriptions, SEO titles, meta descriptions and Elementor widgets. You see every correction first and can click "Ignore" for a phrase that is right on your site.

The corrections are in two groups. "Sure" ones are right whatever the sentence means, such as «كتاب» → «کتاب» and «می شود» → «می‌شود». The others "need a look", such as a dot between two words that may be an address. Fix only the sure ones, one post, or everything.

Before a text is corrected the old one is stored. Under "Backups and restore" you can put back a whole run, one post or one category; a post that was edited after the correction is not overwritten unless you ask for it.

The check also lists published pages without a focus keyphrase, without a meta description, or with the same keyphrase as another page.

**Images:** alternative texts, captions and descriptions of the media library are checked too, and images without an alternative text are listed with a field to write one.

= Privacy =

SEOfa sends nothing about your site or its visitors anywhere. The settings are one option, and the backups of corrected texts are in one table of your own database (`seofa_backups`) until you delete them.

The report of site searches is in the table `seofa_searches` of your own database for 90 days. It has no IP address, account, browser or time of the visitor, and searches that contain an email address, a web address or a number of 7 digits or more are not stored. You can turn the report off in the settings and delete it with one click. SEOfa suggests a text for your privacy policy under Settings > Privacy.

= Supported =

* Block editor (Gutenberg), classic editor and Elementor.
* Rank Math SEO (free) and Yoast SEO (free). Either one, or both.
* Site search: WordPress search and WooCommerce product search (any theme that uses the standard search).
* MySQL, MariaDB and SQLite.

Development happens on [GitHub](https://github.com/hparviz/SEOFa).

== Installation ==

1. In your WordPress admin, go to Plugins > Add New Plugin, search for "SEOfa" and click Install Now. Or upload the `seofa.zip` file under Plugins > Add New Plugin > Upload Plugin.
2. Activate SEOfa.
3. That is all: every feature works as soon as the plugin is active. The settings are under SEOfa > Settings.

== How to use ==

= Keyphrase matching =

1. Install and activate Rank Math SEO or Yoast SEO, if you have not already.
2. Open a post in the block editor and enter a Persian focus keyphrase in the Rank Math or Yoast SEO panel as usual.
3. The content analysis now counts every spelling of the keyphrase. For example, the keyphrase «ترازو دیجیتال» is found in a text that says «ترازوي ديجيتال» or «ترازوهای دیجیتال».

= Slugs =

Publish a new post with a Persian title such as «لپ‌تاپ استوک». The slug becomes «لپ-تاپ-استوک». If you type a slug yourself, the same rules apply to it.

= Writing checker =

1. Open a post. In the block editor, open the "Persian writing (SEOfa)" panel in the Post sidebar; in the classic editor, find the box with that name in the sidebar; in Elementor, click the "Persian writing (SEOfa)" button in the bottom-right corner.
2. Read each suggestion and click "Fix", "Ignore", or "Fix all".
3. Save the post as usual.

= The whole site =

1. Open SEOfa in the dashboard menu and click "Check the whole site". This changes nothing.
2. Look through the corrections that need a look, and click "Ignore" for the ones that are wrong for your site.
3. Fix one post first and look at it. Then click "Fix the sure ones" or "Fix all", and clear the cache if you use a cache plugin.
4. To undo, open "Backups and restore" and click "Restore".

= Site search =

Nothing to set up. Search your site, or your WooCommerce shop, for «لپتاپ» or «كتاب»: posts and products written «لپ‌تاپ» or «کتاب» are found.

After a few days open SEOfa > Site searches. When visitors use another name for something you have, add both names under SEOfa > Settings > Synonyms for the site search.

== Frequently Asked Questions ==

= Does SEOfa change my content? =

Not on its own, unless you turn on «Correct the sure mistakes when a post is saved» in the settings. The keyphrase matching only changes the in-memory copy of the text that Rank Math or Yoast SEO analyse, and the search only changes the database query. The writing checker changes your text only when you click "Fix" or "Fix all". In an editor nothing is saved until you save the post. On the "Check and fix the site" page the corrections are saved at once, after the old text is stored as a backup.

= Can I undo a correction? =

Yes. Corrections made on the "Check and fix the site" page are undone under "Backups and restore". Corrections made in an editor are undone with the editor's Undo or the post's revisions. The backups hold only the texts that SEOfa changes, so keep a normal backup of your site too.

= Will my existing URLs change? =

No. SEOfa never touches a slug that is already saved.

= Can I turn the features off? =

Yes, under SEOfa > Settings, where you can also turn off single writing rules. Or with filters: `add_filter( 'seofa_slugs_enabled', '__return_false' );`, `add_filter( 'seofa_analysis_enabled', '__return_false' );`, `add_filter( 'seofa_search_enabled', '__return_false' );` and `add_filter( 'seofa_writing_enabled', '__return_false' );`. The filter `seofa_search_query` ( $rewrite, $query ) turns the search off for a single query.

= Does the search slow down my site? =

WordPress search already reads every post with `LIKE '%…%'`. SEOfa compares with a pattern in that same query, and only when the search contains Persian or Arabic letters or one of your synonyms. In our test with 3000 long posts on MySQL 8 and MariaDB 11, a search took 0.05 to 0.2 seconds, and up to 0.3 seconds with synonyms. MySQL 5.7 does not understand these patterns; there SEOfa uses a slower way. On very large stores a dedicated search plugin (with an index) is still the better choice.

= Why are some searches not in the report? =

The report counts searches that open the results page. Results that a theme shows while the visitor types, pages that come from a page cache, search engines, and people who are logged in as a writer or manager are not counted.

= Yoast SEO still shows the slug check as orange =

Yoast SEO compares the keyphrase with the slug in a background worker that SEOfa cannot reach yet. This is a known limitation.

== Changelog ==

= 0.9.0 =
* Faster: the Persian site search is 2 to 15 times faster on MySQL 8 and MariaDB, and a very long post no longer slows it down.
* New: the search also finds «آشپزخانه» for «اشپزخانه», and «143» for «۱۴۳».
* New: optional correction of the sure mistakes when a post is saved, in the block editor, the classic editor and Elementor.
* New: images. The site check corrects alternative texts, captions and descriptions, and lists images without an alternative text so you can write one.

= 0.8.0 =
* New: report of site searches. See what visitors look for and which searches find nothing, without storing anything about the visitor.
* New: searches typed with the wrong keyboard are corrected: «jvhc,» finds «ترازو», and «هحاخدث» finds "iphone".
* New: synonyms for the site search, such as «موبایل، گوشی، تلفن همراه».

= 0.7.0 =
* New: categories, tags and product categories. The site check reads their names, descriptions, SEO titles and meta descriptions, corrects them with a backup, and lists categories without a keyphrase or meta description.
* New: on the edit page of a category or tag, Rank Math and Yoast SEO understand Persian spellings of the keyphrase, and the writing checker is under the description.
* New: corrections are split into "sure" ones, with their own button, and ones that need a look.
* New: a new category or tag gets a clean Persian slug. Saved slugs never change.
* Two categories or tags never get the same name: SEOfa tells you when they should be merged.

= 0.6.1 =
* The site check and the backups use the WordPress REST API, which checks every value before it is used.
* The WordPress.org edition gets its updates and translations from WordPress.org only.

= 0.6.0 =
* New: a SEOfa page in the dashboard. It checks the writing of all posts, pages and products, shows every correction first, and fixes one post or the whole site.
* New: backups and restore. The old text is stored before each correction from this page, and you can put back a whole run or one post.
* New: phrases to leave alone. Click «Ignore» once and SEOfa does not suggest that correction again, in the editors either.
* New: settings for the parts of the plugin, the writing rules and the post types, plus a guide and a list of pages without a keyphrase or meta description, or with a duplicate keyphrase.
* New: a button that looks for a new version.
* Fix: «تیرآهن هاش» (H beam) is no longer changed to «تیرآهن‌هاش».
* Arabic letters and missing zero-width non-joiners in the same word are now corrected in one go.

= 0.5.4 =
* Fix: with a Persian URL, Rank Math could say that the focus keyphrase is not in the URL when it was there, for keyphrases with «برای» or «ها».
* Fix: in Elementor, the writing checker no longer offers to change the quotation marks in form style settings (WPForms), which would have broken them.
* Fix: «ویژه ای سی یو» (ICU) and similar abbreviations no longer get a wrong suggestion.
* The writing checker knows more adjectives before «تر», such as «مقاوم تر» and «بادوام تر».

= 0.5.3 =
* New: Persian, Arabic and Latin digits count as the same number in the focus keyphrase («عرض 143» and «عرض ۱۴۳»).
* New: in the block editor and the classic editor, the writing checker also reads the excerpt or product short description, and the SEO title and meta description of Rank Math and Yoast SEO.
* Fix: in the classic editor, the checker could say the text looks fine while the visual editor was still loading.

= 0.5.2 =
* New: the writing checker finds «کرده ایم», «شده اند», «گفته ام», and more forms of «میخواهم» and «لوکس تر».
* New: in the block editor it also reads tables and Rank Math's FAQ and HowTo blocks.
* Fix: a space on the wrong side of a dot or comma («شهدا .ابتدای») is corrected in one step.
* Fix: fewer wrong suggestions: the month «می», «هات ۱۰۰», abbreviations such as «ای.وی.», addresses such as «دیجی‌کالا.کام», Arabic names and quotes inside «…».

= 0.5.1 =
* Fix: when a post has several focus keyphrases that are variants of each other (such as «حسابداری شرکتی» and «حسابداری شرکت»), the Rank Math score of the first one no longer drops.
* Fix: the writing checker in the block editor now also reads the Classic block, so posts written before the block editor are checked in full.
* Fix: spreadsheet formulas and abbreviations such as «ق.م.م» are left alone.
* New: the writing checker finds «میشود», «می‌ شود», «هزینه‌ ها», «حرفه ای» and «دقیق تر».

= 0.5.0 =
* New: Persian translation of the whole interface (writing checker in the block editor, classic editor and Elementor, and the Plugins screen).
* New: GitHub, Telegram channel and guide links under the plugin on the Plugins screen.
* New (GitHub download only): updates from GitHub releases appear in Dashboard > Updates. The WordPress.org version is updated by WordPress.org.

= 0.4.1 =
* Fix: in the classic editor, Undo after a writing fix now takes back only that fix. Before, when the text had been pasted or set by a script, Undo could empty the editor.

= 0.4.0 =
* New: keyphrase matching and the writing checker now also work in the classic editor and in Elementor.
* The writing checker never touches shortcodes.

= 0.3.0 =
* New: Persian writing checker in the block editor: zero-width non-joiner after «می» and before «ها», Arabic letters, punctuation spacing and Persian quotation marks. Suggestions only; nothing changes until you click Fix.

= 0.2.1 =
* Code hardening: every value in the search query goes through $wpdb->prepare(), and typed slugs are sanitized before use.
* Readme: installation and how-to-use sections.

= 0.2.0 =
* New: Persian site search. Arabic/Persian letters, ZWNJ, space or joined words, plurals, ezafe and diacritics all find the same posts and products.

= 0.1.0 =
* First release: Persian keyphrase matching for Rank Math and Yoast SEO in the block editor, and Persian-friendly slugs for new posts.
