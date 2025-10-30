/**
 * Multi Location Google Maps - JavaScript
 */

function initializeMaps() {
    (function($) {
        'use strict';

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

    })(jQuery);
}

function initializeMap(mapElement, locations, zoom, markerColor) {
    (function($) {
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
            styles: [] // You can add custom map styles here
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
    })(jQuery);
}

function addMarker(map, location, infoWindow, markerColor, bounds) {
    (function($) {
        // Create marker position
        var position = {
            lat: parseFloat(location.lat),
            lng: parseFloat(location.lng)
        };

        // Create custom marker icon (SVG)
        var markerIcon = {
            path: google.maps.SymbolPath.CIRCLE,
            scale: 10,
            fillColor: markerColor,
            fillOpacity: 1,
            strokeColor: '#FFFFFF',
            strokeWeight: 2
        };

        // Alternative: Use a pin-shaped marker
        var pinIcon = {
            path: 'M 0,0 C -2,-20 -10,-22 -10,-30 A 10,10 0 1,1 10,-30 C 10,-22 2,-20 0,0 z',
            fillColor: markerColor,
            fillOpacity: 1,
            strokeColor: '#FFFFFF',
            strokeWeight: 2,
            scale: 1,
            anchor: new google.maps.Point(0, 0)
        };

        // Create marker
        var marker = new google.maps.Marker({
            position: position,
            map: map,
            title: location.title || 'Location',
            icon: pinIcon,
            animation: google.maps.Animation.DROP,
            optimized: false
        });

        // Extend bounds
        bounds.extend(position);

        // Create info window content
        var infoContent = createInfoWindowContent(location);

        let closeTimeout;

        // Hover event - show info window
        marker.addListener('mouseover', function() {
            clearTimeout(closeTimeout);
            infoWindow.setContent(infoContent);
            infoWindow.open(map, marker);
        });

        // Mouse out event - close info window after delay
        marker.addListener('mouseout', function() {
            closeTimeout = setTimeout(function() {
                infoWindow.close();
            }, 1000);
        });

        // Clear timeout when hovering over the info window
        infoWindow.addListener('domready', function() {
            const infoWindowElement = document.querySelector('.mlgm-info-window-content');
            if (infoWindowElement) {
                infoWindowElement.addEventListener('mouseover', function() {
                    clearTimeout(closeTimeout);
                });

                infoWindowElement.addEventListener('mouseout', function() {
                    closeTimeout = setTimeout(function() {
                        infoWindow.close();
                    }, 1000);
                });
            }
        });

        // Click event - open Google Maps
        marker.addListener('click', function() {
            openGoogleMaps(location);
        });

        // Marker animation on hover
        marker.addListener('mouseover', function() {
            if (marker.getAnimation() === null) {
                marker.setAnimation(google.maps.Animation.BOUNCE);
                setTimeout(function() {
                    marker.setAnimation(null);
                }, 750); // Bounce once
            }
        });
    })(jQuery);
}

function createInfoWindowContent(location) {
    var content = '<div class="mlgm-info-window-content">';
    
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

window.openGoogleMaps = function(event, location) {
    event.preventDefault();
    var url = 'https://www.google.com/maps/search/?api=1&query=';
    
    // Use coordinates for precise location
    url += encodeURIComponent(location.lat + ',' + location.lng);
    
    // Open in new tab
    window.open(url, '_blank');
}

function makeMapResponsive(map) {
    (function($) {
        // Recenter map on window resize
        var center = map.getCenter();
        
        $(window).on('resize', debounce(function() {
            google.maps.event.trigger(map, 'resize');
            map.setCenter(center);
        }, 250));
    })(jQuery);
}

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