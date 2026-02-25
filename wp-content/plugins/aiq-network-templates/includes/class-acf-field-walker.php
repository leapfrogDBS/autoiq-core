<?php

declare(strict_types=1);

namespace AIQ_Network_Templates;

/**
 * Recursively walks ACF field definitions to collect attachment IDs and remap them.
 *
 * Uses ACF field type metadata to safely traverse values — never guesses
 * attachment IDs by scanning for integers.
 */
final class ACF_Field_Walker {

    /**
     * Collect all attachment IDs referenced in ACF field values.
     *
     * @param array $field ACF field definition (with 'type', 'sub_fields', 'layouts', etc.)
     * @param mixed $value The raw field value.
     * @param int[] $ids   Collected attachment IDs (passed by reference).
     */
    public static function collect_attachments( array $field, $value, array &$ids ): void {
        if ( empty( $value ) ) {
            return;
        }

        $type = $field['type'] ?? '';

        switch ( $type ) {
            case 'image':
            case 'file':
                $attachment_id = self::extract_attachment_id( $value );
                if ( $attachment_id > 0 ) {
                    $ids[] = $attachment_id;
                }
                break;

            case 'gallery':
                if ( is_array( $value ) ) {
                    foreach ( $value as $item ) {
                        $attachment_id = self::extract_attachment_id( $item );
                        if ( $attachment_id > 0 ) {
                            $ids[] = $attachment_id;
                        }
                    }
                }
                break;

            case 'group':
                if ( is_array( $value ) ) {
                    foreach ( ( $field['sub_fields'] ?? [] ) as $sub_field ) {
                        $sub_name  = $sub_field['name'] ?? '';
                        $sub_value = $value[ $sub_name ] ?? null;
                        self::collect_attachments( $sub_field, $sub_value, $ids );
                    }
                }
                break;

            case 'repeater':
                if ( is_array( $value ) ) {
                    foreach ( $value as $row ) {
                        if ( ! is_array( $row ) ) {
                            continue;
                        }
                        foreach ( ( $field['sub_fields'] ?? [] ) as $sub_field ) {
                            $sub_name  = $sub_field['name'] ?? '';
                            $sub_value = $row[ $sub_name ] ?? null;
                            self::collect_attachments( $sub_field, $sub_value, $ids );
                        }
                    }
                }
                break;

            case 'flexible_content':
                if ( is_array( $value ) ) {
                    $layouts_map = self::build_layouts_map( $field );
                    foreach ( $value as $row ) {
                        if ( ! is_array( $row ) ) {
                            continue;
                        }
                        $layout_name = $row['acf_fc_layout'] ?? '';
                        if ( empty( $layout_name ) || ! isset( $layouts_map[ $layout_name ] ) ) {
                            continue;
                        }
                        foreach ( $layouts_map[ $layout_name ] as $sub_field ) {
                            $sub_name  = $sub_field['name'] ?? '';
                            $sub_value = $row[ $sub_name ] ?? null;
                            self::collect_attachments( $sub_field, $sub_value, $ids );
                        }
                    }
                }
                break;

            case 'clone':
                self::walk_clone_field( $field, $value, $ids, 'collect' );
                break;

            default:
                break;
        }
    }

    /**
     * Remap attachment IDs in ACF field values using the provided map.
     *
     * @param array $field          ACF field definition.
     * @param mixed $value          Raw field value.
     * @param array $attachment_map [ source_id => target_id ].
     * @return mixed Remapped value.
     */
    public static function remap_attachments( array $field, $value, array $attachment_map ) {
        if ( empty( $value ) ) {
            return $value;
        }

        $type = $field['type'] ?? '';

        switch ( $type ) {
            case 'image':
            case 'file':
                $source_id = self::extract_attachment_id( $value );
                return ( $source_id > 0 && isset( $attachment_map[ $source_id ] ) )
                    ? $attachment_map[ $source_id ]
                    : $value;

            case 'gallery':
                if ( is_array( $value ) ) {
                    return array_map( static function ( $item ) use ( $attachment_map ) {
                        $source_id = ACF_Field_Walker::extract_attachment_id( $item );
                        return ( $source_id > 0 && isset( $attachment_map[ $source_id ] ) )
                            ? $attachment_map[ $source_id ]
                            : $item;
                    }, $value );
                }
                return $value;

            case 'group':
                if ( is_array( $value ) ) {
                    foreach ( ( $field['sub_fields'] ?? [] ) as $sub_field ) {
                        $sub_name = $sub_field['name'] ?? '';
                        if ( isset( $value[ $sub_name ] ) ) {
                            $value[ $sub_name ] = self::remap_attachments( $sub_field, $value[ $sub_name ], $attachment_map );
                        }
                    }
                }
                return $value;

            case 'repeater':
                if ( is_array( $value ) ) {
                    foreach ( $value as &$row ) {
                        if ( ! is_array( $row ) ) {
                            continue;
                        }
                        foreach ( ( $field['sub_fields'] ?? [] ) as $sub_field ) {
                            $sub_name = $sub_field['name'] ?? '';
                            if ( isset( $row[ $sub_name ] ) ) {
                                $row[ $sub_name ] = self::remap_attachments( $sub_field, $row[ $sub_name ], $attachment_map );
                            }
                        }
                    }
                    unset( $row );
                }
                return $value;

            case 'flexible_content':
                if ( is_array( $value ) ) {
                    $layouts_map = self::build_layouts_map( $field );
                    foreach ( $value as &$row ) {
                        if ( ! is_array( $row ) ) {
                            continue;
                        }
                        $layout_name = $row['acf_fc_layout'] ?? '';
                        if ( empty( $layout_name ) || ! isset( $layouts_map[ $layout_name ] ) ) {
                            continue;
                        }
                        foreach ( $layouts_map[ $layout_name ] as $sub_field ) {
                            $sub_name = $sub_field['name'] ?? '';
                            if ( isset( $row[ $sub_name ] ) ) {
                                $row[ $sub_name ] = self::remap_attachments( $sub_field, $row[ $sub_name ], $attachment_map );
                            }
                        }
                    }
                    unset( $row );
                }
                return $value;

            case 'clone':
                return self::walk_clone_field( $field, $value, $attachment_map, 'remap' );

            default:
                return $value;
        }
    }

