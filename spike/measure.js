/*
 * SEOfa spike — paste into the block editor console (Rank Math sidebar open).
 * Returns the keyphrase-related results of Rank Math and Yoast for the current post.
 */
(async () => {
	await new Promise( ( r ) => setTimeout( r, 6000 ) );

	const strip = ( t ) => ( t || '' ).replace( /<[^>]+>/g, '' ).trim();

	// Yoast: score 9 = green, 6 = orange, 3 = red.
	const yoastWanted = [ 'introductionKeyword', 'keyphraseDensity', 'keyphraseInSEOTitle', 'slugKeyword', 'subheadingsKeyword' ];
	const y = wp.data.select( 'yoast-seo/editor' );
	const yr = y.getResultsForFocusKeyword() || { results: [] };
	const yoast = {};
	for ( const r of yr.results ) {
		if ( yoastWanted.includes( r._identifier ) ) {
			yoast[ r._identifier ] = r.score + ' | ' + strip( r.text ).slice( 0, 80 );
		}
	}

	// Rank Math: hasScore true = pass.
	const rmWanted = [ 'keywordInContent', 'keywordIn10Percent', 'keywordDensity', 'keywordInTitle', 'keywordInPermalink', 'keywordInSubheadings', 'titleStartWithKeyword' ];
	const all = rankMathEditor.resultManager.getResults();
	const kw = Object.keys( all )[ 0 ];
	const rank = {};
	for ( const name of rmWanted ) {
		const r = all[ kw ] && all[ kw ].results[ name ];
		if ( r ) {
			rank[ name ] = ( r.hasScore() ? 'PASS' : 'FAIL' ) + ' | ' + strip( r.text ).slice( 0, 80 );
		}
	}

	return {
		post: wp.data.select( 'core/editor' ).getCurrentPostId(),
		keyphrase: kw,
		rankMathScore: all[ kw ] && all[ kw ].score,
		yoastScore: yr.score,
		rank,
		yoast,
	};
})();
