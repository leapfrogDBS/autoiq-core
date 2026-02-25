<?php

declare(strict_types=1);

namespace AIQ_Network_Templates;

/**
 * Determines whether the current (or given) site is running Theme 3.
 */
final class Theme_Detection {

    /**
     * Stylesheet slugs that qualify as "Theme 3".
     * Maintained as a constant; override via the network option
     * `aiq_templates_theme3_stylesheets` if naming varies across the network.
     */
    private const DEFAULT_THEME3_SLUGS = [
        'iq-theme-core-v3-child',
    ];

    /**
     * Check whether the active theme on the current site is Theme 3.
     */
    public static function is_theme3(): bool {
        $stylesheet = wp_get_theme()->get_stylesheet();
        $template   = get_template();

        $allowed = self::get_allowed_slugs();

        return in_array( $stylesheet, $allowed, true )
            || in_array( $template, $allowed, true );
    }

    /**
     * Check whether a specific blog is running Theme 3.
     */
    public static function is_theme3_on_blog( int $blog_id ): bool {
        switch_to_blog( $blog_id );
        $result = self::is_theme3();
        restore_current_blog();

        return $result;
    }

    /**
     * Get the allowed Theme 3 stylesheet slugs.
     * Falls back to the hardcoded defaults when the network option is empty.
     */
    private static function get_allowed_slugs(): array {
        $network_slugs = get_site_option( 'aiq_templates_theme3_stylesheets', [] );
        if ( ! empty( $network_slugs ) && is_array( $network_slugs ) ) {
            return $network_slugs;
        }
        return self::DEFAULT_THEME3_SLUGS;
    }
}
