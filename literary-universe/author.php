<?php
namespace LiteraryUniverse\Blog;
defined( 'ABSPATH' ) || exit;

// Only the server configuration chooses the blog and credential.
function author_enabled(): bool {
    return defined( 'LU_BLOG_ID' ) && defined( 'LU_BLOG_TOKEN' ) && is_string( LU_BLOG_TOKEN )
        && '' !== LU_BLOG_TOKEN && valid_id( LU_BLOG_ID );
}

function valid_id( mixed $id ): bool {
    return is_string( $id ) && preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $id );
}

add_action( 'admin_menu', function () {
    if ( ! author_enabled() ) {
        return;
    }
    $page = add_management_page( 'Literary Universe', 'Literary Universe', 'manage_options', 'lu-posts', function () {
        echo '<div class="wrap" id="lu-posts"></div>';
    } );
    add_action( 'load-' . $page, function () {
        wp_enqueue_script( 'lu-author', plugins_url( 'author.js', __FILE__ ), array( 'wp-element', 'wp-api-fetch' ), '0.2.0', true );
        wp_localize_script( 'lu-author', 'luAuthorLabels', author_labels() );
    } );
} );

add_action( 'rest_api_init', function () {
    if ( ! author_enabled() ) {
        return;
    }
    register_rest_route( 'literary-universe/v1', '/posts', array(
        'methods' => 'POST',
        // Cookie authentication checks the REST nonce sent by wp.apiFetch.
        'permission_callback' => static fn() => current_user_can( 'manage_options' ),
        'callback' => function ( $request ) {
            $response = new \WP_REST_Response( author_posts( $request->get_json_params() ) );
            $response->header( 'Cache-Control', 'private, no-store' );
            return $response;
        },
    ) );
} );

function author_operation( array $body ): ?array {
    $action = $body['action'] ?? '';
    $id = $body['id'] ?? null;
    if ( 'list' === $action ) {
        if ( isset( $body['after'] ) && ! valid_id( $body['after'] ) ) {
            return null;
        }
        return array(
            'query' => 'query Posts($blogId: ID!, $after: ID) { rows: authorBlogPosts(blogId: $blogId, after: $after, first: 10) { id version data } }',
            'variables' => array( 'blogId' => LU_BLOG_ID, 'after' => $body['after'] ?? null ),
        );
    }
    if ( 'open' === $action && valid_id( $id ) ) {
        return array(
            'query' => 'query Post($id: ID!) { row: authorBlogPost(id: $id) { id version data } }',
            'variables' => array( 'id' => $id ),
        );
    }
    if ( ! in_array( $action, array( 'save', 'publish', 'unpublish' ), true ) || ! array_key_exists( 'version', $body ) ) {
        return null;
    }
    $input = array( 'blogId' => LU_BLOG_ID, 'action' => $action, 'expectedVersion' => $body['version'] );
    if ( ! array_key_exists( 'id', $body ) ) {
        if ( 'save' !== $action || null !== $body['version'] ) {
            return null;
        }
    } elseif ( valid_id( $id ) && is_string( $body['version'] ) && '' !== $body['version'] ) {
        $input['postId'] = $id;
    } else {
        return null;
    }
    if ( 'save' === $action ) {
        if ( empty( $body['post'] ) || ! is_array( $body['post'] ) ) {
            return null;
        }
        foreach ( $body['post'] as $field => $value ) {
            if ( 'tags' === $field && is_array( $value ) && count( $value ) <= 30 && array_values( $value ) === $value && ! array_diff_key( $value, array_filter( $value, 'is_string' ) ) ) {
                continue;
            }
            if ( 'isAIGenerated' === $field && is_bool( $value ) ) {
                continue;
            }
            if ( ! in_array( $field, array( 'title', 'slug', 'intro', 'markdown' ), true ) || ! is_string( $value ) ) {
                return null;
            }
        }
        $input['post'] = $body['post'];
    }
    if ( isset( $body['publishAt'] ) ) {
        if ( 'publish' !== $action || ! is_string( $body['publishAt'] ) || strtotime( $body['publishAt'] ) <= time() ) {
            return null;
        }
        $input['publishAt'] = $body['publishAt'];
    }
    return array(
        'query' => 'mutation WritePost($input: AuthorBlogPostMutationInput!) { row: mutateAuthorBlogPost(input: $input) { id version data } }',
        'variables' => array( 'input' => $input ),
    );
}

