<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('add_meta_boxes', function() {
    add_meta_box('ws_store_details', __('Store Details','ws-storelocatore'), 'ws_store_details_cb', 'ws_store', 'normal', 'high');
});

// Remove Featured image box and hide theme-specific "Post Settings" for ws_store
add_action('do_meta_boxes', function($post_type){
    if ($post_type === 'ws_store') {
        remove_meta_box('postimagediv', 'ws_store', 'side');
        // Explicitly remove WordPress Custom Fields box if present
        remove_meta_box('postcustom', 'ws_store', 'normal');
        remove_meta_box('postcustom', 'ws_store', 'advanced');
    }
});

add_action('admin_print_footer_scripts', function(){
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && $screen->post_type === 'ws_store') {
        echo '<script>(function(){var boxes=document.querySelectorAll(".postbox");boxes.forEach(function(b){var h=b.querySelector("h2,h1,.hndle");if(!h)return;var t=h.textContent.trim();if(t==="Post Settings"||t==="Featured image"){b.style.display="none";}});})();</script>';
    }
});

// Disable autosave on ws_store screens to reduce request overhead
add_action('admin_print_scripts-post.php', function(){
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && $screen->post_type === 'ws_store') {
        wp_deregister_script('autosave');
    }
});
add_action('admin_print_scripts-post-new.php', function(){
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && $screen->post_type === 'ws_store') {
        wp_deregister_script('autosave');
    }
});

