<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('admin_menu', function() {
    add_submenu_page('edit.php?post_type=ws_store', __('Store Settings','ws-storelocatore'), __('Settings','ws-storelocatore'), 'manage_options', 'ws_store_settings', 'ws_store_settings_page');
});

function ws_store_settings_page(){
    if (!current_user_can('manage_options')) return;
    // Ensure WordPress media modal scripts are available for the icon picker
    if (function_exists('wp_enqueue_media')) { wp_enqueue_media(); }
    if (isset($_POST['ws_store_settings_nonce']) && wp_verify_nonce($_POST['ws_store_settings_nonce'],'ws_store_save_settings')) {
        update_option('ws_store_gmap_api_key', sanitize_text_field($_POST['ws_store_gmap_api_key']));
        update_option('ws_store_default_icon', intval($_POST['ws_store_default_icon']));
        update_option('ws_store_cluster', isset($_POST['ws_store_cluster']) ? '1' : '0');
        // Map appearance options
        $map_height = isset($_POST['ws_store_map_height']) ? sanitize_text_field($_POST['ws_store_map_height']) : '';
        if ($map_height === '') { $map_height = '600px'; }
        update_option('ws_store_map_height', $map_height);

        $zoom_raw = isset($_POST['ws_store_default_zoom']) ? intval($_POST['ws_store_default_zoom']) : 6;
        $zoom_sanitized = max(1, min(21, $zoom_raw));
        update_option('ws_store_default_zoom', $zoom_sanitized);
        $provider = isset($_POST['ws_store_provider']) ? sanitize_text_field($_POST['ws_store_provider']) : 'leaflet';
        if ($provider !== 'google') { $provider = 'leaflet'; }
        update_option('ws_store_provider', $provider);
        echo '<div class="updated"><p>'.esc_html__('Settings saved','ws-storelocatore').'</p></div>';
    }
    $key = get_option('ws_store_gmap_api_key','');
    $icon = get_option('ws_store_default_icon','');
    $cluster = get_option('ws_store_cluster','1');
    $provider = get_option('ws_store_provider','leaflet');
    $map_height = get_option('ws_store_map_height','600px');
    $default_zoom = intval(get_option('ws_store_default_zoom',6));
    ?>
    <div class="wrap">
      <h1><?php _e('WS Store Settings','ws-storelocatore'); ?></h1>
      <form method="post">
        <?php wp_nonce_field('ws_store_save_settings','ws_store_settings_nonce'); ?>
        <table class="form-table">
          <tr>
            <th><label><?php _e('Map Provider','ws-storelocatore'); ?></label></th>
            <td>
              <select name="ws_store_provider">
                <option value="leaflet" <?php selected($provider,'leaflet'); ?>><?php _e('OpenStreetMap (Leaflet)','ws-storelocatore'); ?></option>
                <option value="google" <?php selected($provider,'google'); ?>><?php _e('Google Maps','ws-storelocatore'); ?></option>
              </select>
              <p class="description"><?php _e('Google Maps requires an API key. If no key is provided, OpenStreetMap will be used.','ws-storelocatore'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label><?php _e('Google Maps API Key (for directions links)','ws-storelocatore'); ?></label></th>
            <td><input type="text" name="ws_store_gmap_api_key" value="<?php echo esc_attr($key); ?>" style="width:400px"></td>
          </tr>
          <tr>
            <th><?php _e('Default Marker Icon','ws-storelocatore'); ?></th>
            <td>
              <?php echo $icon ? wp_get_attachment_image($icon, [64,64]) : ''; ?>
              <input type="hidden" name="ws_store_default_icon" id="ws_store_default_icon" value="<?php echo esc_attr($icon); ?>">
              <button class="button" id="ws_store_choose_icon"><?php _e('Choose/Icon','ws-storelocatore'); ?></button>
            </td>
          </tr>
          <tr>
            <th><label><?php _e('Map Height','ws-storelocatore'); ?></label></th>
            <td>
              <input type="text" name="ws_store_map_height" value="<?php echo esc_attr($map_height); ?>" placeholder="e.g. 600px or 60vh" style="width:200px">
              <p class="description"><?php _e('CSS size for the map container (supports px, vh, etc.)','ws-storelocatore'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label><?php _e('Default Zoom','ws-storelocatore'); ?></label></th>
            <td>
              <input type="number" min="1" max="21" name="ws_store_default_zoom" value="<?php echo esc_attr($default_zoom); ?>" style="width:120px">
              <p class="description"><?php _e('Initial zoom level when the map loads (1-21).','ws-storelocatore'); ?></p>
            </td>
          </tr>
          <tr>
             <th><?php _e('Enable Clustering','ws-storelocatore'); ?></th>
             <td><input type="checkbox" name="ws_store_cluster" <?php checked('1',$cluster); ?>></td>
          </tr>
        </table>
        <?php submit_button(); ?>
      </form>
    </div>
    <script>
    (function($){
      $('#ws_store_choose_icon').on('click', function(e){
        e.preventDefault();
        var frame = wp.media({ title: '<?php _e('Select Icon','ws-storelocatore') ?>', library: { type: 'image' }, multiple: false });
        frame.on('select', function(){
          var attachment = frame.state().get('selection').first().toJSON();
          $('#ws_store_default_icon').val(attachment.id);
          $('#ws_store_choose_icon').before('<img src="'+(attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url)+'" style="margin-right:10px;" />');
        });
        frame.open();
      });
    })(jQuery);
    </script>
    <?php
}