<?php
/**
 * Vendor List — ACF field group registration.
 *
 * @package WebOk\BrannenLakeEstates
 */

namespace WebOk\BrannenLakeEstates;

if ( ! \function_exists( 'acf_add_local_field_group' ) ) {
	return;
}

\acf_add_local_field_group( [
	'key'    => 'group_ble_vendor_list',
	'title'  => 'Vendor List',
	'fields' => [
		[
			'key'   => 'field_ble_vendor_list_eyebrow',
			'label' => 'Eyebrow',
			'name'  => 'eyebrow',
			'type'  => 'text',
		],
		[
			'key'           => 'field_ble_vendor_list_heading',
			'label'         => 'Heading',
			'name'          => 'heading',
			'type'          => 'text',
			'default_value' => 'Preferred Vendors',
		],
		[
			'key'          => 'field_ble_vendor_list_body',
			'label'        => 'Body',
			'name'         => 'body',
			'type'         => 'textarea',
			'rows'         => 3,
			'new_lines'    => 'br',
			'instructions' => 'Optional introductory paragraph.',
		],
		[
			'key'           => 'field_ble_vendor_list_show',
			'label'         => 'Show',
			'name'          => 'show',
			'type'          => 'radio',
			'choices'       => [
				'all'   => 'All vendor types',
				'types' => 'Only selected types',
			],
			'default_value' => 'all',
			'layout'        => 'horizontal',
		],
		[
			'key'               => 'field_ble_vendor_list_types',
			'label'             => 'Vendor Types',
			'name'              => 'types',
			'type'              => 'taxonomy',
			'taxonomy'          => 'ble_vendor_type',
			'field_type'        => 'checkbox',
			'add_term'          => 0,
			'save_terms'        => 0,
			'load_terms'        => 0,
			'return_format'     => 'id',
			'multiple'          => 1,
			'instructions'      => 'Only these types are listed, e.g. Photographer and Videographer on the Photography page.',
			'conditional_logic' => [
				[
					[
						'field'    => 'field_ble_vendor_list_show',
						'operator' => '==',
						'value'    => 'types',
					],
				],
			],
		],
		[
			'key'           => 'field_ble_vendor_list_category_order',
			'label'         => 'Category order',
			'name'          => 'category_order',
			'type'          => 'select',
			'choices'       => [
				'custom' => 'Custom (Vendors > Vendor Types > Display order)',
				'alpha'  => 'Alphabetical',
			],
			'default_value' => 'custom',
			'wrapper'       => [ 'width' => '50' ],
		],
		[
			'key'           => 'field_ble_vendor_list_vendor_order',
			'label'         => 'Vendor order within each category',
			'name'          => 'vendor_order',
			'type'          => 'select',
			'choices'       => [
				'alpha'  => 'Alphabetical',
				'custom' => 'Custom (Order number, then A–Z)',
			],
			'default_value' => 'custom',
			'wrapper'       => [ 'width' => '50' ],
		],
	],
	'location' => [
		[
			[
				'param'    => 'block',
				'operator' => '==',
				'value'    => 'acf/vendor-list',
			],
		],
	],
] );
