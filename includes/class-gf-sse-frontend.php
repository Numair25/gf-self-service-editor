<?php
/**
 * Frontend shortcode, verification lookup, entry editor, notification trigger,
 * and signed Gravity PDF download handler.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GF_SSE_Frontend {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'gf_entry_self_edit', array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_ajax_gf_sse_download_pdf', array( $this, 'handle_pdf_download' ) );
		add_action( 'wp_ajax_nopriv_gf_sse_download_pdf', array( $this, 'handle_pdf_download' ) );
	}

	/**
	 * Register frontend CSS/JS (enqueued only when shortcode renders).
	 */
	public function register_assets() {
		wp_register_style( 'gf-sse-frontend', GF_SSE_URL . 'assets/css/gf-sse-frontend.css', array(), GF_SSE_VERSION );
		wp_register_script( 'gf-sse-frontend', GF_SSE_URL . 'assets/js/gf-sse-frontend.js', array(), GF_SSE_VERSION, true );
	}

	/**
	 * Render [gf_entry_self_edit id="1"] or [gf_entry_self_edit form_id="12"].
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'      => 0,
				'form_id' => 0,
			),
			$atts,
			'gf_entry_self_edit'
		);

		$profile = null;
		if ( absint( $atts['id'] ) > 0 ) {
			$profile = GF_SSE_Storage::get_profile( absint( $atts['id'] ) );
		} elseif ( absint( $atts['form_id'] ) > 0 ) {
			$profile = GF_SSE_Storage::get_profile_by_form_id( absint( $atts['form_id'] ) );
		}

		if ( ! $profile || empty( $profile['is_active'] ) ) {
			return '<div class="gf-sse-wrap"><div class="gf-sse-alert gf-sse-alert-error">' . esc_html__( 'This self-service edit form is not configured or currently inactive.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) . '</div></div>';
		}

		$form = GFAPI::get_form( absint( $profile['form_id'] ) );
		if ( ! $form || is_wp_error( $form ) ) {
			return '<div class="gf-sse-wrap"><div class="gf-sse-alert gf-sse-alert-error">' . esc_html__( 'Target Gravity Form could not be loaded.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) . '</div></div>';
		}

		wp_enqueue_style( 'gf-sse-frontend' );
		wp_enqueue_script( 'gf-sse-frontend' );

		ob_start();
		echo '<div class="gf-sse-wrap" data-profile-id="' . esc_attr( $profile['id'] ) . '">';
		echo '<div class="gf-sse-header">';
		if ( ! empty( $profile['heading'] ) ) {
			echo '<h2 class="gf-sse-heading">' . esc_html( $profile['heading'] ) . '</h2>';
		}
		echo '</div>';

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Step routing only; every state-changing handler verifies its own nonce.
		$step = isset( $_POST['gf_sse_step'] ) ? sanitize_key( $_POST['gf_sse_step'] ) : 'lookup';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Profile ID check for multi-shortcode pages before nonce verification.
		if ( ! empty( $_POST['gf_sse_profile_id'] ) && absint( $_POST['gf_sse_profile_id'] ) !== absint( $profile['id'] ) ) {
			$step = 'lookup';
		}

		if ( 'save' === $step ) {
			$this->process_save_step( $profile, $form );
		} elseif ( 'enter_edit' === $step ) {
			$this->process_enter_edit_step( $profile, $form );
		} elseif ( 'select_entry' === $step ) {
			$this->process_select_entry_step( $profile, $form );
		} elseif ( 'lookup' === $step && isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && ! empty( $_POST['gf_sse_lookup_submitted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified inside process_lookup_step().
			$this->process_lookup_step( $profile, $form );
		} else {
			$this->render_lookup_form( $profile, $form );
		}

		echo '</div>';
		return ob_get_clean();
	}

	/**
	 * Render Step 1: Verification Lookup Form.
	 */
	private function render_lookup_form( $profile, $form, $error = '' ) {
		$this->render_step_bar( $profile, 1 );
		if ( '' !== $error ) {
			echo '<div class="gf-sse-alert gf-sse-alert-error">' . esc_html( $error ) . '</div>';
		}
		if ( ! empty( $profile['lookup_intro'] ) ) {
			echo '<p class="gf-sse-intro">' . esc_html( $profile['lookup_intro'] ) . '</p>';
		}

		$fields_by_id = self::index_fields( $form );
		?>
		<form method="post" class="gf-sse-form gf-sse-lookup-form">
			<input type="hidden" name="gf_sse_step" value="lookup">
			<input type="hidden" name="gf_sse_profile_id" value="<?php echo esc_attr( $profile['id'] ); ?>">
			<input type="hidden" name="gf_sse_lookup_submitted" value="1">
			<?php wp_nonce_field( 'gf_sse_lookup_' . $profile['id'], 'gf_sse_nonce' ); ?>

			<div class="gf-sse-fields-grid">
				<?php foreach ( $profile['match_field_ids'] as $fid ) : ?>
					<?php
					if ( ! isset( $fields_by_id[ $fid ] ) ) {
						continue;
					}
					$field      = $fields_by_id[ $fid ];
					$input_type = $this->html_input_type_for_field( $field->type );
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Repopulates lookup input after validation error inside process_lookup_step().
					$posted_val = isset( $_POST['gf_sse_match'][ $fid ] ) ? sanitize_text_field( wp_unslash( $_POST['gf_sse_match'][ $fid ] ) ) : '';
					?>
					<div class="gf-sse-field">
						<label class="gf-sse-label" for="gf_sse_match_<?php echo esc_attr( $fid ); ?>">
							<?php echo esc_html( $field->label ); ?> <span class="gf-sse-req">*</span>
						</label>
						<input
							type="<?php echo esc_attr( $input_type ); ?>"
							id="gf_sse_match_<?php echo esc_attr( $fid ); ?>"
							name="gf_sse_match[<?php echo esc_attr( $fid ); ?>]"
							value="<?php echo esc_attr( $posted_val ); ?>"
							class="gf-sse-input"
							required
						>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="gf-sse-actions">
				<button type="submit" class="gf-sse-btn gf-sse-btn-primary">
					<?php echo esc_html( $profile['lookup_btn'] ? $profile['lookup_btn'] : __( 'Find My Entry', 'entrypass-self-service-entry-editor-for-gravity-forms' ) ); ?>
				</button>
			</div>
		</form>
		<?php
	}

	/**
	 * Process Step 1 lookup POST.
	 */
	private function process_lookup_step( $profile, $form ) {
		if ( ! isset( $_POST['gf_sse_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gf_sse_nonce'] ) ), 'gf_sse_lookup_' . $profile['id'] ) ) {
			$this->render_lookup_form( $profile, $form, __( 'Security check failed. Please refresh and try again.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}

		if ( $this->is_rate_limited() ) {
			$this->render_lookup_form( $profile, $form, __( 'Too many lookup attempts. Please wait a few minutes and try again.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}

		$raw_match = isset( $_POST['gf_sse_match'] ) && is_array( $_POST['gf_sse_match'] ) ? map_deep( wp_unslash( $_POST['gf_sse_match'] ), 'sanitize_text_field' ) : array();
		if ( empty( $profile['match_field_ids'] ) ) {
			$this->render_lookup_form( $profile, $form, __( 'No verification fields are configured for this form.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}

		$fields_by_id = self::index_fields( $form );
		$provided     = array();
		foreach ( $profile['match_field_ids'] as $fid ) {
			$val = isset( $raw_match[ $fid ] ) ? trim( sanitize_text_field( (string) $raw_match[ $fid ] ) ) : '';
			if ( '' === $val ) {
				$this->render_lookup_form( $profile, $form, __( 'Please fill in all verification fields.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
				return;
			}
			$provided[ $fid ] = $val;
		}

		$matches = $this->find_matching_entries( $form, $fields_by_id, $provided );
		if ( empty( $matches ) ) {
			$this->record_failed_attempt();
			$this->render_lookup_form( $profile, $form, __( 'No matching entry was found. Please verify your entered details and try again.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}

		if ( count( $matches ) > 1 && 'select' === $profile['duplicate_mode'] ) {
			$this->render_duplicate_selector( $profile, $form, $matches );
			return;
		}

		$entry = $matches[0];
		$token = $this->issue_edit_token( $profile['id'], $form['id'], $entry['id'] );
		if ( ! empty( $profile['show_preview_first'] ) ) {
			$this->render_preview_step( $profile, $form, $entry, $token );
		} else {
			$this->render_edit_form( $profile, $form, $entry, $token );
		}
	}

	/**
	 * Render selector if multiple active entries match and duplicate_mode = 'select'.
	 */
	private function render_duplicate_selector( $profile, $form, $matches ) {
		$tokens = array();
		foreach ( $matches as $entry ) {
			$tokens[ $entry['id'] ] = $this->issue_edit_token( $profile['id'], $form['id'], $entry['id'] );
		}
		?>
		<p class="gf-sse-intro"><?php esc_html_e( 'Multiple entries matched your details. Please select the one you want to view or edit:', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></p>
		<form method="post" class="gf-sse-form">
			<input type="hidden" name="gf_sse_step" value="select_entry">
			<input type="hidden" name="gf_sse_profile_id" value="<?php echo esc_attr( $profile['id'] ); ?>">
			<?php wp_nonce_field( 'gf_sse_select_' . $profile['id'], 'gf_sse_nonce' ); ?>
			<div class="gf-sse-dup-list">
				<?php foreach ( $matches as $idx => $entry ) : ?>
					<?php
					$reg_no = '';
					foreach ( $form['fields'] as $f ) {
						if ( 'uid' === $f->type && ! empty( $entry[ (string) $f->id ] ) ) {
							$reg_no = $entry[ (string) $f->id ];
							break;
						}
					}
					$label = sprintf(
						'Entry #%s %s (Submitted: %s)',
						$entry['id'],
						$reg_no ? '— ' . $reg_no : '',
						$entry['date_created']
					);
					?>
					<label class="gf-sse-dup-item">
						<input type="radio" name="gf_sse_token" value="<?php echo esc_attr( $tokens[ $entry['id'] ] ); ?>" <?php checked( 0 === $idx ); ?>>
						<span><?php echo esc_html( $label ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<div class="gf-sse-actions">
				<button type="submit" class="gf-sse-btn gf-sse-btn-primary"><?php esc_html_e( 'Continue to Edit', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?></button>
			</div>
		</form>
		<?php
	}

	/**
	 * Process duplicate selection POST.
	 */
	private function process_select_entry_step( $profile, $form ) {
		if ( ! isset( $_POST['gf_sse_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gf_sse_nonce'] ) ), 'gf_sse_select_' . $profile['id'] ) ) {
			$this->render_lookup_form( $profile, $form, __( 'Session expired. Please look up your entry again.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}
		$token = isset( $_POST['gf_sse_token'] ) ? sanitize_text_field( wp_unslash( $_POST['gf_sse_token'] ) ) : '';
		$claim = $this->verify_edit_token( $token, $profile['id'], $form['id'] );
		if ( ! $claim ) {
			$this->render_lookup_form( $profile, $form, __( 'Session expired. Please look up your entry again.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}
		$entry = GFAPI::get_entry( $claim['entry_id'] );
		if ( ! $entry || is_wp_error( $entry ) ) {
			$this->render_lookup_form( $profile, $form, __( 'Entry could not be loaded.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}
		if ( ! empty( $profile['show_preview_first'] ) ) {
			$this->render_preview_step( $profile, $form, $entry, $token );
		} else {
			$this->render_edit_form( $profile, $form, $entry, $token );
		}
	}

	/**
	 * Process transition from Step 2 (Preview) to Step 3 (Edit Form).
	 */
	private function process_enter_edit_step( $profile, $form ) {
		if ( ! isset( $_POST['gf_sse_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gf_sse_nonce'] ) ), 'gf_sse_enter_edit_' . $profile['id'] ) ) {
			$this->render_lookup_form( $profile, $form, __( 'Session expired. Please look up your entry again.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}
		$token = isset( $_POST['gf_sse_token'] ) ? sanitize_text_field( wp_unslash( $_POST['gf_sse_token'] ) ) : '';
		$claim = $this->verify_edit_token( $token, $profile['id'], $form['id'] );
		if ( ! $claim ) {
			$this->render_lookup_form( $profile, $form, __( 'Session expired. Please look up your entry again.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}
		$entry = GFAPI::get_entry( $claim['entry_id'] );
		if ( ! $entry || is_wp_error( $entry ) ) {
			$this->render_lookup_form( $profile, $form, __( 'Entry could not be loaded.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}
		$this->render_edit_form( $profile, $form, $entry, $token );
	}

	/**
	 * Render step indicator bar.
	 *
	 * @param array $profile     Profile settings.
	 * @param int   $active_step 1 = Verify, 2 = Review/Edit, 3 = Done/Edit.
	 */
	private function render_step_bar( $profile, $active_step ) {
		$has_preview = ! empty( $profile['show_preview_first'] );
		$steps       = $has_preview
			? array(
				1 => __( '1. Verify Identity', 'entrypass-self-service-entry-editor-for-gravity-forms' ),
				2 => __( '2. Review & Download', 'entrypass-self-service-entry-editor-for-gravity-forms' ),
				3 => __( '3. Edit & Resubmit', 'entrypass-self-service-entry-editor-for-gravity-forms' ),
			)
			: array(
				1 => __( '1. Verify Identity', 'entrypass-self-service-entry-editor-for-gravity-forms' ),
				2 => __( '2. Edit & Resubmit', 'entrypass-self-service-entry-editor-for-gravity-forms' ),
			);
		echo '<div class="gf-sse-steps">';
		foreach ( $steps as $num => $label ) {
			$cls = 'gf-sse-step';
			if ( $num < $active_step ) {
				$cls .= ' is-done';
			} elseif ( $num === $active_step ) {
				$cls .= ' is-active';
			}
			echo '<span class="' . esc_attr( $cls ) . '">' . esc_html( $label ) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * Render Step 2: Read-only summary of already-entered details + direct Gravity PDF download + Edit button.
	 */
	private function render_preview_step( $profile, $form, $entry, $token ) {
		$this->render_step_bar( $profile, 2 );

		$pdf_url = '';
		if ( ! empty( $profile['allow_direct_download'] ) && ! empty( $profile['pdf_id'] ) ) {
			$pdf_token = $this->issue_pdf_token( $profile['id'], $form['id'], $entry['id'], $profile['pdf_id'] );
			$pdf_url   = add_query_arg(
				array(
					'action' => 'gf_sse_download_pdf',
					'token'  => $pdf_token,
				),
				admin_url( 'admin-ajax.php' )
			);
		}

		$locked_summary = array( 'Entry #' . $entry['id'] );
		foreach ( $form['fields'] as $f ) {
			if ( 'uid' === $f->type && ! empty( $entry[ (string) $f->id ] ) ) {
				$locked_summary[] = $f->label . ': ' . $entry[ (string) $f->id ];
			}
		}
		echo '<div class="gf-sse-entry-badge">' . esc_html( implode( '  |  ', $locked_summary ) ) . '</div>';
		$preview_intro = '' !== $pdf_url
			? __( 'Here are your currently submitted details. You can download your PDF below or click to edit your details.', 'entrypass-self-service-entry-editor-for-gravity-forms' )
			: __( 'Here are your currently submitted details. Review your information below or click to edit your details.', 'entrypass-self-service-entry-editor-for-gravity-forms' );
		echo '<p class="gf-sse-intro">' . esc_html( $preview_intro ) . '</p>';

		echo '<div class="gf-sse-summary-grid">';
		foreach ( $form['fields'] as $field ) {
			if ( in_array( $field->type, array( 'html', 'section', 'page', 'captcha' ), true ) ) {
				continue;
			}
			if ( self::is_field_hidden_by_cl( $field, $entry ) ) {
				continue;
			}

			$fid   = (string) $field->id;
			$value = '';
			if ( 'chainedselect' === $field->type && ! empty( $field->inputs ) ) {
				$parts = array();
				foreach ( $field->inputs as $inp ) {
					$v = trim( (string) rgar( $entry, (string) $inp['id'] ) );
					if ( '' !== $v ) {
						$parts[] = $v;
					}
				}
				$value = implode( ' — ', $parts );
			} else {
				$value = trim( (string) rgar( $entry, $fid ) );
			}

			if ( '' === $value ) {
				$value = '—';
			}

			echo '<div class="gf-sse-summary-item">';
			echo '<span class="gf-sse-summary-label">' . esc_html( $field->label ) . '</span>';
			echo '<span class="gf-sse-summary-value">' . esc_html( $value ) . '</span>';
			echo '</div>';
		}
		echo '</div>';

		$edit_btn_text     = ! empty( $profile['edit_btn'] ) ? $profile['edit_btn'] : __( 'Edit Details', 'entrypass-self-service-entry-editor-for-gravity-forms' );
		$download_btn_text = ! empty( $profile['download_btn'] ) ? $profile['download_btn'] : __( 'Download PDF', 'entrypass-self-service-entry-editor-for-gravity-forms' );
		?>
		<div class="gf-sse-actions gf-sse-actions-row">
			<?php if ( '' !== $pdf_url ) : ?>
				<a href="<?php echo esc_url( $pdf_url ); ?>" class="gf-sse-btn gf-sse-btn-secondary" target="_blank" rel="noopener">
					<?php echo esc_html( $download_btn_text ); ?>
				</a>
			<?php endif; ?>

			<form method="post" class="gf-sse-inline-form">
				<input type="hidden" name="gf_sse_step" value="enter_edit">
				<input type="hidden" name="gf_sse_profile_id" value="<?php echo esc_attr( $profile['id'] ); ?>">
				<input type="hidden" name="gf_sse_token" value="<?php echo esc_attr( $token ); ?>">
				<?php wp_nonce_field( 'gf_sse_enter_edit_' . $profile['id'], 'gf_sse_nonce' ); ?>
				<button type="submit" class="gf-sse-btn gf-sse-btn-primary">
					<?php echo esc_html( $edit_btn_text ); ?>
				</button>
			</form>

			<a href="<?php echo esc_url( get_permalink() ); ?>" class="gf-sse-btn gf-sse-btn-ghost">
				<?php esc_html_e( 'Search Another', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * Render Step 2: Editable Entry Form.
	 */
	private function render_edit_form( $profile, $form, $entry, $token, $errors = array(), $posted_values = null ) {
		$this->render_step_bar( $profile, ! empty( $profile['show_preview_first'] ) ? 3 : 2 );
		if ( ! empty( $errors ) ) {
			echo '<div class="gf-sse-alert gf-sse-alert-error"><ul>';
			foreach ( $errors as $err ) {
				echo '<li>' . esc_html( $err ) . '</li>';
			}
			echo '</ul></div>';
		}

		// Show locked summary (Entry ID + any uid field).
		$locked_summary = array( 'Entry #' . $entry['id'] );
		foreach ( $form['fields'] as $f ) {
			if ( 'uid' === $f->type && ! empty( $entry[ (string) $f->id ] ) ) {
				$locked_summary[] = $f->label . ': ' . $entry[ (string) $f->id ];
			}
		}
		echo '<div class="gf-sse-entry-badge">' . esc_html( implode( '  |  ', $locked_summary ) ) . '</div>';
		?>
		<form method="post" class="gf-sse-form gf-sse-edit-form" id="gf-sse-edit-form-<?php echo esc_attr( $profile['id'] ); ?>">
			<input type="hidden" name="gf_sse_step" value="save">
			<input type="hidden" name="gf_sse_profile_id" value="<?php echo esc_attr( $profile['id'] ); ?>">
			<input type="hidden" name="gf_sse_token" value="<?php echo esc_attr( $token ); ?>">
			<?php wp_nonce_field( 'gf_sse_save_' . $profile['id'], 'gf_sse_nonce' ); ?>

			<div class="gf-sse-fields-grid">
				<?php
				foreach ( $form['fields'] as $field ) {
					$fid = (string) $field->id;
					if ( ! in_array( $fid, $profile['editable_field_ids'], true ) ) {
						continue;
					}
					$this->render_editable_field( $field, $entry, $posted_values );
				}
				?>
			</div>

			<div class="gf-sse-actions">
				<button type="submit" class="gf-sse-btn gf-sse-btn-primary">
					<?php echo esc_html( $profile['save_btn'] ? $profile['save_btn'] : __( 'Save & Resubmit', 'entrypass-self-service-entry-editor-for-gravity-forms' ) ); ?>
				</button>
			</div>
		</form>
		<?php
	}

	/**
	 * Render a single editable Gravity Forms field.
	 */
	private function render_editable_field( $field, $entry, $posted_values ) {
		$fid     = (string) $field->id;
		$cl_attr = ! empty( $field->conditionalLogic ) ? wp_json_encode( $field->conditionalLogic ) : '';

		echo '<div class="gf-sse-field" data-field-id="' . esc_attr( $fid ) . '" data-field-type="' . esc_attr( $field->type ) . '"';
		if ( '' !== $cl_attr ) {
			echo ' data-cl="' . esc_attr( $cl_attr ) . '"';
		}
		echo '>';

		echo '<label class="gf-sse-label" for="gf_sse_f_' . esc_attr( $fid ) . '">' . esc_html( $field->label ) . ( ! empty( $field->isRequired ) ? ' <span class="gf-sse-req">*</span>' : '' ) . '</label>';

		if ( 'chainedselect' === $field->type ) {
			$this->render_chainedselect_field( $field, $entry, $posted_values );
		} elseif ( in_array( $field->type, array( 'select', 'radio' ), true ) ) {
			$cur = ( is_array( $posted_values ) && array_key_exists( $fid, $posted_values ) )
				? (string) $posted_values[ $fid ]
				: ( isset( $entry[ $fid ] ) ? (string) $entry[ $fid ] : '' );
			echo '<select id="gf_sse_f_' . esc_attr( $fid ) . '" name="gf_sse_fields[' . esc_attr( $fid ) . ']" class="gf-sse-input gf-sse-watch" ' . ( ! empty( $field->isRequired ) ? 'required' : '' ) . '>';
			echo '<option value="">' . esc_html__( '— Select —', 'entrypass-self-service-entry-editor-for-gravity-forms' ) . '</option>';
			if ( ! empty( $field->choices ) && is_array( $field->choices ) ) {
				foreach ( $field->choices as $choice ) {
					$val  = isset( $choice['value'] ) ? (string) $choice['value'] : (string) $choice['text'];
					$text = isset( $choice['text'] ) ? html_entity_decode( (string) $choice['text'], ENT_QUOTES, 'UTF-8' ) : $val;
					echo '<option value="' . esc_attr( $val ) . '" ' . selected( $cur, $val, false ) . '>' . esc_html( $text ) . '</option>';
				}
			}
			echo '</select>';
		} elseif ( 'textarea' === $field->type ) {
			$cur = ( is_array( $posted_values ) && array_key_exists( $fid, $posted_values ) )
				? (string) $posted_values[ $fid ]
				: ( isset( $entry[ $fid ] ) ? (string) $entry[ $fid ] : '' );
			echo '<textarea id="gf_sse_f_' . esc_attr( $fid ) . '" name="gf_sse_fields[' . esc_attr( $fid ) . ']" rows="3" class="gf-sse-input gf-sse-watch" ' . ( ! empty( $field->isRequired ) ? 'required' : '' ) . '>' . esc_textarea( $cur ) . '</textarea>';
		} else {
			$cur        = ( is_array( $posted_values ) && array_key_exists( $fid, $posted_values ) )
				? (string) $posted_values[ $fid ]
				: ( isset( $entry[ $fid ] ) ? (string) $entry[ $fid ] : '' );
			$input_type = $this->html_input_type_for_field( $field->type );
			if ( 'date' === $field->type && '' !== $cur ) {
				$cur = self::normalize_date( $cur );
			}
			echo '<input type="' . esc_attr( $input_type ) . '" id="gf_sse_f_' . esc_attr( $fid ) . '" name="gf_sse_fields[' . esc_attr( $fid ) . ']" value="' . esc_attr( $cur ) . '" class="gf-sse-input gf-sse-watch" ' . ( ! empty( $field->isRequired ) ? 'required' : '' ) . '>';
		}

		echo '</div>';
	}

	/**
	 * Render a Chained Selects field with embedded JSON choices for instant cascading.
	 */
	private function render_chainedselect_field( $field, $entry, $posted_values ) {
		$fid     = (string) $field->id;
		$inputs  = ! empty( $field->inputs ) && is_array( $field->inputs ) ? $field->inputs : array();
		$choices = ! empty( $field->choices ) && is_array( $field->choices ) ? $field->choices : array();

		$initial = array();
		foreach ( $inputs as $inp ) {
			$iid = (string) $inp['id'];
			if ( is_array( $posted_values ) && isset( $posted_values[ $iid ] ) ) {
				$initial[ $iid ] = (string) $posted_values[ $iid ];
			} elseif ( isset( $entry[ $iid ] ) ) {
				$initial[ $iid ] = (string) $entry[ $iid ];
			} else {
				$initial[ $iid ] = '';
			}
		}

		echo '<div class="gf-sse-chained" data-choices="' . esc_attr( wp_json_encode( $choices ) ) . '" data-initial="' . esc_attr( wp_json_encode( $initial ) ) . '">';
		foreach ( $inputs as $idx => $inp ) {
			$iid   = (string) $inp['id'];
			$label = isset( $inp['label'] ) ? (string) $inp['label'] : ( 'Level ' . ( $idx + 1 ) );
			echo '<div class="gf-sse-chained-col">';
			echo '<label class="gf-sse-sublabel" for="gf_sse_f_' . esc_attr( $iid ) . '">' . esc_html( $label ) . '</label>';
			echo '<select id="gf_sse_f_' . esc_attr( $iid ) . '" name="gf_sse_fields[' . esc_attr( $iid ) . ']" data-level="' . esc_attr( $idx ) . '" data-input-id="' . esc_attr( $iid ) . '" class="gf-sse-input gf-sse-chained-select" ' . ( ! empty( $field->isRequired ) ? 'required' : '' ) . '>';
			echo '<option value="">' . esc_html( '— ' . $label . ' —' ) . '</option>';
			echo '</select>';
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Process Step 3: Validate, update entry, send notifications, show PDF download.
	 */
	private function process_save_step( $profile, $form ) {
		if ( ! isset( $_POST['gf_sse_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gf_sse_nonce'] ) ), 'gf_sse_save_' . $profile['id'] ) ) {
			$this->render_lookup_form( $profile, $form, __( 'Security check failed. Please look up your entry again.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}

		$token = isset( $_POST['gf_sse_token'] ) ? sanitize_text_field( wp_unslash( $_POST['gf_sse_token'] ) ) : '';
		$claim = $this->verify_edit_token( $token, $profile['id'], $form['id'] );
		if ( ! $claim ) {
			$this->render_lookup_form( $profile, $form, __( 'Your edit session expired. Please look up your entry again.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}

		$entry = GFAPI::get_entry( $claim['entry_id'] );
		if ( ! $entry || is_wp_error( $entry ) ) {
			$this->render_lookup_form( $profile, $form, __( 'Entry could not be loaded.', 'entrypass-self-service-entry-editor-for-gravity-forms' ) );
			return;
		}

		$raw_fields = isset( $_POST['gf_sse_fields'] ) && is_array( $_POST['gf_sse_fields'] ) ? map_deep( wp_unslash( $_POST['gf_sse_fields'] ), 'sanitize_textarea_field' ) : array();
		$posted     = array();
		foreach ( $raw_fields as $k => $v ) {
			$key            = sanitize_text_field( (string) $k );
			$posted[ $key ] = is_string( $v ) ? $v : '';
		}

		$updated_entry = $entry;
		$errors        = array();
		$changed_notes = array();

		// First pass: apply editable scalar/sub-input values so conditional logic evaluates against new values.
		foreach ( $form['fields'] as $field ) {
			$fid = (string) $field->id;
			if ( ! in_array( $fid, $profile['editable_field_ids'], true ) ) {
				continue;
			}
			if ( 'chainedselect' === $field->type && ! empty( $field->inputs ) ) {
				foreach ( $field->inputs as $inp ) {
					$iid = (string) $inp['id'];
					if ( array_key_exists( $iid, $posted ) ) {
						$updated_entry[ $iid ] = $posted[ $iid ];
					}
				}
			} elseif ( array_key_exists( $fid, $posted ) ) {
				$val = $posted[ $fid ];
				if ( 'date' === $field->type && '' !== $val ) {
					$val = self::normalize_date( $val );
				}
				$updated_entry[ $fid ] = $val;
			}
		}

		// Second pass: clear hidden conditional fields and validate visible required fields.
		foreach ( $form['fields'] as $field ) {
			$fid = (string) $field->id;
			if ( ! in_array( $fid, $profile['editable_field_ids'], true ) ) {
				continue;
			}
			$is_hidden = self::is_field_hidden_by_cl( $field, $updated_entry );
			if ( $is_hidden ) {
				if ( 'chainedselect' === $field->type && ! empty( $field->inputs ) ) {
					foreach ( $field->inputs as $inp ) {
						$updated_entry[ (string) $inp['id'] ] = '';
					}
				} else {
					$updated_entry[ $fid ] = '';
				}
				continue;
			}

			if ( 'chainedselect' === $field->type && ! empty( $field->inputs ) ) {
				$missing_sub = false;
				foreach ( $field->inputs as $inp ) {
					$iid = (string) $inp['id'];
					if ( ! empty( $field->isRequired ) && '' === trim( (string) $updated_entry[ $iid ] ) ) {
						$missing_sub = true;
					}
					if ( (string) $updated_entry[ $iid ] !== (string) rgar( $entry, $iid ) ) {
						$changed_notes[] = $field->label . ' (' . $inp['label'] . ')';
					}
				}
				if ( $missing_sub ) {
					/* translators: %s: field label */
					$errors[] = sprintf( __( '%s is required.', 'entrypass-self-service-entry-editor-for-gravity-forms' ), $field->label );
				}
			} else {
				$new_val = trim( (string) rgar( $updated_entry, $fid ) );
				if ( ! empty( $field->isRequired ) && '' === $new_val ) {
					/* translators: %s: field label */
					$errors[] = sprintf( __( '%s is required.', 'entrypass-self-service-entry-editor-for-gravity-forms' ), $field->label );
				}
				if ( 'email' === $field->type && '' !== $new_val && ! is_email( $new_val ) ) {
					/* translators: %s: field label */
					$errors[] = sprintf( __( '%s must be a valid email address.', 'entrypass-self-service-entry-editor-for-gravity-forms' ), $field->label );
				}
				if ( (string) $updated_entry[ $fid ] !== (string) rgar( $entry, $fid ) ) {
					$changed_notes[] = $field->label;
				}
			}
		}

		if ( ! empty( $errors ) ) {
			$this->render_edit_form( $profile, $form, $entry, $token, $errors, $posted );
			return;
		}

		$result = GFAPI::update_entry( $updated_entry );
		if ( is_wp_error( $result ) ) {
			$this->render_edit_form( $profile, $form, $entry, $token, array( $result->get_error_message() ), $posted );
			return;
		}

		// Re-fetch fresh updated entry for notes, notifications, and PDF.
		$fresh_entry = GFAPI::get_entry( $claim['entry_id'] );
		if ( is_wp_error( $fresh_entry ) || ! $fresh_entry ) {
			$fresh_entry = $updated_entry;
		}

		$note_text = ! empty( $changed_notes )
			? 'Self-service edit updated: ' . implode( ', ', array_unique( $changed_notes ) )
			: 'Self-service edit resubmitted (no field changes).';
		GFAPI::add_note( $fresh_entry['id'], 0, 'Self-Service Editor', $note_text, 'user' );

		// Send admin-selected notifications (and attached Gravity PDFs).
		$this->send_configured_notifications( $profile, $form, $fresh_entry );

		// Issue signed PDF download URL if Gravity PDF is configured.
		$pdf_url = '';
		if ( ! empty( $profile['pdf_id'] ) ) {
			$pdf_token = $this->issue_pdf_token( $profile['id'], $form['id'], $fresh_entry['id'], $profile['pdf_id'] );
			$pdf_url   = add_query_arg(
				array(
					'action' => 'gf_sse_download_pdf',
					'token'  => $pdf_token,
				),
				admin_url( 'admin-ajax.php' )
			);
		}
		?>
		<div class="gf-sse-alert gf-sse-alert-success">
			<p><?php echo nl2br( esc_html( $profile['success_msg'] ) ); ?></p>
		</div>
		<?php if ( '' !== $pdf_url ) : ?>
			<div class="gf-sse-actions">
				<a href="<?php echo esc_url( $pdf_url ); ?>" class="gf-sse-btn gf-sse-btn-primary" target="_blank" rel="noopener">
					<?php esc_html_e( 'Download Updated PDF', 'entrypass-self-service-entry-editor-for-gravity-forms' ); ?>
				</a>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Stream the freshly generated Gravity PDF for a signed download token.
	 */
	public function handle_pdf_download() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Signed 32-char transient token verified immediately below.
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		$claim = '' !== $token ? get_transient( 'gf_sse_pdf_' . $token ) : false;

		if ( ! is_array( $claim ) || empty( $claim['entry_id'] ) || empty( $claim['pdf_id'] ) ) {
			wp_die( esc_html__( 'Download link expired or invalid. Please submit your edit again to generate a fresh link.', 'entrypass-self-service-entry-editor-for-gravity-forms' ), '', array( 'response' => 403 ) );
		}

		if ( ! class_exists( 'GPDFAPI' ) ) {
			wp_die( esc_html__( 'Gravity PDF is not active on this site.', 'entrypass-self-service-entry-editor-for-gravity-forms' ), '', array( 'response' => 500 ) );
		}

		$pdf_path = GPDFAPI::create_pdf( absint( $claim['entry_id'] ), sanitize_text_field( $claim['pdf_id'] ) );
		if ( is_wp_error( $pdf_path ) || ! is_string( $pdf_path ) || ! file_exists( $pdf_path ) ) {
			$msg = is_wp_error( $pdf_path ) ? $pdf_path->get_error_message() : __( 'Could not generate PDF.', 'entrypass-self-service-entry-editor-for-gravity-forms' );
			wp_die( esc_html( $msg ), '', array( 'response' => 500 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;

		$pdf_contents = $wp_filesystem ? $wp_filesystem->get_contents( $pdf_path ) : false;
		if ( false === $pdf_contents ) {
			wp_die( esc_html__( 'Could not read generated PDF file.', 'entrypass-self-service-entry-editor-for-gravity-forms' ), '', array( 'response' => 500 ) );
		}

		$filename = basename( $pdf_path );
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf_contents ) );
		header( 'Cache-Control: private, max-age=0, must-revalidate' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw binary PDF stream.
		echo $pdf_contents;
		exit;
	}

	/**
	 * Send configured Gravity Forms notifications for the updated entry.
	 */
	private function send_configured_notifications( $profile, $form, $entry ) {
		if ( empty( $profile['notification_ids'] ) || empty( $form['notifications'] ) ) {
			return;
		}
		foreach ( $profile['notification_ids'] as $nid ) {
			if ( empty( $form['notifications'][ $nid ] ) ) {
				continue;
			}
			$notification             = $form['notifications'][ $nid ];
			$notification['isActive'] = true;
			GFCommon::send_notification( $notification, $form, $entry );
		}
	}

	/**
	 * Find active entries matching ALL configured match fields.
	 */
	private function find_matching_entries( $form, $fields_by_id, $provided ) {
		$field_filters = array( 'mode' => 'all' );
		foreach ( $provided as $fid => $val ) {
			if ( ! isset( $fields_by_id[ $fid ] ) ) {
				continue;
			}
			$field = $fields_by_id[ $fid ];
			if ( 'date' === $field->type ) {
				$field_filters[] = array(
					'key'   => $fid,
					'value' => self::normalize_date( $val ),
				);
			} elseif ( 'phone' === $field->type ) {
				$digits = preg_replace( '/\D+/', '', $val );
				$last10 = strlen( $digits ) >= 10 ? substr( $digits, -10 ) : $digits;
				$field_filters[] = array(
					'key'      => $fid,
					'operator' => 'contains',
					'value'    => $last10,
				);
			} else {
				$field_filters[] = array(
					'key'   => $fid,
					'value' => $val,
				);
			}
		}

		$search_criteria = array(
			'status'        => 'active',
			'field_filters' => $field_filters,
		);
		$sorting = array(
			'key'       => 'id',
			'direction' => 'DESC',
		);
		$paging = array(
			'offset'    => 0,
			'page_size' => 25,
		);

		$entries = GFAPI::get_entries( $form['id'], $search_criteria, $sorting, $paging );
		if ( is_wp_error( $entries ) || ! is_array( $entries ) ) {
			return array();
		}

		// Strict post-filter for exact phone/email/text/date match.
		$verified = array();
		foreach ( $entries as $entry ) {
			$ok = true;
			foreach ( $provided as $fid => $val ) {
				$stored = isset( $entry[ $fid ] ) ? trim( (string) $entry[ $fid ] ) : '';
				$field  = $fields_by_id[ $fid ];
				if ( 'date' === $field->type ) {
					if ( self::normalize_date( $stored ) !== self::normalize_date( $val ) ) {
						$ok = false;
						break;
					}
				} elseif ( 'phone' === $field->type ) {
					$d1 = substr( preg_replace( '/\D+/', '', $stored ), -10 );
					$d2 = substr( preg_replace( '/\D+/', '', $val ), -10 );
					if ( '' === $d2 || $d1 !== $d2 ) {
						$ok = false;
						break;
					}
				} else {
					if ( strtolower( $stored ) !== strtolower( trim( $val ) ) ) {
						$ok = false;
						break;
					}
				}
			}
			if ( $ok ) {
				$verified[] = $entry;
			}
		}

		return $verified;
	}

	/**
	 * Evaluate Gravity Forms conditional logic for a field against an entry array.
	 */
	private static function is_field_hidden_by_cl( $field, $entry ) {
		$cl = ! empty( $field->conditionalLogic ) ? $field->conditionalLogic : null;
		if ( empty( $cl ) || empty( $cl['rules'] ) || ( isset( $cl['enabled'] ) && ! $cl['enabled'] ) ) {
			return false;
		}
		$logic_type  = isset( $cl['logicType'] ) ? $cl['logicType'] : 'all';
		$action_type = isset( $cl['actionType'] ) ? $cl['actionType'] : 'show';
		$results     = array();

		foreach ( $cl['rules'] as $rule ) {
			$rfid   = isset( $rule['fieldId'] ) ? (string) $rule['fieldId'] : '';
			$op     = isset( $rule['operator'] ) ? $rule['operator'] : 'is';
			$target = isset( $rule['value'] ) ? html_entity_decode( (string) $rule['value'], ENT_QUOTES, 'UTF-8' ) : '';
			$actual = isset( $entry[ $rfid ] ) ? html_entity_decode( (string) $entry[ $rfid ], ENT_QUOTES, 'UTF-8' ) : '';

			if ( 'is' === $op ) {
				$results[] = ( $actual === $target );
			} elseif ( 'isnot' === $op ) {
				$results[] = ( $actual !== $target );
			} elseif ( 'contains' === $op ) {
				$results[] = ( false !== stripos( $actual, $target ) );
			} else {
				$results[] = ( $actual === $target );
			}
		}

		$matched = ( 'any' === $logic_type ) ? in_array( true, $results, true ) : ! in_array( false, $results, true );
		return ( 'hide' === $action_type ) ? $matched : ! $matched;
	}

	/**
	 * Index GF form fields by string field ID.
	 */
	private static function index_fields( $form ) {
		$map = array();
		if ( ! empty( $form['fields'] ) ) {
			foreach ( $form['fields'] as $field ) {
				$map[ (string) $field->id ] = $field;
			}
		}
		return $map;
	}

	/**
	 * Normalize common date strings to Y-m-d.
	 */
	private static function normalize_date( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		$ts = strtotime( $raw );
		return false !== $ts ? gmdate( 'Y-m-d', $ts ) : $raw;
	}

	/**
	 * Map GF field type to HTML5 input type.
	 */
	private function html_input_type_for_field( $gf_type ) {
		if ( 'date' === $gf_type ) {
			return 'date';
		}
		if ( 'email' === $gf_type ) {
			return 'email';
		}
		if ( 'phone' === $gf_type ) {
			return 'tel';
		}
		return 'text';
	}

	/**
	 * Transient-based edit token.
	 */
	private function issue_edit_token( $profile_id, $form_id, $entry_id ) {
		$token = wp_generate_password( 32, false, false );
		set_transient(
			'gf_sse_tok_' . $token,
			array(
				'profile_id' => absint( $profile_id ),
				'form_id'    => absint( $form_id ),
				'entry_id'   => absint( $entry_id ),
				'ip_hash'    => md5( $this->client_ip() ),
			),
			30 * MINUTE_IN_SECONDS
		);
		return $token;
	}

	/**
	 * Verify edit token.
	 */
	private function verify_edit_token( $token, $profile_id, $form_id ) {
		if ( '' === $token ) {
			return false;
		}
		$claim = get_transient( 'gf_sse_tok_' . $token );
		if ( ! is_array( $claim ) ) {
			return false;
		}
		if ( absint( $claim['profile_id'] ) !== absint( $profile_id ) || absint( $claim['form_id'] ) !== absint( $form_id ) ) {
			return false;
		}
		if ( md5( $this->client_ip() ) !== $claim['ip_hash'] ) {
			return false;
		}
		return $claim;
	}

	/**
	 * Transient-based signed PDF download token (1 hour TTL).
	 */
	private function issue_pdf_token( $profile_id, $form_id, $entry_id, $pdf_id ) {
		$token = wp_generate_password( 32, false, false );
		set_transient(
			'gf_sse_pdf_' . $token,
			array(
				'profile_id' => absint( $profile_id ),
				'form_id'    => absint( $form_id ),
				'entry_id'   => absint( $entry_id ),
				'pdf_id'     => sanitize_text_field( $pdf_id ),
			),
			HOUR_IN_SECONDS
		);
		return $token;
	}

	private function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
	}

	private function is_rate_limited() {
		$key   = 'gf_sse_rl_' . md5( $this->client_ip() );
		$count = absint( get_transient( $key ) );
		return $count >= 15;
	}

	private function record_failed_attempt() {
		$key   = 'gf_sse_rl_' . md5( $this->client_ip() );
		$count = absint( get_transient( $key ) );
		set_transient( $key, $count + 1, 5 * MINUTE_IN_SECONDS );
	}
}