    /**
     * Extract an integer attachment ID from a raw value that may be
     * an int, a numeric string, or an array with an 'id'/'ID' key.
     */
    public static function extract_attachment_id( $value ): int {
        if ( is_numeric( $value ) ) {
            return absint( $value );
        }
        if ( is_array( $value ) ) {
            return absint( $value['id'] ?? $value['ID'] ?? 0 );
        }
        return 0;
    }

    /**
     * Build a layout-name-to-sub_fields map from a flexible_content field definition.
     *
     * @return array<string, array> Map of layout_name => sub_fields.
     */
    private static function build_layouts_map( array $field ): array {
        $map     = [];
        $layouts = $field['layouts'] ?? [];

        if ( is_array( $layouts ) ) {
            foreach ( $layouts as $layout ) {
                if ( ! is_array( $layout ) ) {
                    continue;
                }
                $name = $layout['name'] ?? '';
                if ( $name !== '' ) {
                    $map[ $name ] = self::resolve_sub_fields( $layout['sub_fields'] ?? [] );
                }
            }
        }

        return $map;
    }

    /**
     * Resolve sub-fields, expanding any clone fields into their source field definitions.
     *
     * @param array $sub_fields
     * @return array Resolved sub-fields.
     */
    private static function resolve_sub_fields( array $sub_fields ): array {
        $resolved = [];
        foreach ( $sub_fields as $sf ) {
            if ( ( $sf['type'] ?? '' ) === 'clone' && function_exists( 'acf_get_field' ) ) {
                $clone_sources = $sf['clone'] ?? [];
                foreach ( $clone_sources as $source ) {
                    if ( strpos( $source, 'group_' ) === 0 ) {
                        $group_fields = self::get_group_fields( $source );
                        foreach ( $group_fields as $gf ) {
                            $resolved[] = $gf;
                        }
                    } elseif ( strpos( $source, 'field_' ) === 0 ) {
                        $field_obj = acf_get_field( $source );
                        if ( $field_obj ) {
                            $resolved[] = $field_obj;
                        }
                    }
                }
            } else {
                $resolved[] = $sf;
            }
        }
        return $resolved;
    }

    /**
     * Get all fields from an ACF field group by its group key.
     */
    private static function get_group_fields( string $group_key ): array {
        if ( ! function_exists( 'acf_get_fields' ) ) {
            return [];
        }
        $fields = acf_get_fields( $group_key );
        return is_array( $fields ) ? $fields : [];
    }

    /**
     * Handle clone field traversal for both collect and remap operations.
     *
     * @param array  $field  The clone field definition.
     * @param mixed  $value  The value.
     * @param mixed  $extra  For 'collect': &$ids array; for 'remap': $attachment_map array.
     * @param string $mode   'collect' or 'remap'.
     * @return mixed
     */
    private static function walk_clone_field( array $field, $value, &$extra, string $mode ) {
        $clone_sources = $field['clone'] ?? [];
        $display       = $field['display'] ?? 'group';

        foreach ( $clone_sources as $source ) {
            $source_fields = [];
            if ( strpos( $source, 'group_' ) === 0 ) {
                $source_fields = self::get_group_fields( $source );
            } elseif ( strpos( $source, 'field_' ) === 0 && function_exists( 'acf_get_field' ) ) {
                $field_obj = acf_get_field( $source );
                if ( $field_obj ) {
                    $source_fields = [ $field_obj ];
                }
            }

            foreach ( $source_fields as $src_field ) {
                $src_name = $src_field['name'] ?? '';
                if ( $display === 'seamless' ) {
                    $src_value = is_array( $value ) ? ( $value[ $src_name ] ?? null ) : $value;
                } else {
                    $src_value = is_array( $value ) ? ( $value[ $src_name ] ?? null ) : null;
                }

                if ( $mode === 'collect' ) {
                    self::collect_attachments( $src_field, $src_value, $extra );
                } else {
                    if ( is_array( $value ) && isset( $value[ $src_name ] ) ) {
                        $value[ $src_name ] = self::remap_attachments( $src_field, $value[ $src_name ], $extra );
                    }
                }
            }
        }

        return ( $mode === 'remap' ) ? $value : null;
    }
}
