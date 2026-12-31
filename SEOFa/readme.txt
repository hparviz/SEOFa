=== SEOfa ===
Contributors: hparviz
Donate link: https://hparviz.ir
Tags: persian, farsi, seo, search, slug
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.11.1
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

SEOfa runs next to Rank Math or Yoast SEO (it does not replace them) and fixes this.

Author: Hamid Parviz - [hparviz.ir](https://hparviz.ir) - [Telegram](https://t.me/hparvizir)
Source code: [github.com/hparviz/SEOFa](https://github.com/hparviz/SEOFa)

= Features =

* The score of Rank Math and Yoast SEO counts every Persian spelling of the focus keyphrase.
* Clean Persian slugs for new posts, products, categories and tags.
* A site search, also for WooCommerce products, that finds every spelling, understands searches typed with the wrong keyboard, and knows your synonyms.
* A report of what visitors search for and what they do not find.
* A Persian writing checker in the block editor, the classic editor and Elementor.
* One check for the whole site, with corrections you see first and a backup you can restore.
* Suggestions for internal links that recognise every Persian spelling, and a list of pages that no text links to.
* Duplicate tags that differ only in spelling: merge them, and the old addresses lead to the tag you keep.
* A list of pages without a keyphrase or meta description, and of images without an alternative text.
* English and Persian interface.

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

= Internal links =

SEOfa > Internal links reads your published pages and finds sentences that mention the focus keyphrase or title of another page, in every Persian spelling: «ترازوهای ديجيتال» can link to the page about «ترازو دیجیتال». Choose the links you want and add them with one click; the old text is stored first and can be put back.

Pages with the fewest links come first, a page gets only a few suggestions, and headings, existing links, code and special blocks are left alone. You also see which pages no text links to, and which pages link to no other page.

The block editor and the classic editor have the same suggestions for the text you are writing.

= Duplicate tags =

«دستبند نقره», «دست بند نقره» and «دستبند‌نقره» are three tags for WordPress, each with its own half-empty page. SEOfa > Duplicate tags lists such groups, also for WooCommerce product tags. Choose the tag to keep in each group; the posts, products and menu items of the others go to it, and their addresses lead there with a 301 redirect while SEOfa is active.

Nothing is merged until you choose the groups and confirm. A backup is stored first, and a merge can be undone. Categories and product attributes are not merged.

= Privacy =

SEOfa sends nothing about your site or its visitors anywhere. The settings are one option, the old addresses of merged tags are another, and the backups of changed texts are in one table of your own database (`seofa_backups`) until you delete them.

The report of site searches is in the table `seofa_searches` of your own database for 90 days. It has no IP address, account, browser or time of the visitor, and searches that contain an email address, a web address or a number of 7 digits or more are not stored. You can turn the report off in the settings and delete it with one click. SEOfa suggests a text for your privacy policy under Settings > Privacy.

= Supported =

* Block editor (Gutenberg), classic editor and Elementor.
* Rank Math SEO (free) and Yoast SEO (free). Either one, or both.
* Site search: WordPress search and WooCommerce product search (any theme that uses the standard search).
* MySQL, MariaDB and SQLite.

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

= Internal links =

1. Open SEOfa > Internal links and click "Find places for links". This changes nothing.
2. Choose the sentences where a link helps the reader and click "Add the chosen links". Clear the cache if you use a cache plugin.
3. To undo, open "Backups and restore" and click "Restore".

= Duplicate tags =

1. Open SEOfa > Duplicate tags. This changes nothing.
2. In each group choose the tag to keep, and tick the groups that really mean the same.
3. Click "Merge the chosen groups", and clear the cache if you use a cache plugin.
4. To undo, open "Backups and restore" and click "Restore".

= Site search =

Nothing to set up. Search your site, or your WooCommerce shop, for «لپتاپ» or «كتاب»: posts and products written «لپ‌تاپ» or «کتاب» are found.

After a few days open SEOfa > Site searches. When visitors use another name for something you have, add both names under SEOfa > Settings > Synonyms for the site search.

== Frequently Asked Questions ==

= Does SEOfa change my content? =

Not on its own, unless you turn on «Correct the sure mistakes when a post is saved» in the settings. The keyphrase matching only changes the in-memory copy of the text that Rank Math or Yoast SEO analyse, and the search only changes the database query. The writing checker changes your text only when you click "Fix" or "Fix all". In an editor nothing is saved until you save the post. Internal links are only added when you choose them. On the "Check and fix the site" and "Internal links" pages your changes are saved at once, after the old text is stored as a backup.

= Can I undo a correction? =

Yes. Corrections made on the "Check and fix the site" page, links added on the "Internal links" page and merged tags are undone under "Backups and restore". Corrections made in an editor are undone with the editor's Undo or the post's revisions. The backups hold only the texts that SEOfa changes, so keep a normal backup of your site too.

= Will my existing URLs change? =

No. SEOfa never touches a slug that is already saved. Only when you merge duplicate tags does the address of a merged tag go away, and it then leads to the tag you kept.

= Can I turn the features off? =

Yes, under SEOfa > Settings, where you can also turn off single writing rules. Or with filters: `add_filter( 'seofa_slugs_enabled', '__return_false' );`, `add_filter( 'seofa_analysis_enabled', '__return_false' );`, `add_filter( 'seofa_search_enabled', '__return_false' );` and `add_filter( 'seofa_writing_enabled', '__return_false' );`. The filter `seofa_search_query` ( $rewrite, $query ) turns the search off for a single query.

= Does the search slow down my site? =

WordPress search already reads every post with `LIKE '%…%'`. SEOfa compares with a pattern in that same query, and only when the search contains Persian or Arabic letters or one of your synonyms. In our test with 3000 long posts on MySQL 8 and MariaDB 11, a search took 0.05 to 0.2 seconds, and up to 0.3 seconds with synonyms. MySQL 5.7 does not understand these patterns; there SEOfa uses a slower way. On very large stores a dedicated search plugin (with an index) is still the better choice.

= Why are some searches not in the report? =

The report counts searches that open the results page. Results that a theme shows while the visitor types, pages that come from a page cache, search engines, and people who are logged in as a writer or manager are not counted.

= Yoast SEO still shows the slug check as orange =

Yoast SEO compares the keyphrase with the slug in a background worker that SEOfa cannot reach yet. This is a known limitation.

== Screenshots ==

1. The site check: every correction is shown first, the sure ones apart from those that need a look.
2. Rank Math finds the keyphrase «ترازو دیجیتال» in a text that says «ترازوي ديجيتال».
3. The Persian writing checker in the block editor.
4. What visitors search for, and which searches found nothing (example data).
5. Backups: put back a whole run or one post.
6. Images without an alternative text, with a field to write one.
7. Settings: turn off what you do not need.
8. Internal links: sentences that can link to another page of your site.

== Changelog ==

= 0.11.1 =
* Internal links in shops: words that are in the names of many products, such as «گردنبند نقره», no longer lead to one of those products, only to their category. No links to categories whose name is an ordinary word, such as «سایر» and «آموزشی».
* The writing check also finds «کریستال:سواروسکی» and «ارزنده تر», removes the space in “کوبیک ”, and leaves quotes inside other quotes alone.

= 0.11.0 =
* New «Duplicate tags» tab: finds tags that differ only in spelling, such as «دستبند نقره» and «دست بند نقره», merges the groups you choose, and sends the old addresses to the tag you keep. You can undo a merge under «Backups and restore».
* Internal links: no links to the HTML blocks and templates of a theme, when you check their texts too.
* The writing check also removes the space in «“عشق” ،».

= 0.10.2 =
* The writing check leaves «همراه ای پی» and «شماره ای دی» alone, where «ای» is a part of IP and ID.
* Internal links: no links to pages that are only a form of a plugin, such as a login or payment page without a keyphrase.

= 0.10.1 =
* Internal links: a link to the old address of your site (example.ir, when the site is now example.com) counts as a link to the page, so it is not suggested again.
* The writing check turns Arabic digits («٤٥٦») into Persian ones, and finds «میپردازند», «برجسته تر» and «درخشان تر».

= 0.10.0 =
* New: internal links. SEOfa finds sentences that mention another page of your site, in every Persian spelling, and adds the links you choose, with a backup.
* New: a list of pages that no text links to, and of pages that link to no other page.
* New: suggestions for links in the block editor and the classic editor.
* New: letters copied out of a PDF («ﮐﺘﺎﺏ») become normal letters, so that search engines find the word.
* New: the writing check also finds «راهها», «روشهای», «شدید تر», «میبرد» and «۳ ، ۷».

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

The changes of older versions are on [GitHub](https://github.com/hparviz/SEOFa/releases).
