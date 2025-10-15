<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('init', function() {
    $labels = [
        'name' => __('Stores','ws-storelocatore'),
        'singular_name' => __('Store','ws-storelocatore'),
        'add_new' => __('Add Store','ws-storelocatore'),
        'add_new_item' => __('Add New Store','ws-storelocatore'),
        'edit_item' => __('Edit Store','ws-storelocatore'),
        'new_item' => __('New Store','ws-storelocatore'),
        'view_item' => __('View Store','ws-storelocatore'),
        'search_items' => __('Search Stores','ws-storelocatore'),
        'not_found' => __('No stores found','ws-storelocatore'),
    ];
    $args = [
        'labels' => $labels,
        'public' => true,
        'has_archive' => false,
        // Disable block editor for performance; we use a custom REST route
        'show_in_rest' => false,
        // Hide Gutenberg content editor and featured image; manage via meta boxes
        'supports' => [],
        'menu_icon' => 'dashicons-location-alt',
        'rewrite' => ['slug' => 'stores'],
    ];
    register_post_type('ws_store', $args);

    register_taxonomy('ws_store_type', 'ws_store', [
        'label' => __('Store Types','ws-storelocatore'),
        'hierarchical' => false,
        'show_in_rest' => true,
        'show_ui' => false,
        'show_admin_column' => false,
        'show_in_nav_menus' => false,
    ]);

    register_taxonomy('ws_store_service', 'ws_store', [
        'label' => __('Available Services','ws-storelocatore'),
        'hierarchical' => false,
        'show_in_rest' => true,
        'show_ui' => false,
        'show_admin_column' => false,
        'show_in_nav_menus' => false,
    ]);
});