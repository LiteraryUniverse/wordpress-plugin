<?php
/**
 * Plugin Name: Literary Universe
 * Description: Show recent posts or feature one public post from a Literary Universe blog.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Text Domain: literary-universe
 * Domain Path: /languages
 * Update URI: https://github.com/LiteraryUniverse/wordpress-plugin
 */

namespace LiteraryUniverse\Blog;

defined( 'ABSPATH' ) || exit;

add_action( 'init', __NAMESPACE__ . '\\register_blocks' );

function register_blocks(): void {
    load_plugin_textdomain( 'literary-universe', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    wp_register_script(
        'literary-universe-editor',
        plugins_url( 'editor.js', __FILE__ ),
        array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element' ),
        '0.1.0',
        true
    );

    $titles = array(
        'latest'   => __( 'Literary Universe latest posts', 'literary-universe' ),
        'featured' => __( 'Literary Universe featured post', 'literary-universe' ),
    );
    wp_localize_script( 'literary-universe-editor', 'literaryUniverseLabels', $titles + array(
        'blog'     => __( 'Blog ID', 'literary-universe' ),
        'language' => __( 'Language (optional, e.g. cs)', 'literary-universe' ),
        'count'    => __( 'Number of posts', 'literary-universe' ),
        'post'     => __( 'Post ID from the latest 25 public posts', 'literary-universe' ),
    ) );

    foreach ( $titles as $kind => $title ) {
        $attributes = array(
            'blogId'   => array( 'type' => 'string', 'default' => '' ),
            'language' => array( 'type' => 'string', 'default' => '' ),
        );
        if ( 'featured' === $kind ) {
            $attributes['postId'] = array( 'type' => 'string', 'default' => '' );
        } else {
            $attributes['count'] = array( 'type' => 'integer', 'default' => 3 );
        }
        register_block_type( 'literary-universe/' . $kind, array(
            'api_version'     => 3,
            'title'           => $title,
            'category'        => 'embed',
            'attributes'      => $attributes,
            'editor_script_handles' => array( 'literary-universe-editor' ),
            'supports'        => array( 'html' => false ),
            'render_callback' => static fn( $attrs ) => render_posts( $attrs, 'featured' === $kind ),
        ) );
    }
}

function feed_items( string $blog, string $language ): array {
    // Share a response between blocks only for the lifetime of this request.
    static $responses = array();
    if ( ! preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $blog )
        || ( '' !== $language && ! preg_match( '/^[a-z]{2,3}(-[a-zA-Z]{2,4})?$/D', $language ) ) ) {
        return array();
    }
    $url = 'https://literaryuniverse.com/api/blogs/' . $blog . '/feed.json';
    if ( '' !== $language ) {
        $url = add_query_arg( 'lang', $language, $url );
    }
    if ( isset( $responses[ $url ] ) ) {
        return $responses[ $url ];
    }
    $response = wp_safe_remote_get( $url, array(
        'timeout'             => 3,
        'redirection'         => 0,
        'limit_response_size' => 262144,
    ) );
    $responses[ $url ] = array();
    if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
        return array();
    }
    $feed = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( isset( $feed['items'] ) && is_array( $feed['items'] ) ) {
        $responses[ $url ] = array_slice( $feed['items'], 0, 25 );
    }
    return $responses[ $url ];
}

function render_posts( array $attrs, bool $featured ): string {
    $id = trim( $attrs['postId'] ?? '' );
    if ( $featured && '' === $id ) {
        return '';
    }
    $limit = $featured ? 1 : max( 1, min( 25, $attrs['count'] ?? 3 ) );
    $items = feed_items( trim( $attrs['blogId'] ?? '' ), trim( $attrs['language'] ?? '' ) );
    $links = array();
    foreach ( $items as $item ) {
        if ( ! is_string( $item['id'] ?? null ) || ( $featured && $id !== $item['id'] )
            || ! is_string( $item['title'] ?? null ) || '' === trim( $item['title'] )
            || ! is_string( $item['url'] ?? null ) || ! str_starts_with( $item['url'], 'https://literaryuniverse.com/' ) ) {
            continue;
        }
        $link = sprintf( '<a href="%s">%s</a>', esc_url( $item['url'] ), esc_html( $item['title'] ) );
        if ( true === ( $item['_literary_universe']['is_ai_generated'] ?? false ) ) {
            $link .= ' <small>' . esc_html__( 'AI-generated', 'literary-universe' ) . '</small>';
        }
        $intro = $item['content_text'] ?? '';
        if ( is_string( $intro ) && '' !== $intro && $intro !== $item['title'] ) {
            $link .= '<p>' . esc_html( $intro ) . '</p>';
        }
        $links[] = $link;
        if ( count( $links ) >= $limit ) {
            break;
        }
    }
    if ( ! $links ) {
        return '';
    }
    $inner = $featured ? $links[0] : '<ul><li>' . implode( '</li><li>', $links ) . '</li></ul>';
    return '<div ' . get_block_wrapper_attributes() . '>' . $inner . '</div>';
}
