<?php

declare(strict_types=1);

namespace AIQ_Network_Templates;

/**
 * Registers network-level settings for the Template Library blog ID.
 */
final class Network_Settings {

    public static function init(): void {
        add_action( 'network_admin_menu', [ self::class, 'add_menu' ] );
        add_action( 'network_admin_edit_aiq_templates_settings', [ self::class, 'save' ] );
    }

    public static function add_menu(): void {
        add_submenu_page(
            'settings.php',
            'AIQ Network Templates',
            'AIQ Templates',
            'manage_network_options',
            'aiq-templates-settings',
            [ self::class, 'render' ]
        );
    }

    public static function render(): void {
        $library_blog_id = absint( get_site_option( 'aiq_templates_library_blog_id_theme3', 0 ) );
        $blogs           = get_sites( [ 'number' => 200, 'fields' => 'ids' ] );
        ?>
        <div class="wrap">
            <h1>AIQ Network Templates — Settings</h1>
            <form method="post" action="<?php echo esc_url( network_admin_url( 'edit.php?action=aiq_templates_settings' ) ); ?>">
                <?php wp_nonce_field( 'aiq_templates_settings_save', '_aiq_nonce' ); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="library_blog_id">Template Library Site (Theme 3)</label></th>
                        <td>
                            <select name="library_blog_id" id="library_blog_id">
                                <option value="0">— Select —</option>
                                <?php foreach ( $blogs as $bid ) :
                                    $details = get_blog_details( $bid );
                                    if ( ! $details ) {
                                        continue;
                                    }
                                    ?>
                                    <option value="<?php echo esc_attr( (string) $bid ); ?>" <?php selected( $library_blog_id, $bid ); ?>>
                                        <?php echo esc_html( $details->blogname . ' (#' . $bid . ')' ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">The multisite blog where master templates are created and edited.</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button( 'Save Settings' ); ?>
            </form>
        </div>
        <?php
    }

    public static function save(): void {
        check_admin_referer( 'aiq_templates_settings_save', '_aiq_nonce' );

        if ( ! current_user_can( 'manage_network_options' ) ) {
            wp_die( 'Unauthorized.' );
        }

        $blog_id = absint( $_POST['library_blog_id'] ?? 0 );
        update_site_option( 'aiq_templates_library_blog_id_theme3', $blog_id );

        wp_safe_redirect(
            add_query_arg( 'updated', 'true', network_admin_url( 'settings.php?page=aiq-templates-settings' ) )
        );
        exit;
    }

    /**
     * Return the configured Template Library blog ID for Theme 3.
     */
    public static function get_library_blog_id(): int {
        return absint( get_site_option( 'aiq_templates_library_blog_id_theme3', 0 ) );
    }
}
