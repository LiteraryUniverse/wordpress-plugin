<?php
define( 'LU_BLOG_ID', 'ink' );
define( 'LU_BLOG_TOKEN', 'secret' );
$operations = array();
add_filter( 'pre_http_request', function ( $result, $args, $url ) use ( &$operations ) {
    verify( 'https://literaryuniverse.com/graphql' === $url, 'fixed endpoint' );
    verify( 'Bearer secret' === $args['headers']['Authorization'] && 0 === $args['redirection'], 'server credentials only' );
    $op = json_decode( $args['body'], true );
    $operations[] = $op;
    $row = array( 'id' => 'p', 'version' => 'v1', 'data' => array(
        'blogId' => ( $op['variables']['id'] ?? '' ) === 'foreign' ? 'other' : 'ink',
        'title' => 'Draft', 'markdown' => 'Body', 'restrictions' => array( 'selectedPlans' => array( 'private' ) ),
    ) );
    $payload = array( 'data' => array( 'row' => $row, 'rows' => array( $row ) ) );
    if ( 'rich' === ( $op['variables']['input']['expectedVersion'] ?? '' ) ) {
        $code = $op['variables']['input']['post']['markdown'];
        if ( $code ) {
            $payload['errors'] = array( array( 'message' => 'secret', 'extensions' => array( 'code' => $code ) ) );
        }
        return array( 'response' => array( 'code' => 400 ), 'body' => wp_json_encode( $payload ) );
    }
    if ( 'old' === ( $op['variables']['input']['expectedVersion'] ?? '' ) ) {
        $payload['errors'] = array( array( 'message' => 'secret', 'extensions' => array( 'code' => 'VERSION_CONFLICT' ) ) );
    }
    return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( $payload ) );
}, 10, 3 );

function author_request( $data ) {
    $request = new WP_REST_Request( 'POST', '/literary-universe/v1/posts' );
    $request->set_header( 'Content-Type', 'application/json' );
    $request->set_body( wp_json_encode( $data ) );
    return rest_do_request( $request );
}
$list = array( 'action' => 'list', 'after' => 'cursor' );
wp_set_current_user( 0 );
verify( author_request( $list )->get_status() >= 400 && ! $operations, 'anonymous author access denied' );
wp_set_current_user( 1 );
$rows = author_request( $list )->get_data();
verify( $rows['rows'][0]['gated'] && ! str_contains( wp_json_encode( $rows ), 'Body' ), 'list projection' );
verify( 'cursor' === $operations[0]['variables']['after'], 'cursor' );
verify( 'Body' === author_request( array( 'action' => 'open', 'id' => 'p' ) )->get_data()['row']['markdown'], 'read' );
verify( 'REQUEST_FAILED' === author_request( array( 'action' => 'open', 'id' => 'foreign' ) )->get_data()['error'], 'foreign post blocked' );
$save = array( 'action' => 'save', 'version' => null, 'post' => array( 'title' => 'Draft', 'slug' => 'draft' ), 'blogId' => 'wrong' );
author_request( $save );
$input = end( $operations )['variables']['input'];
verify( 'ink' === $input['blogId'] && null === $input['expectedVersion'] && ! isset( $input['postId'] ), 'create draft' );
foreach ( array(
    array( 'action' => 'save', 'post' => array( 'title' => 'Changed', 'tags' => array( 'News' ), 'isAIGenerated' => true ) ),
    array( 'action' => 'publish' ),
    array( 'action' => 'publish', 'publishAt' => '2099-12-30T00:00:00.000Z' ),
    array( 'action' => 'unpublish' ),
) as $change ) {
    $data = author_request( $change + array( 'id' => 'p', 'version' => 'v1' ) )->get_data();
    verify( $data['row']['gated'] && ! str_contains( wp_json_encode( $data ), 'private' ), 'preserve restrictions' );
    verify( end( $operations )['variables']['input'] == $change + array( 'postId' => 'p', 'expectedVersion' => 'v1', 'blogId' => 'ink' ), 'exact mutation' );
}
$conflict = author_request( array( 'action' => 'publish', 'id' => 'p', 'version' => 'old' ) )->get_data();
verify( array( 'error' => 'VERSION_CONFLICT' ) === $conflict, 'version conflict without raw error' );
foreach ( array( 'MARKDOWN_UNSUPPORTED', 'CONTENT_UNSUPPORTED', 'NOT_FOUND', 'UNKNOWN', '' ) as $code ) {
    $data = author_request( array( 'action' => 'save', 'id' => 'p', 'version' => 'rich', 'post' => array( 'markdown' => $code ) ) )->get_data();
    $expected = ! $code || 'UNKNOWN' === $code ? 'REQUEST_FAILED' : $code;
    verify( array( 'error' => $expected ) === $data, 'HTTP 400 returns only a known error, never partial data' );
}
$n = count( $operations );
foreach ( array( array( 'action' => 'publish' ), array( 'action' => 'delete' ), array( 'post' => array( 'tags' => array( false ) ) ) + $save, array( 'post' => array( 'restrictions' => null ) ) + $save ) as $bad ) {
    verify( 'BAD_USER_INPUT' === author_request( $bad )->get_data()['error'], 'invalid operation' );
}
verify( $n === count( $operations ), 'invalid actions do not fetch' );
echo "Author tests passed\n";
