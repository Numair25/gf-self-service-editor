<?php
/**
 * Admin UI for GF Self-Service Entry Editor.
 *
 * Adds "Self-Service Edit" under the Gravity Forms menu so admins can create
 * unlimited per-form edit profiles, each with its own shortcode, match fields,
 * editable fields, notification triggers, and Gravity PDF download template.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GF_SSE_Admin {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'gform_addon_navigation', array( $this, 'register_gf_submenu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_gf_sse_save_profile', array( $this, 'handle_save_profile' ) );
		add_action( 'admin_post_gf_sse_delete_profile', array( $this, 'handle_delete_profile' ) );
		add_action( 'wp_ajax_gf_sse_get_form_meta', array( $this, 'ajax_get_form_meta' ) );
	}

	/**
	 * Required capability to manage profiles.
	 *
	 * @return string
	 */
	private function required_cap() {
		return current_user_can( 'gravityforms_edit_forms' ) ? 'gravityforms_edit_forms' : 'manage_options';
	}

	/**
	 * Register submenu item under Gravity Forms ("Forms").
	 *
	 * @param array $menu_items Existing GF addon menu items.
	 * @return array
	 */
	public function register_gf_submenu( $menu_items ) {
		$menu_items[] = array(
			'name'       => 'gf_sse_profiles',
			'label'      => __( 'Self-Service Edit', 'entrypass-self-service-entry-editor-for-gravity-forms' ),
			'callback'   => array( $this, 'render_page' ),
			'permission' => $this->required_cap(),
		);
		return $menu_items;
	}

	/**
	 * Enqueue admin CSS/JS only on our settings page.
	 *
	 * @param string $hook Current admin hook.
	 */
	public function enqueue_assets( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page slug check for asset enqueueing.
		if ( false === strpos( (string) $hook, 'gf_sse_profiles' ) && ( ! isset( $_GET['page'] ) || 'gf_sse_profiles' !== $_GET['page'] ) ) {
			return;
		}

		wp_enqueue_style( 'gf-sse-admin', GF_SSE_URL . 'assets/css/gf-sse-admin.css', array(), GF_SSE_VERSION );
		wp_enqueue_script( 'gf-sse-admin', GF_SSE_URL . 'assets/js/gf-sse-admin.js', array(), GF_SSE_VERSION, true );
		wp_localize_script(
			'gf-sse-admin',
			'gfSseAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'gf_sse_admin_nonce' ),
			)
		);
	}

	/**
	 * AJAX handler: return fields, notifications, and Gravity PDFs for a form ID.
	 */
	public function ajax_get_form_meta() {
		if ( ! current_user_can( $this->required_cap() ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}
		check_ajax_referer( 'gf_sse_admin_nonce', 'nonce' );

		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		if ( $form_id <= 0 ) {
			wp_send_json_error( array( 'message' => 'Invalid form ID' ), 400 );
		}

		wp_send_json_success( self::extract_form_meta( $form_id ) );
	}

	/**
	 * Extract fields, notifications, and Gravity PDFs for admin UI rendering.
	 *
	 * @param int $form_id Gravity Form ID.
	 * @return array
	 */
	public static function extract_form_meta( $form_id ) {
		$form = GFAPI::get_form( absint( $form_id ) );
		if ( ! $form || is_wp_error( $form ) ) {
			return array(
				'fields'        => array(),
				'notifications' => array(),
				'pdfs'          => array(),
			);
		}

		$skip_types = array( 'html', 'section', 'page', 'captcha' );
		$fields     = array();
		if ( ! empty( $form['fields'] ) && is_array( $form['fields'] ) ) {
			foreach ( $form['fields'] as $field ) {
				$type = is_object( $field ) ? $field->type : ( isset( $field['type'] ) ? $field['type'] : '' );
				if ( in_array( $type, $skip_types, true ) ) {
					continue;
				}
				$fid   = (string) ( is_object( $field ) ? $field->id : $field['id'] );
				$label = is_object( $field ) ? $field->label : ( isset( $field['label'] ) ? $field['label'] : '' );
				$fields[] = array(
					'id'    => $fid,
					'type'  => $type,
					'label' => '' !== $label ? $label : ( 'Field #' . $fid ),
				);
			}
		}

		$notifications = array();
		if ( ! empty( $form['notifications'] ) && is_array( $form['notifications'] ) ) {
			foreach ( $form['notifications'] as $nid => $notif ) {
				$is_active = isset( $notif['isActive'] ) ? (bool) $notif['isActive'] : true;
				$notifications[] = array(
					'id'        => (string) $nid,
					'name'      => isset( $notif['name'] ) ? $notif['name'] : (string) $nid,
					'event'     => isset( $notif['event'] ) ? $notif['event'] : 'form_submission',
					'is_active' => $is_active,
				);
			}
		}

		$pdfs = array();
		if ( class_exists( 'GPDFAPI' ) && method_exists( 'GPDFAPI', 'get_form_pdfs' ) ) {
			$gpdfs = GPDFAPI::get_form_pdfs( $form_id );
			if ( is_array( $gpdfs ) ) {
				foreach ( $gpdfs as $pid => $pdf ) {
					$pdfs[] = array(
						'id'     => (string) $pid,
						'name'   => isset( $pdf['name'] ) ? $pdf['name'] : (string) $pid,
						'active' => ! empty( $pdf['active'] ),
					);
				}
			}
		} elseif ( ! empty( $form['gfpdf_form_settings'] ) && is_array( $form['gfpdf_form_settings'] ) ) {
			foreach ( $form['gfpdf_form_settings'] as $pid => $pdf ) {
				$pdfs[] = array(
					'id'     => (string) $pid,
					'name'   => isset( $pdf['name'] ) ? $pdf['name'] : (string) $pid,
					'active' => ! empty( $pdf['active'] ),
				);
			}
		}

		return array(
			'fields'        => $fields,
			'notifications' => $notifications,
			'pdfs'          => $pdfs,
		);
	}

	/**
	 * Handle saving a profile from the admin form.
	 */
	public function handle_save_profile() {
		if ( ! current_user_can( $this->required_cap() ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
		}
		check_admin_referer( 'gf_sse_save_profile_action', 'gf_sse_nonce' );

		$raw = wp_unslash( $_POST );
		$id  = GF_SSE_Storage::save_profile( $raw );

		$redirect = add_query_arg(
			array(
				'page'    => 'gf_sse_profiles',
				'action'  => 'edit',
				'id'      => $id,
				'updated' => '1',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Handle deleting a profile.
	 */
	public function handle_delete_profile() {
		if ( ! current_user_can( $this->required_cap() ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
		}
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'gf_sse_delete_profile_' . $id );

		if ( $id > 0 ) {
			GF_SSE_Storage::delete_profile( $id );
		}

		$redirect = add_query_arg(
			array(
				'page'    => 'gf_sse_profiles',
				'deleted' => '1',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Render the list or add/edit admin screen.
	 */
	public function render_page() {
		if ( ! current_user_can( $this->required_cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin view routing.
		$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : 'list';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin view routing.
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		echo '<div class="wrap gf-sse-admin-wrap">';
		if ( 'edit' === $action || 'add' === $action ) {
			$this->render_edit_view( $id );
		} else {
			$this->render_list_view();
		}
		echo '</div>';
	}

	/**
	 * Render all configured form profiles with their shortcodes.
	 */
	private function render_list_view() {
		$profiles = GF_SSE_Storage::get_profiles();
		$forms    = GFAPI::get_forms( true );
		$form_map = array();
		foreach ( $forms as $f ) {
			$form_map[ absint( $f['id'] ) ] = $f['title'];
		}
		?>
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Self-Service Entry Edit Profiles', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></h1>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=gf_sse_profiles&action=add' ) ); ?>" class="page-title-action">
			<?php esc_html_e( 'Add New Form Profile', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?>
		</a>
		<hr class="wp-header-end">

		<?php if ( ! empty( $_GET['deleted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin notice flag after redirect. ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Profile deleted.', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></p></div>
		<?php endif; ?>

		<p class="description">
			<?php esc_html_e( 'Create a profile for any Gravity Form, choose which fields verify the user, choose which fields are editable, and paste its unique shortcode onto any page.', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?>
		</p>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th style="width:60px;"><?php esc_html_e( 'ID', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
					<th><?php esc_html_e( 'Profile Title', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
					<th><?php esc_html_e( 'Target Form', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
					<th><?php esc_html_e( 'Shortcode', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
					<th><?php esc_html_e( 'Match / Editable', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
					<th><?php esc_html_e( 'Status', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
					<th style="width:150px;"><?php esc_html_e( 'Actions', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $profiles ) ) : ?>
					<tr>
						<td colspan="7"><?php esc_html_e( 'No profiles configured yet. Click "Add New Form Profile" to create one.', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></td>
					</tr>
				<?php else : ?>
					<?php foreach ( $profiles as $p ) : ?>
						<?php
						$pid        = absint( $p['id'] );
						$fid        = absint( $p['form_id'] );
						$form_title = isset( $form_map[ $fid ] ) ? $form_map[ $fid ] : ( 'Form #' . $fid );
						$shortcode  = '[gf_entry_self_edit id="' . $pid . '"]';
						$edit_url   = admin_url( 'admin.php?page=gf_sse_profiles&action=edit&id=' . $pid );
						$del_url    = wp_nonce_url( admin_url( 'admin-post.php?action=gf_sse_delete_profile&id=' . $pid ), 'gf_sse_delete_profile_' . $pid );
						?>
						<tr>
							<td><?php echo esc_html( $pid ); ?></td>
							<td><strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $p['title'] ? $p['title'] : ( 'Profile #' . $pid ) ); ?></a></strong></td>
							<td><?php echo esc_html( '#' . $fid . ' — ' . $form_title ); ?></td>
							<td>
								<code class="gf-sse-shortcode-pill"><?php echo esc_html( $shortcode ); ?></code>
								<button type="button" class="button button-small gf-sse-copy-btn" data-copy="<?php echo esc_attr( $shortcode ); ?>"><?php esc_html_e( 'Copy', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></button>
							</td>
							<td>
								<?php
								printf(
									/* translators: 1: match count, 2: editable count */
									esc_html__( '%1$d match / %2$d editable', 'entrypass-self-service-entry-editor-for-gravity-forms' ),
									count( $p['match_field_ids'] ),
									count( $p['editable_field_ids'] )
								);
								?>
							</td>
							<td><?php echo ! empty( $p['is_active'] ) ? '<span class="gf-sse-badge gf-sse-badge-on">Active</span>' : '<span class="gf-sse-badge gf-sse-badge-off">Inactive</span>'; ?></td>
							<td>
								<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small"><?php esc_html_e( 'Edit', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></a>
								<a href="<?php echo esc_url( $del_url ); ?>" class="button button-small gf-sse-delete-link" onclick="return confirm('Delete this profile?');"><?php esc_html_e( 'Delete', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render add/edit profile screen.
	 *
	 * @param int $id Profile ID (0 for new).
	 */
	private function render_edit_view( $id ) {
		$profile = $id > 0 ? GF_SSE_Storage::get_profile( $id ) : null;
		if ( ! $profile ) {
			$profile = GF_SSE_Storage::get_defaults();
		}

		$forms     = GFAPI::get_forms( true );
		$form_meta = $profile['form_id'] > 0 ? self::extract_form_meta( $profile['form_id'] ) : array( 'fields' => array(), 'notifications' => array(), 'pdfs' => array() );
		?>
		<h1>
			<?php echo $profile['id'] > 0 ? esc_html__( 'Edit Form Profile', 'entrypass-self-service-entry-editor-for-gravity-forms' ) : esc_html__( 'Add New Form Profile', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=gf_sse_profiles' ) ); ?>" class="page-title-action"><?php esc_html_e( '← Back to Profiles', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></a>
		</h1>

		<?php if ( ! empty( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin notice flag after redirect. ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Profile saved.', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></p></div>
		<?php endif; ?>

		<?php if ( $profile['id'] > 0 ) : ?>
			<?php $shortcode = '[gf_entry_self_edit id="' . absint( $profile['id'] ) . '"]'; ?>
			<div class="gf-sse-shortcode-banner">
				<strong><?php esc_html_e( 'Shortcode for this form:', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></strong>
				<code><?php echo esc_html( $shortcode ); ?></code>
				<button type="button" class="button button-small gf-sse-copy-btn" data-copy="<?php echo esc_attr( $shortcode ); ?>"><?php esc_html_e( 'Copy Shortcode', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></button>
			</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="gf-sse-profile-form">
			<input type="hidden" name="action" value="gf_sse_save_profile">
			<input type="hidden" name="id" value="<?php echo esc_attr( $profile['id'] ); ?>">
			<?php wp_nonce_field( 'gf_sse_save_profile_action', 'gf_sse_nonce' ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th><label for="gf_sse_title"><?php esc_html_e( 'Profile Title', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></th>
					<td><input type="text" id="gf_sse_title" name="title" class="regular-text" value="<?php echo esc_attr( $profile['title'] ); ?>" placeholder="e.g. Event Registration Edit" required></td>
				</tr>
				<tr>
					<th><label for="gf_sse_is_active"><?php esc_html_e( 'Active', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></th>
					<td><label><input type="checkbox" id="gf_sse_is_active" name="is_active" value="1" <?php checked( ! empty( $profile['is_active'] ) ); ?>> <?php esc_html_e( 'Enable this shortcode on the frontend', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></td>
				</tr>
				<tr>
					<th><label for="gf_sse_form_id"><?php esc_html_e( 'Target Gravity Form', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></th>
					<td>
						<select id="gf_sse_form_id" name="form_id" required>
							<option value=""><?php esc_html_e( '— Select a Gravity Form —', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></option>
							<?php foreach ( $forms as $f ) : ?>
								<option value="<?php echo esc_attr( $f['id'] ); ?>" <?php selected( absint( $profile['form_id'] ), absint( $f['id'] ) ); ?>>
									<?php echo esc_html( '#' . $f['id'] . ' — ' . $f['title'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Verification / Match Fields', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
					<td>
						<div class="gf-sse-field-toolbar">
							<p class="description"><?php esc_html_e( 'Users must enter matching values for ALL checked fields to unlock their entry (e.g. Email + Phone or Reference ID).', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></p>
							<div class="gf-sse-toolbar-btns">
								<button type="button" class="button button-small" id="gf-sse-select-all-match"><?php esc_html_e( 'Select All', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></button>
								<button type="button" class="button button-small" id="gf-sse-clear-all-match"><?php esc_html_e( 'Clear All', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></button>
							</div>
						</div>
						<div id="gf-sse-match-fields" class="gf-sse-checkbox-grid" data-selected="<?php echo esc_attr( wp_json_encode( $profile['match_field_ids'] ) ); ?>">
							<?php self::render_field_checkboxes( $form_meta['fields'], 'match_field_ids[]', $profile['match_field_ids'] ); ?>
						</div>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Editable Fields', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
					<td>
						<div class="gf-sse-field-toolbar">
							<p class="description">
								<?php esc_html_e( 'Only checked fields can be edited by the user. Unchecked fields (such as Unique ID or Reference Number) remain locked.', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?>
							</p>
							<div class="gf-sse-toolbar-btns">
								<button type="button" class="button button-small" id="gf-sse-select-all-editable"><?php esc_html_e( 'Select All', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></button>
								<button type="button" class="button button-small" id="gf-sse-clear-all-editable"><?php esc_html_e( 'Clear All', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></button>
							</div>
						</div>
						<div id="gf-sse-editable-fields" class="gf-sse-checkbox-grid" data-selected="<?php echo esc_attr( wp_json_encode( $profile['editable_field_ids'] ) ); ?>">
							<?php self::render_field_checkboxes( $form_meta['fields'], 'editable_field_ids[]', $profile['editable_field_ids'] ); ?>
						</div>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Duplicate Match Handling', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
					<td>
						<select name="duplicate_mode">
							<option value="latest" <?php selected( $profile['duplicate_mode'], 'latest' ); ?>><?php esc_html_e( 'Load the most recent matching entry automatically', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></option>
							<option value="select" <?php selected( $profile['duplicate_mode'], 'select' ); ?>><?php esc_html_e( 'Let the user pick if multiple entries match', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Notifications on Update', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
					<td>
						<p class="description"><?php esc_html_e( 'Selected notifications will be sent with the updated entry (and any linked Gravity PDF attachment) upon resubmit.', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></p>
						<div id="gf-sse-notifications" class="gf-sse-checkbox-grid" data-selected="<?php echo esc_attr( wp_json_encode( $profile['notification_ids'] ) ); ?>">
							<?php self::render_notification_checkboxes( $form_meta['notifications'], $profile['notification_ids'] ); ?>
						</div>
					</td>
				</tr>
				<tr>
					<th><label for="gf_sse_pdf_id"><?php esc_html_e( 'Gravity PDF for Direct Download', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></th>
					<td>
						<select id="gf_sse_pdf_id" name="pdf_id" data-selected="<?php echo esc_attr( $profile['pdf_id'] ); ?>">
							<option value=""><?php esc_html_e( '— None —', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></option>
							<?php foreach ( $form_meta['pdfs'] as $pdf ) : ?>
								<option value="<?php echo esc_attr( $pdf['id'] ); ?>" <?php selected( $profile['pdf_id'], $pdf['id'] ); ?>>
									<?php echo esc_html( $pdf['name'] . ( $pdf['active'] ? '' : ' (Inactive)' ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Preview & Direct Download', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></th>
					<td>
						<fieldset class="gf-sse-options-stack">
							<label>
								<input type="checkbox" name="show_preview_first" value="1" <?php checked( ! empty( $profile['show_preview_first'] ) ); ?>>
								<strong><?php esc_html_e( 'Show already-entered data preview first', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></strong>
								<span class="description"><?php esc_html_e( 'After verification, display a read-only summary of the user\'s saved details before they click to edit.', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></span>
							</label>
							<label>
								<input type="checkbox" name="allow_direct_download" value="1" <?php checked( ! empty( $profile['allow_direct_download'] ) ); ?>>
								<strong><?php esc_html_e( 'Allow direct Gravity PDF download (without editing)', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></strong>
								<span class="description"><?php esc_html_e( 'Show a Download PDF button on the preview screen for users who only want to download their PDF without making changes.', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></span>
							</label>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th><label for="gf_sse_heading"><?php esc_html_e( 'Frontend Heading', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></th>
					<td><input type="text" id="gf_sse_heading" name="heading" class="regular-text" value="<?php echo esc_attr( $profile['heading'] ); ?>"></td>
				</tr>
				<tr>
					<th><label for="gf_sse_lookup_intro"><?php esc_html_e( 'Lookup Instructions', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></th>
					<td><textarea id="gf_sse_lookup_intro" name="lookup_intro" rows="2" class="large-text"><?php echo esc_textarea( $profile['lookup_intro'] ); ?></textarea></td>
				</tr>
				<tr>
					<th><label for="gf_sse_lookup_btn"><?php esc_html_e( 'Lookup Button Text', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></th>
					<td><input type="text" id="gf_sse_lookup_btn" name="lookup_btn" class="regular-text" value="<?php echo esc_attr( $profile['lookup_btn'] ); ?>"></td>
				</tr>
				<tr>
					<th><label for="gf_sse_edit_btn"><?php esc_html_e( 'Edit Details Button Text', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></th>
					<td><input type="text" id="gf_sse_edit_btn" name="edit_btn" class="regular-text" value="<?php echo esc_attr( $profile['edit_btn'] ); ?>"></td>
				</tr>
				<tr>
					<th><label for="gf_sse_download_btn"><?php esc_html_e( 'Direct Download Button Text', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></th>
					<td><input type="text" id="gf_sse_download_btn" name="download_btn" class="regular-text" value="<?php echo esc_attr( $profile['download_btn'] ); ?>"></td>
				</tr>
				<tr>
					<th><label for="gf_sse_save_btn"><?php esc_html_e( 'Save Button Text', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></th>
					<td><input type="text" id="gf_sse_save_btn" name="save_btn" class="regular-text" value="<?php echo esc_attr( $profile['save_btn'] ); ?>"></td>
				</tr>
				<tr>
					<th><label for="gf_sse_success_msg"><?php esc_html_e( 'Success Confirmation Message', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></label></th>
					<td><textarea id="gf_sse_success_msg" name="success_msg" rows="3" class="large-text"><?php echo esc_textarea( $profile['success_msg'] ); ?></textarea></td>
				</tr>
			</table>

			<?php submit_button( __( 'Save Form Profile', 'entrypass-self-service-entry-editor-for-gravity-forms' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Render field checkboxes.
	 */
	private static function render_field_checkboxes( $fields, $name, $selected ) {
		if ( empty( $fields ) ) {
			echo '<em>' . esc_html__( 'Select a Gravity Form above to load fields.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) . '</em>';
			return;
		}
		foreach ( $fields as $f ) {
			$checked = in_array( (string) $f['id'], $selected, true );
			echo '<label class="gf-sse-check-item">';
			echo '<input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $f['id'] ) . '" ' . checked( $checked, true, false ) . '> ';
			echo '<span><strong>#' . esc_html( $f['id'] ) . '</strong> ' . esc_html( $f['label'] ) . ' <small>(' . esc_html( $f['type'] ) . ')</small></span>';
			echo '</label>';
		}
	}

	/**
	 * Render notification checkboxes.
	 */
	private static function render_notification_checkboxes( $notifications, $selected ) {
		if ( empty( $notifications ) ) {
			echo '<em>' . esc_html__( 'No notifications found for this form.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) . '</em>';
			return;
		}
		foreach ( $notifications as $n ) {
			$checked = in_array( (string) $n['id'], $selected, true );
			$status  = $n['is_active'] ? '' : ' [Inactive — will still trigger when selected here]';
			echo '<label class="gf-sse-check-item">';
			echo '<input type="checkbox" name="notification_ids[]" value="' . esc_attr( $n['id'] ) . '" ' . checked( $checked, true, false ) . '> ';
			echo '<span>' . esc_html( $n['name'] ) . ' <small>(' . esc_html( $n['event'] . $status ) . ')</small></span>';
			echo '</label>';
		}
	}
}
