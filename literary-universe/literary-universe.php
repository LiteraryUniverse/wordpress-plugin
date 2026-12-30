<?php
/**
 * Plugin Name: Literary Universe
 * Description: Display blog posts and fan clubs, and optionally manage posts on Literary Universe.
 * Version: 0.2.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Text Domain: literary-universe
 * Domain Path: /languages
 * Update URI: https://github.com/LiteraryUniverse/wordpress-plugin
 */

namespace LiteraryUniverse\Blog;

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/author.php';

add_action( 'init', __NAMESPACE__ . '\\register_blocks' );

function register_blocks(): void {
    load_plugin_textdomain( 'literary-universe', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    wp_register_script(
        'literary-universe-editor',
        plugins_url( 'editor.js', __FILE__ ),
        array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element' ),
        '0.2.0',
        true
    );

    $titles = array(
        'archive' => __( 'Literary Universe blog archive', 'literary-universe' ),
        'community' => __( 'Literary Universe blog community', 'literary-universe' ),
        'fan-club' => __( 'Literary Universe fan club', 'literary-universe' ),
        'latest'   => __( 'Literary Universe latest posts', 'literary-universe' ),
        'featured' => __( 'Literary Universe featured post', 'literary-universe' ),
    );
    wp_localize_script( 'literary-universe-editor', 'literaryUniverseLabels', $titles + array(
        'blog'     => __( 'Blog ID', 'literary-universe' ),
        'language' => __( 'Language (optional, e.g. cs)', 'literary-universe' ),
        'count'    => __( 'Number of posts', 'literary-universe' ),
        'post'     => __( 'Public post ID', 'literary-universe' ),
    ) );

    foreach ( $titles as $kind => $title ) {
        $attributes = array(
            'blogId'   => array( 'type' => 'string', 'default' => '' ),
            'language' => array( 'type' => 'string', 'default' => '' ),
        );
        if ( 'featured' === $kind ) {
            $attributes['postId'] = array( 'type' => 'string', 'default' => '' );
        } elseif ( 'latest' === $kind ) {
            $attributes['count'] = array( 'type' => 'integer', 'default' => 3 );
        }
        register_block_type( 'literary-universe/' . $kind, array(
            'api_version'     => 3,
            'title'           => $title,
            'category'        => 'embed',
            'attributes'      => $attributes,
            'editor_script_handles' => array( 'literary-universe-editor' ),
            'supports'        => array( 'html' => false ),
            'render_callback' => static fn( $attrs ) => render_posts( $attrs, $kind ),
        ) );
    }
}

function read_feed( string $blog, string $language, array $query ): array {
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
    $url = add_query_arg( $query, $url );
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
        $responses[ $url ] = $feed;
    }
    return $responses[ $url ];
}

function plain_text( mixed $value ): string {
    return is_string( $value ) ? trim( $value ) : '';
}

function escape_feed_text( string $text ): string {
    // WordPress processes shortcodes after rendering dynamic blocks.
    return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( $text ) );
}

function lu_url( mixed $value ): string {
    $url = plain_text( $value );
    return str_starts_with( $url, 'https://literaryuniverse.com/' ) ? esc_url( $url ) : '';
}

function text_list( mixed $values ): array {
    return is_array( $values ) ? array_filter( array_map( __NAMESPACE__ . '\\plain_text', $values ), 'strlen' ) : array();
}

function community_html( array $data, string $kind ): string {
    $labels = array(
        'join' => __( 'View tiers and join', 'literary-universe' ),
        'access' => __( 'Member access', 'literary-universe' ),
        'community' => __( 'Blog community', 'literary-universe' ),
    );
    if ( 'fan-club' === $kind ) {
        $club = $data['fan_club'] ?? null;
        $url = lu_url( $club['url'] ?? null );
        if ( ! $url ) {
            return '';
        }
        $access = lu_url( $club['access_url'] ?? null );
        $intro = plain_text( $club['introduction'] ?? '' );
        $html = '' !== $intro ? '<p>' . escape_feed_text( $intro ) . '</p>' : '';
        $tiers = '';
        foreach ( (array) ( $club['tiers'] ?? array() ) as $tier ) {
            $name = plain_text( $tier['name'] ?? '' );
            if ( '' === $name ) {
                continue;
            }
            $tiers .= '<li><strong>' . escape_feed_text( $name ) . '</strong>';
            $highlights = '';
            foreach ( text_list( $tier['highlights'] ?? null ) as $text ) {
                $highlights .= '<li>' . escape_feed_text( $text ) . '</li>';
            }
            $tiers .= ( $highlights ? '<ul>' . $highlights . '</ul>' : '' ) . '</li>';
        }
        $html .= $tiers ? '<ul>' . $tiers . '</ul>' : '';
        $html .= '<a href="' . $url . '">' . esc_html( $labels['join'] ) . '</a>';
        if ( $access ) {
            $html .= ' · <a href="' . $access . '">' . esc_html( $labels['access'] ) . '</a>';
        }
        return '<aside ' . get_block_wrapper_attributes() . '>' . $html . '</aside>';
    }
    $sections = array(
        'home' => __( 'Home', 'literary-universe' ),
        'news' => __( 'News', 'literary-universe' ),
        'about' => __( 'About', 'literary-universe' ),
        'stories' => __( 'Stories', 'literary-universe' ),
        'universes' => __( 'Universes', 'literary-universe' ),
        'comics' => __( 'Comics', 'literary-universe' ),
        'fanarts' => __( 'Fan art', 'literary-universe' ),
        'timelines' => __( 'Timelines', 'literary-universe' ),
        'fanfiction' => __( 'Fan fiction', 'literary-universe' ),
        'reading-lists' => __( 'Reading lists', 'literary-universe' ),
        'authors' => __( 'Authors', 'literary-universe' ),
        'commentary' => __( 'Commentary', 'literary-universe' ),
        'courses' => __( 'Courses', 'literary-universe' ),
        'questions' => __( 'Questions and answers', 'literary-universe' ),
        'forum' => __( 'Forum', 'literary-universe' ),
        'events' => __( 'Events', 'literary-universe' ),
        'fan-club' => __( 'Fan club', 'literary-universe' ),
        'mailing-list' => __( 'Mailing list', 'literary-universe' ),
        'contact' => __( 'Contact', 'literary-universe' ),
        'faq' => __( 'FAQ', 'literary-universe' ),
    );
    $links = '';
    foreach ( array( 'links', 'pages' ) as $group ) {
        foreach ( (array) ( $data[ $group ] ?? array() ) as $item ) {
            $url = lu_url( $item['url'] ?? null );
            $title = 'pages' === $group ? plain_text( $item['title'] ?? '' ) : ( $sections[ plain_text( $item['section'] ?? '' ) ] ?? '' );
            if ( $url && $title ) {
                $links .= '<li><a href="' . $url . '">' . escape_feed_text( $title ) . '</a></li>';
            }
        }
    }
    return $links ? '<nav ' . get_block_wrapper_attributes( array( 'aria-label' => $labels['community'] ) ) . '><ul>' . $links . '</ul></nav>' : '';
}

