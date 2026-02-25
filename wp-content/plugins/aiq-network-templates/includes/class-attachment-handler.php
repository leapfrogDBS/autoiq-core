<?php

declare(strict_types=1);

namespace AIQ_Network_Templates;

/**
 * Handles copying attachments between multisite blogs with de-duplication.
 */
final class Attachment_Handler {

    /**
     * Copy a list of attachment IDs from the source blog to the target blog.
     *
     * @param int[] $source_ids      Attachment IDs on the source blog.
     * @param int   $source_blog_id  Source blog ID (Template Library).
     * @param int   $target_blog_id  Target blog ID (current site).
     *
     * @return array{map: array<int,int>, errors: string[]}
     */
    public static function copy_attachments( array $source_ids, int $source_blog_id, int $target_blog_id ): array {
        $source_ids = array_unique( array_filter( array_map( 'absint', $source_ids ) ) );
        $map        = [];
        $errors     = [];

        foreach ( $source_ids as $source_id ) {
            $existing = self::find_existing_copy( $source_id, $source_blog_id, $target_blog_id );
            if ( $existing > 0 ) {
                $map[ $source_id ] = $existing;
                continue;
            }

            $result = self::copy_single_attachment( $source_id, $source_blog_id, $target_blog_id );
            if ( is_wp_error( $result ) ) {
                $errors[] = sprintf(
                    'Attachment #%d: %s',
                    $source_id,
                    $result->get_error_message()
                );
                continue;
            }

            $map[ $source_id ] = $result;
        }

        return [ 'map' => $map, 'errors' => $errors ];
    }

    /**
     * Check if an attachment from the source blog has already been copied to the target blog.
     */
    private static function find_existing_copy( int $source_id, int $source_blog_id, int $target_blog_id ): int {
        switch_to_blog( $target_blog_id );

        $existing = get_posts( [
            'post_type'      => 'attachment',
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_query'     => [
                'relation' => 'AND',
                [
                    'key'   => '_aiq_src_blog_id',
                    'value' => $source_blog_id,
                    'type'  => 'NUMERIC',
                ],
                [
                    'key'   => '_aiq_src_attachment_id',
                    'value' => $source_id,
                    'type'  => 'NUMERIC',
                ],
            ],
        ] );

        $found = ! empty( $existing ) ? $existing[0] : 0;
        restore_current_blog();

        return $found;
    }

    /**
     * Copy a single attachment from source blog to target blog.
     *
     * @return int|\WP_Error Target attachment ID on success.
     */
    private static function copy_single_attachment( int $source_id, int $source_blog_id, int $target_blog_id ) {
        switch_to_blog( $source_blog_id );

        $source_post = get_post( $source_id );
        if ( ! $source_post || $source_post->post_type !== 'attachment' ) {
            restore_current_blog();
            return new \WP_Error( 'not_attachment', 'Source post is not an attachment.' );
        }

        $source_file     = get_attached_file( $source_id );
        $source_url      = wp_get_attachment_url( $source_id );
        $source_alt      = get_post_meta( $source_id, '_wp_attachment_image_alt', true );
        $source_meta     = wp_get_attachment_metadata( $source_id );
        $source_mime     = $source_post->post_mime_type;
        $source_title    = $source_post->post_title;
        $source_caption  = $source_post->post_excerpt;
        $source_desc     = $source_post->post_content;

        restore_current_blog();

        if ( empty( $source_file ) || ! file_exists( $source_file ) ) {
            return new \WP_Error( 'file_missing', "Source file not found: {$source_file}" );
        }

        switch_to_blog( $target_blog_id );

        $upload_dir = wp_upload_dir();

        if ( ! empty( $upload_dir['error'] ) ) {
            restore_current_blog();
            return new \WP_Error( 'upload_dir', $upload_dir['error'] );
        }

        if ( ! is_dir( $upload_dir['path'] ) ) {
            wp_mkdir_p( $upload_dir['path'] );
        }

        $filename   = wp_unique_filename( $upload_dir['path'], basename( $source_file ) );
        $target_path = $upload_dir['path'] . '/' . $filename;

        if ( ! copy( $source_file, $target_path ) ) {
            restore_current_blog();
            return new \WP_Error( 'copy_failed', "Failed to copy file to {$target_path}" );
        }

        $attachment_data = [
            'post_title'     => $source_title,
            'post_excerpt'   => $source_caption,
            'post_content'   => $source_desc,
            'post_mime_type' => $source_mime,
            'post_status'    => 'inherit',
            'guid'           => $upload_dir['url'] . '/' . $filename,
        ];

        $target_id = wp_insert_attachment( $attachment_data, $target_path );
        if ( is_wp_error( $target_id ) ) {
            @unlink( $target_path );
            restore_current_blog();
            return $target_id;
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        $metadata = wp_generate_attachment_metadata( $target_id, $target_path );
        wp_update_attachment_metadata( $target_id, $metadata );

        if ( ! empty( $source_alt ) ) {
            update_post_meta( $target_id, '_wp_attachment_image_alt', $source_alt );
        }

        update_post_meta( $target_id, '_aiq_src_blog_id', $source_blog_id );
        update_post_meta( $target_id, '_aiq_src_attachment_id', $source_id );

        restore_current_blog();

        return $target_id;
    }
}
