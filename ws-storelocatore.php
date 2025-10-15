<?php
/**
 * Plugin Name: WS-StoreLocatore
 * Description: Generic store locator for any business. Shows stores on a map with custom icons, details, and directions.
 * Version:     0.2.0
 * Author:      You
 * Text Domain: ws-storelocatore
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'WS_STORELOCATOR_PATH', plugin_dir_path( __FILE__ ) );
define( 'WS_STORELOCATOR_URL', plugin_dir_url( __FILE__ ) );
define( 'WS_STORELOCATOR_VERSION', '0.2.0' );

/* Include plugin files */
require_once WS_STORELOCATOR_PATH . 'includes/post-types.php';
require_once WS_STORELOCATOR_PATH . 'includes/meta-boxes.php';
require_once WS_STORELOCATOR_PATH . 'includes/rest-api.php';
require_once WS_STORELOCATOR_PATH . 'includes/settings.php';
require_once WS_STORELOCATOR_PATH . 'includes/import.php';

/* Enqueue frontend assets */
add_action('wp_enqueue_scripts', function() {
    $api_key = get_option('ws_store_gmap_api_key','');
    $provider = get_option('ws_store_provider','leaflet');

    // Fallback to Leaflet if Google selected without an API key
    $effective_provider = ($provider === 'google' && empty($api_key)) ? 'leaflet' : $provider;

    if ($effective_provider === 'leaflet') {
        // Leaflet assets
        wp_enqueue_style('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', [], '1.9.4');
        wp_enqueue_script('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', [], '1.9.4', true);

        // Leaflet MarkerCluster
        wp_enqueue_style('leaflet-markercluster', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css', [], '1.5.3');
        wp_enqueue_style('leaflet-markercluster-default', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css', [], '1.5.3');
        wp_enqueue_script('leaflet-markercluster', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js', ['leaflet'], '1.5.3', true);

        // Optionally load Google Places (no Google map) when API key is present
        if (!empty($api_key)) {
            wp_enqueue_script('google-places', 'https://maps.googleapis.com/maps/api/js?key=' . urlencode($api_key) . '&libraries=places', [], null, true);
        }
        $deps = ['leaflet','leaflet-markercluster'];
    } else {
        // Google Maps with Places
        wp_enqueue_script('google-maps', 'https://maps.googleapis.com/maps/api/js?key=' . urlencode($api_key) . '&libraries=places', [], null, true);
        $deps = [];
    }

    // Plugin assets
    wp_enqueue_style('ws-storelocatore-css', WS_STORELOCATOR_URL . 'assets/css/storelocatore.css', [], WS_STORELOCATOR_VERSION);
    wp_enqueue_script('ws-storelocatore-js', WS_STORELOCATOR_URL . 'assets/js/storelocatore.js', $deps, WS_STORELOCATOR_VERSION, true);
});

/* Shortcode: [ws_store_map height="600px" zoom="6" center="24.86,67.00"] */
add_shortcode('ws_store_map', function($atts){
    // Pull defaults from settings; shortcode can override if attributes supplied
    $default_height = get_option('ws_store_map_height','600px');
    $default_zoom = intval(get_option('ws_store_default_zoom',6));
    $atts = shortcode_atts(['height'=>$default_height,'zoom'=>$default_zoom,'center'=>''], $atts, 'ws_store_map');

    $cluster = get_option('ws_store_cluster','1');
    $default_icon_id = get_option('ws_store_default_icon', 0);
    $default_icon_url = $default_icon_id ? wp_get_attachment_url($default_icon_id) : '';
    $api_key = get_option('ws_store_gmap_api_key','');
    $provider = get_option('ws_store_provider','leaflet');
    $effective_provider = ($provider === 'google' && empty($api_key)) ? 'leaflet' : $provider;

    wp_localize_script('ws-storelocatore-js', 'WS_STORELOCATOR', [
        'restUrl' => rest_url('ws-storelocatore/v1/stores'),
        'cluster' => $cluster,
        'defaultIcon' => $default_icon_url,
        'atts' => $atts,
        'gmapKey' => $api_key,
        'provider' => $effective_provider
    ]);

    ob_start();
    ?>
    <div class="ws-store-map-wrapper">
      <div class="ws-store-controls" style="margin-bottom:10px;display:flex;gap:8px;align-items:center;">
        <input type="text" id="ws-store-search" placeholder="Enter a location or search stores" style="flex:1;padding:8px;">
        <button type="button" id="ws-store-geolocate" class="button">Locate Me</button>
      </div>
      <div class="ws-store-layout">
        <div class="ws-store-sidebar">
          <div id="ws-store-list"></div>
        </div>
        <div class="ws-store-map">
          <div id="ws-store-map" style="height:<?php echo esc_attr($atts['height']); ?>;"></div>
        </div>
      </div>
    </div>
    <?php
    return ob_get_clean();
  });