<?php
/**
 * Clientify connect library
 *
 * Has functions to login, list fields and create lead.
 * Detects API version (v2 or v1) on login and uses the appropriate endpoints.
 *
 * @author   closemarketing
 * @category Functions
 * @package  FormsCRM
 * @version  3.0.0
 *
 * phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
 * phpcs:disable Squiz.Commenting.FileComment.Missing
 */

/**
 * Class for Clientify connection.
 */
class CRMLIB_Clientify extends CRMLIB_Abstract {
 // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Legacy class name, changing would break compatibility.

	/**
	 * CRM settings stored for use in helper methods.
	 *
	 * @var array
	 */
	private array $settings = array();

	/**
	 * Processed contact data stored for use in helper methods.
	 *
	 * @var array
	 */
	private array $contact = array();
	/**
	 * Gets information from Clientify CRM
	 *
	 * @var string
	 */
	protected $api_version = 'v2';

	/**
	 * Logins to a CRM and detects API version.
	 * Tries v2 first; falls back to v1 if v2 is not available.
	 *
	 * @param  array $settings Settings from Gravity Forms options.
	 * @return array  Login result array.
	 */
	public function login( array $settings ): array {
		$apikey = isset( $settings['fc_crm_apipassword'] ) ? $settings['fc_crm_apipassword'] : '';

		if ( empty( $apikey ) || ! is_string( $apikey ) ) {
			return array(
				'status'  => 'error',
				'data'    => 0,
				'message' => __( 'Invalid API key.', 'formscrm' ),
			);
		}

		// Try v2 first.
		$result = $this->request( 'me/', array( 'fields' => 'id,username,account_status' ), $apikey, 'GET' );
		if ( 'ok' === strtolower( $result['status'] ) && ! empty( $result['data']['id'] ) ) {
			// Clientify no longer returns account_status in me/, so an absent value
			// means "unknown", not "v2". v2 stays the default, and sites can pin the
			// version with the formscrm_clientify_api_version filter.
			if ( isset( $result['data']['account_status'] ) && 'client_1_0' === $result['data']['account_status'] ) {
				$this->api_version = 'v1';
			} else {
				$this->api_version = 'v2';
			}
			$this->api_version = $this->filter_api_version( $this->api_version, $settings );

			return array(
				'status'  => 'ok',
				'data'    => $result['data']['id'],
				/* translators: %s: API version detected (v1 or v2) */
				'message' => sprintf( __( 'Logged correctly in Clientify API %s.', 'formscrm' ), $this->api_version ),
			);
		}

		// Fall back to v1.
		$result_v1 = $this->request( 'settings/my-account/', array(), $apikey, 'GET', 'v1' );

		if ( $apikey && isset( $result_v1['data']['count'] ) && $result_v1['data']['count'] > 0 ) {
			$this->api_version = 'v1';

			return array(
				'status'  => 'ok',
				'data'    => 0,
				'message' => __( 'Logged correctly in Clientify API v1.', 'formscrm' ),
			);
		}

		return array(
			'status'  => 'error',
			'data'    => 0,
			'message' => __( 'Failed to login in Clientify API.', 'formscrm' ),
		);
	}

	/**
	 * List modules of a CRM.
	 *
	 * @param  array $settings Settings from Gravity Forms options.
	 * @return array           Returns an array of modules.
	 */
	public function list_modules( array $settings ): array {
		return array(
			array(
				'name'  => 'contacts',
				'value' => 'Contacts',
				'label' => __( 'Contacts', 'formscrm' ),
			),
			array(
				'name'  => 'contacts-deals',
				'value' => 'Contacts-Deals',
				'label' => __( 'Contacts & Deals', 'formscrm' ),
			),
			array(
				'name'  => 'companies',
				'value' => 'Companies',
				'label' => __( 'Companies', 'formscrm' ),
			),
			array(
				'name'  => 'companies-deals',
				'value' => 'Companies-Deals',
				'label' => __( 'Companies & Deals', 'formscrm' ),
			),
		);
	}

