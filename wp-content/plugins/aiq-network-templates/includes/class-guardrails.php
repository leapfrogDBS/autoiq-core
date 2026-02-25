<?php

declare(strict_types=1);

namespace AIQ_Network_Templates;

/**
 * Prevents template editing on non-library sites.
 *
 * - Hides the aiq_master_template CPT menu on non-library sites.
 * - Blocks direct access to edit.php?post_type=aiq_master_template on non-library sites.
 */
final class Guardrails {

    public static function init(): void {
        add_action( 'admin_menu', [ self::class, 'hide_cpt_menu' ], 999 );
        add_action( 'current_screen', [ self::class, 'block_direct_access' ] );
    }

    /**
     * Remove the CPT menu item if we are not on the library site.
     */
    public static function hide_cpt_menu(): void {
        $library_blog_id = Network_Settings::get_library_blog_id();
        if ( $library_blog_id < 1 || get_current_blog_id() === $library_blog_id ) {
            return;
        }

        remove_menu_page( 'edit.php?post_type=' . Master_Template_CPT::POST_TYPE );
    }

    /**
     * Block direct access to the master template screens on non-library sites.
     */
    public static function block_direct_access(): void {
        $screen = get_current_screen();
        if ( ! $screen ) {
            return;
        }

        if ( $screen->post_type !== Master_Template_CPT::POST_TYPE ) {
            return;
        }

        $library_blog_id = Network_Settings::get_library_blog_id();
        if ( $library_blog_id > 0 && get_current_blog_id() === $library_blog_id ) {
            return;
        }

        set_transient(
            'aiq_guardrail_notice',
            'Templates are managed in the Template Library site. You cannot edit templates here.',
            30
        );

        wp_safe_redirect( admin_url() );
        exit;
    }
}
