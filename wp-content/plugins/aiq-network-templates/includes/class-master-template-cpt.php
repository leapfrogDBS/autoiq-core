<?php

declare(strict_types=1);

namespace AIQ_Network_Templates;

/**
 * Registers the aiq_master_template custom post type.
 * The CPT UI is only visible on the Template Library site.
 */
final class Master_Template_CPT {

    public const POST_TYPE = 'aiq_master_template';

    public static function init(): void {
        add_action( 'init', [ self::class, 'register' ] );
    }

    public static function register(): void {
        $library_blog_id = Network_Settings::get_library_blog_id();
        $is_library      = ( $library_blog_id > 0 && get_current_blog_id() === $library_blog_id );

        $labels = [
            'name'               => 'Master Templates',
            'singular_name'      => 'Master Template',
            'add_new'            => 'Add Template',
            'add_new_item'       => 'Add New Master Template',
            'edit_item'          => 'Edit Master Template',
            'new_item'           => 'New Master Template',
            'view_item'          => 'View Master Template',
            'search_items'       => 'Search Templates',
            'not_found'          => 'No templates found.',
            'not_found_in_trash' => 'No templates in Trash.',
            'menu_name'          => 'Templates',
        ];

        register_post_type( self::POST_TYPE, [
            'labels'       => $labels,
            'public'       => false,
            'show_ui'      => $is_library,
            'show_in_menu' => $is_library,
            'menu_icon'    => 'dashicons-layout',
            'supports'     => [ 'title', 'author', 'revisions' ],
            'has_archive'  => false,
            'rewrite'      => false,
            'capability_type' => 'page',
            'map_meta_cap'    => true,
        ] );

        if ( $is_library ) {
            self::register_acf_field_group();
        }
    }

    /**
     * Register an ACF field group that mirrors the page fields onto the CPT
     * so that editors get the same Theme 3 page-building experience.
     *
     * This uses ACF's programmatic API to clone the existing page field groups
     * (page_modules + hero embed) onto the master template post type.
     */
    private static function register_acf_field_group(): void {
        if ( ! function_exists( 'acf_add_local_field_group' ) ) {
            return;
        }

        acf_add_local_field_group( [
            'key'      => 'group_aiq_master_template_hero',
            'title'    => 'Template: Hero / Intro',
            'fields'   => [
                [
                    'key'   => 'field_aiq_mt_hero_clone',
                    'label' => '',
                    'name'  => '',
                    'type'  => 'clone',
                    'clone' => [
                        'group_5df5ffaa0d54e',
                    ],
                    'display'      => 'seamless',
                    'layout'       => 'block',
                    'prefix_label' => 0,
                    'prefix_name'  => 0,
                ],
            ],
            'location' => [
                [
                    [
                        'param'    => 'post_type',
                        'operator' => '==',
                        'value'    => self::POST_TYPE,
                    ],
                ],
            ],
            'menu_order' => 0,
            'position'   => 'normal',
            'style'      => 'default',
            'active'     => true,
        ] );

        acf_add_local_field_group( [
            'key'      => 'group_aiq_master_template_modules',
            'title'    => 'Template: Page Modules',
            'fields'   => [
                [
                    'key'   => 'field_aiq_mt_modules_clone',
                    'label' => '',
                    'name'  => '',
                    'type'  => 'clone',
                    'clone' => [
                        'group_5c0798adcb255',
                    ],
                    'display'      => 'seamless',
                    'layout'       => 'block',
                    'prefix_label' => 0,
                    'prefix_name'  => 0,
                ],
            ],
            'location' => [
                [
                    [
                        'param'    => 'post_type',
                        'operator' => '==',
                        'value'    => self::POST_TYPE,
                    ],
                ],
            ],
            'menu_order' => 10,
            'position'   => 'normal',
            'style'      => 'default',
            'active'     => true,
        ] );

        acf_add_local_field_group( [
            'key'      => 'group_aiq_master_template_services_carousel',
            'title'    => 'Template: Services Carousel',
            'fields'   => [
                [
                    'key'   => 'field_aiq_mt_services_carousel_clone',
                    'label' => '',
                    'name'  => '',
                    'type'  => 'clone',
                    'clone' => [
                        'group_5eb92acb05925',
                    ],
                    'display'      => 'seamless',
                    'layout'       => 'block',
                    'prefix_label' => 0,
                    'prefix_name'  => 0,
                ],
            ],
            'location' => [
                [
                    [
                        'param'    => 'post_type',
                        'operator' => '==',
                        'value'    => self::POST_TYPE,
                    ],
                ],
            ],
            'menu_order' => 20,
            'position'   => 'normal',
            'style'      => 'default',
            'active'     => true,
        ] );

        acf_add_local_field_group( [
            'key'      => 'group_aiq_master_template_news_pullout',
            'title'    => 'Template: News Pull Out Block',
            'fields'   => [
                [
                    'key'   => 'field_aiq_mt_news_pullout_clone',
                    'label' => '',
                    'name'  => '',
                    'type'  => 'clone',
                    'clone' => [
                        'group_5c3c65b975f5d',
                    ],
                    'display'      => 'seamless',
                    'layout'       => 'block',
                    'prefix_label' => 0,
                    'prefix_name'  => 0,
                ],
            ],
            'location' => [
                [
                    [
                        'param'    => 'post_type',
                        'operator' => '==',
                        'value'    => self::POST_TYPE,
                    ],
                ],
            ],
            'menu_order' => 30,
            'position'   => 'normal',
            'style'      => 'default',
            'active'     => true,
        ] );
    }

    /**
     * Get all published master templates from the library blog.
     *
     * @return \WP_Post[]
     */
    public static function get_templates( int $library_blog_id ): array {
        switch_to_blog( $library_blog_id );

        $posts = get_posts( [
            'post_type'      => self::POST_TYPE,
            'post_status'    => [ 'publish', 'private' ],
            'posts_per_page' => 100,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ] );

        restore_current_blog();

        return $posts;
    }
}