	/**
	 * List fields for given module of a CRM.
	 *
	 * @param  array  $settings Settings from Gravity Forms options.
	 * @param  string $module   Module to get fields from.
	 * @return array            Returns an array of fields.
	 */
	public function list_fields( $settings, $module = 'Contacts' ) {
		$apikey      = isset( $settings['fc_crm_apipassword'] ) ? $settings['fc_crm_apipassword'] : '';
		$module      = ! empty( $module ) ? $module : 'Contacts';
		$module_slug = sanitize_title( $module );
		$merge_field = isset( $settings['fc_crm_merge_entry'] ) ? $settings['fc_crm_merge_entry'] : '';

		$fields = array();
		if ( 'contacts' === $module_slug || 'contacts-deals' === $module_slug ) {
			$fields[] = array(
				'name'     => 'owner',
				'label'    => __( 'username of the owner of the contact', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'first_name',
				'label'    => __( 'contact first name', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'last_name',
				'label'    => __( 'Contact last name', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'phone',
				'label'    => __( 'Phone Main', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'company',
				'label'    => __( 'Company name', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'email',
				'label'    => __( 'Email Main (single field)', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'country',
				'label'    => __( 'Country', 'formscrm' ),
				'required' => false,
			);

			// Phones and Emails.
			$fields = array_merge( $fields, $this->get_fields_email_phones() );

			// Website.
			$fields = array_merge( $fields, $this->get_fields_websites() );

			$fields[] = array(
				'name'     => 'status',
				'label'    => __( 'Stores the contact status identifier', 'formscrm' ),
				'tooltip'  => __( 'Status of contact: other,not-qualified-lead,visitor,cold-lead,warm-lead,hot-lead,in-deal,lost-lead,client,lost-client', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'picture_url',
				'label'    => __( 'url of the picture for the contact', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'title',
				'label'    => __( 'Contact title', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'summary',
				'label'    => __( 'Summary', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'description',
				'label'    => __( 'Description', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'remarks',
				'label'    => __( 'Remarks', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'disclaimer',
				'label'    => __( 'Disclaimer', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'message',
				'label'    => __( 'Message text to be shown in the contact wall', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'lead_scoring',
				'label'    => __( 'Lead scoring points', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'taxpayer_identification_number',
				'label'    => __( 'Taxpayer identification nummber', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'tags',
				'label'    => __( 'String with the list of tags of the contact separated by comma (,)', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'autoassignment_users',
				'label'    => __( 'String with the list of usernames separated by comma (,) to apply the autoassignment', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'gdpr_accept',
				'label'    => __( 'True if the user accepted the GDPR false if not', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'contact_source',
				'label'    => __( 'Contact source', 'formscrm' ),
				'required' => false,
			);

			// Address.
			$fields = array_merge( $fields, $this->get_fields_addresses() );

			$fields[] = array(
				'name'     => 'medium',
				'label'    => __( 'Contact Medium', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'contact_type',
				'label'    => __( 'Contact type', 'formscrm' ),
				'required' => false,
			);

			// v2-only field.
			if ( 'v2' === $this->api_version ) {
				$fields[] = array(
					'name'     => 'marketing_status',
					'label'    => __( 'Marketing Status', 'formscrm' ),
					'tooltip'  => __( '1=Sales Contact, 2=Marketing Contact.', 'formscrm' ),
					'required' => false,
				);
			}

			$fields[] = array(
				'name'     => 'birthday',
				'label'    => __( 'Birthday date', 'formscrm' ),
				'required' => false,
			);

			// Social.
			$fields = array_merge( $fields, $this->get_fields_social() );
		} elseif ( 'companies' === $module_slug || 'companies-deals' === $module_slug ) {
			$fields[] = array(
				'name'     => 'sector',
				'label'    => __( 'Sector', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'company_sector',
				'label'    => __( 'Sector of company', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'business_name',
				'label'    => __( 'Business Name', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'taxpayer_identification_number',
				'label'    => __( 'Taxpayer identification nummber', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'fax',
				'label'    => __( 'Fax', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'number_of_employees',
				'label'    => __( 'Number of employees', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'owner',
				'label'    => __( 'username of the owner of the contact', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'email',
				'label'    => __( 'Email of company', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'phone',
				'label'    => __( 'Phone of company', 'formscrm' ),
				'required' => false,
			);

			// Website.
			$fields = array_merge( $fields, $this->get_fields_websites() );

			// Address.
			$fields = array_merge( $fields, $this->get_fields_addresses() );

			$fields[] = array(
				'name'     => 'rank',
				'label'    => __( 'Rank', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'rank_manual',
				'label'    => __( 'Rank Manual', 'formscrm' ),
				'required' => false,
			);

			// Social.
			$fields = array_merge( $fields, $this->get_fields_social() );

			$fields[] = array(
				'name'     => 'founded',
				'label'    => __( 'Founded', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'approx_employees',
				'label'    => __( 'Approximate employees', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'description',
				'label'    => __( 'Description', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'remarks',
				'label'    => __( 'Remarks', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'summary',
				'label'    => __( 'Summary', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'tags',
				'label'    => __( 'Tags', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'autoassignment_users',
				'label'    => __( 'String with the list of usernames separated by comma (,) to apply the autoassignment', 'formscrm' ),
				'required' => false,
			);
		}

		if ( 'contacts-deals' === $module_slug || 'companies-deals' === $module_slug ) {
			$fields[] = array(
				'name'     => 'deal|name',
				'label'    => __( 'Deal Name', 'formscrm' ),
				'required' => true,
			);

			$fields[] = array(
				'name'     => 'deal|amount',
				'label'    => __( 'Deal Amount', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'deal|pipeline_desc',
				'label'    => __( 'Pipeline Name', 'formscrm' ),
				'required' => false,
			);

			// v2-only deal fields.
			if ( 'v2' === $this->api_version ) {
				$fields[] = array(
					'name'     => 'deal|pipeline_id',
					'label'    => __( 'Pipeline ID', 'formscrm' ),
					'tooltip'  => __( 'Numeric ID of the pipeline.', 'formscrm' ),
					'required' => false,
				);

				$fields[] = array(
					'name'     => 'deal|pipeline_stage_desc',
					'label'    => __( 'Pipeline Stage Name', 'formscrm' ),
					'tooltip'  => __( 'Name of the pipeline stage.', 'formscrm' ),
					'required' => false,
				);
			}

			$fields[] = array(
				'name'     => 'deal|product_skus',
				'label'    => __( 'Product SKUs in Opportunity (separated by comma)', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'deal|tags',
				'label'    => __( 'Deal tags (separated by comma)', 'formscrm' ),
				'required' => false,
			);

			$fields[] = array(
				'name'     => 'deal|expected_closed_date_days',
				'label'    => __( 'Expected Closure Date in Days', 'formscrm' ),
				'required' => false,
			);
		}

		// Custom fields fetched via API.
		$fields = array_merge( $fields, $this->get_custom_fields( $module_slug, $apikey ) );

		return $fields;
	}

	/**
	 * Creates an entry for given module of a CRM.
	 *
	 * @param  array $settings   Settings from Gravity Forms options.
	 * @param  array $merge_vars Array of values for the entry.
	 * @return array             Status, message and id.
	 */
	public function create_entry( $settings, $merge_vars ) {
		$this->settings    = $settings;
		$apikey            = isset( $settings['fc_crm_apipassword'] ) ? $settings['fc_crm_apipassword'] : '';
		$module            = isset( $settings['fc_crm_module'] ) ? $settings['fc_crm_module'] : 'Contacts';
		$contact           = array();
		$deal              = array();
		$deal_product_skus = '';
		$deal_tags         = '';
		$last_module       = 'contact';

		$module = sanitize_title( $module );
		$module = str_replace( '-deals', '', $module );

		// Login.
		$login = $this->login( $settings );
		if ( false === $login || ( is_array( $login ) && 'error' === $login['status'] ) ) {
			return array(
				'status'  => 'error',
				'message' => is_array( $login ) ? $login['message'] : __( 'Login failed.', 'formscrm' ),
			);
		}

		$this->parse_merge_vars( $merge_vars, $contact, $deal, $deal_product_skus, $deal_tags );

		// Clean tags blank.
		if ( ! empty( $contact['tags'] ) && is_array( $contact['tags'] ) ) {
			$contact_tags    = array_map( 'trim', $contact['tags'] );
			$contact['tags'] = array_values( array_filter( $contact_tags ) );
		}

		$this->contact = $contact;
		$result        = $this->create_or_update_entry( $merge_vars, $module );

		if ( 'ok' === $result['status'] ) {
			$contact_id      = isset( $result['data']['id'] ) ? $result['data']['id'] : '';
			$response_result = array(
				'status'  => 'ok',
				'message' => 'success',
				'id'      => $contact_id,
			);

			// Create deal linked to the contact/company.
			if ( ! empty( $deal ) ) {
				if ( ! empty( $deal_product_skus ) ) {
					$res_products = $this->extract_deal_products( $deal_product_skus, $apikey );
					if ( ! empty( $res_products['data'] ) ) {
						$deal['amount'] = ! empty( $res_products['total'] ) ? $res_products['total'] : 0;
						if ( 'v2' === $this->api_version ) {
							$deal['products'] = $res_products['data'];
						}
					}
				}

				if ( 'v2' === $this->api_version ) {
					if ( 'contacts' === $module ) {
						$deal['contact_id'] = (int) $contact_id;
					} elseif ( 'companies' === $module ) {
						$deal['company_id'] = (int) $contact_id;
					}
					$deal['amount'] = isset( $deal['amount'] ) ? $deal['amount'] : 0;
					$result         = $this->request( 'deals/', $deal, $apikey, 'POST', $this->api_version );
				} else {
					$key  = 'contacts' === $module ? 'contact' : 'company';
					$slug = 'contacts' === $module ? 'contacts' : 'companies';

					$deal[ $key ]   = "https://api.clientify.net/v1/$slug/$contact_id/";
					$deal['amount'] = isset( $deal['amount'] ) ? $deal['amount'] : 0;
					$result         = $this->request( 'deals', $deal, $apikey, 'POST', 'v1' );
				}

				if ( 'ok' === $result['status'] ) {
					$response_result['id'] = sprintf(
						/* translators: %1$s: Contact ID, %2$s: Deal ID */
						__( 'Contact %1$s | Deal %2$s', 'formscrm' ),
						$contact_id,
						$result['data']['id']
					);
				}

				// Add tags to deal.
				if ( ! empty( $deal_tags ) && isset( $result['data']['id'] ) ) {
					$deal_tags_raw = explode( ',', $deal_tags );
					$deal_id       = $result['data']['id'];

					foreach ( $deal_tags_raw as $deal_tag ) {
						$deal_tags_api = array(
							'name' => sanitize_text_field( $deal_tag ),
						);

						$result_tag = $this->request( 'deals/' . $deal_id . '/tags/', $deal_tags_api, $apikey, 'POST', $this->api_version );

						if ( 'ok' !== $result_tag['status'] ) {
							$result_deal_tag = sprintf(
								/* translators: %s: Tag name */
								__( 'Tag %s not added to deal', 'formscrm' ),
								$deal_tag,
							);
						} else {
							$result_deal_tag = sprintf(
								/* translators: %s: Tag name */
								__( 'Tag %s added to deal', 'formscrm' ),
								$deal_tag,
							);
						}
						$response_result['message'] .= ' ' . $result_deal_tag;
					}
				}

				// Add products to deal (v1 only — v2 sends products in the deal payload).
				if ( 'v1' === $this->api_version && ! empty( $res_products['data'] ) && isset( $result['data']['id'] ) ) {
					$result                      = $this->request( 'deals/' . $result['data']['id'] . '/products/', $res_products['data'], $apikey, 'PUT', 'v1' );
					$response_result['message'] .= ' ' . ( isset( $result['message'] ) ? $result['message'] : '' ) . '.';
				}

				$last_module = 'deal';
			}
		} else {
			$message         = isset( $result['data'] ) ? $result['data'] : '';
			$response_result = array(
				'status'  => 'error',
				'message' => $message,
				'url'     => isset( $result['url'] ) ? $result['url'] : '',
				'query'   => isset( $result['query'] ) ? $result['query'] : '',
			);
		}

		$response_result['module'] = $last_module;
		return $response_result;
	}

	/**
	 * Returns custom fields from Clientify API.
	 *
	 * @param string $module_slug Sanitized module slug.
	 * @param string $apikey      API key.
	 * @return array
	 */
	private function get_custom_fields( $module_slug, $apikey ) {
		$fields = array();

		// Module type slugs matched against the content_type prefix (before " | ").
		$module_type_slugs = array(
			'contacts'        => array( 'contacts' ),
			'companies'       => array( 'companies' ),
			'contacts-deals'  => array( 'contacts', 'deals' ),
			'companies-deals' => array( 'companies', 'deals' ),
		);

		$api_version = $this->api_version;
		$result_api  = $this->request( 'custom-fields/', array(), $apikey, 'GET', $api_version );
		if ( isset( $result_api['status'] ) && 'ok' === $result_api['status'] && isset( $result_api['data']['results'] ) ) {
			foreach ( $result_api['data']['results'] as $custom_field ) {
				// Extract the type slug from content_type (e.g. "deals | oportunidad" → "deals").
				$type_slug = trim( explode( '|', $custom_field['content_type'] )[0] );

				if ( ! isset( $module_type_slugs[ $module_slug ] ) || ! in_array( $type_slug, $module_type_slugs[ $module_slug ], true ) ) {
					continue;
				}

				$key  = 'deals' === $type_slug ? 'deal|' : '';
				$key .= 'custom_fields|' . $custom_field['name'];

				$label  = 'deals' === $type_slug ? __( 'Deal', 'formscrm' ) . ': ' : '';
				$label .= $custom_field['name'];

				$fields[] = array(
					'name'     => $key,
					'label'    => $label,
					'required' => false,
				);
			}
		}
		return $fields;
	}

	/**
	 * Extracts deal products from a string of SKUs.
	 *
	 * @param string $deal_product_skus The string of SKUs separated by commas.
	 * @param string $apikey            The API key.
	 * @return array The array of deal products.
	 */
	private function extract_deal_products( $deal_product_skus, $apikey ) {
		$skus          = explode( ',', $deal_product_skus );
		$deal_products = array();
		$deal_total    = 0;

		foreach ( $skus as $sku ) {
			$sku = trim( $sku );
			if ( 'v2' === $this->api_version ) {
				$res_product = $this->request( 'products/?sku=' . $sku, array(), $apikey, 'GET', $this->api_version );
				if ( 'ok' === $res_product['status'] && isset( $res_product['data']['results'][0]['id'] ) ) {
					$product       = $res_product['data']['results'][0];
					$product_price = ! empty( $product['price'] ) ? (float) $product['price'] : 0;

					$deal_products[] = array(
						'product_id' => $product['id'],
						'price'      => $product_price,
						'quantity'   => 1,
					);
					$deal_total     += $product_price;
				}
			} else {
				$res_product = $this->request( 'products/?sku=' . $sku, array(), $apikey, 'GET', $this->api_version );
				if ( 'ok' === $res_product['status'] && isset( $res_product['data']['results'][0]['id'] ) ) {
					$product       = $res_product['data']['results'][0];
					$product_price = ! empty( $product['price'] ) ? (float) $product['price'] : 0;

					$deal_products[] = array(
						'product'  => $product['id'],
						'quantity' => 1,
					);
					$deal_total     += $product_price;
				}
			}
		}

		return array(
			'status' => 'ok',
			'data'   => $deal_products,
			'total'  => $deal_total,
		);
	}

	/**
	 * Builds the merge_vars into structured contact and deal arrays.
	 *
	 * @param array  $merge_vars        Array of field name/value pairs.
	 * @param array  $contact           Contact array passed by reference.
	 * @param array  $deal              Deal array passed by reference.
	 * @param string $deal_product_skus Deal product SKUs string passed by reference.
	 * @param string $deal_tags         Deal tags string passed by reference.
	 */
	private function parse_merge_vars( $merge_vars, &$contact, &$deal, &$deal_product_skus, &$deal_tags ) {
		foreach ( $merge_vars as $element ) {
			if ( is_array( $element['value'] ) ) {
				$element['value'] = implode( ',', $element['value'] );
			}
			if ( strpos( $element['name'], '|' ) && 0 === strpos( $element['name'], 'deal|custom_fields' ) ) {
				if ( '' !== $element['value'] ) {
					$custom_field            = explode( '|', $element['name'] );
					$deal['custom_fields'][] = array(
						'field' => $custom_field[2],
						'value' => $element['value'],
					);
				}
			} elseif ( strpos( $element['name'], '|' ) && 0 === strpos( $element['name'], 'deal' ) ) {
				$this->parse_deal_field( $element, $deal, $deal_product_skus, $deal_tags );
			} elseif ( strpos( $element['name'], '|' ) && 0 === strpos( $element['name'], 'custom_fields' ) ) {
				if ( '' !== $element['value'] ) {
					$custom_field               = explode( '|', $element['name'] );
					$contact['custom_fields'][] = array(
						'field' => $custom_field[1],
						'value' => $element['value'],
					);
				}
			} elseif ( strpos( $element['name'], '|' ) && 0 === strpos( $element['name'], 'emails' ) ) {
				$email               = explode( '|', $element['name'] );
				$contact['emails'][] = array(
					'type'  => (int) $email[1],
					'email' => $element['value'],
				);
			} elseif ( strpos( $element['name'], '|' ) && 0 === strpos( $element['name'], 'phones' ) ) {
				$phone               = explode( '|', $element['name'] );
				$contact['phones'][] = array(
					'type'  => (int) $phone[1],
					'phone' => $element['value'],
				);
			} elseif ( strpos( $element['name'], '|' ) && 0 === strpos( $element['name'], 'addresses' ) ) {
				$address_field                                = explode( '|', $element['name'] );
				$contact['addresses'][0][ $address_field[1] ] = $element['value'];
			} elseif ( strpos( $element['name'], '|' ) && 0 === strpos( $element['name'], 'websites' ) ) {
				$website_field = explode( '|', $element['name'] );
				$website_type  = 5;
				if ( 'corporate' === $website_field[1] ) {
					$website_type = 1;
				} elseif ( 'personal' === $website_field[1] ) {
					$website_type = 2;
				} elseif ( 'blog' === $website_field[1] ) {
					$website_type = 3;
				} elseif ( 'other' === $website_field[1] ) {
					$website_type = 4;
				}
				$contact['websites'][] = array(
					'type'    => $website_type,
					'website' => $element['value'],
				);
			} elseif ( 'tags' === $element['name'] && false !== strpos( $element['value'], ',' ) ) {
				$contact[ $element['name'] ] = explode( ',', $element['value'] );
			} elseif ( 'tags' === $element['name'] && false === is_array( $element['value'] ) ) {
				$contact[ $element['name'] ] = array( $element['value'] );
			} elseif ( 'gdpr_accept' === $element['name'] || 'disclaimer' === $element['name'] ) {
				$contact[ $element['name'] ] = empty( $element['value'] ) ? false : true;
			} elseif ( 'birthday' === $element['name'] ) {
				// Normalize birthday date format to YYYY-MM-DD.
				$normalized_date = formscrm_normalize_date_format( $element['value'] );
				if ( false !== $normalized_date ) {
					$contact[ $element['name'] ] = $normalized_date;
				}
			} else {
				$contact[ $element['name'] ] = $element['value'];
			}
		}

		// Clean tags blank.
		if ( ! empty( $contact['tags'] ) && is_array( $contact['tags'] ) ) {
			$contact_tags    = array_map( 'trim', $contact['tags'] );
			$contact['tags'] = array_values( array_filter( $contact_tags ) );
		}

		// If we are using the v2 API, then move 'email' inside the 'emails' array as type 4 (Main).
		//
		// NOTE: it isn't confirmed whether Clientify's own server-side dedup on repeated
		// emails (used when fc_crm_merge_entry is unset) still triggers once the email is
		// nested here instead of being a top-level field. Until that's confirmed, configuring
		// a merge strategy (fc_crm_merge_entry) is the only guaranteed way to avoid duplicates
		// — see https://github.com/closemarketing/formscrm/issues/286.
		if ( 'v2' === $this->api_version && ! empty( $contact['email'] ) ) {
			$contact['emails'][] = array(
				'type'  => 4,
				'email' => $contact['email'],
			);
			unset( $contact['email'] );
		}

		$this->contact = $contact;
	}

	/**
	 * Parses a deal| prefixed field into the deal array.
	 *
	 * @param array  $element           The field element with 'name' and 'value'.
	 * @param array  $deal              Deal array passed by reference.
	 * @param string $deal_product_skus Deal product SKUs string passed by reference.
	 * @param string $deal_tags         Deal tags string passed by reference.
	 */
	private function parse_deal_field( $element, &$deal, &$deal_product_skus, &$deal_tags ) {
		if ( 'deal|product_skus' === $element['name'] ) {
			$deal_product_skus = $element['value'];
		} elseif ( 'deal|tags' === $element['name'] ) {
			$deal_tags = $element['value'];
		} elseif ( 'deal|expected_closed_date_days' === $element['name'] ) {
			$deal['expected_closed_date'] = gmdate( 'Y-m-d', strtotime( '+' . (int) $element['value'] . ' days' ) );
		} elseif ( 'deal|pipeline_id' === $element['name'] ) {
			$deal['pipeline_id'] = (int) $element['value'];
		} elseif ( 'deal|pipeline_desc' === $element['name'] ) {
			$deal['pipeline_desc'] = $element['value'];
		} elseif ( 'deal|pipeline_stage_desc' === $element['name'] ) {
			$deal['pipeline_stage_desc'] = $element['value'];
		} else {
			$deal_field             = explode( '|', $element['name'] );
			$deal[ $deal_field[1] ] = $element['value'];
		}
	}

	/**
	 * Returns phone and email fields.
	 *
	 * @return array
	 */
	private function get_fields_email_phones() {
		$fields = array();

		// Email types: 1=Work, 2=Personal, 3=Other, 4=Main.
		$email_types = array(
			1 => __( 'Work', 'formscrm' ),
			2 => __( 'Personal', 'formscrm' ),
			3 => __( 'Other', 'formscrm' ),
			4 => __( 'Main', 'formscrm' ),
		);

		array_walk(
			$email_types,
			function ( $type, $key ) use ( &$fields ) {
				$fields[] = array(
					'name'     => 'emails|' . $key,
					'label'    => __( 'Email', 'formscrm' ) . ' ' . $type,
					'required' => false,
				);
			}
		);

		// Phone types: Main, Mobile, Work, Home, Fax, Other.
		$phone_types = array(
			1 => __( 'Main', 'formscrm' ),
			2 => __( 'Mobile', 'formscrm' ),
			3 => __( 'Work', 'formscrm' ),
			4 => __( 'Home', 'formscrm' ),
			5 => __( 'Fax', 'formscrm' ),
			6 => __( 'Other', 'formscrm' ),
		);

		array_walk(
			$phone_types,
			function ( $type, $key ) use ( &$fields ) {
				$fields[] = array(
					'name'     => 'phones|' . $key,
					'label'    => __( 'Phone', 'formscrm' ) . ' ' . $type,
					'required' => false,
				);
			}
		);

		return $fields;
	}

	/**
	 * Returns address fields.
	 *
	 * @return array
	 */
	private function get_fields_addresses() {
		return array(
			array(
				'name'     => 'addresses|street',
				'label'    => __( 'Address Street', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'addresses|city',
				'label'    => __( 'Address City', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'addresses|state',
				'label'    => __( 'Address State', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'addresses|country',
				'label'    => __( 'Address Country', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'addresses|postal_code',
				'label'    => __( 'Address Postal Code', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'addresses|type',
				'label'    => __( 'Address Type', 'formscrm' ),
				'tooltip'  => __( 'Type of address. Use: 1=Work,2=Home,3=Billing,4=Other,5=Main.', 'formscrm' ),
				'required' => false,
			),
		);
	}

	/**
	 * Returns website fields.
	 *
	 * @return array
	 */
	private function get_fields_websites() {
		return array(
			array(
				'name'     => 'websites|corporate',
				'label'    => __( 'Corporate Website', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'websites|personal',
				'label'    => __( 'Personal Website', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'websites|blog',
				'label'    => __( 'Blog Website', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'websites|other',
				'label'    => __( 'Other Website', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'websites|main',
				'label'    => __( 'Main Website', 'formscrm' ),
				'required' => false,
			),
		);
	}

	/**
	 * Returns social media fields.
	 *
	 * @return array
	 */
	private function get_fields_social() {
		return array(
			array(
				'name'     => 'picture_url',
				'label'    => __( 'Picture URL', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'pinterest_url',
				'label'    => __( 'URL of the Pinterest', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'twitter_url',
				'label'    => __( 'URL of the twitter', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'facebook_url',
				'label'    => __( 'url of the facebook', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'linkedin_url',
				'label'    => __( 'URL of the Linkedin', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'googleplus_url',
				'label'    => __( 'URL of the Google Plus', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'foursquare_url',
				'label'    => __( 'Foursquare id', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'klout_url',
				'label'    => __( 'url of the klout picture', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'skype_username',
				'label'    => __( 'Skype username', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'twitter_id',
				'label'    => __( 'Id of the contact in twitter', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'google_id',
				'label'    => __( 'Google id', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'facebook_id',
				'label'    => __( 'Facebook id', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'linkedin_id',
				'label'    => __( 'Linkedin user id', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'facebook_picture_url',
				'label'    => __( 'url of the facebook picture', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'twitter_picture_url',
				'label'    => __( 'url of the twitter picture', 'formscrm' ),
				'required' => false,
			),
			array(
				'name'     => 'linkedin_picture_url',
				'label'    => __( 'url of the Linkedin picture', 'formscrm' ),
				'required' => false,
			),
		);
	}

	/**
	 * Sends a request to Clientify API.
	 *
	 * @param string $module      URL path for the API endpoint (e.g. 'me/', 'contacts/').
	 * @param array  $params      Params to send. In GET requests, used as query string fields.
	 * @param string $apikey      API authentication token.
	 * @param string $method      HTTP method: GET, POST, PUT, etc.
	 * @param string $api_version API version: 'v2' or 'v1'.
	 * @return array 'status' => 'ok'|'error', 'data' => response or error message.
	 */
	private function request( $module, $params = array(), $apikey = '', $method = 'POST', $api_version = 'v2' ) {
		if ( ! $apikey ) {
			return array(
				'status' => 'error',
				'data'   => 'No API Key',
			);
		}

		$base_url          = 'v1' === $api_version ? 'https://api.clientify.net/v1/' : 'https://api-plus.clientify.com/v2/';
		$fallback_base_url = 'https://api.clientify.com/v1/';
		$url               = $base_url . strtolower( $module );
		$args              = array(
			'headers' => array(
				'Authorization' => 'Token ' . $apikey,
			),
			'method'  => $method,
			'timeout' => 120,
		);

		if ( 'GET' !== $method && ! empty( $params ) ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $params );
		}

		// Fields in query. The v2 API requires a `fields` param on every GET request.
		if ( 'GET' === $method ) {
			if ( 'v2' === $api_version && empty( $params['fields'] ) ) {
				$params['fields'] = 'id';
			}
			if ( ! empty( $params ) ) {
				$url .= '?' . http_build_query( $params );
			}
		}

		$next              = true;
		$results_value     = array();
		$used_fallback_url = false;

		while ( $next ) {
			$result        = wp_remote_request( $url, $args );
			$response_code = (int) wp_remote_retrieve_response_code( $result );
			$body_raw      = wp_remote_retrieve_body( $result );
			$results       = json_decode( $body_raw, true );
			$code          = (int) round( $response_code / 100, 0 );

			if ( 2 !== $code ) {
				// Temporary Clientify-support workaround: api.clientify.net occasionally returns
				// a 504 Gateway Timeout on any method (GET/POST/PATCH/DELETE). Retry once against
				// the api.clientify.com fallback before giving up. Remove once Clientify confirms
				// the issue on api.clientify.net is fixed.
				//
				// A 504 on a write doesn't prove the mutation failed on Clientify's end, so
				// retrying here risks a duplicate record (contact, update, deal, tag). That risk
				// is accepted across the board: losing the submission entirely is worse.
				if ( 'v1' === $api_version && 504 === $response_code && ! $used_fallback_url ) {
					$failed_url        = $url;
					$used_fallback_url = true;
					$url               = str_replace( $base_url, $fallback_base_url, $url );
					$args['timeout']   = 30;
					// Logged unconditionally (not via formscrm_error_admin_message, which is a
					// no-op outside WP_DEBUG) so fallback usage is visible in production too.
					error_log( 'FORMSCRM: Clientify API v1 returned 504 on api.clientify.net for ' . $method . ' ' . $failed_url . ', retrying with api.clientify.com fallback.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					continue;
				}

				$message = $this->build_error_message( $result, $body_raw );
				formscrm_error_admin_message( 'ERROR', $message );
				$out = array(
					'status' => 'error',
					'data'   => $message,
				);
				if ( 'GET' !== $method ) {
					$out['url']   = $url;
					$out['query'] = wp_json_encode( $params );
				}
				return $out;
			}

			if ( 'GET' === $method && isset( $results['results'] ) ) {
				$results_value = array_merge( $results_value, $results['results'] );
			}

			if ( 'GET' === $method && ! empty( $results['next'] ) ) {
				$url = $results['next'];
			} else {
				$next = false;
				if ( 'GET' === $method && ! empty( $results_value ) ) {
					$results['results'] = $results_value;
				}
			}
		}

		return array(
			'status' => 'ok',
			'data'   => 'GET' === $method ? $results : json_decode( $body_raw, true ),
		);
	}

	/**
	 * List fields for search entry for given module of a CRM
	 *
	 * @param  string $module Module to get fields from.
	 * @return array Array of mudules
	 */
	public function list_fields_search_entry( ?string $module = 'Contacts' ): array {
		$module = sanitize_title( $module );
		$fields = array();

		if ( 'contacts' === $module || 'contacts-deals' === $module ) {
			$fields = array(
				array(
					'name'     => 'email',
					'value'    => 'email',
					'label'    => __( 'Email Main', 'formscrm' ),
					'required' => false,
				),
				array(
					'name'     => 'taxpayer_identification_number',
					'value'    => 'taxpayer_identification_number',
					'label'    => __( 'Taxpayer Identification number', 'formscrm' ),
					'required' => false,
				),
				array(
					'name'     => 'phone',
					'value'    => 'phone',
					'label'    => __( 'Phone Main', 'formscrm' ),
					'required' => false,
				),
			);
		} elseif ( 'companies' === $module || 'companies-deals' === $module ) {
			$fields = array(
				array(
					'name'     => 'business_name',
					'value'    => 'business_name',
					'label'    => __( 'Company Name', 'formscrm' ),
					'required' => false,
				),
				array(
					'name'     => 'taxpayer_identification_number',
					'value'    => 'taxpayer_identification_number',
					'label'    => __( 'Taxpayer Identification Number', 'formscrm' ),
					'required' => false,
				),
			);
		}

		return $fields;
	}

	/**
	 * Check if an entry exists and create or update it.
	 *
	 * @param array  $data   Raw merge vars from form.
	 * @param string $module CRM module slug (contacts, companies).
	 * @return array
	 */
	public function create_or_update_entry( array $data, string $module ): array {

		$apikey       = isset( $this->settings['fc_crm_apipassword'] ) ? $this->settings['fc_crm_apipassword'] : '';
		$search_field = isset( $this->settings['fc_crm_merge_entry'] ) ? $this->settings['fc_crm_merge_entry'] : '';
		$endpoint     = $module . '/';
		$data_array   = array_column( $data, 'value', 'name' );

		// If no merge field configured, just create.
		if ( empty( $search_field ) || empty( $data_array[ $search_field ] ) ) {
			$this->apply_create_only_defaults();
			$endpoint          .= '?force_insert=true';
			$result             = $this->request( $endpoint, $this->contact, $apikey, 'POST', $this->api_version );
			$result['action']   = 'created';
			$result['strategy'] = 'none';
			return $result;
		}

		$search_value = $data_array[ $search_field ];
		$query_param  = $this->determine_search_by( $search_field );

		// Search existing entry by field.
		$search_params = array( $query_param => $search_value );

		if ( 'v2' === $this->api_version && 'query' === $query_param ) {
			// A fields-less v2 GET defaults to `fields=id` (see request()), which
			// would leave every result with nothing to verify an exact match
			// against. Request the field the match is checked against too.
			$exact_match_fields = array( 'id', $this->response_key_for_search_field( $search_field ) );
			if ( 'email' === $search_field ) {
				$exact_match_fields[] = 'emails';
			}
			if ( 'taxpayer_identification_number' === $search_field && '' !== $this->taxpayer_custom_field_name() ) {
				$exact_match_fields[] = 'custom_fields';
			}
			$search_params['fields'] = implode( ',', $exact_match_fields );
		}

		$search_result = $this->request( $endpoint, $search_params, $apikey, 'GET', $this->api_version );
		$entry_id      = null;
		$candidates    = array();

		if ( 'ok' === $search_result['status'] && ! empty( $search_result['data']['results'] ) ) {
			$results    = $search_result['data']['results'];
			$candidates = $results;

			// The v2 API never returns taxpayer_identification_number (it is not in its
			// allowed fields), so the exact match below would never find anything and the
			// contact would be created again, getting a 409 from Clientify. Read it from
			// a custom field that mirrors it, if the site configured one, or else from
			// the v1 contact.
			if ( 'v2' === $this->api_version && 'taxpayer_identification_number' === $search_field ) {
				$results = $this->add_taxpayer_number( $results, $endpoint, $apikey );
			}

			// 'query' performs a substring search on Clientify's side (e.g. searching
			// "molina@gmail.com" can match "aestepamolina@gmail.com"), so results[0]
			// can't be trusted as an exact match before overwriting an existing record.
			// Fields with their own dedicated query param (e.g. 'phone') are assumed
			// to already be exact server-side filters and are used as-is.
			if ( 'query' === $query_param ) {
				$entry_id = $this->find_exact_match_id( $results, $search_field, $search_value );
			} else {
				$entry_id = $results[0]['id'];
			}
		}

		if ( null !== $entry_id ) {
			// Entry exists: update.
			$this->preserve_existing_owner( $endpoint, $data_array, $apikey, $entry_id );
			$result             = $this->request( $endpoint . $entry_id . '/', $this->contact, $apikey, 'PATCH', $this->api_version );
			$result['action']   = 'updated';
			$result['strategy'] = $search_field . ': ' . $search_value;
			return $result;
		}

		// No (exact) match found: create. Without force_insert, the v2 API merges
		// by email server-side, so keep the owner of an existing contact.
		$this->preserve_existing_owner( $endpoint, $data_array, $apikey );
		$contact_to_update = $this->contact;
		$this->apply_create_only_defaults();
		$result             = $this->request( $endpoint, $this->contact, $apikey, 'POST', $this->api_version );
		$result['action']   = 'created';
		$result['strategy'] = $search_field . ': ' . $search_value;

		// Clientify answers 409 when the contact already exists (same tax number or
		// email) even though the exact match above found nothing, e.g. because the
		// search field can't be read back from the API. Update that contact instead
		// of leaving the submission in the error log.
		if ( 'error' === $result['status'] && 0 === strpos( (string) $result['data'], 'HTTP 409' ) ) {
			$conflict_id = $this->find_conflicting_entry_id( $endpoint, $data_array, $candidates, $apikey );

			if ( null !== $conflict_id ) {
				$result             = $this->request( $endpoint . $conflict_id . '/', $contact_to_update, $apikey, 'PATCH', $this->api_version );
				$result['action']   = 'updated';
				$result['strategy'] = $search_field . ': ' . $search_value . ' (after 409)';
			}
		}

		return $result;
	}

	/**
	 * Finds the entry a 409 Conflict refers to. An exact, single email match wins;
	 * otherwise the merge search is trusted only when it returned one candidate.
	 * Never picks between several candidates.
	 *
	 * @param string $endpoint   Module endpoint with trailing slash (e.g. 'contacts/').
	 * @param array  $data_array Submitted values keyed by CRM field name.
	 * @param array  $candidates Results of the merge-field search.
	 * @param string $apikey     API authentication token.
	 * @return string|int|null
	 */
	private function find_conflicting_entry_id( string $endpoint, array $data_array, array $candidates, string $apikey ) {
		$email = isset( $data_array['email'] ) ? trim( (string) $data_array['email'] ) : '';

		if ( '' !== $email ) {
			$params = array( 'query' => $email );
			if ( 'v2' === $this->api_version ) {
				$params['fields'] = 'id,email,emails';
			}

			$search = $this->request( $endpoint, $params, $apikey, 'GET', $this->api_version );
			if ( 'ok' === $search['status'] && ! empty( $search['data']['results'] ) ) {
				$entry_id = $this->find_exact_match_id( $search['data']['results'], 'email', $email );
				if ( null !== $entry_id ) {
					return $entry_id;
				}
			}
		}

		if ( 1 === count( $candidates ) && ! empty( $candidates[0]['id'] ) ) {
			return $candidates[0]['id'];
		}

		return null;
	}

	/**
	 * Filters the Clientify API version used for the connection.
	 *
	 * @param string $api_version Detected API version: 'v1' or 'v2'.
	 * @param array  $settings    Connection settings.
	 * @return string
	 */
	private function filter_api_version( string $api_version, array $settings ): string {
		/**
		 * Filters the Clientify API version. Lets a site pin 'v1' or 'v2' instead of
		 * relying on the auto-detection, which depends on a field Clientify no longer
		 * returns. Any other value is ignored.
		 *
		 * Example: add_filter( 'formscrm_clientify_api_version', fn() => 'v1' );
		 *
		 * @param string $api_version Detected API version.
		 * @param array  $settings    Connection settings.
		 */
		$filtered = apply_filters( 'formscrm_clientify_api_version', $api_version, $settings );

		return in_array( $filtered, array( 'v1', 'v2' ), true ) ? $filtered : $api_version;
	}

	/**
	 * Keeps the owner of an existing contact when writing to it through the v2 API.
	 *
	 * Some accounts report that v2 reassigns a merged or updated contact to the API
	 * key's user when no owner is sent. Sending the current owner back keeps it. The
	 * owner is read by id when the contact is known, otherwise by a single exact
	 * email match. Does nothing when the form maps an owner, on v1 or for companies.
	 *
	 * @param string          $endpoint   Module endpoint with trailing slash (e.g. 'contacts/').
	 * @param array           $data_array Submitted values keyed by CRM field name.
	 * @param string          $apikey     API authentication token.
	 * @param string|int|null $entry_id   Id of the contact being updated, when known.
	 */
	private function preserve_existing_owner( string $endpoint, array $data_array, string $apikey, $entry_id = null ): void {
		if ( 'v2' !== $this->api_version || 'contacts/' !== $endpoint ) {
			return;
		}

		if ( isset( $this->contact['owner'] ) && '' !== trim( (string) $this->contact['owner'] ) ) {
			return;
		}

		$contact = null;

		if ( null !== $entry_id ) {
			// The contact is known: read its owner directly, whatever email was submitted.
			$detail = $this->request( $endpoint . $entry_id . '/', array( 'fields' => 'id,owner' ), $apikey, 'GET', $this->api_version );
			if ( 'ok' === $detail['status'] && is_array( $detail['data'] ) ) {
				$contact = $detail['data'];
			}
		} else {
			$contact = $this->find_contact_by_exact_email( $endpoint, $data_array, $apikey );
		}

		if ( null !== $contact && isset( $contact['owner'] ) && is_scalar( $contact['owner'] ) && '' !== trim( (string) $contact['owner'] ) ) {
			$this->contact['owner'] = $contact['owner'];
		}
	}

	/**
	 * Finds the single contact whose email exactly matches the submitted one,
	 * returning its id and owner, or null when there is none or more than one.
	 *
	 * @param string $endpoint   Module endpoint with trailing slash (e.g. 'contacts/').
	 * @param array  $data_array Submitted values keyed by CRM field name.
	 * @param string $apikey     API authentication token.
	 * @return array|null
	 */
	private function find_contact_by_exact_email( string $endpoint, array $data_array, string $apikey ) {
		$email = isset( $data_array['email'] ) ? trim( (string) $data_array['email'] ) : '';
		if ( '' === $email ) {
			return null;
		}

		$search = $this->request(
			$endpoint,
			array(
				'query'  => $email,
				'fields' => 'id,email,emails,owner',
			),
			$apikey,
			'GET',
			$this->api_version
		);
		if ( 'ok' !== $search['status'] || empty( $search['data']['results'] ) || ! is_array( $search['data']['results'] ) ) {
			return null;
		}

		$matches = array();
		foreach ( $search['data']['results'] as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			if ( $this->entry_field_matches( $entry, 'email', $email ) || $this->entry_emails_array_matches( $entry, $email ) ) {
				$matches[] = $entry;
			}
		}

		return 1 === count( $matches ) ? $matches[0] : null;
	}

	/**
	 * Applies defaults that must only be sent when creating a brand-new contact —
	 * never on an update, where they would silently overwrite a value the CRM
	 * user (or a previous submission) had already set intentionally.
	 */
	private function apply_create_only_defaults(): void {
		// Default marketing status to 2 (Marketing Contact) if not set (v2 only).
		if ( 'v2' === $this->api_version && ! isset( $this->contact['marketing_status'] ) ) {
			$this->contact['marketing_status'] = 2;
		}
	}

	/**
	 * From a substring-search result set, returns the id of the single entry
	 * whose value for $search_field exactly matches $search_value. Returns null
	 * when there is no exact match, or more than one — an ambiguous match is
	 * never auto-selected for update.
	 *
	 * @param array  $results      Raw 'results' array from the search request.
	 * @param string $search_field Field ID from list_fields_search_entry().
	 * @param string $search_value Value being searched for.
	 * @return string|int|null
	 */
	private function find_exact_match_id( array $results, string $search_field, string $search_value ) {
		$response_key = $this->response_key_for_search_field( $search_field );
		$matches      = array();

		foreach ( $results as $entry ) {
			if ( 'taxpayer_identification_number' === $search_field ) {
				$is_match = $this->taxpayer_number_matches( $entry, $response_key, $search_value );
			} else {
				$is_match = $this->entry_field_matches( $entry, $response_key, $search_value )
					|| ( 'email' === $search_field && $this->entry_emails_array_matches( $entry, $search_value ) );
			}

			if ( $is_match ) {
				$matches[] = $entry;
			}
		}

		return 1 === count( $matches ) ? $matches[0]['id'] : null;
	}

	/**
	 * Name of the Clientify custom field that mirrors the tax number, or an empty
	 * string when the site has none. FormsCRM is used on many sites and none of
	 * them is assumed to have such a field, so it is opt-in through a filter.
	 *
	 * Example: add_filter( 'formscrm_clientify_taxpayer_custom_field', fn() => 'NIF' );
	 *
	 * @return string
	 */
	private function taxpayer_custom_field_name(): string {
		/**
		 * Filters the name of the Clientify custom field that holds the same value as the
		 * contact's taxpayer_identification_number. The v2 API doesn't return the native
		 * field, but it does return custom fields, so this lets the merge strategy verify
		 * an exact match without the v1 API.
		 *
		 * @param string $field_name Custom field name as shown in Clientify. Empty to disable.
		 * @param array  $settings   Feed settings.
		 */
		$field_name = apply_filters( 'formscrm_clientify_taxpayer_custom_field', '', $this->settings );

		return is_string( $field_name ) ? trim( $field_name ) : '';
	}

	/**
	 * Adds taxpayer_identification_number to each v2 search result that lacks it.
	 * It is taken from the configured custom field when the result has it, which
	 * costs no extra request, and otherwise from the v1 contact. Only the first few
	 * candidates are read from v1: a tax number identifies one person, so a long
	 * list is a sign of a too-broad substring match and is never auto-selected.
	 *
	 * @param array  $results  Raw 'results' array from the v2 search request.
	 * @param string $endpoint Module endpoint with trailing slash (e.g. 'contacts/').
	 * @param string $apikey   API authentication token.
	 * @return array Results with taxpayer_identification_number filled in when known.
	 */
	private function add_taxpayer_number( array $results, string $endpoint, string $apikey ): array {
		$custom_field = $this->taxpayer_custom_field_name();
		$checked      = 0;

		foreach ( $results as $index => $entry ) {
			if ( isset( $entry['taxpayer_identification_number'] ) || empty( $entry['id'] ) ) {
				continue;
			}

			$from_custom_field = $this->custom_field_value( $entry, $custom_field );
			if ( '' !== $from_custom_field ) {
				$results[ $index ]['taxpayer_identification_number'] = $from_custom_field;
				continue;
			}

			if ( $checked >= 5 ) {
				continue;
			}
			++$checked;

			$detail = $this->request( $endpoint . $entry['id'] . '/', array(), $apikey, 'GET', 'v1' );
			if ( 'ok' === $detail['status'] && isset( $detail['data']['taxpayer_identification_number'] ) ) {
				$results[ $index ]['taxpayer_identification_number'] = $detail['data']['taxpayer_identification_number'];
			}
		}

		return $results;
	}

	/**
	 * Value of a custom field in a v2 result entry, or an empty string.
	 *
	 * @param array  $entry Result entry.
	 * @param string $name  Custom field name.
	 * @return string
	 */
	private function custom_field_value( array $entry, string $name ): string {
		if ( '' === $name || empty( $entry['custom_fields'] ) || ! is_array( $entry['custom_fields'] ) ) {
			return '';
		}

		foreach ( $entry['custom_fields'] as $custom_field ) {
			if ( isset( $custom_field['field'], $custom_field['value'] ) && is_scalar( $custom_field['value'] ) && $name === $custom_field['field'] ) {
				return trim( (string) $custom_field['value'] );
			}
		}

		return '';
	}

	/**
	 * Whether a search-result entry's tax number equals a value, ignoring case and
	 * any spaces, dots or dashes (e.g. "50863057-Y" equals "50863057y").
	 *
	 * @param array  $entry Result entry.
	 * @param string $key   Field key to compare.
	 * @param string $value Value to compare against.
	 * @return bool
	 */
	private function taxpayer_number_matches( array $entry, string $key, string $value ): bool {
		if ( ! isset( $entry[ $key ] ) || ! is_scalar( $entry[ $key ] ) ) {
			return false;
		}

		$normalize = static function ( string $number ): string {
			return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $number ) );
		};

		$entry_number = $normalize( (string) $entry[ $key ] );

		return '' !== $entry_number && $entry_number === $normalize( $value );
	}

	/**
	 * Whether a scalar field on a search-result entry exactly matches a value
	 * (case-insensitive, trimmed).
	 *
	 * @param array  $entry Result entry.
	 * @param string $key   Field key to compare.
	 * @param string $value Value to compare against.
	 * @return bool
	 */
	private function entry_field_matches( array $entry, string $key, string $value ): bool {
		return isset( $entry[ $key ] ) && is_scalar( $entry[ $key ] )
			&& 0 === strcasecmp( trim( (string) $entry[ $key ] ), trim( $value ) );
	}

	/**
	 * Whether a search-result entry's nested 'emails' array contains an exact
	 * match for a value — some API responses may carry the matched email there
	 * instead of (or in addition to) a flat 'email' field.
	 *
	 * @param array  $entry Result entry.
	 * @param string $value Value to compare against.
	 * @return bool
	 */
	private function entry_emails_array_matches( array $entry, string $value ): bool {
		if ( empty( $entry['emails'] ) || ! is_array( $entry['emails'] ) ) {
			return false;
		}

		foreach ( $entry['emails'] as $email_entry ) {
			if ( isset( $email_entry['email'] ) && 0 === strcasecmp( trim( (string) $email_entry['email'] ), trim( $value ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Maps a search field ID to the key Clientify actually returns for it in
	 * search results, when it differs from the request field name — company
	 * search results return the company name under 'name', not 'business_name'.
	 *
	 * @param string $search_field Field ID from list_fields_search_entry().
	 * @return string
	 */
	private function response_key_for_search_field( string $search_field ): string {
		$map = array(
			'business_name' => 'name',
		);

		return isset( $map[ $search_field ] ) ? $map[ $search_field ] : $search_field;
	}

	/**
	 * Map a search field ID to the API query param name.
	 *
	 * @param string $search_field Field ID from list_fields_search_entry.
	 * @return string Query param name to use in the API request.
	 */
	public function determine_search_by( string $search_field ): string {
		$map = array(
			'email'                          => 'query',
			'business_name'                  => 'query',
			'taxpayer_identification_number' => 'query',
		);

		return ! empty( $map[ $search_field ] ) ? $map[ $search_field ] : $search_field;
	}

	/**
	 * Build a human-readable error message from a WP HTTP response.
	 *
	 * @param  array|\WP_Error $result   WP HTTP response.
	 * @param  string          $body_raw Raw response body.
	 * @return string
	 */
	private function build_error_message( $result, string $body_raw ): string {
		if ( is_wp_error( $result ) ) {
			return $result->get_error_message();
		}

		$code    = (int) wp_remote_retrieve_response_code( $result );
		$decoded = json_decode( $body_raw, true );

		if ( is_array( $decoded ) ) {
			foreach ( array( 'error', 'detail', 'message' ) as $key ) {
				if ( ! empty( $decoded[ $key ] ) && is_string( $decoded[ $key ] ) ) {
					return sprintf( 'HTTP %d: %s', $code, $decoded[ $key ] );
				}
			}
		}

		return sprintf( 'HTTP %d: %s', $code, wp_remote_retrieve_response_message( $result ) );
	}
}
