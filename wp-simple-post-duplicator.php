<?php
/**
 * Plugin Name: WP Simple Post Duplicator
 * Description: Menambahkan link "Duplicate" di daftar post/page untuk menduplikasi ke draft baru.
 * Version:     1.0.0
 * Author:      Lanang Bayu S
 * Text Domain: wp-simple-post-duplicator
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Stop jika diakses langsung
}

class WP_Simple_Post_Duplicator {

    public function __construct() {
        // Tambah aksi "Duplicate" di row post & page
        add_filter( 'post_row_actions', [ $this, 'add_duplicate_link' ], 10, 2 );
        add_filter( 'page_row_actions', [ $this, 'add_duplicate_link' ], 10, 2 );

        // Tangani action saat link diklik
        add_action( 'admin_action_wpspd_duplicate_post', [ $this, 'handle_duplicate' ] );
    }

    /**
     * Tambah link "Duplicate" di tiap row post/page.
     */
    public function add_duplicate_link( $actions, $post ) {
        // Hanya user yang boleh edit post
        if ( ! current_user_can( 'edit_post', $post->ID ) ) {
            return $actions;
        }

        // Jangan tampilkan di Trash
        if ( 'trash' === $post->post_status ) {
            return $actions;
        }

        $url = wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'wpspd_duplicate_post',
                    'post'   => $post->ID,
                ],
                admin_url( 'admin.php' )
            ),
            'wpspd_duplicate_post_' . $post->ID
        );

        $actions['wpspd_duplicate'] = sprintf(
            '<a href="%s" title="%s">%s</a>',
            esc_url( $url ),
            esc_attr__( 'Duplicate this item', 'wp-simple-post-duplicator' ),
            esc_html__( 'Duplicate', 'wp-simple-post-duplicator' )
        );

        return $actions;
    }

    /**
     * Logika duplikasi post.
     */
    public function handle_duplicate() {
        if ( empty( $_GET['post'] ) ) {
            wp_die( __( 'No post to duplicate has been supplied.', 'wp-simple-post-duplicator' ) );
        }

        $post_id = absint( $_GET['post'] );

        // Cek nonce
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( $_GET['_wpnonce'], 'wpspd_duplicate_post_' . $post_id ) ) {
            wp_die( __( 'You are not allowed to duplicate this post.', 'wp-simple-post-duplicator' ) );
        }

        $post = get_post( $post_id );

        if ( ! $post ) {
            wp_die( __( 'Original post not found.', 'wp-simple-post-duplicator' ) );
        }

        // Siapkan data post baru
        $new_post_args = [
            'post_author'  => get_current_user_id(),
            'post_content' => $post->post_content,
            'post_title'   => $post->post_title . ' (Copy)',
            'post_excerpt' => $post->post_excerpt,
            'post_status'  => 'draft',          // selalu jadi draft
            'post_type'    => $post->post_type,
            'post_parent'  => $post->post_parent,
            'menu_order'   => $post->menu_order,
        ];

        $new_post_id = wp_insert_post( $new_post_args );

        if ( is_wp_error( $new_post_id ) || ! $new_post_id ) {
            wp_die( __( 'Error duplicating post.', 'wp-simple-post-duplicator' ) );
        }

        // Copy taxonomies (kategori, tag, dll)
        $taxonomies = get_object_taxonomies( $post->post_type );
        if ( ! empty( $taxonomies ) ) {
            foreach ( $taxonomies as $taxonomy ) {
                $terms = wp_get_object_terms( $post_id, $taxonomy, [ 'fields' => 'ids' ] );
                if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
                    wp_set_object_terms( $new_post_id, $terms, $taxonomy );
                }
            }
        }

        // Copy meta
        $meta = get_post_meta( $post_id );
        if ( ! empty( $meta ) ) {
            foreach ( $meta as $key => $values ) {
                // Skip slug lama
                if ( '_wp_old_slug' === $key ) {
                    continue;
                }

                foreach ( $values as $value ) {
                    add_post_meta( $new_post_id, $key, maybe_unserialize( $value ) );
                }
            }
        }

        // Redirect ke layar edit post baru
        wp_safe_redirect(
            add_query_arg(
                [
                    'post'             => $new_post_id,
                    'action'           => 'edit',
                    'wpspd_duplicated' => 1,
                ],
                admin_url( 'post.php' )
            )
        );
        exit;
    }
}

new WP_Simple_Post_Duplicator();
