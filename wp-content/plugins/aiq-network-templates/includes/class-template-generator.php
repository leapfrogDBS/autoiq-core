<?php

declare(strict_types=1);

namespace AIQ_Network_Templates;

/**
 * Orchestrates the snapshot-clone process: reads a master template from the
 * library blog, copies its ACF data and attachments, and creates an independent
 * page on the target site.
 */
final class Template_Generator {

    /**
     * Whitelisted top-level ACF field names to clone from the master template.
     * Only these fields are read from the source and written to the target page.
     */
    private const WHITELISTED_FIELDS = [
        'page_modules',
        'hero_embed__hero_type',
        'hero_embed__page_intro',
        'hero_embed__page_hero',
        'hero_embed__page_hero_w_services',
        'hero_embed__page_hero_w_services_cta',
        'hero_logos_inline',
    ];

    /**
     * Generate a page on the target blog from a master template.
     *
     * @param int    $template_id   Post ID of the master template in the library blog.
     * @param int    $library_blog_id Blog ID of the Template Library.
     * @param int    $target_blog_id  Blog ID of the target site.
     * @param string $page_title      Title for the generated page (optional).
     *
     * @return array{page_id: int, errors: string[]}
     * @throws \RuntimeException On critical failures.
     */
    public static function generate( int $template_id, int $library_blog_id, int $target_blog_id, string $page_title = '' ): array {
        $errors = [];

        // --- 1. Read template data from the library blog ---
        switch_to_blog( $library_blog_id );

        $template_post = get_post( $template_id );
        if ( ! $template_post || $template_post->post_type !== Master_Template_CPT::POST_TYPE ) {
            restore_current_blog();
            throw new \RuntimeException( 'Template not found or wrong post type.' );
        }

        if ( empty( $page_title ) ) {
            $page_title = $template_post->post_title;
        }

        $template_modified_gmt = $template_post->post_modified_gmt;
        $featured_image_id     = (int) get_post_thumbnail_id( $template_id );

        $field_values    = [];
        $field_objects    = [];
        $attachment_ids   = [];

        foreach ( self::WHITELISTED_FIELDS as $field_name ) {
            $raw_value = get_field( $field_name, $template_id, false );
            $field_obj = self::get_field_object_for( $field_name, $template_id );

            $field_values[ $field_name ]  = $raw_value;
            $field_objects[ $field_name ] = $field_obj;

            if ( $field_obj && $raw_value !== null && $raw_value !== '' && $raw_value !== false ) {
                ACF_Field_Walker::collect_attachments( $field_obj, $raw_value, $attachment_ids );
            }
        }

        if ( $featured_image_id > 0 ) {
            $attachment_ids[] = $featured_image_id;
        }

        restore_current_blog();

        // --- 2. Copy attachments to target blog ---
        $copy_result    = Attachment_Handler::copy_attachments( $attachment_ids, $library_blog_id, $target_blog_id );
        $attachment_map = $copy_result['map'];
        $errors         = array_merge( $errors, $copy_result['errors'] );

        // --- 3. Remap ACF values ---
        $remapped_values = [];
        foreach ( self::WHITELISTED_FIELDS as $field_name ) {
            $raw_value = $field_values[ $field_name ];
            $field_obj = $field_objects[ $field_name ];

            if ( $field_obj && $raw_value !== null && $raw_value !== '' && $raw_value !== false ) {
                $remapped_values[ $field_name ] = ACF_Field_Walker::remap_attachments( $field_obj, $raw_value, $attachment_map );
            } else {
                $remapped_values[ $field_name ] = $raw_value;
            }
        }

        // --- 4. Create the page on the target blog ---
        switch_to_blog( $target_blog_id );

        $page_id = wp_insert_post( [
            'post_type'   => 'page',
            'post_status' => 'draft',
            'post_title'  => sanitize_text_field( $page_title ),
            'post_author' => get_current_user_id(),
        ], true );

        if ( is_wp_error( $page_id ) ) {
            restore_current_blog();
            throw new \RuntimeException( 'Failed to create page: ' . $page_id->get_error_message() );
        }

        // Set featured image (remapped).
        if ( $featured_image_id > 0 && isset( $attachment_map[ $featured_image_id ] ) ) {
            set_post_thumbnail( $page_id, $attachment_map[ $featured_image_id ] );
        }

        // Write ACF fields.
        foreach ( self::WHITELISTED_FIELDS as $field_name ) {
            $value = $remapped_values[ $field_name ] ?? null;
            if ( $value === null || $value === '' || $value === false ) {
                continue;
            }
            update_field( $field_name, $value, $page_id );
        }

        // Stamp traceability meta.
        update_post_meta( $page_id, '_aiq_template_source_blog_id', $library_blog_id );
        update_post_meta( $page_id, '_aiq_template_source_post_id', $template_id );
        update_post_meta( $page_id, '_aiq_template_generated_at', gmdate( 'Y-m-d H:i:s' ) );
        update_post_meta( $page_id, '_aiq_template_source_modified_gmt', $template_modified_gmt );

        restore_current_blog();

        return [
            'page_id' => $page_id,
            'errors'  => $errors,
        ];
    }

    /**
     * Get the ACF field object for a field name on a given post.
     *
     * Tries get_field_object() first; falls back to acf_get_field() by name.
     *
     * @return array|null ACF field definition or null.
     */
    private static function get_field_object_for( string $field_name, int $post_id ): ?array {
        if ( ! function_exists( 'get_field_object' ) ) {
            return null;
        }

        $obj = get_field_object( $field_name, $post_id, [ 'format_value' => false ] );
        if ( $obj && ! empty( $obj['type'] ) ) {
            return $obj;
        }

        if ( function_exists( 'acf_get_field' ) ) {
            $field = acf_get_field( $field_name );
            if ( $field ) {
                return $field;
            }
        }

        return null;
    }
}
