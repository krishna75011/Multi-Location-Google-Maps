<?php

/**
 * Plugin Name: Multi Location Google Maps Pro
 * Plugin URI: https://webixsoftwares.com/multi-location-google-maps
 * Description: Display Google Maps with multiple locations. Just enter addresses - coordinates auto-detected! Hover for info, click to open in Google Maps. Fully responsive.
 * Version: 2.0.0
 * Author: Webix Softwares
 * Author URI: https://webixsoftwares.com
 * License: GPL v2 or later
 * Text Domain: multi-location-maps
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Plugin activation hook
register_activation_hook(__FILE__, array('Multi_Location_Google_Maps_Pro', 'activate_plugin'));

class Multi_Location_Google_Maps_Pro
{

    private $plugin_name = 'multi-location-google-maps-pro';
    private $version = '2.0.0';

    public function __construct()
    {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_notices', array($this, 'show_geocode_errors'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_shortcode('mlgm_map', array($this, 'render_map_shortcode'));
    }

    // Plugin activation - generate auto Map ID
    public static function activate_plugin()
    {
        // Generate auto Map ID if not already set
        if (empty(get_option('mlgm_map_id'))) {
            $auto_map_id = self::generate_auto_map_id();
            update_option('mlgm_map_id', $auto_map_id);
        }
    }

    // Generate auto Map ID based on site URL
    public static function generate_auto_map_id()
    {
        // Create a unique Map ID based on site URL and domain
        $site_url = get_site_url();
        $parsed_url = parse_url($site_url);
        $domain = $parsed_url['host'] ?? 'unknown';

        // Remove www. and convert to lowercase
        $domain = strtolower(str_replace('www.', '', $domain));

        // Create ID: mlgm_[domain]_[randomized hash]
        $random_suffix = substr(md5(uniqid()), 0, 8);
        $map_id = 'mlgm_' . str_replace('.', '_', $domain) . '_' . $random_suffix;

        return $map_id;
    }



    // Add admin menu
    public function add_admin_menu()
    {
        add_menu_page(
            'Multi Location Maps',
            'Location Maps',
            'manage_options',
            'multi-location-maps-pro',
            array($this, 'admin_page'),
            'dashicons-location',
            30
        );
    }

    // Register settings
    public function register_settings()
    {
        register_setting('mlgm_settings', 'mlgm_api_key');
        register_setting('mlgm_settings', 'mlgm_locations');
        register_setting('mlgm_settings', 'mlgm_default_zoom');
        register_setting('mlgm_settings', 'mlgm_map_height');
        register_setting('mlgm_settings', 'mlgm_marker_image');
        register_setting('mlgm_settings', 'mlgm_map_id');
    }

    // AJAX handler for geocoding
    public function ajax_geocode_address()
    {
        check_ajax_referer('mlgm_nonce', 'nonce');

        $address = sanitize_text_field($_POST['address']);
        $api_key = get_option('mlgm_api_key', '');

        if (empty($api_key)) {
            wp_send_json_error(array('message' => 'API key not configured'));
        }

        $geocode_url = 'https://maps.googleapis.com/maps/api/geocode/json?address=' . urlencode($address) . '&key=' . $api_key;

        $response = wp_remote_get($geocode_url);

        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => 'Failed to connect to Google API'));
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($data['status'] === 'OK' && !empty($data['results'])) {
            $result = $data['results'][0];
            wp_send_json_success(array(
                'lat' => $result['geometry']['location']['lat'],
                'lng' => $result['geometry']['location']['lng'],
                'formatted_address' => $result['formatted_address']
            ));
        } else {
            wp_send_json_error(array('message' => 'Address not found'));
        }
    }

    // Enqueue scripts and styles
    public function enqueue_scripts()
    {
        wp_enqueue_style(
            $this->plugin_name,
            plugin_dir_url(__FILE__) . 'css/mlgm-styles.css',
            array(),
            $this->version
        );

        wp_enqueue_script(
            $this->plugin_name,
            plugin_dir_url(__FILE__) . 'js/mlgm-script.js',
            array('jquery'),
            $this->version,
            true
        );

        // Pass data to JavaScript
        $locations = json_decode(get_option('mlgm_locations', '[]'), true);

        // Geocode addresses if needed
        $locations = $this->process_locations($locations);

        wp_localize_script($this->plugin_name, 'mlgmData', array(
            'apiKey' => get_option('mlgm_api_key', ''),
            'locations' => $locations,
            'defaultZoom' => intval(get_option('mlgm_default_zoom', 10)),
            'markerImage' => get_option('mlgm_marker_image', ''),
            'mapId' => get_option('mlgm_map_id', ''),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('mlgm_nonce')
        ));
    }


    // Process locations and geocode addresses if lat/lng missing
    private function process_locations($locations)
    {
        if (empty($locations)) {
            return array();
        }

        $api_key = get_option('mlgm_api_key', '');
        if (empty($api_key)) {
            return $locations;
        }

        $processed_locations = array();
        $errors = array();

        foreach ($locations as $index => &$location) {
            // If lat/lng not provided but address is, geocode it
            if ((empty($location['lat']) || empty($location['lng'])) && !empty($location['address'])) {
                $geocode_url = 'https://maps.googleapis.com/maps/api/geocode/json?address=' . urlencode($location['address']) . '&key=' . $api_key;

                $response = wp_remote_get($geocode_url);

                if (!is_wp_error($response)) {
                    $body = wp_remote_retrieve_body($response);
                    $data = json_decode($body, true);

                    if ($data['status'] === 'OK' && !empty($data['results'])) {
                        $result = $data['results'][0];
                        $location['lat'] = $result['geometry']['location']['lat'];
                        $location['lng'] = $result['geometry']['location']['lng'];
                        if (empty($location['address'])) {
                            $location['address'] = $result['formatted_address'];
                        }
                        $location['geocode_status'] = 'success';
                        $processed_locations[] = $location;
                    } else {
                        // Geocoding failed - store error info
                        $location['geocode_status'] = 'failed';
                        $location['geocode_error'] = $data['status'];
                        $errors[] = array(
                            'title' => $location['title'],
                            'address' => $location['address'],
                            'status' => $data['status']
                        );
                        // Still add location but mark it
                        $processed_locations[] = $location;
                    }
                } else {
                    // API connection error
                    $location['geocode_status'] = 'error';
                    $location['geocode_error'] = 'CONNECTION_ERROR';
                    $errors[] = array(
                        'title' => $location['title'],
                        'address' => $location['address'],
                        'status' => 'CONNECTION_ERROR'
                    );
                    $processed_locations[] = $location;
                }
            } else {
                // Location already has coordinates
                $location['geocode_status'] = 'has_coordinates';
                $processed_locations[] = $location;
            }
        }

        // Store errors for admin notice
        if (!empty($errors)) {
            set_transient('mlgm_geocode_errors', $errors, 45);
        } else {
            delete_transient('mlgm_geocode_errors');
        }

        return $processed_locations;
    }

    // Show admin notices for geocoding errors
    public function show_geocode_errors()
    {
        $errors = get_transient('mlgm_geocode_errors');
        if (!empty($errors) && is_array($errors)) {
            echo '<div class="notice notice-warning is-dismissible" style="padding: 15px;">';
            echo '<h3 style="margin-top: 0;"><svg style="width: 20px; height: 20px; display: inline-block; margin-right: 8px; vertical-align: middle;" viewBox="0 0 24 24" fill="#856404"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>Address Geocoding Issues</h3>';
            echo '<p>The following locations could not be geocoded. Please check and correct the addresses:</p>';
            echo '<table class="widefat" style="margin-top: 10px; background: white;">';
            echo '<thead><tr><th>Location</th><th>Address</th><th>Issue</th><th>Solution</th></tr></thead>';
            echo '<tbody>';

            foreach ($errors as $error) {
                $issue = '';
                $solution = '';

                switch ($error['status']) {
                    case 'ZERO_RESULTS':
                        $issue = 'Address not found';
                        $solution = 'Make address more specific (add city, state, country)';
                        break;
                    case 'INVALID_REQUEST':
                        $issue = 'Invalid address format';
                        $solution = 'Check for typos or special characters';
                        break;
                    case 'REQUEST_DENIED':
                        $issue = 'API key issue';
                        $solution = 'Check API key restrictions and Geocoding API is enabled';
                        break;
                    case 'OVER_QUERY_LIMIT':
                        $issue = 'Quota exceeded';
                        $solution = 'Enable billing in Google Cloud Console';
                        break;
                    case 'CONNECTION_ERROR':
                        $issue = 'Cannot connect to Google API';
                        $solution = 'Check internet connection or try again later';
                        break;
                    default:
                        $issue = $error['status'];
                        $solution = 'Verify address is correct';
                }

                echo '<tr>';
                echo '<td><strong>' . esc_html($error['title']) . '</strong></td>';
                echo '<td>' . esc_html($error['address']) . '</td>';
                echo '<td><span style="color: #d63638;">' . esc_html($issue) . '</span></td>';
                echo '<td>' . esc_html($solution) . '</td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
            echo '<p style="margin-top: 15px;"><strong>Note:</strong> Locations with errors will not appear on your map until addresses are corrected.</p>';
            echo '</div>';
        }
    }

    // Admin page HTML
    public function admin_page()
    {
        $api_key = get_option('mlgm_api_key', '');
        $locations = json_decode(get_option('mlgm_locations', '[]'), true);
        if (!is_array($locations)) {
            $locations = array();
        }
?>
        <div class="wrap">
            <h1>
                <svg style="width: 32px; height: 32px; display: inline-block; margin-right: 10px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                    <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm3.5-9c.83 0 1.5-.67 1.5-1.5S16.33 8 15.5 8 14 8.67 14 9.5s.67 1.5 1.5 1.5zm-7 0c.83 0 1.5-.67 1.5-1.5S9.33 8 8.5 8 7 8.67 7 9.5 7.67 11 8.5 11zm3.5 6.5c2.33 0 4.31-1.46 5.11-3.5H6.89c.8 2.04 2.78 3.5 5.11 3.5z" />
                </svg>
                Multi Location Google Maps Pro
            </h1>
            <p class="description" style="font-size: 16px; margin-bottom: 20px;">
                <svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                    <path d="M12 2c-5.33 4.55-8 8.48-8 11.8 0 4.98 2.67 8.2 8 8.2s8-3.22 8-8.2c0-3.32-2.67-7.25-8-11.8zm0 18c-4.42 0-6-2.55-6-6.2 0-2.34 1.08-5.36 6-9.6 4.92 4.24 6 7.26 6 9.6 0 3.65-1.58 6.2-6 6.2z" />
                </svg>
                <strong>New!</strong> Just enter addresses - coordinates are auto-detected!
            </p>

            <!-- Author Information -->
            <div style="background: linear-gradient(135deg, #1c944c 0%, #156b38 100%); color: white; padding: 20px; border-radius: 8px; margin-bottom: 25px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <div>
                        <h3 style="margin: 0 0 8px 0; font-size: 18px; color: white;">
                            <svg style="width: 20px; height: 20px; display: inline-block; margin-right: 8px; vertical-align: middle;" viewBox="0 0 24 24" fill="white" stroke="white" stroke-width="1.5">
                                <path d="M12 11c1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3 1.34 3 3 3zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z" />
                            </svg>
                            Developed by Webix Softwares
                        </h3>
                        <p style="margin: 5px 0; font-size: 14px; opacity: 0.95;">
                            Powering location-based mapping solutions with simplicity and elegance
                        </p>
                        <p style="margin: 10px 0 0 0; font-size: 13px; opacity: 0.85;">
                            <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="white" stroke="white" stroke-width="1">
                                <circle cx="12" cy="7" r="3" />
                                <path d="M12 14c-4 0-6 2-6 4v2h12v-2c0-2-2-4-6-4z" />
                            </svg>
                            Version 2.0.0 |
                            <svg style="width: 14px; height: 14px; display: inline-block; margin: 0 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="white" stroke="white" stroke-width="1.5">
                                <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z" />
                            </svg>
                            <a href="https://webixsoftwares.com" target="_blank" style="color: white; text-decoration: underline;">webixsoftwares.com</a> |
                            <svg style="width: 14px; height: 14px; display: inline-block; margin: 0 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="white" stroke="white" stroke-width="1">
                                <path d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z" />
                            </svg>
                            <a href="https://webixsoftwares.com/contact" target="_blank" style="color: white; text-decoration: underline;">Contact Us</a>
                        </p>
                    </div>
                    <div style="text-align: center;">
                        <svg style="width: 48px; height: 48px; margin-bottom: 8px;" viewBox="0 0 24 24" fill="white" stroke="white" stroke-width="1">
                            <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm0-13c-2.76 0-5 2.24-5 5s2.24 5 5 5 5-2.24 5-5-2.24-5-5-5z" />
                        </svg>
                        <p style="margin: 0; font-size: 12px; opacity: 0.85;">Multi-Location<br>Google Maps</p>
                    </div>
                </div>
            </div>

            <form method="post" action="options.php" id="mlgm-settings-form">
                <?php settings_fields('mlgm_settings'); ?>

                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="mlgm_api_key">Google Maps API Key <span style="color: red;">*</span></label>
                        </th>
                        <td>
                            <input type="text"
                                id="mlgm_api_key"
                                name="mlgm_api_key"
                                value="<?php echo esc_attr($api_key); ?>"
                                class="regular-text"
                                style="width: 500px; max-width: 100%;">
                            <button type="button"
                                id="test_api_key"
                                class="button button-secondary"
                                style="margin-left: 10px; vertical-align: middle;">
                                <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M15.5 1h-8C6.12 1 5 2.12 5 3.5v17C5 21.88 6.12 23 7.5 23h8c1.38 0 2.5-1.12 2.5-2.5v-17C18 2.12 16.88 1 15.5 1zm-4 21c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5zm4.5-4H7V4h9v14z" />
                                </svg>
                                Test API Key
                            </button>
                            <div id="api_test_result" style="margin-top: 10px;"></div>
                            <p class="description">
                                <strong>Required:</strong> Get your API key from <a href="https://console.cloud.google.com/google/maps-apis" target="_blank">Google Cloud Console</a><br>
                                <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 4px; vertical-align: middle;" viewBox="0 0 24 24" fill="#dc3545">
                                    <path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z" />
                                </svg>
                                Make sure to enable both <strong>Maps JavaScript API</strong> and <strong>Geocoding API</strong><br>
                                <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 4px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                                    <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z" />
                                </svg>
                                Click "Test API Key" to verify your key is working correctly
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="mlgm_default_zoom">Default Zoom Level</label>
                        </th>
                        <td>
                            <input type="number"
                                id="mlgm_default_zoom"
                                name="mlgm_default_zoom"
                                value="<?php echo esc_attr(get_option('mlgm_default_zoom', 10)); ?>"
                                min="1"
                                max="20">
                            <p class="description">Zoom level (1-20, default: 10)</p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="mlgm_map_height">Map Height</label>
                        </th>
                        <td>
                            <input type="text"
                                id="mlgm_map_height"
                                name="mlgm_map_height"
                                value="<?php echo esc_attr(get_option('mlgm_map_height', '500px')); ?>"
                                class="regular-text">
                            <p class="description">Map height (e.g., 500px or 50vh)</p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="mlgm_marker_image">Custom Marker Image URL</label>
                        </th>
                        <td>
                            <input type="text"
                                id="mlgm_marker_image"
                                name="mlgm_marker_image"
                                value="<?php echo esc_attr(get_option('mlgm_marker_image', '')); ?>"
                                class="regular-text"
                                style="width: 500px; max-width: 100%;">
                            <p class="description">Custom image for your map markers. Recommended size: 32x32 pixels.</p>
                            <div id="mlgm_marker_image_preview" style="margin-top: 10px;">
                                <?php if (!empty(get_option('mlgm_marker_image', ''))) : ?>
                                    <img src="<?php echo esc_attr(get_option('mlgm_marker_image', '')); ?>" style="max-width: 100px; height: auto;">
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="mlgm_map_id">Google Maps ID <span style="color: #1c944c; font-weight: normal;">(Auto-generated)</span></label>
                        </th>
                        <td>
                            <div style="background: #e8f5e9; border: 1px solid #1c944c; border-radius: 6px; padding: 15px; margin-bottom: 15px;">
                                <p style="margin: 0 0 10px 0; font-weight: 600; color: #156b38;">
                                    <svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#156b38">
                                        <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z" />
                                    </svg>
                                    Auto Map ID Generated
                                </p>
                                <div style="background: white; border: 1px solid #ddd; border-radius: 4px; padding: 10px 12px; margin-bottom: 10px; font-family: monospace; word-break: break-all; font-size: 12px; color: #333;">
                                    <?php echo esc_html(get_option('mlgm_map_id', 'No ID')); ?>
                                </div>
                                <p style="margin: 0; font-size: 12px; color: #555;">
                                    Your plugin has automatically created a Map ID. Advanced Markers will work with this ID.<br>
                                    <a href="https://developers.google.com/maps/documentation/javascript/advanced-markers" target="_blank" style="color: #1c944c; font-weight: 600;">Learn how to configure this Map ID in Google Cloud Console</a>
                                </p>
                            </div>
                            <p style="margin-bottom: 10px;"><strong>Optional: Use a Custom Map ID</strong></p>
                            <input type="text"
                                id="mlgm_map_id"
                                name="mlgm_map_id"
                                value="<?php echo esc_attr(get_option('mlgm_map_id', '')); ?>"
                                class="regular-text"
                                style="width: 500px; max-width: 100%;">
                            <p class="description">
                                If you have a Map ID from Google Cloud Console, paste it here to use your custom ID instead.<br>
                                <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 5px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                                    <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z" />
                                </svg>The auto-generated ID works perfectly fine for standard markers<br>
                                <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 5px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                                    <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z" />
                                </svg>Custom Map IDs unlock advanced styling and customization features
                            </p>
                        </td>
                    </tr>
                </table>

                <hr style="margin: 30px 0;">

                <h2>
                    <svg style="width: 22px; height: 22px; display: inline-block; margin-right: 8px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm5 11h-4v4h-2v-4H7v-2h4V7h2v4h4v2z" />
                    </svg>
                    Manage Locations
                </h2>
                <p class="description">Add your locations below. Just enter the address - coordinates will be auto-detected!</p>

                <div id="locations-container" style="margin-top: 20px;">
                    <?php
                    if (empty($locations)) {
                        // Show one empty location by default
                        $locations = array(array('title' => '', 'address' => '', 'info' => ''));
                    }

                    foreach ($locations as $index => $location) {
                        $this->render_location_row($index, $location);
                    }
                    ?>
                </div>

                <p style="margin-top: 20px;">
                    <button type="button" id="add-location" class="button button-secondary" style="background: #00a32a; color: white; border-color: #00a32a;">
                        <svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="white">
                            <path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z" />
                        </svg>
                        Add Another Location
                    </button>
                </p>

                <input type="hidden" id="mlgm_locations" name="mlgm_locations" value="">

                <?php submit_button('Save All Settings', 'primary large'); ?>
            </form>

            <hr style="margin: 40px 0;">

            <div style="background: #fff; border-left: 4px solid #00a32a; padding: 20px; margin: 20px 0;">
                <h2 style="margin-top: 0;">
                    <svg style="width: 22px; height: 22px; display: inline-block; margin-right: 8px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z" />
                    </svg>
                    How to Use
                </h2>
                <ol style="font-size: 15px; line-height: 1.8;">
                    <li>Add your locations using the form above (just enter addresses!)</li>
                    <li>Click "Save All Settings" - coordinates will be auto-detected</li>
                    <li>Add the shortcode <code style="background: #f0f0f1; padding: 4px 8px; border-radius: 3px;">[mlgm_map]</code> to any page or post</li>
                    <li>Customize with attributes: <code style="background: #f0f0f1; padding: 4px 8px; border-radius: 3px;">[mlgm_map zoom="15" height="600px"]</code></li>
                    <li>That's it! Your map will display with all locations</li>
                </ol>

                <h3>
                    <svg style="width: 18px; height: 18px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z" />
                    </svg>
                    Features:
                </h3>
                <ul style="font-size: 14px; line-height: 1.8;">
                    <li>
                        <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z" />
                        </svg>
                        <strong>Auto-geocoding:</strong> Just enter addresses, coordinates detected automatically when you save
                    </li>
                    <li>
                        <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z" />
                        </svg>
                        <strong>Easy form interface:</strong> Simple fields, no JSON or technical knowledge needed
                    </li>
                    <li>
                        <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z" />
                        </svg>
                        <strong>Hover info:</strong> Shows location details on marker hover
                    </li>
                    <li>
                        <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z" />
                        </svg>
                        <strong>Click to navigate:</strong> Opens location in Google Maps in new tab
                    </li>
                    <li>
                        <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z" />
                        </svg>
                        <strong>Fully responsive:</strong> Works perfectly on desktop, tablet, and mobile
                    </li>
                    <li>
                        <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z" />
                        </svg>
                        <strong>Unlimited locations:</strong> Add as many locations as you need
                    </li>
                </ul>

                <h3>
                    <svg style="width: 18px; height: 18px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                        <path d="M17 3H5c-1.11 0-2 .9-2 2v14c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V7l-4-4zm-5 16c-1.66 0-3-1.34-3-3s1.34-3 3-3 3 1.34 3 3-1.34 3-3 3zm3-10H5V5h10v4z" />
                    </svg>
                    Tips for Best Results:
                </h3>
                <ul style="font-size: 14px; line-height: 1.8;">
                    <li>
                        <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                            <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z" />
                        </svg>
                        Be specific with addresses - include street, city, state/province, and country
                    </li>
                    <li>
                        <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                            <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z" />
                        </svg>
                        Famous landmarks work great (e.g., "Eiffel Tower, Paris, France")
                    </li>
                    <li>
                        <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                            <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z" />
                        </svg>
                        After saving, check your map to verify all locations appear correctly
                    </li>
                    <li>
                        <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                            <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z" />
                        </svg>
                        You can test addresses on Google Maps first to ensure they're valid
                    </li>
                </ul>
            </div>

            <hr style="margin: 40px 0;">

            <!-- Footer - Author Information -->
            <div style="background: #f5f5f5; border: 1px solid #e0e0e0; border-radius: 8px; padding: 20px; margin-top: 30px; text-align: center;">
                <p style="margin: 0 0 10px 0; font-size: 14px; color: #333;">
                    <strong>
                        <svg style="width: 18px; height: 18px; display: inline-block; margin-right: 8px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c" stroke="#1c944c" stroke-width="1">
                            <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm0-13c-2.76 0-5 2.24-5 5s2.24 5 5 5 5-2.24 5-5-2.24-5-5-5z" />
                        </svg>
                        Multi Location Google Maps Pro v2.0.0
                    </strong>
                </p>
                <p style="margin: 5px 0; font-size: 13px; color: #666;">
                    Developed with
                    <svg style="width: 14px; height: 14px; display: inline-block; margin: 0 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#e74c3c" stroke="#e74c3c" stroke-width="1">
                        <path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z" />
                    </svg>
                    by <strong><a href="https://webixsoftwares.com" target="_blank" style="color: #1c944c; text-decoration: none;">Webix Softwares</a></strong>
                </p>
                <p style="margin: 10px 0 0 0; font-size: 12px; color: #999;">
                    <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c" stroke="#1c944c" stroke-width="1">
                        <path d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z" />
                    </svg>
                    <a href="mailto:info@webixsoftwares.com" style="color: #1c944c; text-decoration: none;">info@webixsoftwares.com</a> |
                    <svg style="width: 14px; height: 14px; display: inline-block; margin: 0 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c" stroke="#1c944c" stroke-width="1">
                        <circle cx="12" cy="11" r="9" fill="none" />
                        <circle cx="12" cy="11" r="3" />
                        <path d="M12 2v5M12 18v5M2 11h5M17 11h5" />
                    </svg>
                    <a href="https://webixsoftwares.com" target="_blank" style="color: #1c944c; text-decoration: none;">webixsoftwares.com</a> |
                    <svg style="width: 14px; height: 14px; display: inline-block; margin: 0 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c" stroke="#1c944c" stroke-width="1">
                        <path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z" />
                    </svg>
                    <a href="https://webixsoftwares.com/contact" target="_blank" style="color: #1c944c; text-decoration: none;">Have questions?</a>
                </p>
                <p style="margin: 15px 0 0 0; font-size: 11px; color: #bbb;">
                    <svg style="width: 12px; height: 12px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#bbb" stroke="#bbb" stroke-width="1.5">
                        <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z" />
                    </svg>
                    © 2025 Webix Softwares. All rights reserved.
                </p>
            </div>
        </div>

        <style>
            .location-item {
                background: #f9f9f9;
                border: 1px solid #ddd;
                border-radius: 8px;
                padding: 20px;
                margin-bottom: 15px;
                position: relative;
            }

            .location-item:hover {
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            }

            .location-item h3 {
                margin: 0 0 15px 0;
                color: #2271b1;
                font-size: 16px;
            }

            .location-item .location-field {
                margin-bottom: 15px;
            }

            .location-item label {
                display: block;
                font-weight: 600;
                margin-bottom: 5px;
                color: #333;
            }

            .location-item input[type="text"],
            .location-item input[type="email"],
            .location-item textarea {
                width: 100%;
                padding: 8px 12px;
                border: 1px solid #ddd;
                border-radius: 4px;
                font-size: 14px;
            }

            .location-item textarea {
                resize: vertical;
                min-height: 60px;
            }

            .location-item .remove-location {
                position: absolute;
                top: 15px;
                right: 15px;
                background: #d63638;
                color: white;
                border: none;
                padding: 6px 12px;
                border-radius: 4px;
                cursor: pointer;
                font-size: 12px;
            }

            .location-item .remove-location:hover {
                background: #c22327;
            }

            .location-handle {
                cursor: move;
                display: inline-block;
                margin-right: 10px;
                color: #999;
            }

            #add-location:hover {
                background: #008a20 !important;
                border-color: #008a20 !important;
            }
        </style>

        <script>
            jQuery(document).ready(function($) {
                let locationIndex = <?php echo count($locations); ?>;

                // Test API Key
                $('#test_api_key').on('click', function() {
                    var apiKey = $('#mlgm_api_key').val().trim();
                    var $button = $(this);
                    var $result = $('#api_test_result');

                    if (!apiKey) {
                        $result.html('<div style="padding: 10px; background: #fff3cd; border-left: 4px solid #ffc107; color: #856404; border-radius: 4px;"><strong><svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#856404"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>Warning:</strong> Please enter an API key first.</div>');
                        return;
                    }

                    $button.prop('disabled', true).text('Testing...');
                    $result.html('<div style="padding: 10px; background: #e8f5e9; border-left: 4px solid #1c944c; color: #156b38; border-radius: 4px;"><span class="spinner is-active" style="float: none; margin: 0 10px 0 0;"></span>Testing API key...</div>');

                    // Test with a simple geocoding request
                    $.ajax({
                        url: 'https://maps.googleapis.com/maps/api/geocode/json',
                        data: {
                            address: 'New York, NY, USA',
                            key: apiKey
                        },
                        success: function(response) {
                            $button.prop('disabled', false).html('<svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="white"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>Test API Key');

                            if (response.status === 'OK') {
                                // API key works!
                                var html = '<div style="padding: 15px; background: #e8f5e9; border-left: 4px solid #1c944c; color: #156b38; border-radius: 4px;">';
                                html += '<h4 style="margin: 0 0 10px 0; color: #156b38;"><svg style="width: 18px; height: 18px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#156b38"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>Success! API Key is Working</h4>';
                                html += '<p style="margin: 5px 0;"><strong>Status:</strong> Active and functional</p>';
                                html += '<p style="margin: 5px 0;"><strong>Geocoding API:</strong> <svg style="width: 14px; height: 14px; display: inline-block; margin: 0 4px; vertical-align: middle;" viewBox="0 0 24 24" fill="#156b38"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>Enabled and working</p>';
                                html += '<p style="margin: 5px 0 0 0;"><em>Your API key is properly configured. You can now add locations!</em></p>';
                                html += '</div>';
                                $result.html(html);
                            } else if (response.status === 'REQUEST_DENIED') {
                                // API key has issues
                                var errorMsg = response.error_message || 'Request denied';
                                var html = '<div style="padding: 15px; background: #f8d7da; border-left: 4px solid #dc3545; color: #721c24; border-radius: 4px;">';
                                html += '<h4 style="margin: 0 0 10px 0; color: #721c24;"><svg style="width: 18px; height: 18px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#721c24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12 19 6.41z"/></svg>API Key Error</h4>';
                                html += '<p style="margin: 5px 0;"><strong>Status:</strong> ' + response.status + '</p>';
                                html += '<p style="margin: 5px 0;"><strong>Error:</strong> ' + errorMsg + '</p>';

                                // Check for specific referer restriction error
                                if (errorMsg.includes('referer restrictions')) {
                                    html += '<div style="margin-top: 15px; padding: 15px; background: #fff; border-radius: 4px;">';
                                    html += '<p style="margin: 0 0 10px 0; font-weight: 600; color: #721c24;"><svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#721c24"><path d="M22.7 19l-9.1-9.1c.9-1.3 1.4-2.9 1.4-4.6 0-4.4-3.6-8-8-8s-8 3.6-8 8 3.6 8 8 8c1.7 0 3.2-.5 4.6-1.4l9.1 9.1.7-.7zM5 11c0-3.3 2.7-6 6-6s6 2.7 6 6-2.7 6-6 6-6-2.7-6-6z"/></svg>How to Fix Referer Restrictions:</p>';
                                    html += '<ol style="margin: 5px 0 0 20px; line-height: 1.8;">';
                                    html += '<li>Go to <a href="https://console.cloud.google.com/apis/credentials" target="_blank" style="color: #1c944c; font-weight: 600;">Google Cloud Credentials</a></li>';
                                    html += '<li>Click on your API key</li>';
                                    html += '<li>Under "Application restrictions", change to:<br><strong>"None"</strong> (for testing)<br>OR<br><strong>"IP addresses"</strong> and add your server IP</li>';
                                    html += '<li>Under "API restrictions", select:<br><strong>"Restrict key"</strong> and enable:<br>• Maps JavaScript API<br>• Geocoding API</li>';
                                    html += '<li>Click "Save"</li>';
                                    html += '<li>Wait 1-2 minutes and test again</li>';
                                    html += '</ol>';
                                    html += '<p style="margin: 15px 0 0 0; padding: 10px; background: #e8f5e9; border-radius: 4px; color: #1c944c;">';
                                    html += '<strong><svg style="width: 14px; height: 14px; display: inline-block; margin-right: 5px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>Tip:</strong> HTTP referrer restrictions work for website (frontend) requests but block server-side (backend) geocoding. Use "None" or "IP address" restrictions instead.';
                                    html += '</p>';
                                    html += '</div>';
                                } else {
                                    html += '<div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #f5c6cb;">';
                                    html += '<p style="margin: 5px 0; font-weight: 600;">Common Issues:</p>';
                                    html += '<ul style="margin: 5px 0 0 20px;">';
                                    html += '<li>Geocoding API is not enabled</li>';
                                    html += '<li>API key has restrictions blocking requests</li>';
                                    html += '<li>Billing is not enabled in Google Cloud</li>';
                                    html += '<li>API key is invalid or expired</li>';
                                    html += '</ul>';
                                    html += '<p style="margin: 10px 0 0 0;"><a href="https://console.cloud.google.com/google/maps-apis" target="_blank" style="color: #721c24; font-weight: 600;">→ Fix in Google Cloud Console</a></p>';
                                    html += '</div>';
                                }
                                html += '</div>';
                                $result.html(html);
                            } else if (response.status === 'OVER_QUERY_LIMIT') {
                                var html = '<div style="padding: 15px; background: #fff3cd; border-left: 4px solid #ffc107; color: #856404; border-radius: 4px;">';
                                html += '<h4 style="margin: 0 0 10px 0; color: #856404;"><svg style="width: 18px; height: 18px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#856404"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>Quota Exceeded</h4>';
                                html += '<p style="margin: 5px 0;">Your API key has exceeded its usage quota.</p>';
                                html += '<p style="margin: 5px 0;">Enable billing in Google Cloud Console to get $200/month free credit.</p>';
                                html += '<p style="margin: 10px 0 0 0;"><a href="https://console.cloud.google.com/billing" target="_blank" style="color: #856404; font-weight: 600;">→ Enable Billing</a></p>';
                                html += '</div>';
                                $result.html(html);
                            } else {
                                var html = '<div style="padding: 15px; background: #fff3cd; border-left: 4px solid #ffc107; color: #856404; border-radius: 4px;">';
                                html += '<h4 style="margin: 0 0 10px 0; color: #856404;"><svg style="width: 18px; height: 18px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#856404"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>Unexpected Response</h4>';
                                html += '<p style="margin: 5px 0;"><strong>Status:</strong> ' + response.status + '</p>';
                                html += '<p style="margin: 5px 0;">The API responded but with an unexpected status. Please check your Google Cloud Console settings.</p>';
                                html += '</div>';
                                $result.html(html);
                            }
                        },
                        error: function(xhr, status, error) {
                            $button.prop('disabled', false).html('<svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="white"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>Test API Key');

                            var html = '<div style="padding: 15px; background: #f8d7da; border-left: 4px solid #dc3545; color: #721c24; border-radius: 4px;">';
                            html += '<h4 style="margin: 0 0 10px 0; color: #721c24;"><svg style="width: 18px; height: 18px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#721c24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12 19 6.41z"/></svg>Connection Error</h4>';
                            html += '<p style="margin: 5px 0;">Unable to connect to Google Maps API.</p>';
                            html += '<p style="margin: 5px 0;"><strong>Possible causes:</strong></p>';
                            html += '<ul style="margin: 5px 0 0 20px;">';
                            html += '<li>Internet connection issue</li>';
                            html += '<li>Firewall blocking the request</li>';
                            html += '<li>Invalid API key format</li>';
                            html += '</ul>';
                            html += '</div>';
                            $result.html(html);
                        }
                    });
                });

                // Add new location
                $('#add-location').on('click', function() {
                    const html = `
                    <div class="location-item" data-index="${locationIndex}">
                        <button type="button" class="remove-location"><svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="white"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-9l-1 1H5v2h14V4z"/></svg>Remove</button>
                        <h3><span class="location-handle"><svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle; cursor: move;" viewBox="0 0 24 24" fill="#999"><path d="M15 18H9v-2h6v2zm0-5H9v-2h6v2zm0-5H9V6h6v2z"/></span> Location ${locationIndex + 1}</h3>
                        <div class="location-field">
                            <label>Location Title <span style="color: red;">*</span></label>
                            <input type="text" name="location_title_${locationIndex}" placeholder="e.g., New York Office" required>
                        </div>
                        <div class="location-field">
                            <label>Full Address <span style="color: red;">*</span></label>
                            <input type="text" name="location_address_${locationIndex}" placeholder="e.g., 123 Main Street, New York, NY 10001" required>
                            <p class="description" style="margin-top: 5px; color: #666;">
                                <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 5px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>Be specific! Include street, city, state/province, and country for best results.
                            </p>
                        </div>
                        <div class="location-field">
                            <label>HQ (Headquarters)</label>
                            <input type="text" name="location_hq_${locationIndex}" placeholder="e.g., Main Headquarters">
                        </div>
                        <div class="location-field">
                            <label>Office Contact</label>
                            <input type="text" name="location_office_contact_${locationIndex}" placeholder="e.g., John Doe, Manager">
                        </div>
                        <div class="location-field">
                            <label>Email</label>
                            <input type="email" name="location_email_${locationIndex}" placeholder="e.g., contact@example.com">
                        </div>
                        <div class="location-field">
                            <label>Location Info/Description</label>
                            <textarea name="location_info_${locationIndex}" placeholder="e.g., Our main headquarters with parking available"></textarea>
                        </div>
                        <div class="location-field" style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #ddd;">
                            <label>
                                <input type="checkbox" name="location_show_card_${locationIndex}" checked style="margin-right: 8px;">
                                <span style="font-weight: 600;">Show as Card Below Map</span>
                            </label>
                            <p class="description" style="margin-top: 5px; color: #666;">
                                When checked, this location will appear as a card in the cards grid below the map
                            </p>
                        </div>
                    </div>
                `;
                    $('#locations-container').append(html);
                    locationIndex++;
                    updateLocationNumbers();
                });

                // Remove location
                $(document).on('click', '.remove-location', function() {
                    if ($('.location-item').length > 1) {
                        $(this).closest('.location-item').fadeOut(300, function() {
                            $(this).remove();
                            updateLocationNumbers();
                        });
                    } else {
                        alert('You must have at least one location!');
                    }
                });

                // Update location numbers
                function updateLocationNumbers() {
                    $('.location-item').each(function(index) {
                        $(this).find('h3').html(`<span class="location-handle"><svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle; cursor: move;" viewBox="0 0 24 24" fill="#999"><path d="M15 18H9v-2h6v2zm0-5H9v-2h6v2zm0-5H9V6h6v2z"/></span> Location ${index + 1}`);
                    });
                }

                // Convert form data to JSON before submit
                $('#mlgm-settings-form').on('submit', function(e) {
                    const locations = [];

                    $('.location-item').each(function() {
                        const index = $(this).data('index');
                        const title = $(this).find(`input[name="location_title_${index}"]`).val().trim();
                        const address = $(this).find(`input[name="location_address_${index}"]`).val().trim();
                        const info = $(this).find(`textarea[name="location_info_${index}"]`).val().trim();
                        const hq = $(this).find(`input[name="location_hq_${index}"]`).val().trim();
                        const officeContact = $(this).find(`input[name="location_office_contact_${index}"]`).val().trim();
                        const email = $(this).find(`input[name="location_email_${index}"]`).val().trim();
                        const showCard = $(this).find(`input[name="location_show_card_${index}"]`).is(':checked');

                        if (title && address) {
                            locations.push({
                                title: title,
                                address: address,
                                info: info,
                                hq: hq,
                                office_contact: officeContact,
                                email: email,
                                show_card: showCard
                            });
                        }
                    });

                    $('#mlgm_locations').val(JSON.stringify(locations));
                });
            });
        </script>
    <?php
    }

    // Render a single location row
    private function render_location_row($index, $location)
    {
    ?>
        <div class="location-item" data-index="<?php echo $index; ?>">
            <button type="button" class="remove-location"><svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="white">
                    <path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-9l-1 1H5v2h14V4z" />
                </svg>Remove</button>
            <h3><span class="location-handle"><svg style="width: 16px; height: 16px; display: inline-block; margin-right: 6px; vertical-align: middle; cursor: move;" viewBox="0 0 24 24" fill="#999">
                        <path d="M15 18H9v-2h6v2zm0-5H9v-2h6v2zm0-5H9V6h6v2z" /></span> Location <?php echo $index + 1; ?></h3>
            <div class="location-field">
                <label>Location Title <span style="color: red;">*</span></label>
                <input type="text"
                    name="location_title_<?php echo $index; ?>"
                    value="<?php echo esc_attr($location['title'] ?? ''); ?>"
                    placeholder="e.g., New York Office"
                    required>
            </div>
            <div class="location-field">
                <label>Full Address <span style="color: red;">*</span></label>
                <input type="text"
                    name="location_address_<?php echo $index; ?>"
                    value="<?php echo esc_attr($location['address'] ?? ''); ?>"
                    placeholder="e.g., 123 Main Street, New York, NY 10001"
                    required>
                <p class="description" style="margin-top: 5px; color: #666;">
                    <svg style="width: 14px; height: 14px; display: inline-block; margin-right: 5px; vertical-align: middle;" viewBox="0 0 24 24" fill="#1c944c">
                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z" />
                    </svg>Be specific! Include street, city, state/province, and country for best results.
                </p>
            </div>
            <div class="location-field">
                <label>HQ (Headquarters)</label>
                <input type="text"
                    name="location_hq_<?php echo $index; ?>"
                    value="<?php echo esc_attr($location['hq'] ?? ''); ?>"
                    placeholder="e.g., Main Headquarters">
            </div>
            <div class="location-field">
                <label>Office Contact</label>
                <input type="text"
                    name="location_office_contact_<?php echo $index; ?>"
                    value="<?php echo esc_attr($location['office_contact'] ?? ''); ?>"
                    placeholder="e.g., John Doe, Manager">
            </div>
            <div class="location-field">
                <label>Email</label>
                <input type="email"
                    name="location_email_<?php echo $index; ?>"
                    value="<?php echo esc_attr($location['email'] ?? ''); ?>"
                    placeholder="e.g., contact@example.com">
            </div>
            <div class="location-field">
                <label>Location Info/Description</label>
                <textarea name="location_info_<?php echo $index; ?>"
                    placeholder="e.g., Our main headquarters with parking available"><?php echo esc_textarea($location['info'] ?? ''); ?></textarea>
            </div>
            <div class="location-field" style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #ddd;">
                <label>
                    <input type="checkbox"
                        name="location_show_card_<?php echo $index; ?>"
                        <?php echo (isset($location['show_card']) && $location['show_card']) || !isset($location['show_card']) ? 'checked' : ''; ?>
                        style="margin-right: 8px;">
                    <span style="font-weight: 600;">Show as Card Below Map</span>
                </label>
                <p class="description" style="margin-top: 5px; color: #666;">
                    When checked, this location will appear as a card in the cards grid below the map
                </p>
            </div>
        </div>
    <?php
    }

    // Render map shortcode
    public function render_map_shortcode($atts)
    {
        $atts = shortcode_atts(array(
            'zoom' => get_option('mlgm_default_zoom', 10),
            'height' => get_option('mlgm_map_height', '500px')
        ), $atts);

        $locations = json_decode(get_option('mlgm_locations', '[]'), true);
        $locations = $this->process_locations($locations);

        // Filter out locations without valid coordinates
        $valid_locations = array_filter($locations, function ($location) {
            return !empty($location['lat']) && !empty($location['lng']) &&
                isset($location['geocode_status']) &&
                $location['geocode_status'] === 'success' ||
                $location['geocode_status'] === 'has_coordinates';
        });

        $marker_color = get_option('mlgm_marker_color', '#FF0000');

        if (empty($valid_locations)) {
            $message = '<div style="padding: 20px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; color: #856404;">';
            $message .= '<strong><svg style="width: 18px; height: 18px; display: inline-block; margin-right: 6px; vertical-align: middle;" viewBox="0 0 24 24" fill="#856404"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>No valid locations to display.</strong><br>';

            if (empty($locations)) {
                $message .= 'Please add locations in the plugin settings.';
            } else {
                $message .= 'Some locations could not be geocoded. Please check the addresses in the plugin settings and correct any errors.';
            }

            $message .= '</div>';
            return $message;
        }

        $map_id = 'mlgm-map-' . uniqid();

        $api_key = get_option('mlgm_api_key', '');
        // Include libraries parameter with markers library for AdvancedMarkerElement support
        $google_maps_url = 'https://maps.googleapis.com/maps/api/js?key=' . $api_key . '&v=weekly&libraries=marker&callback=initializeMaps&loading=async';

        ob_start();
    ?>
        <script src="<?php echo esc_url($google_maps_url); ?>" async defer></script>

        <div class="mlgm-map-container" style="height: <?php echo esc_attr($atts['height']); ?>;">
            <div id="<?php echo esc_attr($map_id); ?>"
                class="mlgm-map"
                data-zoom="<?php echo esc_attr($atts['zoom']); ?>"
                data-locations='<?php echo esc_attr(json_encode(array_values($valid_locations))); ?>'
                data-marker-color="<?php echo esc_attr($marker_color); ?>">
            </div>
        </div>
<?php
        return ob_get_clean();
    }
}

// Initialize the plugin
new Multi_Location_Google_Maps_Pro();
