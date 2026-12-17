<?php
function verify( $pass, $case ) {
    if ( ! $pass ) {
        throw new RuntimeException( $case );
    }
}

$requests = array();
add_filter( 'pre_http_request', function ( $result, $args, $url ) use ( &$requests ) {
    $requests[] = $url;
    verify( 0 === $args['redirection'] && 3 === $args['timeout'], 'bounded request' );
    verify( ! empty( $args['reject_unsafe_urls'] ), 'WordPress safe HTTP client' );
    $rows = array(
        array( 'id' => 'bad', 'title' => 'Bad', 'url' => 'https://literaryuniverse.com.evil.example/' ),
        array( 'id' => 'a', 'title' => 'A & B', 'url' => 'https://literaryuniverse.com/blog/ink/post/a', 'content_text' => '<img onerror=alert(1)>' ),
        array( 'id' => 'b', 'title' => 'B', 'url' => 'https://literaryuniverse.com/blog/ink/post/b', 'content_text' => 'B',
            '_literary_universe' => array( 'is_ai_generated' => true ) ),
    );
    if ( str_contains( $url, '/plain/' ) ) {
        $rows = array(
            null,
            array( 'id' => ' ', 'title' => 'Invalid', 'url' => 'https://literaryuniverse.com/bad' ),
            array( 'id' => 'a', 'title' => '[lu_probe]', 'url' => 'https://literaryuniverse.com/a', 'content_text' => 'intro [lu_probe]' ),
            array( 'id' => 'b', 'title' => 'B', 'url' => 'https://literaryuniverse.com/b', 'content_text' => ' B ' ),
            array( 'id' => 'c', 'title' => 'C', 'url' => 'https://literaryuniverse.com/c', 'content_text' => '   ' ),
        );
    }
    if ( str_contains( $url, '/offline/' ) ) {
        return new WP_Error( 'offline' );
    }
    return array(
        'response' => array( 'code' => str_contains( $url, '/hidden/' ) ? 404 : 200 ),
        'body' => str_contains( $url, '/invalid/' ) ? 'oops' : wp_json_encode( array( 'items' => $rows ) ),
    );
}, 10, 3 );

foreach ( array( 'latest', 'featured' ) as $kind ) {
    $block = WP_Block_Type_Registry::get_instance()->get_registered( 'literary-universe/' . $kind );
    verify( $block && $block->is_dynamic(), 'dynamic registration ' . $kind );
    verify( in_array( 'literary-universe-editor', $block->editor_script_handles, true ), 'editor registered' );
}
function show_lu( $name, $attributes ) {
    return do_blocks( '<!-- wp:literary-universe/' . $name . ' ' . wp_json_encode( $attributes ) . ' /-->' );
}
$attrs = array( 'blogId' => 'ink', 'language' => 'cs' );
verify( '' === show_lu( 'featured', $attrs ), 'empty selection' );
verify( '' === show_lu( 'latest', array( 'blogId' => '../bad' ) ), 'invalid ID' );
verify( '' === show_lu( 'latest', array( 'blogId' => 'ink', 'language' => 'cs&x=1' ) ), 'invalid language' );
verify( ! $requests, 'invalid inputs do not fetch' );
$list = show_lu( 'latest', $attrs + array( 'count' => 1 ) );
verify( str_contains( $list, 'A &amp; B' ) && str_contains( $list, '&lt;img' ), 'escape text' );
verify( 1 === substr_count( $list, '<li>' ) && ! str_contains( $list, 'evil.example' ), 'filter before limit' );
$single = show_lu( 'featured', $attrs + array( 'postId' => 'b' ) );
verify( str_contains( $single, '/post/b' ) && str_contains( $single, 'AI-generated' ), 'selected post and disclosure' );
verify( ! str_contains( $single, '<p>' ), 'omit duplicate intro' );
verify( '' === show_lu( 'featured', $attrs + array( 'postId' => 'gone' ) ), 'never substitute a different post' );
verify( array( 'https://literaryuniverse.com/api/blogs/ink/feed.json?lang=cs' ) === $requests, 'one fetch per request' );
foreach ( array( 'offline', 'hidden', 'invalid' ) as $id ) {
    verify( '' === show_lu( 'latest', array( 'blogId' => $id ) ), $id );
}
$calls = 0;
add_shortcode( 'lu_probe', function () use ( &$calls ) {
    ++$calls;
    return 'executed';
} );
$html = apply_filters( 'the_content', '<!-- wp:literary-universe/latest {"blogId":"plain"} /-->' );
verify( 0 === $calls && 2 === substr_count( html_entity_decode( $html ), '[lu_probe]' ), 'external text stays literal through the_content' );
verify( ! str_contains( $html, 'Invalid' ) && 1 === substr_count( $html, '<p>' ), 'omit empty IDs and blank or duplicate introductions' );
echo "Literary Universe blocks passed\n";