function render_posts( array $attrs, string $kind ): string {
    $blog = plain_text( $attrs['blogId'] ?? '' );
    $language = plain_text( $attrs['language'] ?? '' );
    if ( 'community' === $kind || 'fan-club' === $kind ) {
        $feed = read_feed( $blog, $language, array( 'view' => 'community' ) );
        $data = $feed['_literary_universe'] ?? null;
        return is_array( $data ) ? community_html( $data, $kind ) : '';
    }
    $featured = 'featured' === $kind;
    $archive = 'archive' === $kind;
    $query = array();
    if ( $featured ) {
        $id = plain_text( $attrs['postId'] ?? '' );
        if ( ! valid_id( $id ) ) {
            return '';
        }
        $query['postId'] = $id;
    }
    if ( $archive ) {
        $key = 'lu_page_' . $blog;
        $page = plain_text( $_GET[ $key ] ?? '1' );
        if ( ! preg_match( '/^[1-9]\d{0,3}$/D', $page ) ) {
            return '';
        }
        $query['page'] = $page;
    }
    $count = is_int( $attrs['count'] ?? null ) ? $attrs['count'] : 3;
    $limit = $archive ? 25 : ( $featured ? 1 : max( 1, min( 25, $count ) ) );
    $feed = read_feed( $blog, $language, $query );
    $items = array_slice( $feed['items'] ?? array(), 0, 25 );
    $links = array();
    foreach ( $items as $item ) {
        if ( ! is_array( $item ) || '' === plain_text( $item['id'] ?? '' ) || ( $featured && $id !== $item['id'] ) ) {
            continue;
        }
        $title = plain_text( $item['title'] ?? '' );
        $url = lu_url( $item['url'] ?? null );
        if ( '' === $title || ! $url ) {
            continue;
        }
        $link = sprintf( '<a href="%s">%s</a>', $url, escape_feed_text( $title ) );
        if ( true === ( $item['_literary_universe']['is_ai_generated'] ?? false ) ) {
            $link .= ' <small>' . esc_html__( 'AI-generated', 'literary-universe' ) . '</small>';
        }
        if ( $archive ) {
            $image = plain_text( $item['image'] ?? '' );
            if ( preg_match( '~^https://(?:s3\.[a-z0-9-]+\.backblazeb2\.com/|f\d{3}\.backblazeb2\.com/file/)LU-public-data/~', $image ) ) {
                $link = '<img loading="lazy" referrerpolicy="no-referrer" src="' . esc_url( $image ) . '" alt="" style="max-width:100%;height:auto">' . $link;
            }
            $author = plain_text( $item['authors'][0]['name'] ?? '' );
            $date = substr( plain_text( $item['date_published'] ?? '' ), 0, 10 );
            $tags = implode( ' · ', text_list( $item['tags'] ?? null ) );
            $link .= '<div>' . escape_feed_text( $author ) . ' <time>' . escape_feed_text( $date ) . '</time> ' . escape_feed_text( $tags ) . '</div>';
        }
        $intro = plain_text( $item['content_text'] ?? '' );
        if ( '' !== $intro && $intro !== $title ) {
            $link .= '<p>' . escape_feed_text( $intro ) . '</p>';
        }
        $links[] = $link;
        if ( count( $links ) >= $limit ) {
            break;
        }
    }
    $inner = '';
    if ( $links ) {
        $inner = $featured ? $links[0] : '<ul><li>' . implode( '</li><li>', $links ) . '</li></ul>';
    }
    if ( $archive && $feed ) {
        if ( $page > 1 ) {
            $inner .= '<a rel="prev" href="' . esc_url( add_query_arg( $key, $page - 1 ) ) . '">' . esc_html__( 'Newer posts', 'literary-universe' ) . '</a> ';
        }
        if ( lu_url( $feed['next_url'] ?? null ) ) {
            $inner .= '<a rel="next" href="' . esc_url( add_query_arg( $key, $page + 1 ) ) . '">' . esc_html__( 'Older posts', 'literary-universe' ) . '</a>';
        }
    }
    return $inner ? '<div ' . get_block_wrapper_attributes() . '>' . $inner . '</div>' : '';
}