function author_posts( mixed $body ): array {
    $operation = is_array( $body ) ? author_operation( $body ) : null;
    if ( ! $operation ) {
        return array( 'error' => 'BAD_USER_INPUT' );
    }
    $response = wp_safe_remote_post( 'https://literaryuniverse.com/graphql', array(
        'timeout' => 12, 'redirection' => 0, 'limit_response_size' => 8388608,
        'headers' => array( 'Authorization' => 'Bearer ' . LU_BLOG_TOKEN, 'Content-Type' => 'application/json', 'Cache-Control' => 'no-store' ),
        'body' => wp_json_encode( $operation ),
    ) );
    $failed = array( 'error' => 'REQUEST_FAILED' );
    $status = wp_remote_retrieve_response_code( $response );
    if ( 200 !== $status && ( ! is_int( $status ) || $status < 400 || $status >= 500 ) ) {
        return $failed;
    }
    $result = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( ! empty( $result['errors'] ) ) {
        $code = $result['errors'][0]['extensions']['code'] ?? '';
        return in_array( $code, array( 'VERSION_CONFLICT', 'CONFLICT', 'FORBIDDEN', 'MARKDOWN_UNSUPPORTED', 'CONTENT_UNSUPPORTED', 'NOT_FOUND', 'BAD_USER_INPUT', 'FAILED_PRECONDITION' ), true )
            ? array( 'error' => $code ) : $failed;
    }
    // A client error may explain a refusal, but can never confirm a write.
    if ( 200 !== $status ) {
        return $failed;
    }
    $listing = 'list' === $body['action'];
    $rows = $listing ? ( $result['data']['rows'] ?? null ) : array( $result['data']['row'] ?? null );
    if ( ! is_array( $rows ) ) {
        return $failed;
    }
    $posts = array();
    foreach ( $rows as $row ) {
        $data = $row['data'] ?? null;
        if ( LU_BLOG_ID !== ( $data['blogId'] ?? null ) || ! valid_id( $row['id'] ?? null ) || ! is_string( $row['version'] ?? null ) ) {
            return $failed;
        }
        $post = array(
            'id' => $row['id'], 'title' => $data['title'] ?? '', 'publishedAt' => $data['publishedAt'] ?? null,
            'gated' => isset( $data['restrictions'] ),
        );
        if ( ! $listing ) {
            $post += array( 'version' => $row['version'], 'slug' => $data['slug'] ?? '',
                'tags' => implode( "\n", text_list( $data['tags'] ?? null ) ), 'isAIGenerated' => true === ( $data['isAIGenerated'] ?? false ),
                'intro' => $data['intro'] ?? '', 'markdown' => $data['markdown'] ?? null );
        }
        $posts[] = $post;
    }
    return $listing ? array( 'rows' => $posts ) : array( 'row' => $posts[0] );
}

function author_labels(): array {
    return array(
        'tags' => __( 'Tags (one per line)', 'literary-universe' ),
        'generated' => __( 'Generated with AI', 'literary-universe' ),
        'publicPost' => __( 'This post has no fan club restriction. Set access on Literary Universe before publishing to members only.', 'literary-universe' ),
        'heading' => __( 'Literary Universe posts', 'literary-universe' ),
        'newPost' => __( 'New post', 'literary-universe' ),
        'refresh' => __( 'Refresh', 'literary-universe' ),
        'empty' => __( 'No posts yet.', 'literary-universe' ),
        'more' => __( 'Load more', 'literary-universe' ),
        'title' => __( 'Title', 'literary-universe' ),
        'slug' => __( 'URL slug (a–z, 0–9, - or _)', 'literary-universe' ),
        'intro' => __( 'Introduction', 'literary-universe' ),
        'markdown' => __( 'Body (Markdown)', 'literary-universe' ),
        'back' => __( 'All posts', 'literary-universe' ),
        'draft' => __( 'Draft', 'literary-universe' ),
        'live' => __( 'Published', 'literary-universe' ),
        'scheduled' => __( 'Scheduled', 'literary-universe' ),
        'gated' => __( 'Restricted on LU', 'literary-universe' ),
        'save' => __( 'Save changes', 'literary-universe' ),
        'create' => __( 'Create draft', 'literary-universe' ),
        'saveFirst' => __( 'Save edits before changing publication. Changes to live posts appear immediately.', 'literary-universe' ),
        'publish' => __( 'Publish now', 'literary-universe' ),
        'when' => __( 'Schedule in local time (optional)', 'literary-universe' ),
        'schedule' => __( 'Schedule', 'literary-universe' ),
        'unpublish' => __( 'Return to draft', 'literary-universe' ),
        'confirmPublish' => __( 'Publish this post on Literary Universe now?', 'literary-universe' ),
        'confirmSchedule' => __( 'Schedule publication on Literary Universe?', 'literary-universe' ),
        'confirmUnpublish' => __( 'Return this post to draft on Literary Universe?', 'literary-universe' ),
        'discard' => __( 'Discard your unsaved changes?', 'literary-universe' ),
        'rich' => __( 'Edit this rich body on Literary Universe. You can still update the other fields here.', 'literary-universe' ),
        'future' => __( 'Choose a future date and time.', 'literary-universe' ),
        'working' => __( 'Working…', 'literary-universe' ),
        'saved' => __( 'Saved on Literary Universe.', 'literary-universe' ),
        'VERSION_CONFLICT' => __( 'This post changed. Copy your edits, then reopen the post.', 'literary-universe' ),
        'CONFLICT' => __( 'This slug is in use. Check the post list before trying again.', 'literary-universe' ),
        'FORBIDDEN' => __( 'Check posting permissions and API scopes.', 'literary-universe' ),
        'BAD_USER_INPUT' => __( 'Check the title, slug and publication time.', 'literary-universe' ),
        'NOT_FOUND' => __( 'The post is unavailable. Refresh the post list.', 'literary-universe' ),
        'CONTENT_UNSUPPORTED' => __( 'Edit this body on Literary Universe to preserve its formatting.', 'literary-universe' ),
        'MARKDOWN_UNSUPPORTED' => __( 'Edit this body on Literary Universe to preserve its formatting.', 'literary-universe' ),
        'FAILED_PRECONDITION' => __( 'Check the blog and fan club settings on Literary Universe.', 'literary-universe' ),
        'CONFIGURATION' => __( 'Configure the blog ID and token on the server.', 'literary-universe' ),
        'REQUEST_FAILED' => __( 'Could not confirm the result. Check Literary Universe before retrying.', 'literary-universe' ),
    );
}
