<?php
/**
 * Profile storage helper for GF Self-Service Entry Editor.
 *
 * Stores unlimited form-edit profiles in wp_options so admins can configure
 * any number of Gravity Forms, each with its own match fields, editable fields,
 * notifications, Gravity PDF template, and shortcode.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GF_SSE_Storage {

	const OPTION_PROFILES = 'gf_sse_profiles';
	const OPTION_NEXT_ID  = 'gf_sse_next_profile_id';

	/**
	 * Default values for profile fields (for backward compatibility with v1.0.0 profiles).
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'id'                    => 0,
			'title'                 => '',
			'form_id'               => 0,
			'is_active'             => 1,
			'match_field_ids'       => array(),
			'editable_field_ids'    => array(),
			'notification_ids'      => array(),
			'pdf_id'                => '',
			'duplicate_mode'        => 'latest',
			'show_preview_first'    => 1,
			'allow_direct_download' => 1,
			'heading'               => 'Update Your Submission',
			'lookup_intro'          => 'Enter your details below to look up and manage your submission.',
			'lookup_btn'            => 'Find My Entry',
			'edit_btn'              => 'Edit Details',
			'download_btn'          => 'Download PDF',
			'save_btn'              => 'Save & Resubmit',
			'success_msg'           => 'Your submission has been updated successfully.',
		);
	}

	/**
	 * Return all saved profiles keyed by integer ID.
	 *
	 * @return array<int, array>
	 */
	public static function get_profiles() {
		$profiles = get_option( self::OPTION_PROFILES, array() );
		if ( ! is_array( $profiles ) ) {
			return array();
		}
		$defaults = self::get_defaults();
		foreach ( $profiles as $pid => $p ) {
			if ( is_array( $p ) ) {
				$profiles[ $pid ] = wp_parse_args( $p, $defaults );
			}
		}
		return $profiles;
	}

	/**
	 * Get a single profile by ID.
	 *
	 * @param int $id Profile ID.
	 * @return array|null
	 */
	public static function get_profile( $id ) {
		$id       = absint( $id );
		$profiles = self::get_profiles();
		return isset( $profiles[ $id ] ) ? $profiles[ $id ] : null;
	}

	/**
	 * Find the first active profile matching a Gravity Form ID.
	 *
	 * @param int $form_id Gravity Form ID.
	 * @return array|null
	 */
	public static function get_profile_by_form_id( $form_id ) {
		$form_id  = absint( $form_id );
		$profiles = self::get_profiles();
		foreach ( $profiles as $profile ) {
			if ( absint( $profile['form_id'] ) === $form_id && ! empty( $profile['is_active'] ) ) {
				return $profile;
			}
		}
		return null;
	}

	/**
	 * Insert or update a profile.
	 *
	 * @param array $data Sanitized profile payload.
	 * @return int Saved profile ID.
	 */
	public static function save_profile( $data ) {
		$defaults = self::get_defaults();
		$profiles = self::get_profiles();
		$id       = isset( $data['id'] ) ? absint( $data['id'] ) : 0;

		if ( $id <= 0 || ! isset( $profiles[ $id ] ) ) {
			$next_id = absint( get_option( self::OPTION_NEXT_ID, 1 ) );
			if ( $next_id <= 0 ) {
				$next_id = 1;
			}
			while ( isset( $profiles[ $next_id ] ) ) {
				$next_id++;
			}
			$id = $next_id;
			update_option( self::OPTION_NEXT_ID, $id + 1, false );
		}

		$profile = array(
			'id'                    => $id,
			'title'                 => sanitize_text_field( isset( $data['title'] ) ? $data['title'] : '' ),
			'form_id'               => absint( isset( $data['form_id'] ) ? $data['form_id'] : 0 ),
			'is_active'             => ! empty( $data['is_active'] ) ? 1 : 0,
			'match_field_ids'       => self::sanitize_id_list( isset( $data['match_field_ids'] ) ? $data['match_field_ids'] : array() ),
			'editable_field_ids'    => self::sanitize_id_list( isset( $data['editable_field_ids'] ) ? $data['editable_field_ids'] : array() ),
			'notification_ids'      => self::sanitize_string_list( isset( $data['notification_ids'] ) ? $data['notification_ids'] : array() ),
			'pdf_id'                => sanitize_text_field( isset( $data['pdf_id'] ) ? $data['pdf_id'] : '' ),
			'duplicate_mode'        => ( isset( $data['duplicate_mode'] ) && 'select' === $data['duplicate_mode'] ) ? 'select' : 'latest',
			'show_preview_first'    => ! empty( $data['show_preview_first'] ) ? 1 : 0,
			'allow_direct_download' => ! empty( $data['allow_direct_download'] ) ? 1 : 0,
			'heading'               => sanitize_text_field( isset( $data['heading'] ) ? $data['heading'] : $defaults['heading'] ),
			'lookup_intro'          => sanitize_textarea_field( isset( $data['lookup_intro'] ) ? $data['lookup_intro'] : $defaults['lookup_intro'] ),
			'lookup_btn'            => sanitize_text_field( isset( $data['lookup_btn'] ) ? $data['lookup_btn'] : $defaults['lookup_btn'] ),
			'edit_btn'              => sanitize_text_field( isset( $data['edit_btn'] ) ? $data['edit_btn'] : $defaults['edit_btn'] ),
			'download_btn'          => sanitize_text_field( isset( $data['download_btn'] ) ? $data['download_btn'] : $defaults['download_btn'] ),
			'save_btn'              => sanitize_text_field( isset( $data['save_btn'] ) ? $data['save_btn'] : $defaults['save_btn'] ),
			'success_msg'           => sanitize_textarea_field( isset( $data['success_msg'] ) ? $data['success_msg'] : $defaults['success_msg'] ),
			'updated_at'            => current_time( 'mysql' ),
		);

		$profiles[ $id ] = $profile;
		update_option( self::OPTION_PROFILES, $profiles, false );

		return $id;
	}

	/**
	 * Delete a profile by ID.
	 *
	 * @param int $id Profile ID.
	 * @return bool
	 */
	public static function delete_profile( $id ) {
		$id       = absint( $id );
		$profiles = self::get_profiles();
		if ( ! isset( $profiles[ $id ] ) ) {
			return false;
		}
		unset( $profiles[ $id ] );
		update_option( self::OPTION_PROFILES, $profiles, false );
		return true;
	}

	/**
	 * Sanitize array of field IDs (keeps order, unique strings).
	 *
	 * @param mixed $items Raw input.
	 * @return array<int, string>
	 */
	private static function sanitize_id_list( $items ) {
		if ( ! is_array( $items ) ) {
			return array();
		}
		$clean = array();
		foreach ( $items as $item ) {
			$val = trim( sanitize_text_field( (string) $item ) );
			if ( '' !== $val && ! in_array( $val, $clean, true ) ) {
				$clean[] = $val;
			}
		}
		return $clean;
	}

	/**
	 * Sanitize array of notification IDs.
	 *
	 * @param mixed $items Raw input.
	 * @return array<int, string>
	 */
	private static function sanitize_string_list( $items ) {
		return self::sanitize_id_list( $items );
	}
}
