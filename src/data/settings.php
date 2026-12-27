<?php
/**
 * The settings declaration (CORE C2, SPEC §9): every field of perfwarranty_settings with its type,
 * default and messages. Read by Core\Settings; data, not a component.
 *
 * @package Performant\WarrantyRegistration
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// Only these optional fields can be hidden; model, serial, purchase date, name and email can't (§7).
	'hidden_fields'   => array(
		'type'    => 'hideable',
		'default' => array(),
		'choices' => array( 'dealer', 'phone', 'order_ref' ),
		'invalid' => __( "Model, serial number, purchase date, name and email can't be hidden.", 'performant-warranty-registration' ),
	),
	'privacy_text'    => array(
		'type'     => 'text',
		'default'  => __( 'I agree that my details are stored by this site to record my warranty registration.', 'performant-warranty-registration' ),
		'max'      => 300,
		'empty'    => __( 'Enter the privacy checkbox text.', 'performant-warranty-registration' ),
		'too_long' => __( 'The privacy checkbox text is too long (at most 300 characters).', 'performant-warranty-registration' ),
	),
	'success_message' => array(
		'type'     => 'text',
		'default'  => __( 'Thank you. Your registration has been received.', 'performant-warranty-registration' ),
		'max'      => 300,
		'empty'    => __( 'Enter the success message.', 'performant-warranty-registration' ),
		'too_long' => __( 'The success message is too long (at most 300 characters).', 'performant-warranty-registration' ),
	),
	'receipt'         => array(
		'type'    => 'bool',
		'default' => true,
	),
	'owner_notice'    => array(
		'type'    => 'bool',
		'default' => false,
	),
	'owner_email'     => array(
		'type'     => 'email',
		'default'  => '',
		'invalid'  => __( "Enter a valid email address for the owner's notice.", 'performant-warranty-registration' ),
		'required' => __( "Enter the address the owner's notice goes to.", 'performant-warranty-registration' ),
	),
	'warranty_terms'  => array(
		'type'    => 'terms',
		'default' => array(
			'default' => 0,
			'rules'   => array(),
		),
	),
);
