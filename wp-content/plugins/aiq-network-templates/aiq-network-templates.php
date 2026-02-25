<?php
/**
 * Plugin Name:  AIQ Network Templates
 * Plugin URI:   https://autoiq.co.uk
 * Description:  Network-level mechanism for managing master page templates (Theme 3 ACF flexible modules) and generating independent snapshot copies on any Theme 3 sub-site.
 * Version:      1.0.0
 * Author:       Auto IQ / Pixello Ltd
 * Network:      true
 * Requires PHP: 7.4
 * License:      GPL-2.0-or-later
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'AIQ_NT_VERSION', '1.0.0' );
define( 'AIQ_NT_FILE', __FILE__ );
define( 'AIQ_NT_DIR', plugin_dir_path( __FILE__ ) );
define( 'AIQ_NT_URL', plugin_dir_url( __FILE__ ) );

require_once AIQ_NT_DIR . 'includes/class-theme-detection.php';
require_once AIQ_NT_DIR . 'includes/class-network-settings.php';
require_once AIQ_NT_DIR . 'includes/class-master-template-cpt.php';
require_once AIQ_NT_DIR . 'includes/class-attachment-handler.php';
require_once AIQ_NT_DIR . 'includes/class-acf-field-walker.php';
require_once AIQ_NT_DIR . 'includes/class-template-generator.php';
require_once AIQ_NT_DIR . 'includes/class-generate-page-screen.php';
require_once AIQ_NT_DIR . 'includes/class-guardrails.php';

/**
 * Bootstrap the plugin on plugins_loaded to ensure multisite functions are available.
 */
add_action( 'plugins_loaded', static function (): void {
    if ( ! is_multisite() ) {
        return;
    }

    AIQ_Network_Templates\Network_Settings::init();
    AIQ_Network_Templates\Master_Template_CPT::init();
    AIQ_Network_Templates\Generate_Page_Screen::init();
    AIQ_Network_Templates\Guardrails::init();
} );
