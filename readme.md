# Multi Location Google Maps Pro

**Version:** 2.0.0  
**Author:** [Technicults](https://technicults.com)  
**License:** GPL v2 or later  
**Text Domain:** `multi-location-maps`

Display interactive Google Maps with multiple locations on WordPress. Administrators can enter street addresses directly—coordinates are automatically geocoded and paired with rich info windows, Google Maps navigation links, and a responsive location card grid below the map.

---

## Architecture & File Analysis

The plugin consists of a single core PHP class file paired with dedicated frontend JavaScript and stylesheet assets:

1. **`multi-location-google-maps-pro.php`**
   - Defines the `Multi_Location_Google_Maps_Pro` class and initializes WordPress admin menus, settings registration, admin error notices, script/style enqueuing, and the `[mlgm_map]` shortcode.
   - **Activation Hook (`activate_plugin` / `generate_auto_map_id`):** Automatically generates a unique site-scoped Google Map ID (`mlgm_<sanitized_domain>_<random_8_char_hash>`) upon activation if one is not already configured.
   - **Geocoding Pipeline (`process_locations`):** Loops through saved locations that have an `address` but are missing `lat` or `lng`, queries the Google Geocoding REST API (`wp_remote_get`), attaches coordinates, and records failures in a short-lived transient (`mlgm_geocode_errors`, 45 seconds) to render diagnostic admin notices (`ZERO_RESULTS`, `INVALID_REQUEST`, `REQUEST_DENIED`, `OVER_QUERY_LIMIT`, `CONNECTION_ERROR`).
   - **Admin Settings UI (`admin_page` / `render_location_row`):** Provides a WordPress dashboard page under **Location Maps** (`multi-location-maps-pro`) with an in-page **Test API Key** check, zoom/height/custom marker image settings, Map ID display/override, and dynamic location repeater rows serialized to JSON (`mlgm_locations`) on form submission.
   - **Shortcode Renderer (`render_map_shortcode`):** Filters out locations lacking valid coordinates or successful geocode status, loads the Google Maps JavaScript API (`v=weekly`, `libraries=marker`, `callback=initializeMaps`, `loading=async`), and outputs `.mlgm-map-container` and `.mlgm-map` with JSON-encoded location data.

2. **`js/mlgm-script.js`**
   - **`initializeMaps()`:** Global callback invoked by Google Maps once loaded. Iterates over `.mlgm-map` elements, guards against double-initialization (`mlgm-initialized`), renders loading/error states, initializes each map, and triggers `renderLocationCards()`.
   - **`initializeMap()`:** Configures `google.maps.Map` with horizontal map-type controls, street view, fullscreen controls, cooperative gesture handling, optional `mapId`, `LatLngBounds` auto-fitting for multiple locations, and debounced resize recentering (`makeMapResponsive`).
   - **`addMarker()` & `createMarkerContent()`:** Uses `google.maps.marker.AdvancedMarkerElement` when a Map ID is present (with custom image or default SVG pin and hover scaling), falling back to `google.maps.Marker` with drop/bounce animations when no Map ID is used. Binds hover and click listeners to open a shared `InfoWindow` and HTML-escapes dynamic fields (`escapeHtml`).
   - **`renderLocationCards()` & `createLocationCard()`:** Builds a `.mlgm-cards-container` / `.mlgm-cards-grid` below the map for locations where `show_card` is not `false`, displaying title, HQ, office contact, email link, description, address, and a "View on Google Maps" link.

3. **`css/mlgm-styles.css`**
   - Styles the map container, loading/error states, info window content, responsive card grid, and location card elements (referenced and enqueued alongside `js/mlgm-script.js`).

---

## Key Features

- **Automatic Address Geocoding:** Enter addresses without manually looking up latitude and longitude; coordinates are resolved via the Google Geocoding API when rendering/processing locations.
- **Built-in API Key Tester:** Test your Google Maps API key directly from the WordPress admin screen with clear troubleshooting guidance for referer restrictions, API enablement, and billing quotas.
- **Advanced Markers with Standard Fallback:** Supports Google's `AdvancedMarkerElement` (including custom marker images) and gracefully falls back to standard markers.
- **Interactive Info Windows & External Map Links:** Hover or click markers to view location details (`title`, `hq`, `office_contact`, `email`, `info`, `address`) and open directions/search in Google Maps.
- **Optional Location Cards Grid:** Toggle **Show as Card Below Map** per location to display a structured grid of location cards beneath the map.
- **Responsive Layout:** Debounced window resize handling recenters the map cleanly across desktop, tablet, and mobile viewports.

---

## Requirements & Setup

1. **WordPress & PHP:** WordPress site with PHP and jQuery enabled.
2. **Google Cloud APIs:** Enable both the **Maps JavaScript API** and **Geocoding API** in your [Google Cloud Console](https://console.cloud.google.com/google/maps-apis), and ensure billing is active on the project.
   - *Note:* Because server-side geocoding requests originate from your web server rather than a browser, avoid strict HTTP-referrer-only restrictions on the key used for server geocoding—use **None** (for testing) or **IP address** restrictions, and restrict the key to the required APIs.

---

## Installation

1. Upload the `Multi-Location-Google-Maps-main` folder (or install the plugin zip) into `/wp-content/plugins/`.
2. Activate **Multi Location Google Maps Pro** in **Plugins > Installed Plugins** (this also auto-generates a site-specific Map ID if none is set).
3. Navigate to **Location Maps** in the WordPress admin sidebar.
4. Enter your **Google Maps API Key**, click **Test API Key** to verify, configure optional display settings, add your locations, and click **Save All Settings**.

---

## Usage & Shortcode

Add the `[mlgm_map]` shortcode to any page, post, or widget area:

```text
[mlgm_map]
```

### Shortcode Attributes

| Attribute | Default | Description |
| :--- | :--- | :--- |
| `zoom` | `10` (or saved `mlgm_default_zoom`) | Initial map zoom level (`1`–`20`). Automatically fitted to bounds when multiple locations exist. |
| `height` | `500px` (or saved `mlgm_map_height`) | CSS height of `.mlgm-map-container` (e.g., `500px`, `600px`, `50vh`). |

### Example with Attributes

```text
[mlgm_map zoom="14" height="550px"]
```

---

## Notes & Technical Considerations

- **Security & Data Handling:** Frontend info windows and location cards escape strings via `escapeHtml()`, while admin outputs use `esc_html()`, `esc_attr()`, `esc_textarea()`, and `esc_url()`. When hardening or extending the plugin for production client sites, ensure all `$_POST` inputs in admin/AJAX handlers are sanitized and capability-checked (`manage_options`).
- **Asset Loading:** Currently `enqueue_scripts()` loads `mlgm-styles.css` and `mlgm-script.js` site-wide, and `render_map_shortcode()` loads the Google Maps JS script when the shortcode is rendered.