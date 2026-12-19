<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DLCR_Admin {

	private static $rejected_form = null;

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_product_search' ), 20 );
		add_action( 'add_meta_boxes_' . DLCR_Rules::POST_TYPE, array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_' . DLCR_Rules::POST_TYPE, array( __CLASS__, 'save_configuration' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'validate_rule_update' ), 10, 2 );
		add_filter( 'redirect_post_location', array( __CLASS__, 'redirect_after_invalid_save' ), 10, 2 );
		add_filter( 'post_updated_messages', array( __CLASS__, 'rule_updated_messages' ) );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_action( 'edit_form_top', array( __CLASS__, 'restore_field_label' ) );
		add_filter( 'manage_edit-' . DLCR_Rules::POST_TYPE . '_columns', array( __CLASS__, 'rule_columns' ) );
		add_action( 'manage_' . DLCR_Rules::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'render_rule_column' ), 10, 2 );
		add_filter( 'woocommerce_admin_shipping_fields', array( __CLASS__, 'keep_saved_dropdown_choice' ), 20, 3 );
	}

	public static function keep_saved_dropdown_choice( $fields, $order = null, $context = 'edit' ) {
		if ( 'edit' !== $context || ! $order instanceof WC_Order ) {
			return $fields;
		}

		foreach ( $fields as $id => $field ) {
			$value = $field['value'] ?? '';
			if ( 0 === strpos( $id, DLCR_Rules::FIELD_PREFIX ) && 'select' === ( $field['type'] ?? '' )
				&& '' !== $value && ! array_key_exists( $value, $field['options'] ) ) {
				$fields[ $id ]['options'][ $value ] = $value;
			}
		}

		return $fields;
	}

	public static function notice() {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers manage_woocommerce.
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( ! dlcr_has_supported_woocommerce() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'DevLab Checkout Rules requires WooCommerce 9.9 or newer.', 'devlab-checkout-rules' ) . '</p></div>';
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || DLCR_Rules::POST_TYPE !== $screen->post_type ) {
			return;
		}

		$checkout = get_post( wc_get_page_id( 'checkout' ) );
		if ( ! $checkout || ! has_block( 'woocommerce/checkout', $checkout ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Choose a checkout page containing the WooCommerce Checkout block to display these rules.', 'devlab-checkout-rules' ) . '</p></div>';
		}
		if ( 'post' === $screen->base ) {
			self::load_rejected_form();
			if ( self::$rejected_form ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'The rule settings were not updated. Check the field label and the settings for the selected field type and condition.', 'devlab-checkout-rules' ) . '</p></div>';
			}
		}
	}

	public static function enqueue_product_search() {
		$screen = get_current_screen();
		if ( $screen && 'post' === $screen->base && DLCR_Rules::POST_TYPE === $screen->post_type && dlcr_has_supported_woocommerce() ) {
			wp_enqueue_script( 'wc-enhanced-select' );
			wp_enqueue_style( 'woocommerce_admin_styles' );
			wp_add_inline_style( 'woocommerce_admin_styles', '#submitdiv #visibility { display: none; }' );
			wp_add_inline_script(
				'wc-enhanced-select',
				<<<'JS'
document.addEventListener( 'DOMContentLoaded', function () {
	document.querySelectorAll( '#dlcr-field-settings [data-dlcr-control]' ).forEach( function ( row ) {
		const control = document.getElementById( row.dataset.dlcrControl );
		const update = function () {
			row.hidden = ! row.dataset.dlcrValue.split( ' ' ).includes( control.value );
		};
		control.addEventListener( 'change', update );
		update();
	} );
} );
JS
			);
		}
	}

	public static function rule_columns( $columns ) {
		unset( $columns['date'] );
		$columns['dlcr_condition'] = __( 'Condition', 'devlab-checkout-rules' );
		$columns['dlcr_status']    = __( 'Status', 'devlab-checkout-rules' );
		return $columns;
	}

	public static function render_rule_column( $column, $post_id ) {
		if ( 'dlcr_status' === $column ) {
			$status = get_post_status_object( get_post_status( $post_id ) );
			echo esc_html( $status ? $status->label : '' );
		}
		if ( 'dlcr_condition' !== $column ) {
			return;
		}

		$configuration = DLCR_Rules::get_configuration( $post_id );
		$condition     = $configuration['condition'] ?? '';
		echo esc_html( DLCR_Rules::conditions()[ $condition ] ?? __( 'Incomplete', 'devlab-checkout-rules' ) );
		if ( 'cart_product' === $condition ) {
			$ids = DLCR_Rules::cart_product_ids( $configuration );
			if ( ! $ids || array_filter( $ids, array( 'DLCR_Rules', 'get_available_product' ) ) !== $ids ) {
				echo '<br><strong>' . esc_html__( 'Review unavailable products', 'devlab-checkout-rules' ) . '</strong>';
			}
		}
		if ( DLCR_Rules::is_category_condition( $condition ) ) {
			$categories = DLCR_Rules::rule_categories( $configuration );
			if ( ! $categories || in_array( false, $categories, true ) ) {
				echo '<br><strong>' . esc_html__( 'Review unavailable categories', 'devlab-checkout-rules' ) . '</strong>';
			}
		}
	}

	public static function title_placeholder( $placeholder, $post ) {
		return DLCR_Rules::POST_TYPE === $post->post_type ? __( 'Field label, e.g. Purchase order number', 'devlab-checkout-rules' ) : $placeholder;
	}

	public static function rule_updated_messages( $messages ) {
		$messages[ DLCR_Rules::POST_TYPE ] = array(
			1  => __( 'Checkout rule updated.', 'devlab-checkout-rules' ),
			4  => __( 'Checkout rule updated.', 'devlab-checkout-rules' ),
			6  => __( 'Checkout rule published.', 'devlab-checkout-rules' ),
			7  => __( 'Checkout rule saved.', 'devlab-checkout-rules' ),
			8  => __( 'Checkout rule submitted.', 'devlab-checkout-rules' ),
			9  => __( 'Checkout rule scheduled.', 'devlab-checkout-rules' ),
			10 => __( 'Checkout rule draft updated.', 'devlab-checkout-rules' ),
		);
		return $messages;
	}

	public static function restore_field_label( $post ) {
		if ( ( self::$rejected_form['post_id'] ?? 0 ) === $post->ID ) {
			$post->post_title = self::$rejected_form['title'];
		}
	}

	public static function add_meta_box() {
		add_meta_box(
			'dlcr-field-settings',
			__( 'Checkout field settings', 'devlab-checkout-rules' ),
			array( __CLASS__, 'render_meta_box' ),
			DLCR_Rules::POST_TYPE,
			'normal'
		);
	}

	public static function render_meta_box( $post ) {
		$configuration = ( self::$rejected_form['post_id'] ?? 0 ) === $post->ID
			? self::$rejected_form['configuration']
			: DLCR_Rules::get_configuration( $post->ID );
		$type          = $configuration['type'] ?? 'text';
		$condition     = $configuration['condition'] ?? 'always';
		$products      = array();
		foreach ( DLCR_Rules::cart_product_ids( $configuration ) as $id ) {
			$products[ $id ] = DLCR_Rules::get_available_product( $id );
		}
		$choices          = $configuration['choices_text'] ?? implode( "\n", array_column( DLCR_Rules::dropdown_choices( $configuration ), 'label' ) );
		$categories       = DLCR_Rules::rule_categories( $configuration );
		$types            = DLCR_Rules::field_types();
		$unsupported_date = 'date' === $type && ! isset( $types['date'] );
		wp_nonce_field( 'dlcr_save_configuration', 'dlcr_nonce' );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="dlcr_type"><?php esc_html_e( 'Field type', 'devlab-checkout-rules' ); ?></label></th>
				<td>
					<select id="dlcr_type" name="dlcr_type">
						<?php if ( $unsupported_date ) : ?>
							<option value="date" disabled selected><?php esc_html_e( 'Date (requires WooCommerce 11.2 or newer)', 'devlab-checkout-rules' ); ?></option>
						<?php endif; ?>
						<?php foreach ( $types as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $type, $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr data-dlcr-control="dlcr_type" data-dlcr-value="select">
				<th scope="row"><label for="dlcr_choices"><?php esc_html_e( 'Dropdown choices', 'devlab-checkout-rules' ); ?></label></th>
				<td>
					<textarea id="dlcr_choices" name="dlcr_choices" class="large-text" rows="4" aria-describedby="dlcr_choices_help"><?php echo esc_textarea( $choices ); ?></textarea>
					<p id="dlcr_choices_help" class="description"><?php esc_html_e( 'Enter one choice per line, in the order shoppers should see them.', 'devlab-checkout-rules' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="dlcr_condition"><?php esc_html_e( 'Show field when', 'devlab-checkout-rules' ); ?></label></th>
				<td>
					<select id="dlcr_condition" name="dlcr_condition">
						<?php foreach ( DLCR_Rules::conditions() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $condition, $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description" data-dlcr-control="dlcr_condition" data-dlcr-value="billing_company"><?php esc_html_e( 'Enable the Company field in the Checkout block settings.', 'devlab-checkout-rules' ); ?></p>
				</td>
			</tr>
			<tr data-dlcr-control="dlcr_condition" data-dlcr-value="cart_product">
				<th scope="row"><label for="dlcr_product_ids"><?php esc_html_e( 'Products', 'devlab-checkout-rules' ); ?></label></th>
				<td>
					<div style="max-width: 24rem;">
						<select id="dlcr_product_ids" name="dlcr_product_ids[]" class="wc-product-search" multiple style="width: 100%;" data-action="woocommerce_json_search_products_and_variations" data-placeholder="<?php esc_attr_e( 'Search for products or variations', 'devlab-checkout-rules' ); ?>" aria-describedby="dlcr_product_help">
							<?php foreach ( $products as $id => $product ) : ?>
								<?php
								/* translators: %d: Product ID. */
								$label = $product ? wp_strip_all_tags( $product->get_formatted_name() ) : sprintf( __( 'Unavailable product #%d', 'devlab-checkout-rules' ), $id );
								?>
								<option value="<?php echo esc_attr( $id ); ?>" selected><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<p id="dlcr_product_help" class="description"><?php esc_html_e( 'Any selected product can match. Selecting a variable product includes its variations.', 'devlab-checkout-rules' ); ?></p>
					<?php if ( in_array( false, $products, true ) ) : ?>
						<p><strong><?php esc_html_e( 'Remove or replace unavailable products before saving this rule.', 'devlab-checkout-rules' ); ?></strong></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr data-dlcr-control="dlcr_condition" data-dlcr-value="cart_category cart_excludes_category">
				<th scope="row"><label for="dlcr_category_ids"><?php esc_html_e( 'Product categories', 'devlab-checkout-rules' ); ?></label></th>
				<td>
					<div style="max-width: 24rem;">
						<select id="dlcr_category_ids" name="dlcr_category_ids[]" class="wc-category-search" multiple style="width: 100%;" data-return_id="true" data-minimum_input_length="1" data-placeholder="<?php esc_attr_e( 'Search categories', 'devlab-checkout-rules' ); ?>" aria-describedby="dlcr_category_help">
							<?php foreach ( $categories as $id => $category ) : ?>
								<?php
								/* translators: %d: Product category ID. */
								$label = $category ? $category->name : sprintf( __( 'Unavailable category #%d', 'devlab-checkout-rules' ), $id );
								?>
								<option value="<?php echo esc_attr( $id ); ?>" selected><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<p id="dlcr_category_help" class="description"><?php esc_html_e( 'Any selected category can match. Parent categories include their subcategories.', 'devlab-checkout-rules' ); ?></p>
					<?php if ( in_array( false, $categories, true ) ) : ?>
						<p><strong><?php esc_html_e( 'Remove or replace unavailable categories before saving this rule.', 'devlab-checkout-rules' ); ?></strong></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr data-dlcr-control="dlcr_condition" data-dlcr-value="cart_quantity">
				<th scope="row"><label for="dlcr_quantity"><?php esc_html_e( 'Minimum item count', 'devlab-checkout-rules' ); ?></label></th>
				<td><input id="dlcr_quantity" name="dlcr_quantity" type="number" min="1" step="1" value="<?php echo esc_attr( $configuration['quantity'] ?? 1 ); ?>"></td>
			</tr>
			<tr data-dlcr-control="dlcr_condition" data-dlcr-value="cart_coupon">
				<th scope="row"><label for="dlcr_coupon"><?php esc_html_e( 'Coupon code', 'devlab-checkout-rules' ); ?></label></th>
				<td><input id="dlcr_coupon" name="dlcr_coupon" type="text" value="<?php echo esc_attr( $configuration['coupon'] ?? '' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Required', 'devlab-checkout-rules' ); ?></th>
				<td><label><input type="checkbox" name="dlcr_required" value="1" <?php checked( ! empty( $configuration['required'] ) ); ?>> <?php esc_html_e( 'Require a value or a checked box when this field appears', 'devlab-checkout-rules' ); ?></label></td>
			</tr>
		</table>
		<p><?php esc_html_e( 'Publish the rule to enable it. Set it to Draft to hide the field on checkout and keep its label on existing orders.', 'devlab-checkout-rules' ); ?></p>
		<?php
	}

	private static function is_rule_form( $post_id ) {
		$nonce = isset( $_POST['dlcr_nonce'] ) && is_string( $_POST['dlcr_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['dlcr_nonce'] ) ) : '';

		return $post_id && dlcr_has_supported_woocommerce() && current_user_can( 'edit_post', $post_id )
			&& wp_verify_nonce( $nonce, 'dlcr_save_configuration' );
	}

	private static function posted_text( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Both save callbacks verify the nonce in is_rule_form().
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
	}

	private static function posted_choices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Both save callbacks verify the nonce in is_rule_form().
		return isset( $_POST['dlcr_choices'] ) && is_string( $_POST['dlcr_choices'] ) ? sanitize_textarea_field( wp_unslash( $_POST['dlcr_choices'] ) ) : '';
	}

	private static function posted_quantity() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Both save callbacks verify the nonce in is_rule_form().
		if ( ! isset( $_POST['dlcr_quantity'] ) || ! is_string( $_POST['dlcr_quantity'] ) ) {
			return '';
		}

		// A positive integer is safe to retain in both a saved rule and the temporary recovery state.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The nonce is checked in is_rule_form(). The filter returns only an integer or false.
		$quantity = filter_var( wp_unslash( $_POST['dlcr_quantity'] ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		return false === $quantity ? '' : $quantity;
	}

	private static function posted_ids( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Both save callbacks verify the nonce in is_rule_form(). The loop validates and casts each ID.
		$values = isset( $_POST[ $name ] ) && is_array( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : array();
		$ids    = array();
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) || ! ctype_digit( $value ) ) {
				return array();
			}
			$id = (int) $value;
			if ( $id <= 0 || ltrim( $value, '0' ) !== (string) $id ) {
				return array();
			}
			$ids[] = $id;
		}
		return array_values( array_unique( $ids ) );
	}

	private static function posted_configuration() {
		return array(
			'type'         => sanitize_key( self::posted_text( 'dlcr_type' ) ),
			'condition'    => sanitize_key( self::posted_text( 'dlcr_condition' ) ),
			'required'     => '1' === self::posted_text( 'dlcr_required' ),
			'choices_text' => self::posted_choices(),
			'product_ids'  => self::posted_ids( 'dlcr_product_ids' ),
			'category_ids' => self::posted_ids( 'dlcr_category_ids' ),
			'quantity'     => self::posted_quantity(),
			'coupon'       => self::posted_text( 'dlcr_coupon' ),
		);
	}

	private static function form_configuration( $title, $submitted ) {
		$type      = $submitted['type'];
		$condition = $submitted['condition'];

		if ( ! isset( DLCR_Rules::field_types()[ $type ], DLCR_Rules::conditions()[ $condition ] ) || '' === sanitize_text_field( $title ) ) {
			return null;
		}

		$configuration = array(
			'type'      => $type,
			'condition' => $condition,
			'required'  => $submitted['required'],
		);

		if ( 'select' === $type ) {
			$labels                   = preg_split( '/\R/', $submitted['choices_text'] );
			$configuration['choices'] = array_column( DLCR_Rules::dropdown_choices( array( 'choices' => $labels ) ), 'label' );
			if ( ! $configuration['choices'] ) {
				return null;
			}
		}

		if ( 'cart_product' === $condition ) {
			$ids = $submitted['product_ids'];
			if ( ! $ids || array_filter( $ids, array( 'DLCR_Rules', 'get_available_product' ) ) !== $ids ) {
				return null;
			}
			$configuration['product_ids'] = $ids;
		}

		if ( DLCR_Rules::is_category_condition( $condition ) ) {
			$configuration['category_ids'] = $submitted['category_ids'];
			$categories                    = DLCR_Rules::rule_categories( $configuration );
			if ( ! $categories || in_array( false, $categories, true ) ) {
				return null;
			}
		}

		if ( 'cart_quantity' === $condition ) {
			if ( ! is_int( $submitted['quantity'] ) || $submitted['quantity'] < 1 ) {
				return null;
			}
			$configuration['quantity'] = $submitted['quantity'];
		}

		if ( 'cart_coupon' === $condition ) {
			$coupon = wc_format_coupon_code( $submitted['coupon'] );
			if ( '' === $coupon ) {
				return null;
			}
			$configuration['coupon'] = $coupon;
		}

		return $configuration;
	}

	public static function validate_rule_update( $data, $postarr ) {
		$post_id = (int) ( $postarr['ID'] ?? 0 );
		if ( DLCR_Rules::POST_TYPE !== $data['post_type'] || ! self::is_rule_form( $post_id ) ) {
			return $data;
		}

		$title     = wp_unslash( $data['post_title'] );
		$submitted = self::posted_configuration();
		if ( self::form_configuration( $title, $submitted ) ) {
			return $data;
		}

		$existing = get_post( $post_id );
		if ( $existing ) {
			$data['post_status'] = 'auto-draft' === $existing->post_status ? 'draft' : $existing->post_status;
			if ( 'auto-draft' !== $existing->post_status ) {
				$data['post_title'] = wp_slash( $existing->post_title );
			}
		}
		self::$rejected_form = array(
			'post_id'       => $post_id,
			'title'         => sanitize_text_field( $title ),
			'configuration' => $submitted,
		);
		return $data;
	}

	public static function redirect_after_invalid_save( $location, $post_id ) {
		if ( ( self::$rejected_form['post_id'] ?? 0 ) !== (int) $post_id ) {
			return $location;
		}

		$token = wp_generate_uuid4();
		set_transient( self::rejected_form_key( $post_id, $token ), self::$rejected_form, 5 * MINUTE_IN_SECONDS );
		return add_query_arg( 'dlcr_save_error', $token, remove_query_arg( 'message', $location ) );
	}

	public static function save_configuration( $post_id, $post ) {
		if ( ( self::$rejected_form['post_id'] ?? 0 ) === (int) $post_id || ! self::is_rule_form( $post_id ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$configuration = self::form_configuration( $post->post_title, self::posted_configuration() );
		if ( $configuration ) {
			if ( 'select' === $configuration['type'] ) {
				$previous                           = DLCR_Rules::get_configuration( $post_id );
				$configuration['zero_choice_value'] = DLCR_Rules::dropdown_zero_value(
					$configuration['choices'],
					$previous['zero_choice_value'] ?? DLCR_Rules::CHOICE_PREFIX . '0'
				);
			}
			update_post_meta( $post_id, DLCR_Rules::META_KEY, wp_slash( $configuration ) );
		}
	}

	private static function load_rejected_form() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only lookup scoped to the authenticated user and editable rule.
		$token = isset( $_GET['dlcr_save_error'] ) && is_string( $_GET['dlcr_save_error'] ) ? sanitize_text_field( wp_unslash( $_GET['dlcr_save_error'] ) ) : '';
		$post  = get_post();
		if ( ! wp_is_uuid( $token, 4 ) || ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$form = get_transient( self::rejected_form_key( $post->ID, $token ) );
		if ( is_array( $form ) ) {
			self::$rejected_form = $form;
		}
	}

	private static function rejected_form_key( $post_id, $token ) {
		return sprintf( 'dlcr_rejected_form_%d_%d_%s', get_current_user_id(), $post_id, $token );
	}
}
