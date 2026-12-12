<?php
/**
 * Class AvadaFormsTest
 *
 * Avada Builder is not installed in the test suite: the form is a plain
 * `fusion_form` post and the submission is fired the way Avada does it
 * (`do_action( 'fusion_form_submission_data', $data, $form_post_id )`).
 *
 * Command: composer test-debug --filter AvadaFormsTest
 *
 * @package Formscrm
 */

/**
 * Fake CRM that records what it receives.
 */
class FormsCRM_Test_Avada_CRM {
	/**
	 * Calls to create_entry().
	 *
	 * @var array
	 */
	public static $calls = array();

	/**
	 * Result returned by create_entry().
	 *
	 * @var mixed
	 */
	public static $result = array(
		'status' => 'ok',
		'id'     => 99,
	);

	/**
	 * Fake create_entry.
	 *
	 * @param array $settings   Settings.
	 * @param array $merge_vars Values.
	 * @return mixed
	 */
	public function create_entry( $settings, $merge_vars ) {
		self::$calls[] = array(
			'settings'   => $settings,
			'merge_vars' => $merge_vars,
		);
		if ( self::$result instanceof Throwable ) {
			throw self::$result; // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test double.
		}
		return self::$result;
	}
}

class AvadaFormsTest extends WP_UnitTestCase {

