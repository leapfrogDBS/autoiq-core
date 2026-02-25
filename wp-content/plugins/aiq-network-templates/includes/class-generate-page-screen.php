<?php

declare(strict_types=1);

namespace AIQ_Network_Templates;

/**
 * Admin screen on Theme 3 target sites:
 *   Tools → Generate Page from Template
 *
 * Provides a simple dropdown to select a master template and a title input,
 * then generates a draft page as a snapshot clone.
 */
final class Generate_Page_Screen {

    private const MENU_SLUG = 'aiq-generate-from-template';

    public static function init(): void {
        add_action( 'admin_menu', [ self::class, 'add_menu' ] );
        add_action( 'admin_init', [ self::class, 'handle_generate' ] );
        add_action( 'admin_notices', [ self::class, 'show_notices' ] );
    }

    public static function add_menu(): void {
        if ( ! Theme_Detection::is_theme3() ) {
            return;
        }

        $library_blog_id = Network_Settings::get_library_blog_id();
        if ( $library_blog_id < 1 ) {
            return;
        }

        if ( get_current_blog_id() === $library_blog_id ) {
            return;
        }

        add_management_page(
            'Generate Page from Template',
            'Generate from Template',
            'edit_pages',
            self::MENU_SLUG,
            [ self::class, 'render' ]
        );
    }

    public static function render(): void {
        $library_blog_id = Network_Settings::get_library_blog_id();
        $templates       = Master_Template_CPT::get_templates( $library_blog_id );

        ?>
        <div class="wrap">
            <h1>Generate Page from Template</h1>

            <?php if ( empty( $templates ) ) : ?>
                <div class="notice notice-warning">
                    <p>No master templates found in the Template Library. Please create templates first.</p>
                </div>
            <?php else : ?>
                <form method="post">
                    <?php wp_nonce_field( 'aiq_generate_page', '_aiq_gen_nonce' ); ?>
                    <input type="hidden" name="aiq_action" value="generate_page" />

                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="template_id">Select Template</label></th>
                            <td>
                                <select name="template_id" id="template_id" required>
                                    <option value="">— Select a template —</option>
                                    <?php foreach ( $templates as $tpl ) : ?>
                                        <option value="<?php echo esc_attr( (string) $tpl->ID ); ?>">
                                            <?php echo esc_html( $tpl->post_title ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="page_title">Page Title <small>(optional)</small></label></th>
                            <td>
                                <input type="text" name="page_title" id="page_title" class="regular-text"
                                       placeholder="Leave blank to use template title" />
                            </td>
                        </tr>
                    </table>

                    <?php submit_button( 'Generate Draft Page' ); ?>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    public static function handle_generate(): void {
        if ( empty( $_POST['aiq_action'] ) || $_POST['aiq_action'] !== 'generate_page' ) {
            return;
        }

        if ( ! check_admin_referer( 'aiq_generate_page', '_aiq_gen_nonce' ) ) {
            return;
        }

        if ( ! current_user_can( 'edit_pages' ) ) {
            wp_die( 'You do not have permission to generate pages.' );
        }

        if ( ! Theme_Detection::is_theme3() ) {
            wp_die( 'This action is only available on Theme 3 sites.' );
        }

        $template_id     = absint( $_POST['template_id'] ?? 0 );
        $page_title      = sanitize_text_field( $_POST['page_title'] ?? '' );
        $library_blog_id = Network_Settings::get_library_blog_id();
        $target_blog_id  = get_current_blog_id();

        if ( $template_id < 1 || $library_blog_id < 1 ) {
            set_transient( 'aiq_gen_error', 'Invalid template or library not configured.', 60 );
            wp_safe_redirect( admin_url( 'tools.php?page=' . self::MENU_SLUG ) );
            exit;
        }

        try {
            $result = Template_Generator::generate( $template_id, $library_blog_id, $target_blog_id, $page_title );
        } catch ( \RuntimeException $e ) {
            set_transient( 'aiq_gen_error', $e->getMessage(), 60 );
            wp_safe_redirect( admin_url( 'tools.php?page=' . self::MENU_SLUG ) );
            exit;
        }

        $page_id = $result['page_id'];
        $errors  = $result['errors'];

        if ( ! empty( $errors ) ) {
            set_transient( 'aiq_gen_warnings', $errors, 120 );
        }

        set_transient( 'aiq_gen_success', $page_id, 60 );

        wp_safe_redirect( get_edit_post_link( $page_id, 'raw' ) );
        exit;
    }

    public static function show_notices(): void {
        $success = get_transient( 'aiq_gen_success' );
        if ( $success ) {
            delete_transient( 'aiq_gen_success' );
            printf(
                '<div class="notice notice-success is-dismissible"><p>Page generated successfully! <a href="%s">Edit page #%d</a></p></div>',
                esc_url( get_edit_post_link( (int) $success, 'raw' ) ),
                (int) $success
            );
        }

        $error = get_transient( 'aiq_gen_error' );
        if ( $error ) {
            delete_transient( 'aiq_gen_error' );
            printf(
                '<div class="notice notice-error is-dismissible"><p>Template generation failed: %s</p></div>',
                esc_html( $error )
            );
        }

        $warnings = get_transient( 'aiq_gen_warnings' );
        if ( $warnings && is_array( $warnings ) ) {
            delete_transient( 'aiq_gen_warnings' );
            echo '<div class="notice notice-warning is-dismissible">';
            echo '<p><strong>Some attachments could not be copied:</strong></p><ul>';
            foreach ( $warnings as $w ) {
                printf( '<li>%s</li>', esc_html( $w ) );
            }
            echo '</ul></div>';
        }
    }
}
