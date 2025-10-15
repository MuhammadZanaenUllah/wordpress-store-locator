<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('admin_menu', function() {
    add_submenu_page(
        'edit.php?post_type=ws_store',
        __('Import Stores (CSV)','ws-storelocatore'),
        __('Import CSV','ws-storelocatore'),
        'manage_options',
        'ws_store_import_csv',
        'ws_store_import_csv_page'
    );
});

// Admin download handler for sample CSV (forces file download)
add_action('admin_post_ws_store_download_sample_csv', function(){
    if (!current_user_can('manage_options')) {
        wp_die(__('You do not have permission to download this file.','ws-storelocatore'));
    }
    $file = WS_STORELOCATOR_PATH . 'assets/sample-stores.csv';
    if (!file_exists($file)) {
        wp_die(__('Sample CSV not found.','ws-storelocatore'));
    }
    // Clean any existing output buffers
    if (ob_get_level()) { @ob_end_clean(); }
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="sample-stores.csv"');
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
});

function ws_store_import_csv_page(){
    if (!current_user_can('manage_options')) return;

    $result = null; $errors = []; $warnings = [];
    if (!empty($_POST['ws_store_import_nonce']) && wp_verify_nonce($_POST['ws_store_import_nonce'], 'ws_store_import')) {
        if (!empty($_FILES['ws_store_csv']) && is_array($_FILES['ws_store_csv'])) {
            $file = $_FILES['ws_store_csv'];
            $overrides = ['test_form' => false, 'mimes' => ['csv' => 'text/csv', 'txt' => 'text/plain']];
            $upload = wp_handle_upload($file, $overrides);
            if (isset($upload['error'])) { $errors[] = $upload['error']; }
            elseif (!empty($upload['file'])) {
                $path = $upload['file'];
                $result = ws_store_import_from_csv($path, $errors, $warnings);
            } else { $errors[] = __('Upload failed','ws-storelocatore'); }
        } else {
            $errors[] = __('Please select a CSV file','ws-storelocatore');
        }
    }

    echo '<div class="wrap">';
    echo '<h1>'.esc_html__('Import Stores from CSV','ws-storelocatore').'</h1>';
    echo '<p>'.esc_html__('Upload a CSV with columns: title,address,phone,website,lat,lng,services,products,hours_mon,hours_tue,hours_wed,hours_thu,hours_fri,hours_sat,hours_sun,icon_id','ws-storelocatore').'</p>';
    echo '<p>'.esc_html__('services and products can be comma- or semicolon-separated. Each item may optionally include an icon as "Name|ICON_ID" or "Name|ICON_URL". Example: "Bakery|123, Wi‑Fi, Takeaway|https://example.com/icon.png". hours_* columns are plain text like "09:00-18:00" or "Closed". Legacy "hours" JSON is also accepted via a single "hours" column. Advanced: you may provide "services_json" or "products_json" as a JSON array of {name, icon_url|icon_id}.','ws-storelocatore').'</p>';
    $download_url = admin_url('admin-post.php?action=ws_store_download_sample_csv');
    echo '<p><a href="'.esc_url($download_url).'" class="button">'.esc_html__('Download Sample CSV','ws-storelocatore').'</a></p>';

    if ($result) {
        printf('<div class="updated"><p>%s</p></div>', esc_html(sprintf(__('Imported %d stores.','ws-storelocatore'), intval($result['imported']))));
        if (!empty($result['skipped'])) printf('<div class="notice-warning"><p>%s</p></div>', esc_html(sprintf(__('Skipped %d rows','ws-storelocatore'), intval($result['skipped']))));
    }
    if (!empty($warnings)) {
        echo '<div class="notice-warning"><p>'.esc_html__('Some non-critical issues occurred:','ws-storelocatore').'</p><ul>';
        foreach($warnings as $w){ echo '<li>'.esc_html($w).'</li>'; }
        echo '</ul></div>';
    }
    if (!empty($errors)) {
        echo '<div class="error"><p>'.esc_html__('Errors occurred during import:','ws-storelocatore').'</p><ul>';
        foreach($errors as $e){ echo '<li>'.esc_html($e).'</li>'; }
        echo '</ul></div>';
    }

    echo '<form method="post" enctype="multipart/form-data">';
    wp_nonce_field('ws_store_import','ws_store_import_nonce');
    echo '<table class="form-table"><tr><th><label>'.esc_html__('CSV File','ws-storelocatore').'</label></th><td><input type="file" name="ws_store_csv" accept=".csv,.txt"></td></tr></table>';
    submit_button(__('Import','ws-storelocatore'));
    echo '</form>';
    echo '</div>';
}

