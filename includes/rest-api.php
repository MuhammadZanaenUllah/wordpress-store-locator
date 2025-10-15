<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('init', function() {
    register_post_meta('ws_store', '_ws_address', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_phone', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_website', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_lat', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_lng', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    // Array meta must include schema items for REST
    register_post_meta('ws_store', '_ws_services', [
        'type'   => 'array',
        'single' => true,
        'show_in_rest' => [
            'schema' => [
                'type'  => 'array',
                'items' => [
                    'type'       => 'object',
                    'properties' => [
                        'name'    => [ 'type' => 'string' ],
                        'icon_id' => [ 'type' => 'integer' ]
                    ],
                    'additionalProperties' => false
                ]
            ]
        ]
    ]);
    register_post_meta('ws_store', '_ws_products', [
        'type'   => 'array',
        'single' => true,
        'show_in_rest' => [
            'schema' => [
                'type'  => 'array',
                'items' => [
                    'type'       => 'object',
                    'properties' => [
                        'name'    => [ 'type' => 'string' ],
                        'icon_id' => [ 'type' => 'integer' ]
                    ],
                    'additionalProperties' => false
                ]
            ]
        ]
    ]);
    // Per-day hours (start/end/closed) and legacy per-day strings
    foreach (['mon','tue','wed','thu','fri','sat','sun'] as $d) {
        register_post_meta('ws_store', "_ws_hours_{$d}_start", ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
        register_post_meta('ws_store', "_ws_hours_{$d}_end", ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
        register_post_meta('ws_store', "_ws_hours_{$d}_closed", ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    }
    register_post_meta('ws_store', '_ws_hours_mon', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_hours_tue', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_hours_wed', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_hours_thu', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_hours_fri', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_hours_sat', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_hours_sun', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_hours', ['show_in_rest'=>true, 'single'=>true, 'type'=>'string']);
    register_post_meta('ws_store', '_ws_icon_id', ['show_in_rest'=>true, 'single'=>true, 'type'=>'integer']);
});

add_action('rest_api_init', function() {
    register_rest_route('ws-storelocatore/v1', '/stores', [
        'methods' => 'GET',
        'callback' => 'ws_get_stores',
        'permission_callback' => '__return_true'
    ]);
});

function ws_get_stores($request) {
    $args = ['post_type'=>'ws_store','posts_per_page'=>-1,'post_status'=>'publish'];
    $q = new WP_Query($args);
    $res = [];
    foreach($q->posts as $p) {
        $icon_id = get_post_meta($p->ID,'_ws_icon_id',true);
        $default_icon_id = get_option('ws_store_default_icon');
        $icon_url = '';
        if ($icon_id) $icon_url = wp_get_attachment_url($icon_id);
        elseif ($default_icon_id) $icon_url = wp_get_attachment_url($default_icon_id);

        // Build hours from new start/end/closed fields; fallback to legacy per-day strings or JSON
        $map = [
            'Mon' => 'mon', 'Tue' => 'tue', 'Wed' => 'wed', 'Thu' => 'thu', 'Fri' => 'fri', 'Sat' => 'sat', 'Sun' => 'sun'
        ];
        $hours = [];
        foreach ($map as $label => $slug) {
            $closed = get_post_meta($p->ID, "_ws_hours_{$slug}_closed", true);
            $start = get_post_meta($p->ID, "_ws_hours_{$slug}_start", true);
            $end = get_post_meta($p->ID, "_ws_hours_{$slug}_end", true);
            if ($closed) $hours[$label] = 'Closed';
            elseif ($start !== '' && $end !== '') $hours[$label] = $start.'-'.$end;
            else $hours[$label] = '';
        }
        $has_hours = implode('', array_map(function($v){ return (string)$v; }, $hours)) !== '';
        if (!$has_hours) {
            // Try legacy per-day string fields
            $hours = [
                'Mon' => get_post_meta($p->ID,'_ws_hours_mon',true),
                'Tue' => get_post_meta($p->ID,'_ws_hours_tue',true),
                'Wed' => get_post_meta($p->ID,'_ws_hours_wed',true),
                'Thu' => get_post_meta($p->ID,'_ws_hours_thu',true),
                'Fri' => get_post_meta($p->ID,'_ws_hours_fri',true),
                'Sat' => get_post_meta($p->ID,'_ws_hours_sat',true),
                'Sun' => get_post_meta($p->ID,'_ws_hours_sun',true)
            ];
            $has_hours = implode('', array_map(function($v){ return (string)$v; }, $hours)) !== '';
            if (!$has_hours) {
                $legacy = get_post_meta($p->ID,'_ws_hours',true);
                if (is_array($legacy)) { $hours = $legacy; }
                else {
                    $decoded = json_decode($legacy, true);
                    if (is_array($decoded)) { $hours = $decoded; }
                }
            }
        }

        // Normalize services to include icon_url
        $services_meta = get_post_meta($p->ID,'_ws_services',true);
        $services_out = [];
        if (is_array($services_meta)) {
            foreach ($services_meta as $svc) {
                if (is_array($svc)) {
                    $name = isset($svc['name']) ? $svc['name'] : '';
                    $iid = isset($svc['icon_id']) ? intval($svc['icon_id']) : 0;
                    $url = $iid ? wp_get_attachment_url($iid) : '';
                    $services_out[] = ['name' => $name, 'icon_url' => $url];
                } else {
                    $services_out[] = ['name' => $svc, 'icon_url' => ''];
                }
            }
        }

        // Normalize products to include icon_url
        $products_meta = get_post_meta($p->ID,'_ws_products',true);
        $products_out = [];
        if (is_array($products_meta)) {
            foreach ($products_meta as $prod) {
                if (is_array($prod)) {
                    $name = isset($prod['name']) ? $prod['name'] : '';
                    $iid = isset($prod['icon_id']) ? intval($prod['icon_id']) : 0;
                    $url = $iid ? wp_get_attachment_url($iid) : '';
                    $products_out[] = ['name' => $name, 'icon_url' => $url];
                } else {
                    $products_out[] = ['name' => $prod, 'icon_url' => ''];
                }
            }
        }

        $res[] = [
            'id' => $p->ID,
            'title' => get_the_title($p),
            'content' => apply_filters('the_content', $p->post_content),
            'address' => get_post_meta($p->ID,'_ws_address',true),
            'phone' => get_post_meta($p->ID,'_ws_phone',true),
            'website' => get_post_meta($p->ID,'_ws_website',true),
            'lat' => get_post_meta($p->ID,'_ws_lat',true),
            'lng' => get_post_meta($p->ID,'_ws_lng',true),
            'products' => $products_out,
            'services' => $services_out,
            'hours' => $hours,
            'icon_id' => $icon_id,
            'icon_url' => $icon_url,
            'permalink' => get_permalink($p)
        ];
    }
    return rest_ensure_response($res);
}