	/**
	 * Avada form content: inputs, a select with a label, a submit button and an element without name.
	 *
	 * @var string
	 */
	private $content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column][fusion_form_text label="Nombre" name="nombre" required="yes" /][fusion_form_email label="Correo" name="correo" /][fusion_form_text name="sin_label" /][fusion_form_notice]aviso[/fusion_form_notice][fusion_form_submit]Enviar[/fusion_form_submit][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';

	/**
	 * Set up: the fake CRM answers for the "fakecrm" type.
	 */
	public function setUp(): void {
		parent::setUp();
		FormsCRM_Test_Avada_CRM::$calls  = array();
		FormsCRM_Test_Avada_CRM::$result = array(
			'status' => 'ok',
			'id'     => 99,
		);
		add_filter(
			'formscrm_get_api_class',
			function ( $instance, $crm_type ) {
				return 'fakecrm' === $crm_type ? new FormsCRM_Test_Avada_CRM() : $instance;
			},
			10,
			2
		);
	}

	/**
	 * Creates an Avada form post.
	 *
	 * @param string $content Post content.
	 * @return int
	 */
	private function make_form( $content = '' ) {
		return $this->factory()->post->create(
			array(
				'post_type'    => 'fusion_form',
				'post_title'   => 'Contacto',
				'post_content' => '' === $content ? $this->content : $content,
			)
		);
	}

	/**
	 * Submission as Avada builds it.
	 *
	 * @param array $values Submitted values by field name.
	 * @return array
	 */
	private function submission( array $values ) {
		return array(
			'submission'   => array( 'form_id' => 1 ),
			'data'         => $values,
			'field_labels' => array(),
		);
	}

	/**
	 * Settings that map two CRM fields and send a fixed one.
	 *
	 * @return array
	 */
	private function settings() {
		return array(
			'fc_crm_type'             => 'fakecrm',
			'fc_crm_module'           => 'contacts',
			'fc_crm_field-name'       => 'nombre',
			'fc_crm_field-email'      => 'correo',
			'fc_crm_field-source'     => FORMSCRM_CUSTOM_VALUE,
			'fc_crm_custom-source'    => 'Web {id:nombre}',
			'fc_crm_field-gdpr_accept' => 'rgpd',
		);
	}

	/**
	 * Fields come from the shortcodes: submit and elements without name are skipped, label falls back to the name.
	 */
	public function test_get_form_fields_reads_shortcodes() {
		$form_id = $this->make_form();

		$this->assertSame(
			array(
				array(
					'name'  => 'nombre',
					'label' => 'Nombre',
				),
				array(
					'name'  => 'correo',
					'label' => 'Correo',
				),
				array(
					'name'  => 'sin_label',
					'label' => 'sin_label',
				),
			),
			FormsCRM_AvadaForms::get_form_fields( $form_id )
		);
	}

	/**
	 * A post that is not an Avada form returns no fields.
	 */
	public function test_get_form_fields_ignores_other_post_types() {
		$post_id = $this->factory()->post->create( array( 'post_content' => $this->content ) );

		$this->assertSame( array(), FormsCRM_AvadaForms::get_form_fields( $post_id ) );
		$this->assertSame( array(), FormsCRM_AvadaForms::get_form_fields( 0 ) );
	}

	/**
	 * Merge vars: mapped value, custom value with {id:}, array joined, gdpr as boolean.
	 */
	public function test_get_merge_vars() {
		$vars = FormsCRM_AvadaForms::get_merge_vars(
			$this->settings(),
			array(
				'nombre' => 'Ana',
				'correo' => 'ana@example.com',
				'rgpd'   => array( 'yes' ),
			)
		);

		$by_name = array_column( $vars, 'value', 'name' );
		$this->assertSame( 'Ana', $by_name['name'] );
		$this->assertSame( 'ana@example.com', $by_name['email'] );
		$this->assertSame( 'Web Ana', $by_name['source'] );
		$this->assertTrue( $by_name['gdpr_accept'] );
		$this->assertArrayNotHasKey( 'fc_crm_type', $by_name );
	}

	/**
	 * Without settings nothing is built.
	 */
	public function test_get_merge_vars_empty_settings() {
		$this->assertSame( array(), FormsCRM_AvadaForms::get_merge_vars( array(), array( 'a' => 'b' ) ) );
	}

	/**
	 * The action Avada fires sends the mapped values to the CRM.
	 */
	public function test_submission_sends_to_crm() {
		$form_id = $this->make_form();
		update_option( FormsCRM_AvadaForms::OPTION_PREFIX . $form_id, $this->settings() );

		do_action(
			'fusion_form_submission_data',
			$this->submission(
				array(
					'nombre' => 'Ana',
					'correo' => 'ana@example.com',
				)
			),
			$form_id
		);

		$this->assertCount( 1, FormsCRM_Test_Avada_CRM::$calls );
		$call    = FormsCRM_Test_Avada_CRM::$calls[0];
		$by_name = array_column( $call['merge_vars'], 'value', 'name' );
		$this->assertSame( 'Ana', $by_name['name'] );
		$this->assertSame( 'ana@example.com', $by_name['email'] );
		$this->assertSame( 'avadaforms', $call['settings']['formscrm_form_type'] );
	}

	/**
	 * A form without CRM configured sends nothing.
	 */
	public function test_submission_without_crm_does_nothing() {
		$form_id = $this->make_form();

		do_action( 'fusion_form_submission_data', $this->submission( array( 'nombre' => 'Ana' ) ), $form_id );

		$this->assertCount( 0, FormsCRM_Test_Avada_CRM::$calls );
	}

	/**
	 * Settings of one form are not used for another one.
	 */
	public function test_submission_uses_settings_of_its_own_form() {
		$form_a = $this->make_form();
		$form_b = $this->make_form();
		update_option( FormsCRM_AvadaForms::OPTION_PREFIX . $form_a, $this->settings() );

		do_action( 'fusion_form_submission_data', $this->submission( array( 'nombre' => 'Ana' ) ), $form_b );

		$this->assertCount( 0, FormsCRM_Test_Avada_CRM::$calls );
	}

	/**
	 * A CRM that throws never breaks Avada's submission.
	 */
	public function test_submission_survives_crm_exception() {
		$form_id = $this->make_form();
		update_option( FormsCRM_AvadaForms::OPTION_PREFIX . $form_id, $this->settings() );
		FormsCRM_Test_Avada_CRM::$result = new RuntimeException( 'CRM down' );

		do_action( 'fusion_form_submission_data', $this->submission( array( 'nombre' => 'Ana' ) ), $form_id );

		$this->assertCount( 1, FormsCRM_Test_Avada_CRM::$calls );
	}

	/**
	 * A CRM error and an invalid response are logged, not raised.
	 */
	public function test_submission_survives_crm_error_and_invalid_response() {
		$form_id = $this->make_form();
		update_option( FormsCRM_AvadaForms::OPTION_PREFIX . $form_id, $this->settings() );

		FormsCRM_Test_Avada_CRM::$result = array(
			'status'  => 'error',
			'message' => 'Bad request',
		);
		do_action( 'fusion_form_submission_data', $this->submission( array( 'nombre' => 'Ana' ) ), $form_id );

		FormsCRM_Test_Avada_CRM::$result = false;
		do_action( 'fusion_form_submission_data', $this->submission( array( 'nombre' => 'Ana' ) ), $form_id );

		$this->assertCount( 2, FormsCRM_Test_Avada_CRM::$calls );
	}
}
