<?php
/** WooCommerce captions are text inside an HTML-valued PhotoSwipe attribute. */
require dirname( __DIR__ ) . '/bootstrap-mock.php';
$core = getenv( 'GML_TEST_CORE_SRC' ) ?: dirname( __DIR__, 2 ) . '/includes/vendor/gml-translation-core/src';
require $core . '/class-translation-text.php';
require $core . '/class-breadcrumb-jsonld.php';
require $core . '/class-html-parser.php';

function caption_dom( $html ) {
    $dom = new DOMDocument();
    @$dom->loadHTML( '<?xml encoding="UTF-8">' . $html );
    return $dom;
}
function caption_render( $html, array $map ) {
    $parser = new GML_HTML_Parser();
    $parsed = $parser->parse( $html );
    $parsed['replacements'] = $map;
    return $parser->rebuild( $parsed );
}
$source = 'Gallery caption 20/40/60 g/h';
$html = '<div class="woocommerce-product-gallery__image"><a href="/image.jpg"><img data-id="123" src="/image.jpg" data-caption="' . $source . '" alt="Alt"></a></div>';
$parser = new GML_HTML_Parser();
gml_test_assert( in_array( $source, array_column( $parser->parse( $html )['nodes'], 'text' ), true ), 'exact gallery caption enters inventory' );
foreach ( [ 'Bildunterschrift 20/40/60 g/h', 'Подпись 20/40/60 г/ч', 'Título "A" & <500 µS/cm >5' ] as $target ) {
    $rendered = caption_render( $html, [ $source => $target ] );
    $attr = caption_dom( $rendered )->getElementsByTagName( 'img' )->item( 0 )->getAttribute( 'data-caption' );
    $lightbox = caption_dom( '<div id="caption">' . $attr . '</div>' );
    gml_test_assert( $lightbox->getElementById( 'caption' )->textContent === $target, 'caption survives attribute and PhotoSwipe HTML contexts' );
    gml_test_assert( preg_replace( '/data-caption="[^"]*"/', 'data-caption=""', $rendered ) === str_replace( $source, '', $html ), 'all bytes outside the caption stay unchanged' );
}
// WooCommerce's textContent callback displays a second encoding layer
// literally. Older HTML consumers must still receive text, never markup.
foreach ( [ 'Vista lateral & detalle 1', 'R&D', 'Débit <500 µS/cm >5', 'A "quote" & 50%' ] as $target ) {
    $attr = caption_dom( caption_render( $html, [ $source => $target ] ) )->getElementsByTagName( 'img' )->item( 0 )->getAttribute( 'data-caption' );
    gml_test_assert( $attr === $target, 'plain text caption matches the stored value' );
    $box = caption_dom( '<div id="box">' . $attr . '</div>' )->getElementById( 'box' );
    gml_test_assert( $box->textContent === $target && $box->getElementsByTagName( '*' )->length === 0, 'legacy HTML consumer sees text only' );
}
foreach ( [ [], [ $source => '' ], [ $source => $source ], [ $source => '<b></b>' ] ] as $map ) {
    gml_test_assert( caption_render( $html, $map ) === $html, 'missing, empty or textless translation retains the source' );
}
foreach ( [ '<img src=x onerror=alert(1)>', '&lt;img src=x onerror=alert(1)&gt;', '&amp;lt;img src=x onerror=alert(1)&amp;gt;' ] as $markup ) {
    $attr = caption_dom( caption_render( $html, [ $source => 'Caption ' . $markup ] ) )->getElementsByTagName( 'img' )->item( 0 )->getAttribute( 'data-caption' );
    gml_test_assert( caption_dom( '<div>' . $attr . '</div>' )->getElementsByTagName( 'img' )->length === 0, 'translated caption cannot introduce an executable image' );
}
foreach ( [ '<img data-caption="Caption">', '<div class="woocommerce-product-gallery__image-extra"><img data-caption="Caption"></div>', '<div class="woocommerce-product-gallery__image" data-caption="Caption"></div>', '<div translate="no">' . $html . '</div>', '<pre>' . $html . '</pre>', '<svg>' . $html . '</svg>', $html . '<img data-caption="Caption">' ] as $sample ) {
    gml_test_assert( caption_render( $sample, [ 'Caption' => 'Changed' ] ) === $sample, 'unrelated and excluded data-caption attributes are preserved' );
}
$empty = '<div class="woocommerce-product-gallery__image"><img data-caption="" alt=""></div>';
gml_test_assert( $parser->parse( $empty )['nodes'] === [] && caption_render( $empty, [] ) === $empty, 'empty captions add no inventory members' );

// A second three-image product must not inherit the first product's captions.
$second_sources = [
    'Ozone Laundry System for Family Use-30',
    'Ozone Laundry System for Family Use-32',
    'Ozone Laundry System for Family Use-31',
];
$second_html = '';
foreach ( $second_sources as $i => $caption ) {
    $second_html .= '<div class="woocommerce-product-gallery__image" data-thumb-alt="Independent alt ' . $i . '"><a href="/original-' . $i . '.jpg"><img src="/image-' . $i . '.jpg" data-caption="' . $caption . '" alt="Independent alt ' . $i . '"></a></div>';
}
$caption_nodes = array_values( array_filter( $parser->parse( $second_html )['nodes'], static function( $node ) { return ( $node['attr'] ?? '' ) === 'data-caption'; } ) );
gml_test_assert( array_column( $caption_nodes, 'text' ) === $second_sources, 'three-image captions are discovered in their exact original order' );
gml_test_assert( array_column( $caption_nodes, 'hash' ) === array_map( 'md5', $second_sources ), 'legacy numbered captions keep exact distinct hashes' );
gml_test_assert( caption_render( $second_html, [] ) === $second_html, 'unknown translations preserve all three original captions and media attributes' );
foreach ( [ 'ES', 'DE', 'RU' ] as $language ) {
    // Synthetic fixture translations: not factual recommendations for this product.
    $targets = array_map( static function( $i ) use ( $language ) { return $language . ' synthetic caption ' . $i; }, [ 30, 32, 31 ] );
    $map = array_combine( $second_sources, $targets );
    $output = caption_render( $second_html, $map );
    $dom = caption_dom( $output );
    $attributes = [];
    foreach ( $dom->getElementsByTagName( 'img' ) as $image ) $attributes[] = $image->getAttribute( 'data-caption' );
    gml_test_assert( $attributes === $targets, 'each three-image translation matches its own image, without sorting' );
    gml_test_assert( preg_replace( '/data-caption="[^"]*"/', 'data-caption=""', $output ) === preg_replace( '/data-caption="[^"]*"/', 'data-caption=""', $second_html ), 'original URLs, alt labels and structure remain byte-identical' );
    unset( $map[ $second_sources[2] ] );
    $mixed = caption_dom( caption_render( $second_html, $map ) );
    gml_test_assert( $mixed->getElementsByTagName( 'img' )->item( 2 )->getAttribute( 'data-caption' ) === $second_sources[2], 'one unknown caption is not filled from its neighbor or alt' );
    gml_test_assert( caption_render( $html . $second_html, $map ) === $html . caption_render( $second_html, $map ), 'other product captions cannot be replaced by a second product map' );
}

echo "OK gallery caption scope, exact text, fallback and HTML consumer safety\n";