function ws_store_details_cb($post) {
    // Ensure WordPress media library scripts are loaded for wp.media frames
    if (function_exists('wp_enqueue_media')) { wp_enqueue_media(); }
    wp_nonce_field('ws_store_save_meta','ws_store_meta_nonce');

    $current_title = isset($post->post_title) ? $post->post_title : '';
    $address = get_post_meta($post->ID, '_ws_address', true);
    $phone = get_post_meta($post->ID, '_ws_phone', true);
    $website = get_post_meta($post->ID, '_ws_website', true);
    $lat = get_post_meta($post->ID, '_ws_lat', true);
    $lng = get_post_meta($post->ID, '_ws_lng', true);
    // New per-day hours fields
    $hours_mon = get_post_meta($post->ID, '_ws_hours_mon', true);
    $hours_tue = get_post_meta($post->ID, '_ws_hours_tue', true);
    $hours_wed = get_post_meta($post->ID, '_ws_hours_wed', true);
    $hours_thu = get_post_meta($post->ID, '_ws_hours_thu', true);
    $hours_fri = get_post_meta($post->ID, '_ws_hours_fri', true);
    $hours_sat = get_post_meta($post->ID, '_ws_hours_sat', true);
    $hours_sun = get_post_meta($post->ID, '_ws_hours_sun', true);
    // Start/End/Closed meta (new structure)
    $mon_start = get_post_meta($post->ID, '_ws_hours_mon_start', true);
    $mon_end   = get_post_meta($post->ID, '_ws_hours_mon_end', true);
    $mon_closed = get_post_meta($post->ID, '_ws_hours_mon_closed', true);
    $tue_start = get_post_meta($post->ID, '_ws_hours_tue_start', true);
    $tue_end   = get_post_meta($post->ID, '_ws_hours_tue_end', true);
    $tue_closed = get_post_meta($post->ID, '_ws_hours_tue_closed', true);
    $wed_start = get_post_meta($post->ID, '_ws_hours_wed_start', true);
    $wed_end   = get_post_meta($post->ID, '_ws_hours_wed_end', true);
    $wed_closed = get_post_meta($post->ID, '_ws_hours_wed_closed', true);
    $thu_start = get_post_meta($post->ID, '_ws_hours_thu_start', true);
    $thu_end   = get_post_meta($post->ID, '_ws_hours_thu_end', true);
    $thu_closed = get_post_meta($post->ID, '_ws_hours_thu_closed', true);
    $fri_start = get_post_meta($post->ID, '_ws_hours_fri_start', true);
    $fri_end   = get_post_meta($post->ID, '_ws_hours_fri_end', true);
    $fri_closed = get_post_meta($post->ID, '_ws_hours_fri_closed', true);
    $sat_start = get_post_meta($post->ID, '_ws_hours_sat_start', true);
    $sat_end   = get_post_meta($post->ID, '_ws_hours_sat_end', true);
    $sat_closed = get_post_meta($post->ID, '_ws_hours_sat_closed', true);
    $sun_start = get_post_meta($post->ID, '_ws_hours_sun_start', true);
    $sun_end   = get_post_meta($post->ID, '_ws_hours_sun_end', true);
    $sun_closed = get_post_meta($post->ID, '_ws_hours_sun_closed', true);
    // Backward compatibility: prefill from legacy _ws_hours JSON if new fields are empty
    $legacy_hours = get_post_meta($post->ID, '_ws_hours', true);
    if ((!$hours_mon && !$hours_tue && !$hours_wed && !$hours_thu && !$hours_fri && !$hours_sat && !$hours_sun) && !empty($legacy_hours)) {
        if (is_array($legacy_hours)) {
            $hours_mon = isset($legacy_hours['Mon']) ? $legacy_hours['Mon'] : $hours_mon;
            $hours_tue = isset($legacy_hours['Tue']) ? $legacy_hours['Tue'] : $hours_tue;
            $hours_wed = isset($legacy_hours['Wed']) ? $legacy_hours['Wed'] : $hours_wed;
            $hours_thu = isset($legacy_hours['Thu']) ? $legacy_hours['Thu'] : $hours_thu;
            $hours_fri = isset($legacy_hours['Fri']) ? $legacy_hours['Fri'] : $hours_fri;
            $hours_sat = isset($legacy_hours['Sat']) ? $legacy_hours['Sat'] : $hours_sat;
            $hours_sun = isset($legacy_hours['Sun']) ? $legacy_hours['Sun'] : $hours_sun;
        } else {
            $decoded = json_decode($legacy_hours, true);
            if (is_array($decoded)) {
                $hours_mon = isset($decoded['Mon']) ? $decoded['Mon'] : $hours_mon;
                $hours_tue = isset($decoded['Tue']) ? $decoded['Tue'] : $hours_tue;
                $hours_wed = isset($decoded['Wed']) ? $decoded['Wed'] : $hours_wed;
                $hours_thu = isset($decoded['Thu']) ? $decoded['Thu'] : $hours_thu;
                $hours_fri = isset($decoded['Fri']) ? $decoded['Fri'] : $hours_fri;
                $hours_sat = isset($decoded['Sat']) ? $decoded['Sat'] : $hours_sat;
                $hours_sun = isset($decoded['Sun']) ? $decoded['Sun'] : $hours_sun;
            }
        }
    }
    $services = get_post_meta($post->ID, '_ws_services', true);
    $products = get_post_meta($post->ID, '_ws_products', true);
    $icon_id = get_post_meta($post->ID, '_ws_icon_id', true);
    ?>
    <p><label><?php _e('Title','ws-storelocatore'); ?></label><br>
    <input type="text" name="ws_title" value="<?php echo esc_attr($current_title); ?>" style="width:100%"></p>
    <p><label><?php _e('Address','ws-storelocatore'); ?></label><br>
    <input type="text" name="ws_address" value="<?php echo esc_attr($address); ?>" style="width:100%"></p>

    <p><label><?php _e('Contact Number','ws-storelocatore'); ?></label><br>
    <input type="text" name="ws_phone" value="<?php echo esc_attr($phone); ?>" style="width:100%"></p>

    <p><label><?php _e('Website','ws-storelocatore'); ?></label><br>
    <input type="url" name="ws_website" value="<?php echo esc_attr($website); ?>" style="width:100%"></p>

    <p style="display:flex;gap:10px;"><span style="flex:1"><label><?php _e('Latitude','ws-storelocatore'); ?></label><br>
    <input type="text" name="ws_lat" value="<?php echo esc_attr($lat); ?>"></span>
    <span style="flex:1"><label><?php _e('Longitude','ws-storelocatore'); ?></label><br>
    <input type="text" name="ws_lng" value="<?php echo esc_attr($lng); ?>"></span></p>

    <fieldset style="border:1px solid #ddd;padding:10px;margin-top:10px;">
      <legend style="padding:0 6px;"><?php _e('Products','ws-storelocatore'); ?></legend>
      <div id="ws-products-list">
        <?php
        $products_rows = [];
        if (is_array($products)) {
          foreach ($products as $prod) {
            if (is_array($prod)) {
              $products_rows[] = [
                'name' => isset($prod['name']) ? $prod['name'] : '',
                'icon_id' => isset($prod['icon_id']) ? intval($prod['icon_id']) : 0
              ];
            } else {
              $products_rows[] = [ 'name' => $prod, 'icon_id' => 0 ];
            }
          }
        }
        foreach ($products_rows as $row) {
          $preview = !empty($row['icon_id']) ? wp_get_attachment_image($row['icon_id'], [32,32]) : '';
          echo '<div class="ws-product-row" style="display:grid;grid-template-columns:90px 1fr 32px;gap:8px;align-items:center;margin-bottom:8px;">';
          echo '<div><div class="ws-product-preview">'.$preview.'</div><input type="hidden" name="ws_products_icon_id[]" value="'.esc_attr($row['icon_id']).'"> <button type="button" class="button ws-product-pick">'.esc_html__('Icon','ws-storelocatore').'</button></div>';
          echo '<input type="text" name="ws_products_name[]" value="'.esc_attr($row['name']).'" placeholder="'.esc_attr__('Name','ws-storelocatore').'">';
          echo '<button type="button" class="button ws-product-remove">×</button>';
          echo '</div>';
        }
        ?>
      </div>
      <p><button type="button" class="button" id="ws-add-product"><?php _e('Add row','ws-storelocatore'); ?></button></p>
    </fieldset>

    <fieldset style="border:1px solid #ddd;padding:10px;margin-top:10px;">
      <legend style="padding:0 6px;"><?php _e('Services','ws-storelocatore'); ?></legend>
      <div id="ws-services-list">
        <?php
        // Build a normalized list of rows from meta: supports array of strings or array of {name, icon_id}
        $services_rows = [];
        if (is_array($services)) {
          foreach ($services as $svc) {
            if (is_array($svc)) {
              $services_rows[] = [
                'name' => isset($svc['name']) ? $svc['name'] : '',
                'icon_id' => isset($svc['icon_id']) ? intval($svc['icon_id']) : 0
              ];
            } else {
              $services_rows[] = [ 'name' => $svc, 'icon_id' => 0 ];
            }
          }
        }
        foreach ($services_rows as $row) {
          $preview = !empty($row['icon_id']) ? wp_get_attachment_image($row['icon_id'], [32,32]) : '';
          echo '<div class="ws-service-row" style="display:grid;grid-template-columns:90px 1fr 32px;gap:8px;align-items:center;margin-bottom:8px;">';
          echo '<div><div class="ws-service-preview">'.$preview.'</div><input type="hidden" name="ws_services_icon_id[]" value="'.esc_attr($row['icon_id']).'"> <button type="button" class="button ws-service-pick">'.esc_html__('Icon','ws-storelocatore').'</button></div>';
          echo '<input type="text" name="ws_services_name[]" value="'.esc_attr($row['name']).'" placeholder="'.esc_attr__('Name','ws-storelocatore').'">';
          echo '<button type="button" class="button ws-service-remove">×</button>';
          echo '</div>';
        }
        ?>
      </div>
      <p><button type="button" class="button" id="ws-add-service"><?php _e('Add row','ws-storelocatore'); ?></button></p>
    </fieldset>

    <fieldset style="border:1px solid #ddd;padding:10px;">
      <legend style="padding:0 6px;"><?php _e('Working Hours (per day)','ws-storelocatore'); ?></legend>
      <?php
      // Prefill start/end/closed from legacy strings using a local closure (no global redeclare)
      $ws_prefill = function($existing, &$start, &$end, &$closed) {
        if (($start === '' && $end === '' && $closed === '') && $existing) {
          $val = trim($existing);
          if (strcasecmp($val, 'Closed') === 0) { $closed = '1'; return; }
          $parts = explode('-', $val);
          if (count($parts) === 2) {
            $start = trim($parts[0]);
            $end = trim($parts[1]);
          }
        }
      };
      $ws_prefill($hours_mon, $mon_start, $mon_end, $mon_closed);
      $ws_prefill($hours_tue, $tue_start, $tue_end, $tue_closed);
      $ws_prefill($hours_wed, $wed_start, $wed_end, $wed_closed);
      $ws_prefill($hours_thu, $thu_start, $thu_end, $thu_closed);
      $ws_prefill($hours_fri, $fri_start, $fri_end, $fri_closed);
      $ws_prefill($hours_sat, $sat_start, $sat_end, $sat_closed);
      $ws_prefill($hours_sun, $sun_start, $sun_end, $sun_closed);
      ?>
      <div style="display:grid;grid-template-columns:120px 1fr 1fr 120px;gap:8px;align-items:center;">
        <label>Mon</label>
        <input type="time" name="ws_hours_mon_start" value="<?php echo esc_attr($mon_start); ?>" placeholder="Start">
        <input type="time" name="ws_hours_mon_end" value="<?php echo esc_attr($mon_end); ?>" placeholder="End">
        <label><input type="checkbox" name="ws_hours_mon_closed" value="1" <?php checked($mon_closed, '1'); ?>> <?php _e('Closed','ws-storelocatore'); ?></label>
        <label>Tue</label>
        <input type="time" name="ws_hours_tue_start" value="<?php echo esc_attr($tue_start); ?>" placeholder="Start">
        <input type="time" name="ws_hours_tue_end" value="<?php echo esc_attr($tue_end); ?>" placeholder="End">
        <label><input type="checkbox" name="ws_hours_tue_closed" value="1" <?php checked($tue_closed, '1'); ?>> <?php _e('Closed','ws-storelocatore'); ?></label>
        <label>Wed</label>
        <input type="time" name="ws_hours_wed_start" value="<?php echo esc_attr($wed_start); ?>" placeholder="Start">
        <input type="time" name="ws_hours_wed_end" value="<?php echo esc_attr($wed_end); ?>" placeholder="End">
        <label><input type="checkbox" name="ws_hours_wed_closed" value="1" <?php checked($wed_closed, '1'); ?>> <?php _e('Closed','ws-storelocatore'); ?></label>
        <label>Thu</label>
        <input type="time" name="ws_hours_thu_start" value="<?php echo esc_attr($thu_start); ?>" placeholder="Start">
        <input type="time" name="ws_hours_thu_end" value="<?php echo esc_attr($thu_end); ?>" placeholder="End">
        <label><input type="checkbox" name="ws_hours_thu_closed" value="1" <?php checked($thu_closed, '1'); ?>> <?php _e('Closed','ws-storelocatore'); ?></label>
        <label>Fri</label>
        <input type="time" name="ws_hours_fri_start" value="<?php echo esc_attr($fri_start); ?>" placeholder="Start">
        <input type="time" name="ws_hours_fri_end" value="<?php echo esc_attr($fri_end); ?>" placeholder="End">
        <label><input type="checkbox" name="ws_hours_fri_closed" value="1" <?php checked($fri_closed, '1'); ?>> <?php _e('Closed','ws-storelocatore'); ?></label>
        <label>Sat</label>
        <input type="time" name="ws_hours_sat_start" value="<?php echo esc_attr($sat_start); ?>" placeholder="Start">
        <input type="time" name="ws_hours_sat_end" value="<?php echo esc_attr($sat_end); ?>" placeholder="End">
        <label><input type="checkbox" name="ws_hours_sat_closed" value="1" <?php checked($sat_closed, '1'); ?>> <?php _e('Closed','ws-storelocatore'); ?></label>
        <label>Sun</label>
        <input type="time" name="ws_hours_sun_start" value="<?php echo esc_attr($sun_start); ?>" placeholder="Start">
        <input type="time" name="ws_hours_sun_end" value="<?php echo esc_attr($sun_end); ?>" placeholder="End">
        <label><input type="checkbox" name="ws_hours_sun_closed" value="1" <?php checked($sun_closed, '1'); ?>> <?php _e('Closed','ws-storelocatore'); ?></label>
      </div>
    </fieldset>

    <p>
      <label><?php _e('Custom Marker Icon','ws-storelocatore'); ?></label><br>
      <?php
      $img = $icon_id ? wp_get_attachment_image($icon_id, [64,64]) : '';
      echo '<div id="ws-icon-preview">'.$img.'</div>';
      ?>
      <input type="hidden" name="ws_icon_id" id="ws_icon_id" value="<?php echo esc_attr($icon_id); ?>">
      <button class="button" id="ws-upload-icon"><?php _e('Upload/Choose Icon','ws-storelocatore'); ?></button>
    </p>

    <script>
    (function($){
      $('#ws-upload-icon').on('click', function(e){
        e.preventDefault();
        var frame = wp.media({ title: '<?php _e('Select Icon','ws-storelocatore') ?>', library: { type: 'image' }, multiple: false });
        frame.on('select', function(){
          var attachment = frame.state().get('selection').first().toJSON();
          $('#ws_icon_id').val(attachment.id);
          $('#ws-icon-preview').html('<img src="'+(attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url)+'" />');
        });
        frame.open();
      });

      // Services repeater logic
      function addServiceRow(name, iconId, iconUrl){
        var html = '<div class="ws-service-row" style="display:grid;grid-template-columns:90px 1fr 32px;gap:8px;align-items:center;margin-bottom:8px;">'
          + '<div><div class="ws-service-preview">'+(iconUrl?('<img src="'+iconUrl+'" style="width:32px;height:32px;object-fit:contain;"/>'):'')+'</div>'
          + '<input type="hidden" name="ws_services_icon_id[]" value="'+(iconId||'')+'"> '
          + '<button type="button" class="button ws-service-pick"><?php _e('Icon','ws-storelocatore') ?></button></div>'
          + '<input type="text" name="ws_services_name[]" value="'+(name||'')+'" placeholder="<?php _e('Name','ws-storelocatore') ?>">'
          + '<button type="button" class="button ws-service-remove">×</button>'
          + '</div>';
        $('#ws-services-list').append(html);
      }

      $('#ws-add-service').on('click', function(){ addServiceRow('', '', ''); });
      $(document).on('click', '.ws-service-remove', function(){ $(this).closest('.ws-service-row').remove(); });
      $(document).on('click', '.ws-service-pick', function(e){
        e.preventDefault();
        var row = $(this).closest('.ws-service-row');
        var frame = wp.media({ title: '<?php _e('Select Icon','ws-storelocatore') ?>', library: { type: 'image' }, multiple: false });
        frame.on('select', function(){
          var attachment = frame.state().get('selection').first().toJSON();
          row.find('input[name="ws_services_icon_id[]"]').val(attachment.id);
          var url = (attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url);
          row.find('.ws-service-preview').html('<img src="'+url+'" style="width:32px;height:32px;object-fit:contain;"/>');
        });
        frame.open();
      });

      // Products repeater logic
      function addProductRow(name, iconId, iconUrl){
        var html = '<div class="ws-product-row" style="display:grid;grid-template-columns:90px 1fr 32px;gap:8px;align-items:center;margin-bottom:8px;">'
          + '<div><div class="ws-product-preview">'+(iconUrl?('<img src="'+iconUrl+'" style="width:32px;height:32px;object-fit:contain;"/>'):'')+'</div>'
          + '<input type="hidden" name="ws_products_icon_id[]" value="'+(iconId||'')+'"> '
          + '<button type="button" class="button ws-product-pick"><?php _e('Icon','ws-storelocatore') ?></button></div>'
          + '<input type="text" name="ws_products_name[]" value="'+(name||'')+'" placeholder="<?php _e('Name','ws-storelocatore') ?>">'
          + '<button type="button" class="button ws-product-remove">×</button>'
          + '</div>';
        $('#ws-products-list').append(html);
      }
      $('#ws-add-product').on('click', function(){ addProductRow('', '', ''); });
      $(document).on('click', '.ws-product-remove', function(){ $(this).closest('.ws-product-row').remove(); });
      $(document).on('click', '.ws-product-pick', function(e){
        e.preventDefault();
        var row = $(this).closest('.ws-product-row');
        var frame = wp.media({ title: '<?php _e('Select Icon','ws-storelocatore') ?>', library: { type: 'image' }, multiple: false });
        frame.on('select', function(){
          var attachment = frame.state().get('selection').first().toJSON();
          row.find('input[name="ws_products_icon_id[]"]').val(attachment.id);
          var url = (attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url);
          row.find('.ws-product-preview').html('<img src="'+url+'" style="width:32px;height:32px;object-fit:contain;"/>');
        });
        frame.open();
      });
    })(jQuery);
    </script>
    <?php
}

