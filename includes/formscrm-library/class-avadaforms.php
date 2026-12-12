<?php
/**
 * Avada Forms Wrapper
 *
 * Connects the forms built with Avada Forms (Avada Builder, post type
 * `fusion_form`) to the CRM. Avada Forms has no settings API for third parties,
 * so the mapping lives on its own page (Settings > FormsCRM Avada) and the
 * submission is read from the `fusion_form_submission_data` action.
 *
 * @package   WordPress
 * @author    David Perez <david@closemarketing.es>
 * @copyright 2026 Closemarketing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Library for Avada Forms settings and submission.
 */
class FormsCRM_AvadaForms {

	/**
	 * Prefix of the option that stores the settings of each form.
	 */
	const OPTION_PREFIX = 'avada_crm_';

	/**
	 * Slug of the settings page.
	 */
	const PAGE_SLUG = 'formscrm-avada';

	/**
	 * CRM library.
	 *
	 * @var object|null
	 */
	private $crmlib;

	/**
	 * Construct of class.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_post_formscrm_avada_save', array( $this, 'save_options' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'fusion_form_submission_data', array( $this, 'process_entry' ), 10, 2 );
	}

	/**
	 * Adds the settings page under Settings.
	 *
	 * @return void
	 */
	public function add_settings_page() {
		add_options_page(
			__( 'FormsCRM Avada', 'formscrm' ),
			__( 'FormsCRM Avada', 'formscrm' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Returns the URL of the page that edits one form.
	 *
	 * @param int $form_id Avada form post ID.
	 * @return string
	 */
	public static function get_edit_url( $form_id ) {
		return add_query_arg(
			array(
				'page'    => self::PAGE_SLUG,
				'form_id' => absint( $form_id ),
			),
			admin_url( 'options-general.php' )
		);
	}

	/**
	 * Returns the Avada forms (published or not).
	 *
	 * @return WP_Post[]
	 */
	public static function get_forms() {
		return get_posts(
			array(
				'post_type'      => 'fusion_form',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Returns the fields of a form, read from its shortcodes.
	 *
	 * Avada stores a form as `[fusion_form_*]` shortcodes in the post content;
	 * every input has a `name` (the key of the submitted data) and a `label`.
	 * The submit button and elements without a name are skipped.
	 *
	 * @param int $form_id Avada form post ID.
	 * @return array<int, array{name: string, label: string}>
	 */
	public static function get_form_fields( $form_id ) {
		$post = get_post( absint( $form_id ) );
		if ( ! $post || 'fusion_form' !== $post->post_type ) {
			return array();
		}

		$fields  = array();
		$matches = array();
		if ( ! preg_match_all( '/\[(fusion_form_[a-z_0-9]+)([^\]]*)\]/', $post->post_content, $matches, PREG_SET_ORDER ) ) {
			return array();
		}

		foreach ( $matches as $match ) {
			if ( 'fusion_form_submit' === $match[1] ) {
				continue;
			}

			$atts = shortcode_parse_atts( rtrim( $match[2], ' /' ) );
			if ( empty( $atts['name'] ) ) {
				continue;
			}

			$fields[ $atts['name'] ] = array(
				'name'  => $atts['name'],
				'label' => ! empty( $atts['label'] ) ? $atts['label'] : $atts['name'],
			);
		}

		return array_values( $fields );
	}

	/**
	 * Enqueues the assets of the settings page.
	 *
	 * @param string $hook Hook suffix for the current admin page.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'formscrm-admin',
			FORMSCRM_PLUGIN_URL . 'includes/assets/formscrm-admin.css',
			array(),
			FORMSCRM_VERSION,
			'all'
		);

		formscrm_enqueue_custom_value_script();

		// Saves the form when the CRM or module changes, so the next lists load.
		wp_enqueue_script(
			'formscrm-avada-autosubmit',
			FORMSCRM_PLUGIN_URL . 'includes/assets/js/cf7-autosubmit.js',
			array(),
			FORMSCRM_VERSION,
			true
		);
	}

	/**
	 * Renders the settings page: the list of forms or the mapping of one.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;

		echo '<div class="wrap"><h1>' . esc_html__( 'FormsCRM · Avada Forms', 'formscrm' ) . '</h1>';

		if ( $form_id && 'fusion_form' === get_post_type( $form_id ) ) {
			$this->render_form_settings( $form_id );
		} else {
			$this->render_forms_list();
		}

		echo '</div>';
	}

	/**
	 * Renders the list of Avada forms.
	 *
	 * @return void
	 */
	private function render_forms_list() {
		$forms = self::get_forms();
		if ( empty( $forms ) ) {
			echo '<p>' . esc_html__( 'No Avada forms found. Create one in Avada > Forms.', 'formscrm' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped" style="max-width:720px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Form', 'formscrm' ); ?></th>
					<th><?php esc_html_e( 'CRM', 'formscrm' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $forms as $form ) {
					$settings = get_option( self::OPTION_PREFIX . $form->ID, array() );
					$crm_type = ! empty( $settings['fc_crm_type'] ) ? $settings['fc_crm_type'] : '';
					?>
					<tr>
						<td><a href="<?php echo esc_url( self::get_edit_url( $form->ID ) ); ?>"><?php echo esc_html( $form->post_title ? $form->post_title : '#' . $form->ID ); ?></a></td>
						<td><?php echo $crm_type ? esc_html( $crm_type ) : '&mdash;'; ?></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Renders the CRM settings and the field mapping of one form.
	 *
	 * @param int $form_id Avada form post ID.
	 * @return void
	 */
	private function render_form_settings( $form_id ) {
		$avada_crm       = get_option( self::OPTION_PREFIX . $form_id, array() );
		$settings_module = isset( $avada_crm['fc_crm_module'] ) ? $avada_crm['fc_crm_module'] : '';
		$crm_type        = isset( $avada_crm['fc_crm_type'] ) ? $avada_crm['fc_crm_type'] : '';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice.
		if ( isset( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'formscrm' ) . '</p></div>';
		}

		echo '<p><a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ) . '">&larr; ' . esc_html__( 'All forms', 'formscrm' ) . '</a></p>';
		echo '<h2>' . esc_html( get_the_title( $form_id ) ) . '</h2>';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="formscrm_avada_save" />
			<input type="hidden" name="form_id" value="<?php echo esc_attr( $form_id ); ?>" />
			<?php wp_nonce_field( 'formscrm_avada_save_' . $form_id ); ?>

			<p>
				<label for="fc_crm_type"><?php esc_html_e( 'CRM Type:', 'formscrm' ); ?></label><br />
				<select name="avada-crm[fc_crm_type]" id="fc_crm_type" class="medium formscrm-autosubmit" data-formscrm-autosubmit="true">
					<?php foreach ( formscrm_get_choices() as $choice ) { ?>
						<option value="<?php echo esc_attr( $choice['value'] ); ?>" <?php selected( $crm_type, $choice['value'] ); ?>><?php echo esc_html( $choice['label'] ); ?></option>
					<?php } ?>
				</select>
				<span class="formscrm-saving-indicator">
					<span class="dashicons dashicons-update-alt"></span>
					<?php esc_html_e( 'Saving...', 'formscrm' ); ?>
				</span>
			</p>

			<?php
			if ( $crm_type ) {
				$this->render_crm_fields( $form_id, $avada_crm, $crm_type, $settings_module );
			}
			?>

			<p class="submit"><button type="submit" name="formscrm_avada_save" class="button button-primary"><?php esc_html_e( 'Save Changes', 'formscrm' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Renders the credentials, the module and the field mapping.
	 *
	 * @param int    $form_id         Avada form post ID.
	 * @param array  $avada_crm       Saved settings of the form.
	 * @param string $crm_type        CRM slug.
	 * @param string $settings_module Saved CRM module.
	 * @return void
	 */
	private function render_crm_fields( $form_id, array $avada_crm, $crm_type, $settings_module ) {
		foreach ( formscrm_get_crm_field_definitions() as $def ) {
			$dependency = call_user_func( $def['dependency'] );
			if ( ! in_array( $crm_type, $dependency, true ) ) {
				continue;
			}
			$field_name = 'fc_crm_' . $def['name'];
			$field_id   = 'avada-crm-' . $field_name;
			$value      = isset( $avada_crm[ $field_name ] ) ? $avada_crm[ $field_name ] : '';
			?>
			<p>
				<label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $def['label'] ); ?>:</label><br />
				<?php if ( 'select' === $def['type'] && ! empty( $def['choices'] ) ) { ?>
					<select id="<?php echo esc_attr( $field_id ); ?>" name="avada-crm[<?php echo esc_attr( $field_name ); ?>]" class="regular-text">
						<?php foreach ( $def['choices'] as $choice ) { ?>
							<option value="<?php echo esc_attr( $choice['value'] ); ?>" <?php selected( $value, $choice['value'] ); ?>><?php echo esc_html( $choice['label'] ); ?></option>
						<?php } ?>
					</select>
				<?php } else { ?>
					<input type="<?php echo 'api_key' === $def['type'] ? 'password' : 'text'; ?>" id="<?php echo esc_attr( $field_id ); ?>" name="avada-crm[<?php echo esc_attr( $field_name ); ?>]" class="regular-text" placeholder="<?php echo esc_attr( $def['label'] ); ?>" value="<?php echo esc_attr( $value ); ?>" />
				<?php } ?>
			</p>
			<?php
		}

		$this->crmlib = formscrm_get_api_class( $crm_type );
		if ( empty( $this->crmlib ) ) {
			return;
		}
		?>
		<p>
			<label for="fc_crm_module"><?php esc_html_e( 'CRM Module:', 'formscrm' ); ?></label><br />
			<select name="avada-crm[fc_crm_module]" id="fc_crm_module" class="medium formscrm-autosubmit" data-formscrm-autosubmit="true">
				<?php
				$modules = (array) $this->crmlib->list_modules( $avada_crm );
				foreach ( $modules as $module ) {
					$value = ! empty( $module['value'] ) ? $module['value'] : ( ! empty( $module['name'] ) ? $module['name'] : '' );
					if ( empty( $value ) || ! isset( $module['label'] ) ) {
						continue;
					}
					echo '<option value="' . esc_attr( $value ) . '" ' . selected( $settings_module, $value, false ) . '>' . esc_html( $module['label'] ) . '</option>';
				}
				if ( empty( $settings_module ) || ! in_array( $settings_module, array_column( $modules, 'value' ), true ) ) {
					$settings_module = ! empty( $modules[0]['value'] ) ? $modules[0]['value'] : '';
				}
				?>
			</select>
			<span class="formscrm-saving-indicator">
				<span class="dashicons dashicons-update-alt"></span>
				<?php esc_html_e( 'Saving...', 'formscrm' ); ?>
			</span>
		</p>
		<p>
			<label for="avada-crm-fc_crm_mode_expert"><?php esc_html_e( 'Expert Mode', 'formscrm' ); ?></label><br />
			<input type="checkbox" id="avada-crm-fc_crm_mode_expert" name="avada-crm[fc_crm_mode_expert]" value="on" <?php checked( isset( $avada_crm['fc_crm_mode_expert'] ) ? $avada_crm['fc_crm_mode_expert'] : '', 'on' ); ?> /> <?php esc_html_e( 'Enable this option to show all fields of the CRM.', 'formscrm' ); ?>
		</p>
		<?php
		formscrm_render_connection_status( $avada_crm, 'html' );

		$login_crm = $this->crmlib->login( $avada_crm );
		if ( ! $login_crm || ( is_array( $login_crm ) && isset( $login_crm['status'] ) && 'error' === $login_crm['status'] ) ) {
			$message = is_array( $login_crm ) && isset( $login_crm['message'] ) ? $login_crm['message'] : '';
			echo '<p style="color: red;">' . esc_html( $message ) . '</p>';
			return;
		}

		if ( ! $settings_module ) {
			return;
		}

		$crm_fields  = $this->crmlib->list_fields( $avada_crm, $settings_module );
		$form_fields = self::get_form_fields( $form_id );

		if ( empty( $crm_fields ) || ! is_array( $crm_fields ) ) {
			echo '<p>' . esc_html__( 'No fields found. Reconnect your CRM.', 'formscrm' ) . '</p>';
			return;
		}
		?>
		<table class="cf7-map-table" cellspacing="0" cellpadding="0">
			<tbody>
				<tr class="cf7-map-row">
					<th class="cf7-map-column cf7-map-column-heading cf7-map-column-key"><?php esc_html_e( 'Field CRM', 'formscrm' ); ?></th>
					<th class="cf7-map-column cf7-map-column-heading cf7-map-column-value"><?php esc_html_e( 'Select Form Field', 'formscrm' ); ?></th>
				</tr>
				<?php
				$count_fields = 0;
				foreach ( $crm_fields as $crm_field ) {
					if ( empty( $crm_field['name'] ) ) {
						continue;
					}
					$crm_field_name  = sanitize_text_field( $crm_field['name'] );
					$crm_field_label = isset( $crm_field['label'] ) ? sanitize_text_field( $crm_field['label'] ) : '';
					$crm_field_req   = isset( $crm_field['req'] ) ? (bool) $crm_field['req'] : false;
					$saved_mapping   = isset( $avada_crm[ 'fc_crm_field-' . $crm_field_name ] ) ? (string) $avada_crm[ 'fc_crm_field-' . $crm_field_name ] : '';
					$custom_value    = isset( $avada_crm[ 'fc_crm_custom-' . $crm_field_name ] ) ? (string) $avada_crm[ 'fc_crm_custom-' . $crm_field_name ] : '';
					?>
					<tr class="cf7-map-row">
						<td class="cf7-map-column cf7-map-column-key">
							<label for="avada-crm-field-<?php echo esc_attr( $crm_field_name ); ?>">
								<?php
								echo esc_html( $crm_field_label );
								if ( $crm_field_req ) {
									echo ' <span class="required">*</span>';
								}
								?>
							</label>
						</td>
						<td class="cf7-map-column cf7-map-column-value">
							<select class="wide" id="avada-crm-field-<?php echo esc_attr( $crm_field_name ); ?>" name="avada-crm[fc_crm_field-<?php echo esc_attr( $crm_field_name ); ?>]" data-formscrm-custom="1" style="min-width:300px; margin-bottom: 10px;">
								<option value=""><?php esc_html_e( 'Select a field', 'formscrm' ); ?></option>
								<?php foreach ( $form_fields as $form_field ) { ?>
									<option value="<?php echo esc_attr( $form_field['name'] ); ?>" <?php selected( $saved_mapping, $form_field['name'] ); ?>><?php echo esc_html( $form_field['label'] ); ?></option>
								<?php } ?>
								<?php echo formscrm_custom_value_option_html( $saved_mapping ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in helper. ?>
							</select>
							<?php echo formscrm_custom_value_input_html( 'avada-crm[fc_crm_custom-' . $crm_field_name . ']', $custom_value, $saved_mapping ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in helper. ?>
						</td>
					</tr>
					<?php
					++$count_fields;
				}
				if ( 0 === $count_fields ) {
					echo '<tr><td colspan="2">' . esc_html__( 'No fields found, or the connection has not got the right permissions.', 'formscrm' ) . '</td></tr>';
				}
				?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Saves the settings of a form.
	 *
	 * @return void
	 */
	public function save_options() {
		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.

		if ( ! $form_id || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'formscrm' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'formscrm_avada_save_' . $form_id );

		if ( isset( $_POST['avada-crm'] ) && is_array( $_POST['avada-crm'] ) ) {
			$crm_data = array_map( 'sanitize_text_field', wp_unslash( $_POST['avada-crm'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by array_map.
			// Keep a fixed value of "0"; only drop empty strings.
			update_option(
				self::OPTION_PREFIX . $form_id,
				array_filter(
					$crm_data,
					function ( $item ) {
						return '' !== $item;
					}
				)
			);
		}

		wp_safe_redirect( add_query_arg( 'updated', '1', self::get_edit_url( $form_id ) ) );
		exit;
	}

	/**
	 * Sends the submission to the CRM.
	 *
	 * Runs inside Avada's AJAX submission, so nothing here may stop it: every
	 * failure is logged and the visitor never sees it.
	 *
	 * @param array $data         Submission: `data` holds the values by field name.
	 * @param int   $form_post_id Avada form post ID.
	 * @return void
	 */
	public function process_entry( $data, $form_post_id ) {
		$form_post_id = absint( $form_post_id );
		$avada_crm    = get_option( self::OPTION_PREFIX . $form_post_id );
		$crm_type     = ! empty( $avada_crm['fc_crm_type'] ) ? sanitize_text_field( $avada_crm['fc_crm_type'] ) : '';

		if ( ! $crm_type ) {
			return;
		}

		$form_info  = array(
			'form_type'       => 'avadaforms',
			'form_type_title' => 'Avada Forms',
			'form_id'         => $form_post_id,
			'form_name'       => get_the_title( $form_post_id ),
		);
		$merge_vars = array();

		try {
			$this->crmlib = formscrm_get_api_class( $crm_type );
			if ( empty( $this->crmlib ) ) {
				/* translators: %s: CRM type slug */
				formscrm_alert_error( $crm_type, sprintf( __( 'CRM class not found for type: %s', 'formscrm' ), $crm_type ), array(), '', '', $form_info );
				return;
			}

			$posted_data = isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : array();
			$merge_vars  = self::get_merge_vars( $avada_crm, $posted_data );
			$merge_vars  = apply_filters( 'formscrm_merge_vars_before_send', $merge_vars, $avada_crm, array() );

			$avada_crm['formscrm_form_type'] = 'avadaforms';
			$response_result                 = $this->crmlib->create_entry( $avada_crm, $merge_vars );

			if ( ! is_array( $response_result ) ) {
				formscrm_alert_error( $crm_type, __( 'The CRM did not return a valid response.', 'formscrm' ), $merge_vars, '', '', $form_info );
				return;
			}

			if ( isset( $response_result['status'] ) && 'error' === $response_result['status'] ) {
				$url   = isset( $response_result['url'] ) ? $response_result['url'] : '';
				$query = isset( $response_result['query'] ) ? $response_result['query'] : '';
				formscrm_alert_error( $crm_type, 'Error ' . $response_result['message'], $merge_vars, $url, $query, $form_info );
				return;
			}

			// CRM classes may report a display name (e.g. "Holded v2") via the create_entry() result.
			$crm_name = formscrm_get_crm_display_name( $response_result, $crm_type );
			formscrm_debug_message( 'Success creating ' . $crm_name . ' Entry ID: ' . ( $response_result['id'] ?? '' ) );
		} catch ( \Throwable $e ) {
			formscrm_alert_error( $crm_type, 'Error ' . $e->getMessage(), $merge_vars, '', '', $form_info );
		}
	}

	/**
	 * Builds the values to send from the settings and the submitted data.
	 *
	 * @param array $avada_crm      Saved settings of the form.
	 * @param array $submitted_data Submitted values by field name.
	 * @return array<int, array{name: string, value: mixed}>
	 */
	public static function get_merge_vars( $avada_crm, $submitted_data ) {
		if ( empty( $avada_crm ) || ! is_array( $avada_crm ) ) {
			return array();
		}

		$merge_vars = array();
		foreach ( $avada_crm as $key => $value ) {
			if ( 0 !== strpos( $key, 'fc_crm_field-' ) ) {
				continue;
			}
			$crm_key = substr( $key, strlen( 'fc_crm_field-' ) );

			if ( FORMSCRM_CUSTOM_VALUE === $value ) {
				$value = isset( $avada_crm[ 'fc_crm_custom-' . $crm_key ] ) ? (string) $avada_crm[ 'fc_crm_custom-' . $crm_key ] : '';
			} elseif ( array_key_exists( $value, $submitted_data ) ) {
				$value = $submitted_data[ $value ];
			}

			if ( is_array( $value ) ) {
				$value = implode( ',', $value );
			}

			$value = formscrm_replace_id_placeholders( $value, $submitted_data );

			if ( 'gdpr_accept' === $crm_key ) {
				$value = ! empty( $value );
			}

			$merge_vars[] = array(
				'name'  => $crm_key,
				'value' => $value,
			);
		}

		return $merge_vars;
	}
}

new FormsCRM_AvadaForms();
