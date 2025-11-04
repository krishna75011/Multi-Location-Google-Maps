/**
 * Multi Location Google Maps - JavaScript
 */

function initializeMaps() {
    (function ($) {
        'use strict';

        $('.mlgm-map').each(function () {
            var $mapElement = $(this);

            // Skip if already initialized
            if ($mapElement.data('mlgm-initialized')) {
                return;
            }

            // Get map data
            var locations = $mapElement.data('locations');
            var zoom = mlgmData.defaultZoom;
            var markerImage = mlgmData.markerImage;

            // Validate locations
            if (!locations || locations.length === 0) {
                $mapElement.html('<div class="mlgm-map-error">No locations available.</div>');
                return;
            }

            // Show loading state
            $mapElement.html('<div class="mlgm-map-loading">Loading map...</div>');

            // Initialize map
            try {
                initializeMap($mapElement[0], locations, zoom, markerImage);
                $mapElement.data('mlgm-initialized', true);

                // Render location cards below the map
                renderLocationCards($mapElement, locations);
            } catch (error) {
                console.error('Map initialization error:', error);
                $mapElement.html('<div class="mlgm-map-error">Error loading map. Please try again.</div>');
            }
        });

    })(jQuery);
}

function initializeMap(mapElement, locations, zoom, markerImage) {
    (function ($) {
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
            zoomControl: false,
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
        var infoWindow = new google.maps.InfoWindow({
            disableAutoPan: false,
            closeBoxURL: ""
        });

        // Close info window when clicking on the map
        map.addListener('click', function () {
            infoWindow.close();
        });

        // Add markers
        locations.forEach(function (location, index) {
            addMarker(map, location, infoWindow, markerImage, bounds);
        });

        // Fit map to show all markers if multiple locations
        if (locations.length > 1) {
            map.fitBounds(bounds);
        }

        // Make map responsive
        makeMapResponsive(map);
    })(jQuery);
}

function addMarker(map, location, infoWindow, markerImage, bounds) {
    (function ($) {
        var position = {
            lat: parseFloat(location.lat),
            lng: parseFloat(location.lng)
        };

        // Alternative: Use a pin-shaped marker
        var pinIcon = {
            path: 'M 0,0 C -2,-20 -10,-22 -10,-30 A 10,10 0 1,1 10,-30 C 10,-22 2,-20 0,0 z',
            fillColor: '#FF0000',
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
            icon: markerImage || pinIcon,
            animation: google.maps.Animation.DROP,
            optimized: false
        });

        // Extend bounds
        bounds.extend(position);

        // Create info window content
        var infoContent = createInfoWindowContent(location);

        // Hover event - show info window
        marker.addListener('mouseover', function () {
            infoWindow.setContent(infoContent);
            infoWindow.open(map, marker);
        });

        // Click event on info window - close it, unless it's the 'View on Google Maps' link
        infoWindow.addListener('domready', function () {
            const infoWindowElement = document.querySelector('.mlgm-info-window-content');
            if (infoWindowElement) {
                infoWindowElement.addEventListener('click', function (event) {
                    if (!event.target.classList.contains('mlgm-view-on-google')) {
                        infoWindow.close();
                    }
                });
            }
        });

        // Marker animation on hover
        marker.addListener('mouseover', function () {
            if (marker.getAnimation() === null) {
                marker.setAnimation(google.maps.Animation.BOUNCE);
                setTimeout(function () {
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
        content += '<p class="mlgm-info-address">' + escapeHtml(location.address) + '</p>';
    }

    // View on Google Maps button
    var searchQuery = location.title + ' ' + location.address;
    var googleMapsUrl = 'https://www.google.com/maps?q=' + encodeURIComponent(searchQuery) + '&z=13&t=m&hl=en&gl=IN&mapclient=embed';
    content += '<a href="' + googleMapsUrl + '" class="mlgm-view-on-google" target="_blank">View on Google Maps</a>';

    content += '</div>';

    return content;
}



function makeMapResponsive(map) {
    (function ($) {
        // Recenter map on window resize
        var center = map.getCenter();

        $(window).on('resize', debounce(function () {
            google.maps.event.trigger(map, 'resize');
            map.setCenter(center);
        }, 250));
    })(jQuery);
}

function debounce(func, wait) {
    var timeout;
    return function () {
        var context = this;
        var args = arguments;
        clearTimeout(timeout);
        timeout = setTimeout(function () {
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
    return text.replace(/[&<>"']/g, function (m) { return map[m]; });
}

function renderLocationCards($mapElement, locations) {
    (function ($) {
        // Filter locations that should be shown as cards
        var visibleCards = locations.filter(function (location) {
            // Show card by default if show_card is not explicitly set to false
            return location.show_card !== false;
        });

        // If no cards to display, don't render container
        if (visibleCards.length === 0) {
            return;
        }

        // Create cards container
        var $cardsContainer = $('<div class="mlgm-cards-container"></div>');

        // Create cards grid
        var $cardsGrid = $('<div class="mlgm-cards-grid"></div>');

        // Render each card
        visibleCards.forEach(function (location, index) {
            var card = createLocationCard(location);
            $cardsGrid.append(card);
        });

        // Append grid to container
        $cardsContainer.append($cardsGrid);

        // Insert container after the map container
        var $mapContainer = $mapElement.closest('.mlgm-map-container');
        if ($mapContainer.length) {
            $cardsContainer.insertAfter($mapContainer);
        } else {
            $cardsContainer.insertAfter($mapElement);
        }
    })(jQuery);
}

function createLocationCard(location) {
    var card = '<div class="mlgm-location-card">';

    // Card Header with Title
    card += '<div class="mlgm-card-header">';
    card += '<h3 class="mlgm-card-title">' + escapeHtml(location.title || 'Location') + '</h3>';
    card += '</div>';

    // Card Body
    card += '<div class="mlgm-card-body">';

    // Description
    if (location.info) {
        card += '<p class="mlgm-card-description">' + escapeHtml(location.info) + '</p>';
    }

    // Address
    if (location.address) {
        card += '<p class="mlgm-card-address">' + escapeHtml(location.address) + '</p>';
    }

    card += '</div>';

    // Card Footer with Link
    card += '<div class="mlgm-card-footer">';
    var searchQuery = location.title + ' ' + location.address;
    var googleMapsUrl = 'https://www.google.com/maps?q=' + encodeURIComponent(searchQuery) + '&z=13&t=m&hl=en&gl=IN&mapclient=embed';
    card += '<a href="' + escapeHtml(googleMapsUrl) + '" class="mlgm-card-link" target="_blank">View on Google Maps</a>';
    card += '</div>';

    card += '</div>';

    return card;
}