add_action('save_post', function($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
    if (!isset($_POST['ws_store_meta_nonce']) || !wp_verify_nonce($_POST['ws_store_meta_nonce'],'ws_store_save_meta')) return;
    if (get_post_type($post_id) !== 'ws_store') return;

    // Save Title from meta box if provided, avoid recursive save_post loops
    if (isset($_POST['ws_title'])) {
        $new_title = sanitize_text_field($_POST['ws_title']);
        $current = get_post($post_id);
        if ($new_title !== '' && $current && $current->post_title !== $new_title) {
            static $ws_updating_title_direct = false;
            if (!$ws_updating_title_direct) {
                $ws_updating_title_direct = true;
                wp_update_post(['ID' => $post_id, 'post_title' => $new_title]);
                $ws_updating_title_direct = false;
            }
        }
    }

    $fields = [
        'ws_address' => '_ws_address',
        'ws_phone' => '_ws_phone',
        'ws_website' => '_ws_website',
        'ws_lat' => '_ws_lat',
        'ws_lng' => '_ws_lng',
        // Per-day hours (start/end/closed)
        'ws_hours_mon_start' => '_ws_hours_mon_start',
        'ws_hours_mon_end' => '_ws_hours_mon_end',
        'ws_hours_mon_closed' => '_ws_hours_mon_closed',
        'ws_hours_tue_start' => '_ws_hours_tue_start',
        'ws_hours_tue_end' => '_ws_hours_tue_end',
        'ws_hours_tue_closed' => '_ws_hours_tue_closed',
        'ws_hours_wed_start' => '_ws_hours_wed_start',
        'ws_hours_wed_end' => '_ws_hours_wed_end',
        'ws_hours_wed_closed' => '_ws_hours_wed_closed',
        'ws_hours_thu_start' => '_ws_hours_thu_start',
        'ws_hours_thu_end' => '_ws_hours_thu_end',
        'ws_hours_thu_closed' => '_ws_hours_thu_closed',
        'ws_hours_fri_start' => '_ws_hours_fri_start',
        'ws_hours_fri_end' => '_ws_hours_fri_end',
        'ws_hours_fri_closed' => '_ws_hours_fri_closed',
        'ws_hours_sat_start' => '_ws_hours_sat_start',
        'ws_hours_sat_end' => '_ws_hours_sat_end',
        'ws_hours_sat_closed' => '_ws_hours_sat_closed',
        'ws_hours_sun_start' => '_ws_hours_sun_start',
        'ws_hours_sun_end' => '_ws_hours_sun_end',
        'ws_hours_sun_closed' => '_ws_hours_sun_closed',
        'ws_icon_id' => '_ws_icon_id'
    ];
    foreach($fields as $input => $meta_key) {
        if (isset($_POST[$input])) {
            $val = $_POST[$input];
            // legacy fields handled separately; do not auto-delete when absent
            if ($meta_key === '_ws_website') {
                $val = esc_url_raw(preg_replace('/\s+/', '', trim($val)));
                if ($val && !preg_match('#^https?://#i', $val)) { $val = 'https://' . ltrim($val, '/'); }
            }
            // Per-day hours start/end
            if (strpos($meta_key, '_ws_hours_') === 0 && strpos($meta_key, '_closed') === false) { $val = sanitize_text_field($val); }
            if ($meta_key === '_ws_lat' || $meta_key === '_ws_lng') { $val = sanitize_text_field($val); }
            if ($meta_key === '_ws_icon_id') $val = intval($val);
            update_post_meta($post_id, $meta_key, $val);
        } else {
            // Closed checkbox: store empty when unchecked
            if (strpos($meta_key, '_closed') !== false) {
                delete_post_meta($post_id, $meta_key);
            } else {
                delete_post_meta($post_id, $meta_key);
            }
        }
    }

    // Save Services dynamic rows as array of {name, icon_id}
    if (isset($_POST['ws_services_name']) || isset($_POST['ws_services_icon_id'])) {
        $names = isset($_POST['ws_services_name']) ? (array)$_POST['ws_services_name'] : [];
        $icons = isset($_POST['ws_services_icon_id']) ? (array)$_POST['ws_services_icon_id'] : [];
        $out = [];
        $count = max(count($names), count($icons));
        for ($i = 0; $i < $count; $i++) {
            $n = isset($names[$i]) ? sanitize_text_field($names[$i]) : '';
            $id = isset($icons[$i]) ? intval($icons[$i]) : 0;
            if ($n === '' && $id === 0) continue;
            $out[] = ['name' => $n, 'icon_id' => $id];
        }
        update_post_meta($post_id, '_ws_services', $out);
    }

    // Save Products dynamic rows as array of {name, icon_id}
    if (isset($_POST['ws_products_name']) || isset($_POST['ws_products_icon_id'])) {
        $names = isset($_POST['ws_products_name']) ? (array)$_POST['ws_products_name'] : [];
        $icons = isset($_POST['ws_products_icon_id']) ? (array)$_POST['ws_products_icon_id'] : [];
        $out = [];
        $count = max(count($names), count($icons));
        for ($i = 0; $i < $count; $i++) {
            $n = isset($names[$i]) ? sanitize_text_field($names[$i]) : '';
            $id = isset($icons[$i]) ? intval($icons[$i]) : 0;
            if ($n === '' && $id === 0) continue;
            $out[] = ['name' => $n, 'icon_id' => $id];
        }
        update_post_meta($post_id, '_ws_products', $out);
    }

    // Auto-generate a meaningful title when missing; avoid recursive save_post
    static $ws_updating_title = false;
    $post = get_post($post_id);
    if (!$ws_updating_title && $post && (empty($post->post_title) || $post->post_status === 'auto-draft')) {
        $address = get_post_meta($post_id, '_ws_address', true);
        $lat = get_post_meta($post_id, '_ws_lat', true);
        $lng = get_post_meta($post_id, '_ws_lng', true);
        $new_title = $address ? $address : (($lat && $lng) ? ($lat . ',' . $lng) : ('Store ' . $post_id));
        $ws_updating_title = true;
        wp_update_post(['ID' => $post_id, 'post_title' => $new_title]);
        $ws_updating_title = false;
    }
});