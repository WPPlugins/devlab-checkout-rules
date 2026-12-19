<?php

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFieldsSchema\DocumentObject;
use Automattic\WooCommerce\Blocks\Package;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DLCR_Rules {

	const POST_TYPE         = 'dlcr_rule';
	const META_KEY          = '_dlcr_configuration';
	const FIELD_PREFIX      = 'devlab-checkout-rules/field-';
	const CART_NAMESPACE    = 'devlab-checkout-rules';
	const CHOICE_PREFIX     = 'choice:';
	const CHOICE_LABEL_META = '_dlcr_choice_label/';

	private static $dropdown_labels = array();

	public static function register_post_type() {
		$capabilities = array_fill_keys(
			array(
				'edit_post',
				'read_post',
				'delete_post',
				'edit_posts',
				'edit_others_posts',
				'publish_posts',
				'read_private_posts',
				'delete_posts',
				'delete_private_posts',
				'delete_published_posts',
				'delete_others_posts',
				'edit_private_posts',
				'edit_published_posts',
				'create_posts',
			),
			'manage_woocommerce'
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'           => array(
					'name'          => __( 'Checkout Rules', 'devlab-checkout-rules' ),
					'singular_name' => __( 'Checkout Rule', 'devlab-checkout-rules' ),
					'add_new_item'  => __( 'Add Checkout Rule', 'devlab-checkout-rules' ),
					'edit_item'     => __( 'Edit Checkout Rule', 'devlab-checkout-rules' ),
					'not_found'     => __( 'No checkout rules yet.', 'devlab-checkout-rules' ),
				),
				'public'           => false,
				'show_ui'          => dlcr_has_supported_woocommerce(),
				'show_in_menu'     => 'woocommerce',
				'supports'         => array( 'title' ),
				'capabilities'     => $capabilities,
				'map_meta_cap'     => false,
				'can_export'       => true,
				'delete_with_user' => false,
				'query_var'        => false,
				'rewrite'          => false,
			)
		);
	}

	public static function field_types() {
		$types = array(
			'text'     => __( 'Short text', 'devlab-checkout-rules' ),
			'checkbox' => __( 'Checkbox', 'devlab-checkout-rules' ),
			'select'   => __( 'Dropdown', 'devlab-checkout-rules' ),
		);
		if ( self::supports_date_fields() ) {
			$types['date'] = __( 'Date', 'devlab-checkout-rules' );
		}
		return $types;
	}

	private static function supports_date_fields() {
		return defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '11.2.0', '>=' );
	}

	public static function conditions() {
		return array(
			'always'                 => __( 'Always show', 'devlab-checkout-rules' ),
			'billing_company'        => __( 'Billing company has a value', 'devlab-checkout-rules' ),
			'cart_product'           => __( 'Cart contains any selected product', 'devlab-checkout-rules' ),
			'cart_category'          => __( 'Cart contains a product from any selected category', 'devlab-checkout-rules' ),
			'cart_excludes_category' => __( 'Cart contains no products from the selected categories', 'devlab-checkout-rules' ),
			'cart_quantity'          => __( 'Cart contains at least this many items', 'devlab-checkout-rules' ),
			'cart_coupon'            => __( 'Cart uses a coupon code', 'devlab-checkout-rules' ),
			'needs_shipping'         => __( 'Cart needs shipping', 'devlab-checkout-rules' ),
		);
	}

	public static function get_configuration( $post_id ) {
		$configuration = get_post_meta( $post_id, self::META_KEY, true );
		return is_array( $configuration ) ? $configuration : array();
	}

	public static function cart_product_ids( $configuration ) {
		$products = $configuration['product_ids'] ?? array( $configuration['product_id'] ?? 0 );
		return array_values( array_filter( array_unique( array_map( 'absint', (array) $products ) ) ) );
	}

	public static function is_category_condition( $condition ) {
		return in_array( $condition, array( 'cart_category', 'cart_excludes_category' ), true );
	}

	public static function rule_categories( $configuration ) {
		$ids        = (array) ( $configuration['category_ids'] ?? array() );
		$categories = array();
		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			if ( $id ) {
				$term              = get_term( $id, 'product_cat' );
				$categories[ $id ] = $term instanceof WP_Term ? $term : false;
			}
		}
		return $categories;
	}

	public static function get_available_product( $id ) {
		$product = wc_get_product( $id );
		if ( ! $product || 'trash' === $product->get_status() ) {
			return false;
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent_status = get_post_status( $product->get_parent_id() );
			if ( ! $parent_status || 'trash' === $parent_status ) {
				return false;
			}
		}
		return $product;
	}

	public static function dropdown_choices( $configuration ) {
		$labels  = array_unique( array_map( 'sanitize_text_field', array_filter( (array) ( $configuration['choices'] ?? array() ), 'is_string' ) ) );
		$zero    = self::dropdown_zero_value( $labels, $configuration['zero_choice_value'] ?? self::CHOICE_PREFIX . '0' );
		$choices = array();
		foreach ( $labels as $label ) {
			if ( '' !== $label ) {
				// WooCommerce treats a submitted "0" as empty for required fields.
				$choices[] = array(
					'value' => '0' === $label ? $zero : $label,
					'label' => $label,
				);
			}
		}
		return $choices;
	}

	public static function dropdown_zero_value( $labels, $value ) {
		while ( in_array( $value, $labels, true ) ) {
			$value = self::CHOICE_PREFIX . $value;
		}
		return $value;
	}

	public static function register_checkout_fields() {
		if ( ! dlcr_has_supported_woocommerce() ) {
			return;
		}

		$rules = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'posts_per_page'         => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'update_post_term_cache' => false,
			)
		);

		$types      = self::field_types();
		$conditions = self::conditions();
		foreach ( $rules as $rule ) {
			$configuration = self::get_configuration( $rule->ID );
			$label         = sanitize_text_field( $rule->post_title );
			$type          = $configuration['type'] ?? '';
			$condition     = $configuration['condition'] ?? '';
			$inactive_date = 'date' === $type && ! isset( $types['date'] );

			if ( '' === $label || ! is_string( $type ) || ! is_string( $condition )
				|| ! isset( $conditions[ $condition ] ) || ( ! $inactive_date && ! isset( $types[ $type ] ) ) ) {
				continue;
			}

			$active = 'publish' === $rule->post_status && ! $inactive_date;
			$schema = $active ? self::matching_schema( $configuration ) : null;
			$field  = array(
				'id'       => self::FIELD_PREFIX . $rule->ID,
				'label'    => $label,
				'location' => 'order',
				'type'     => $inactive_date ? 'text' : $type,
				'required' => false,
			);

			if ( 'select' === $type ) {
				$field['options'] = self::dropdown_choices( $configuration );
				if ( ! $field['options'] ) {
					continue;
				}
			}

			if ( null === $schema ) {
				// Keep the field registered so its label is available on existing orders.
				$field['hidden'] = array( 'cart' => array( 'type' => 'object' ) );
			} else {
				if ( $schema ) {
					// WooCommerce 9.9 expects each condition under a checkout document property.
					$context         = array_key_first( $schema );
					$field['hidden'] = array( $context => array( 'not' => $schema[ $context ] ) );
				}
				if ( ! empty( $configuration['required'] ) ) {
					$field['required'] = $schema ? $schema : true;
				}
			}

			woocommerce_register_additional_checkout_field( $field );

			if ( 'select' === $type ) {
				$id                           = $field['id'];
				self::$dropdown_labels[ $id ] = array_column( $field['options'], 'label', 'value' );
				add_filter(
					'woocommerce_order_get_' . CheckoutFields::OTHER_FIELDS_PREFIX . $id,
					static function ( $value, $order ) use ( $id ) {
						return self::order_dropdown_value( $value, $order, $id );
					},
					10,
					2
				);
			}
		}
	}

	public static function remember_dropdown_label( $id, $value, $group, $order ) {
		if ( 'other' !== $group || ! $order instanceof WC_Order || ! isset( self::$dropdown_labels[ $id ] ) ) {
			return;
		}

		$meta_key = self::CHOICE_LABEL_META . $id;
		if ( is_string( $value ) && 0 === strpos( $value, self::CHOICE_PREFIX ) ) {
			// Distinguish new labels that literally start with the old prefix.
			$label = self::$dropdown_labels[ $id ][ $value ] ?? $value;
			if ( substr( $value, strlen( self::CHOICE_PREFIX ) ) !== $label ) {
				$order->update_meta_data(
					$meta_key,
					array(
						'value' => $value,
						'label' => $label,
					)
				);
				return;
			}
		}
		$order->delete_meta_data( $meta_key );
	}

	private static function order_dropdown_value( $value, $order, $id ) {
		if ( ! is_string( $value ) || 0 !== strpos( $value, self::CHOICE_PREFIX ) ) {
			return $value;
		}

		$recorded = $order->get_meta( self::CHOICE_LABEL_META . $id, true, 'edit' );
		$label    = ( $recorded['value'] ?? null ) === $value && isset( $recorded['label'] )
			? $recorded['label']
			: substr( $value, strlen( self::CHOICE_PREFIX ) );
		$option   = array_search( $label, self::$dropdown_labels[ $id ], true );

		return false === $option ? $label : (string) $option;
	}

	public static function clear_hidden_answers( $order, $request ) {
		if ( 'POST' !== $request->get_method() || ! dlcr_has_supported_woocommerce() ) {
			return;
		}

		$fields   = Package::container()->get( CheckoutFields::class );
		$document = null;
		$prefix   = CheckoutFields::get_group_key( 'other' );

		foreach ( $fields->get_order_fields_keys() as $id ) {
			if ( 0 !== strpos( $id, self::FIELD_PREFIX ) || ! $order->meta_exists( $prefix . $id ) ) {
				continue;
			}
			if ( null === $document ) {
				$document = new DocumentObject( array( 'customer' => array( 'billing_address' => $request['billing_address'] ) ) );
				$document->set_context( 'order' );
			}
			if ( $fields->is_hidden_field( $id, $document ) ) {
				$order->delete_meta_data( $prefix . $id );
				$order->delete_meta_data( self::CHOICE_LABEL_META . $id );
			}
		}
	}

	private static function matching_schema( $configuration ) {
		if ( 'billing_company' === $configuration['condition'] ) {
			return array(
				'customer' => array(
					'required'   => array( 'billing_address' ),
					'properties' => array(
						'billing_address' => array(
							'required'   => array( 'company' ),
							'properties' => array(
								'company' => array(
									'type'    => 'string',
									'pattern' => '\S',
								),
							),
						),
					),
				),
			);
		}

		if ( 'cart_product' === $configuration['condition'] ) {
			$ids = array();
			foreach ( self::cart_product_ids( $configuration ) as $id ) {
				$product = self::get_available_product( $id );
				if ( ! $product ) {
					continue;
				}
				$ids[] = $id;
				if ( $product->is_type( 'variable' ) ) {
					$ids = array_merge( $ids, array_map( 'absint', $product->get_children() ) );
				}
			}
			if ( ! $ids ) {
				return null;
			}

			return self::cart_schema(
				'items',
				array( 'contains' => array( 'enum' => array_values( array_unique( $ids ) ) ) )
			);
		}

		if ( 'cart_quantity' === $configuration['condition'] ) {
			$quantity = (int) ( $configuration['quantity'] ?? 0 );
			return $quantity > 0 ? self::cart_schema(
				'items_count',
				array(
					'type'    => 'integer',
					'minimum' => $quantity,
				)
			) : null;
		}

		if ( self::is_category_condition( $configuration['condition'] ) ) {
			return self::category_schema( $configuration );
		}

		if ( 'cart_coupon' === $configuration['condition'] ) {
			$coupon = $configuration['coupon'] ?? '';
			return is_string( $coupon ) && '' !== $coupon ? self::coupon_schema( $coupon ) : null;
		}

		if ( 'needs_shipping' === $configuration['condition'] ) {
			return self::cart_schema( 'needs_shipping', array( 'const' => true ) );
		}

		return array();
	}

	private static function cart_schema( $property, $schema ) {
		return array(
			'cart' => array(
				'required'   => array( $property ),
				'properties' => array( $property => $schema ),
			),
		);
	}

	private static function category_schema( $configuration ) {
		$ids = array_keys( array_filter( self::rule_categories( $configuration ) ) );
		if ( ! $ids || ! self::register_cart_category_data() ) {
			return null;
		}

		$match = array( 'contains' => array( 'enum' => $ids ) );
		if ( 'cart_excludes_category' === $configuration['condition'] ) {
			$match = array( 'not' => $match );
		}

		return self::cart_schema(
			'extensions',
			array(
				'type'       => 'object',
				'required'   => array( self::CART_NAMESPACE ),
				'properties' => array(
					self::CART_NAMESPACE => array(
						'type'       => 'object',
						'required'   => array( 'category_ids' ),
						'properties' => array(
							'category_ids' => array( 'type' => 'array' ) + $match,
						),
					),
				),
			)
		);
	}

	private static function register_cart_category_data() {
		static $registered = null;
		if ( null === $registered ) {
			$registered = function_exists( 'woocommerce_store_api_register_endpoint_data' )
				&& true === woocommerce_store_api_register_endpoint_data(
					array(
						'endpoint'        => CartSchema::IDENTIFIER,
						'namespace'       => self::CART_NAMESPACE,
						'data_callback'   => array( __CLASS__, 'cart_category_data' ),
						'schema_callback' => static function () {
							return array(
								'category_ids' => array(
									'type'     => 'array',
									'items'    => array( 'type' => 'integer' ),
									'readonly' => true,
								),
							);
						},
					)
				);
		}
		return $registered;
	}

	public static function cart_category_data() {
		// WooCommerce uses the parent product ID for variation line items.
		$cart        = WC()->cart;
		$product_ids = $cart ? array_unique( array_column( $cart->get_cart(), 'product_id' ) ) : array();
		$term_ids    = $product_ids ? wp_get_object_terms( $product_ids, 'product_cat', array( 'fields' => 'ids' ) ) : array();
		if ( is_wp_error( $term_ids ) ) {
			return array();
		}

		$category_ids = $term_ids;
		foreach ( $term_ids as $id ) {
			$category_ids = array_merge( $category_ids, get_ancestors( $id, 'product_cat', 'taxonomy' ) );
		}
		return array( 'category_ids' => array_values( array_unique( array_map( 'intval', $category_ids ) ) ) );
	}

	private static function coupon_schema( $coupon ) {
		// Older WooCommerce versions can keep the case entered by the shopper.
		$characters = preg_split( '//u', $coupon, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $characters ) {
			return null;
		}

		$pattern = '^';
		foreach ( $characters as $character ) {
			$upper = wc_strtoupper( $character );
			$cases = array_unique( array( $character, wc_strtolower( $character ) ) );
			if ( wc_is_same_coupon( $character, $upper ) ) {
				$cases = array_unique( array_merge( $cases, array( $upper ) ) );
			}

			if ( count( $cases ) > 1 ) {
				$pattern .= '(?:' . implode( '|', $cases ) . ')';
			} else {
				$pattern .= false !== strpos( '\\^$.|?*+()[]{}', $character ) ? '\\' . $character : $character;
			}
		}

		return self::cart_schema(
			'coupons',
			array(
				'contains' => array(
					'type'    => 'string',
					'pattern' => $pattern . '$',
				),
			)
		);
	}
}
