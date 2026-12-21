<?php
/**
 * SEOfa spike — creates Persian test posts, one per matching problem.
 * Run inside WordPress (wp-load.php already required).
 */

$filler = [
	'در این مقاله به بررسی نکات مهم برای انتخاب ابزار مناسب در کسب و کارهای کوچک می‌پردازیم.',
	'بسیاری از فروشندگان هنگام خرید به قیمت توجه می‌کنند اما کیفیت و خدمات پس از فروش اهمیت بیشتری دارد.',
	'پیش از خرید بهتر است نیاز واقعی خود را مشخص کنید و چند مدل مختلف را با هم مقایسه کنید.',
	'گارانتی معتبر و دسترسی آسان به قطعات یدکی از عواملی است که عمر مفید دستگاه را افزایش می‌دهد.',
	'کاربران معمولاً تجربه خود را در نظرات منتشر می‌کنند و خواندن این نظرات به تصمیم بهتر کمک می‌کند.',
	'نگهداری درست و تمیز کردن منظم دستگاه باعث می‌شود دقت آن در طول زمان حفظ شود.',
	'اگر در انتخاب مردد هستید می‌توانید با کارشناسان فروش تماس بگیرید و مشاوره رایگان دریافت کنید.',
	'ارسال سریع و بسته‌بندی مطمئن نیز از مواردی است که رضایت مشتریان را بیشتر می‌کند.',
];
$filler_block = '<!-- wp:paragraph --><p>' . implode( ' ', $filler ) . '</p><!-- /wp:paragraph -->';

// id => [keyphrase, form used in title/content, description].
$cases = [
	'A' => [ 'ترازو دیجیتال', 'ترازو دیجیتال', 'Control: exact match' ],
	'B' => [ 'ترازو دیجیتال', 'ترازو ديجيتال', 'Content uses Arabic yeh (U+064A)' ],
	'C' => [ 'ترازو دیجیتال', 'ترازوهای دیجیتال', 'Plural + ezafe (ها + ی)' ],
	'D' => [ 'ترازو دیجیتال', 'ترازوی دیجیتال', 'Ezafe after و (ی)' ],
	'E' => [ 'لپ‌تاپ استوک', 'لپ تاپ استوک', 'Keyphrase has ZWNJ, content has space' ],
	'F' => [ 'لپ‌تاپ استوک', 'لپتاپ استوک', 'Keyphrase has ZWNJ, content joined' ],
	'G' => [ 'ترازو ديجيتال', 'ترازو دیجیتال', 'Keyphrase typed with Arabic yeh, content Persian' ],
	'H' => [ 'لپ‌تاپ استوک', 'لپ‌تاپ استوک', 'Control: exact match with ZWNJ' ],
];

$ids = [];
foreach ( $cases as $id => list( $keyphrase, $form, $desc ) ) {
	$content = implode(
		'',
		[
			'<!-- wp:paragraph --><p>' . $form . ' یکی از ابزارهای مهم هر فروشگاه است و در این راهنما همه چیز را درباره آن می‌گوییم.</p><!-- /wp:paragraph -->',
			$filler_block,
			'<!-- wp:heading --><h2 class="wp-block-heading">مزایای ' . $form . '</h2><!-- /wp:heading -->',
			$filler_block,
			'<!-- wp:paragraph --><p>انتخاب ' . $form . ' مناسب به نوع کار شما بستگی دارد.</p><!-- /wp:paragraph -->',
			'<!-- wp:heading --><h2 class="wp-block-heading">قیمت ' . $form . '</h2><!-- /wp:heading -->',
			$filler_block,
			'<!-- wp:paragraph --><p>برای خرید ' . $form . ' با ما تماس بگیرید.</p><!-- /wp:paragraph -->',
		]
	);

	$post_id = wp_insert_post(
		[
			'post_title'   => $form . ' ارزان و دقیق',
			'post_content' => $content,
			'post_status'  => 'publish',
			'post_type'    => 'post',
		]
	);

	update_post_meta( $post_id, 'rank_math_focus_keyword', $keyphrase );
	update_post_meta( $post_id, '_yoast_wpseo_focuskw', $keyphrase );
	update_post_meta( $post_id, '_seofa_case', $id . ' — ' . $desc );
	$ids[ $id ] = $post_id;
}

update_option( 'seofa_spike_cases', $ids );

// Keep the editor quiet: no welcome guide, no Rank Math/Yoast onboarding redirects.
update_option( 'rank_math_wizard_completed', true );
update_option( 'rank_math_registration_skip', true );
delete_transient( '_rank_math_activation_redirect' );
delete_transient( '_yoast_wpseo_activation_redirect' );
