/**
 * Multi Location Google Maps - JavaScript
 */

(function($) {
    'use strict';

    const loader = new google.maps.plugins.loader.Loader({
        apiKey: mlgmData.apiKey,
        version: "weekly",
        libraries: ["maps", "marker"],
    });

    loader.load().then(() => {
        initializeMaps();
    });

    /**
     * Initialize all maps on the page
     */
    function initializeMaps() {
        $('.mlgm-map').each(function() {
            var $mapElement = $(this);
            
            // Skip if already initialized
            if ($mapElement.data('mlgm-initialized')) {
                return;
            }
            
            // Get map data
            var locations = $mapElement.data('locations');
            var zoom = parseInt($mapElement.data('zoom')) || 10;
            var markerColor = $mapElement.data('marker-color') || '#FF0000';

            // Validate locations
            if (!locations || locations.length === 0) {
                $mapElement.html('<div class="mlgm-map-error">No locations available.</div>');
                return;
            }

            // Show loading state
            $mapElement.html('<div class="mlgm-map-loading">Loading map...</div>');

            // Initialize map
            try {
                initializeMap($mapElement[0], locations, zoom, markerColor);
                $mapElement.data('mlgm-initialized', true);
            } catch (error) {
                console.error('Map initialization error:', error);
                $mapElement.html('<div class="mlgm-map-error">Error loading map. Please try again.</div>');
            }
        });
    }

    /**
     * Initialize a single map
     */
    function initializeMap(mapElement, locations, zoom, markerColor) {
        // Calculate center point
        var bounds = new google.maps.LatLngBounds();
        var center = {
            lat: locations[0].lat,
            lng: locations[0].lng
        };

        // Map options
        var mapOptions = {
            zoom: zoom,
            center: center,
            mapTypeControl: true,
            mapTypeControlOptions: {
                style: google.maps.MapTypeControlStyle.HORIZONTAL_BAR,
                position: google.maps.ControlPosition.TOP_RIGHT
            },
            zoomControl: true,
            zoomControlOptions: {
                position: google.maps.ControlPosition.RIGHT_CENTER
            },
            scaleControl: true,
            streetViewControl: true,
            streetViewControlOptions: {
                position: google.maps.ControlPosition.RIGHT_CENTER
            },
            fullscreenControl: true,
            fullscreenControlOptions: {
                position: google.maps.ControlPosition.RIGHT_TOP
            },
            gestureHandling: 'cooperative',
            styles: [], // You can add custom map styles here
            mapId: 'mlgm-map'
        };

        // Create map
        var map = new google.maps.Map(mapElement, mapOptions);

        // Create info window (shared by all markers)
        var infoWindow = new google.maps.InfoWindow();

        // Add markers
        locations.forEach(function(location, index) {
            addMarker(map, location, infoWindow, markerColor, bounds);
        });

        // Fit map to show all markers if multiple locations
        if (locations.length > 1) {
            map.fitBounds(bounds);
            
            // Set a maximum zoom level after fitting bounds
            var listener = google.maps.event.addListener(map, "idle", function() {
                if (map.getZoom() > 16) {
                    map.setZoom(16);
                }
                google.maps.event.removeListener(listener);
            });
        }

        // Make map responsive
        makeMapResponsive(map);
    }

    /**
     * Add a marker to the map
     */
    function addMarker(map, location, infoWindow, markerColor, bounds) {
        // Create marker position
        var position = {
            lat: parseFloat(location.lat),
            lng: parseFloat(location.lng)
        };

        // Create marker
        var marker = new google.maps.marker.AdvancedMarkerElement({
            position: position,
            map: map,
            title: location.title || 'Location',
        });

        // Extend bounds
        bounds.extend(position);

        // Create info window content
        var infoContent = createInfoWindowContent(location);

        // Hover event - show info window
        marker.addListener('gmp-click', function() {
            infoWindow.setContent(infoContent);
            infoWindow.open(map, marker);
        });
    }

    /**
     * Create info window HTML content
     */
    function createInfoWindowContent(location) {
        var content = '<div class="mlgm-info-window">';
        
        // Title
        if (location.title) {
            content += '<h3>' + escapeHtml(location.title) + '</h3>';
        }
        
        // Info/Description
        if (location.info) {
            content += '<div class="mlgm-info-description">';
            content += '<p>' + escapeHtml(location.info) + '</p>';
            content += '</div>';
        }
        
        // Address
        if (location.address) {
            content += '<p class="mlgm-info-address">📍 ' + escapeHtml(location.address) + '</p>';
        }
        
        // View on Google Maps button
        content += '<a href="#" class="mlgm-view-on-google" onclick="openGoogleMaps(event, ' + JSON.stringify(location) + ')">View on Google Maps</a>';
        
        content += '</div>';
        
        return content;
    }

    /**
     * Open location in Google Maps
     */
    window.openGoogleMaps = function(event, location) {
        event.preventDefault();
        var url = 'https://www.google.com/maps/search/?api=1&query=';
        
        // Use coordinates for precise location
        url += encodeURIComponent(location.lat + ',' + location.lng);
        
        // Open in new tab
        window.open(url, '_blank');
    }

    /**
     * Make map responsive
     */
    function makeMapResponsive(map) {
        // Recenter map on window resize
        var center = map.getCenter();
        
        $(window).on('resize', debounce(function() {
            google.maps.event.trigger(map, 'resize');
            map.setCenter(center);
        }, 250));
    }

    /**
     * Debounce function for performance
     */
    function debounce(func, wait) {
        var timeout;
        return function() {
            var context = this;
            var args = arguments;
            clearTimeout(timeout);
            timeout = setTimeout(function() {
                func.apply(context, args);
            }, wait);
        };
    }

    /**
     * Escape HTML to prevent XSS
     */
    function escapeHtml(text) {
        var map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, function(m) { return map[m]; });
    }

})(jQuery);