<?php
require_once __DIR__ . '/../bootstrap-mock.php';
require_once __DIR__ . '/../../includes/vendor/gml-translation-core/src/class-html-parser.php';

GML_Translate_Test_State::$options['gml_protected_terms'] = [ 'GML', 'WordPress' ];
$parser = new GML_HTML_Parser();
$html   = '<!doctype html><html><body><a id="close" class="close" data-action="close" href="/close/">Close</a><script>document.querySelector(".close")</script></body></html>';
$parsed = $parser->parse( $html );
$parsed['replacements'] = [ 'Close' => 'Schliessen' ];
$result = $parser->rebuild( $parsed );

gml_test_assert( strpos( $result, '>Schliessen</a>' ) !== false, 'translates visible text' );
gml_test_assert( strpos( $result, 'id="close"' ) !== false, 'preserves element ids' );
gml_test_assert( strpos( $result, 'class="close"' ) !== false, 'preserves CSS classes' );
gml_test_assert( strpos( $result, 'data-action="close"' ) !== false, 'preserves data attributes' );
gml_test_assert( strpos( $result, 'href="/close/"' ) !== false, 'preserves URLs' );
gml_test_assert( strpos( $result, 'querySelector(".close")' ) !== false, 'preserves scripts' );

// The parser indexes trimmed, decoded nodes. Preserve whitespace at both
// edges even if the source represents the separator as a character reference.
foreach ( [
    ' ', '', "\n\t ", '&#32;', '&#x20;', '&#X020;', '&#00032;',
    '&#9;', '&#10;', " \n&#32;\t", '&#x20; &#32;', "&#32;\t&#x20;"
] as $i => $gap ) {
    $html = '<html><body><p><a href="/item/?x=1&amp;y=2">Link text</a>' . $gap
        . 'Second phrase' . $gap . '<em>End text</em></p></body></html>';
    $p = $parser->parse( $html );
    gml_test_assert( array_column( $p['nodes'], 'text' ) === [ 'Link text', 'Second phrase', 'End text' ], 'trimmed keys ' . $i );
    $p['replacements'] = [ 'Link text' => 'Collegamento', 'Second phrase' => 'Testo & altro', 'End text' => 'Fine' ];
    $out = $parser->rebuild( $p );
    $space = html_entity_decode( $gap, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    gml_test_assert( $out === '<html><body><p><a href="/item/?x=1&amp;y=2">Collegamento</a>' . $space
        . 'Testo &amp; altro' . $space . '<em>Fine</em></p></body></html>', 'preserve both decoded edges ' . $i );
}
foreach ( [ '&nbsp;', '&#160;', '&amp;#32;', ', ', '— ' ] as $i => $prefix ) {
    $html = '<html><body><a href="/item/">Link text</a>' . $prefix . 'Next words</body></html>';
    $p = $parser->parse( $html );
    $p['replacements'] = [ 'Link text' => 'Collegamento', 'Next words' => 'Different text' ];
    gml_test_assert( $parser->rebuild( $p ) === str_replace( 'Link text', 'Collegamento', $html ), 'no invented match for prefix ' . $i );
}
echo "OK test-parser-safety\n";
