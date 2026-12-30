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
foreach ( [ '&#13;' => "\r", '&#x00D;' => "\r", '&#12;' => "\f", '&#x0c;' => "\f", '&#9;&#13;&#10;' => "\t\r\n", '&#32' => ' ' ] as $gap => $edge ) {
    $p = $parser->parse( '<p><a>Link text</a>' . $gap . 'Second phrase' . $gap . '<em>End text</em></p>' );
    $expected = 'Second phrase';
    if ( $edge === "\f" ) {
        // Some libxml releases keep form feeds. The existing key must survive
        // unchanged on each runtime, including its manual translation.
        $probe = new DOMDocument();
        $probe->loadHTML( '<p>' . $gap . 'Second phrase' . $gap . '</p>' );
        $expected = $probe->getElementsByTagName( 'p' )->item( 0 )->textContent;
        gml_test_assert( in_array( $expected, [ 'Second phrase', "\fSecond phrase\f" ], true ), 'known form feed behavior ' . $gap );
    }
    gml_test_assert( array_column( $p['nodes'], 'text' ) === [ 'Link text', $expected, 'End text' ], 'numeric edge keys ' . $gap );
    $p['replacements'] = [ $expected => 'Testo & altro' ];
    gml_test_assert( $parser->rebuild( $p ) === '<p><a>Link text</a>' . $edge . 'Testo &amp; altro' . $edge . '<em>End text</em></p>', 'preserve numeric edges ' . $gap );
}
foreach ( [ '&nbsp;', '&#160;', '&amp;#32;', '&#320;', '&#x20a;', ', ', '— ' ] as $i => $prefix ) {
    $html = '<html><body><a href="/item/">Link text</a>' . $prefix . 'Next words</body></html>';
    $p = $parser->parse( $html );
    $p['replacements'] = [ 'Link text' => 'Collegamento', 'Next words' => 'Different text' ];
    gml_test_assert( $parser->rebuild( $p ) === str_replace( 'Link text', 'Collegamento', $html ), 'no invented match for prefix ' . $i );
}
foreach ( [ '&Tab;' => "\t", '&NewLine;' => "\n" ] as $gap => $edge ) {
    $node = $gap . 'Second phrase' . $gap;
    $p = $parser->parse( '<p><a>Link text</a>' . $node . '<em>End text</em></p><p>Second phrase</p>' );
    $actual = $p['nodes'][1]['text'];
    $p['replacements'] = [ 'Second phrase' => 'Ordinary text' ];
    if ( $actual !== 'Second phrase' ) {
        gml_test_assert( strpos( $parser->rebuild( $p ), '</a>' . $node . '<em>' ) !== false, 'missing named key does not borrow a translation ' . $gap );
        $p['replacements'][$actual] = $actual;
        gml_test_assert( strpos( $parser->rebuild( $p ), '</a>' . $node . '<em>' ) !== false, 'explicit keep for named key ' . $gap );
    }
    foreach ( [ 'Testo', $gap . 'Testo' . $gap ] as $manual ) {
        $p['replacements'][$actual] = $manual;
        gml_test_assert( strpos( $parser->rebuild( $p ), '</a>' . $edge . 'Testo' . $edge . '<em>' ) !== false, 'exact name and one separator ' . $gap );
    }
}
// Exercise both inventory representations on every libxml build, including
// a colliding ordinary text key. A held or absent exact key cannot borrow it.
foreach ( [ '&#12;', '&#x0C;', "\f" ] as $gap ) {
    $node = $gap . 'Second phrase' . $gap;
    $p = $parser->parse( '<p><a>Link text</a>' . $node . '<em>End text</em></p><p>Second phrase</p>' );
    $key = "\fSecond phrase\f";
    $p['nodes'][1]['text'] = $key;
    $p['nodes'][1]['hash'] = md5( $key );
    foreach ( [ null, $key, 'Manual', "\fManual\f" ] as $manual ) {
        $p['replacements'] = [ 'Second phrase' => 'Plain' ];
        if ( $manual !== null ) $p['replacements'][$key] = $manual;
        $value = $manual === null || $manual === $key ? $node : "\fManual\f";
        gml_test_assert( $parser->rebuild( $p ) === '<p><a>Link text</a>' . $value . '<em>End text</em></p><p>Plain</p>', 'preserve distinct form feed identity ' . $gap );
    }
    $p['nodes'][1]['text'] = 'Second phrase';
    $p['nodes'][1]['hash'] = md5( 'Second phrase' );
    $p['replacements'] = [ $key => 'Stale', 'Second phrase' => 'Plain' ];
    gml_test_assert( $parser->rebuild( $p ) === "<p><a>Link text</a>\fPlain\f<em>End text</em></p><p>Plain</p>", 'use only current identities ' . $gap );
}
echo "OK test-parser-safety\n";