function ws_store_import_from_csv($file_path, &$errors, &$warnings){
    // Helper: parse a delimited list into array of {name, icon_id}
    $parse_list_with_icons = function($val, $post_id) use (&$warnings){
        $items = array_filter(array_map('trim', preg_split('/[,;]/', (string)$val)));
        $out = [];
        foreach($items as $item){
            $name = $item; $iconId = 0;
            // Support "Name|ICON" syntax
            if (strpos($item, '|') !== false) {
                list($n, $icon) = array_map('trim', explode('|', $item, 2));
                $name = $n;
                if ($icon !== '') {
                    if (preg_match('/^\d+$/', $icon)) {
                        $iconId = intval($icon);
                    } else if (filter_var($icon, FILTER_VALIDATE_URL)) {
                        // Sideload image and get attachment id
                        require_once ABSPATH . 'wp-admin/includes/file.php';
                        require_once ABSPATH . 'wp-admin/includes/media.php';
                        require_once ABSPATH . 'wp-admin/includes/image.php';
                        $url = $icon;
                        $added = media_sideload_image($url, $post_id, null, 'src');
                        if (!is_wp_error($added) && is_string($added)) {
                            $aid = attachment_url_to_postid($added);
                            if ($aid) { $iconId = intval($aid); }
                        } else {
                            $warnings[] = sprintf(__('Failed to sideload icon for "%s": %s','ws-storelocatore'), $name, is_wp_error($added) ? $added->get_error_message() : __('unknown error','ws-storelocatore'));
                        }
                    }
                }
            }
            $name = sanitize_text_field($name);
            if ($name === '') continue;
            $out[] = ['name' => $name, 'icon_id' => $iconId];
        }
        return $out;
    };
    $imported = 0; $skipped = 0;
    if (!file_exists($file_path)) { $errors[] = __('File not found','ws-storelocatore'); return ['imported'=>0,'skipped'=>0]; }
    $fh = fopen($file_path, 'r');
    if (!$fh) { $errors[] = __('Cannot open file','ws-storelocatore'); return ['imported'=>0,'skipped'=>0]; }

    $headers = fgetcsv($fh);
    if (!$headers || !is_array($headers)) { $errors[] = __('CSV is empty or invalid','ws-storelocatore'); fclose($fh); return ['imported'=>0,'skipped'=>0]; }
    $headers = array_map(function($h){ return strtolower(trim($h)); }, $headers);

    while(($row = fgetcsv($fh)) !== false){
        if (count($row) === 1 && trim($row[0]) === '') { $skipped++; continue; }
        $data = [];
        foreach($headers as $i => $key){ $data[$key] = isset($row[$i]) ? $row[$i] : ''; }

        $title = isset($data['title']) ? sanitize_text_field($data['title']) : '';
        if (!$title) { $skipped++; continue; }

        $post_id = wp_insert_post([
            'post_type' => 'ws_store',
            'post_title' => $title,
            'post_content' => isset($data['content']) ? sanitize_textarea_field($data['content']) : '',
            'post_status' => 'publish'
        ], true);
        if (is_wp_error($post_id)) { $errors[] = $post_id->get_error_message(); $skipped++; continue; }

        $map = [
            'address' => '_ws_address',
            'phone' => '_ws_phone',
            'website' => '_ws_website',
            'lat' => '_ws_lat',
            'lng' => '_ws_lng',
            'services' => '_ws_services',
            'products' => '_ws_products',
            'icon_id' => '_ws_icon_id',
            // New per-day hours columns
            'hours_mon' => '_ws_hours_mon',
            'hours_tue' => '_ws_hours_tue',
            'hours_wed' => '_ws_hours_wed',
            'hours_thu' => '_ws_hours_thu',
            'hours_fri' => '_ws_hours_fri',
            'hours_sat' => '_ws_hours_sat',
            'hours_sun' => '_ws_hours_sun'
        ];

        foreach($map as $csvKey => $metaKey){
            if (!isset($data[$csvKey])) continue;
            $val = $data[$csvKey];
            switch($metaKey){
                case '_ws_services':
                    // Prefer services_json if present
                    if (isset($data['services_json']) && $data['services_json'] !== '') {
                        $decoded = json_decode($data['services_json'], true);
                        if (is_array($decoded)) {
                            $rows = [];
                            foreach($decoded as $item){
                                $name = isset($item['name']) ? sanitize_text_field($item['name']) : '';
                                $iconId = 0;
                                if (isset($item['icon_id'])) $iconId = intval($item['icon_id']);
                                elseif (isset($item['icon_url']) && filter_var($item['icon_url'], FILTER_VALIDATE_URL)) {
                                    require_once ABSPATH . 'wp-admin/includes/file.php';
                                    require_once ABSPATH . 'wp-admin/includes/media.php';
                                    require_once ABSPATH . 'wp-admin/includes/image.php';
                                    $added = media_sideload_image($item['icon_url'], $post_id, null, 'src');
                                    if (!is_wp_error($added) && is_string($added)) {
                                        $aid = attachment_url_to_postid($added);
                                        if ($aid) { $iconId = intval($aid); }
                                    } else {
                                        $warnings[] = sprintf(__('Failed to sideload icon for "%s": %s','ws-storelocatore'), $name, is_wp_error($added) ? $added->get_error_message() : __('unknown error','ws-storelocatore'));
                                    }
                                }
                                if ($name !== '') $rows[] = ['name'=>$name,'icon_id'=>$iconId];
                            }
                            $val = $rows;
                        } else {
                            $val = $parse_list_with_icons($val, $post_id);
                        }
                    } else {
                        $val = $parse_list_with_icons($val, $post_id);
                    }
                    break;
                case '_ws_products':
                    if (isset($data['products_json']) && $data['products_json'] !== '') {
                        $decoded = json_decode($data['products_json'], true);
                        if (is_array($decoded)) {
                            $rows = [];
                            foreach($decoded as $item){
                                $name = isset($item['name']) ? sanitize_text_field($item['name']) : '';
                                $iconId = 0;
                                if (isset($item['icon_id'])) $iconId = intval($item['icon_id']);
                                elseif (isset($item['icon_url']) && filter_var($item['icon_url'], FILTER_VALIDATE_URL)) {
                                    require_once ABSPATH . 'wp-admin/includes/file.php';
                                    require_once ABSPATH . 'wp-admin/includes/media.php';
                                    require_once ABSPATH . 'wp-admin/includes/image.php';
                                    $added = media_sideload_image($item['icon_url'], $post_id, null, 'src');
                                    if (!is_wp_error($added) && is_string($added)) {
                                        $aid = attachment_url_to_postid($added);
                                        if ($aid) { $iconId = intval($aid); }
                                    } else {
                                        $warnings[] = sprintf(__('Failed to sideload icon for "%s": %s','ws-storelocatore'), $name, is_wp_error($added) ? $added->get_error_message() : __('unknown error','ws-storelocatore'));
                                    }
                                }
                                if ($name !== '') $rows[] = ['name'=>$name,'icon_id'=>$iconId];
                            }
                            $val = $rows;
                        } else {
                            $val = $parse_list_with_icons($val, $post_id);
                        }
                    } else {
                        $val = $parse_list_with_icons($val, $post_id);
                    }
                    break;
                case '_ws_hours_mon':
                case '_ws_hours_tue':
                case '_ws_hours_wed':
                case '_ws_hours_thu':
                case '_ws_hours_fri':
                case '_ws_hours_sat':
                case '_ws_hours_sun':
                    $val = sanitize_text_field($val);
                    break;
                case '_ws_website':
                    $val = esc_url_raw(preg_replace('/\s+/', '', trim($val)));
                    if ($val && !preg_match('#^https?://#i', $val)) { $val = 'https://' . ltrim($val, '/'); }
                    break;
                case '_ws_icon_id':
                    $val = intval($val);
                    break;
                case '_ws_lat':
                case '_ws_lng':
                    $val = sanitize_text_field($val);
                    break;
                default:
                    $val = sanitize_text_field($val);
            }
            if ($val === '' || $val === null) continue;
            update_post_meta($post_id, $metaKey, $val);
        }

        // Legacy support: if a single "hours" JSON column exists, map it to new per-day metas
        if (isset($data['hours']) && $data['hours'] !== '') {
            $json = trim($data['hours']);
            $decoded = json_decode($json, true);
            if (is_array($decoded)) {
                $days = ['Mon'=>'_ws_hours_mon','Tue'=>'_ws_hours_tue','Wed'=>'_ws_hours_wed','Thu'=>'_ws_hours_thu','Fri'=>'_ws_hours_fri','Sat'=>'_ws_hours_sat','Sun'=>'_ws_hours_sun'];
                foreach($days as $day => $metaKey){
                    if (!empty($decoded[$day])) update_post_meta($post_id, $metaKey, sanitize_text_field($decoded[$day]));
                }
            }
        }

        $imported++;
    }

    fclose($fh);
    return ['imported'=>$imported,'skipped'=>$skipped];
}