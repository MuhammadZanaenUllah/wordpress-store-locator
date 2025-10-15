/* Dual-provider map for WS-StoreLocatore (Google Maps with Leaflet fallback) */
(function (window, document) {
  var settings = window.WS_STORELOCATOR || {};
  // Use provider from localized settings, defaulting to Leaflet
  var provider = (settings && settings.provider) ? String(settings.provider) : 'leaflet';
  var map, clusterGroup, gClusterer = null, markers = [], allMarkers = [], storesData = [], userMarker = null;
  var routeLayer = null; // Leaflet route polyline
  var gDirectionsRenderer = null; // Google Directions renderer
  var spiderfier = null;
  var listEl;
  var placesInitialized = false;
  var directionsWired = false;

  function parseHash() {
    var h = window.location.hash || "";
    var m = h.match(/#\/\/@(-?\d+\.\d+),(-?\d+\.\d+),(\d+)z/);
    if (!m) return null;
    return { lat: parseFloat(m[1]), lng: parseFloat(m[2]), zoom: parseInt(m[3], 10) };
  }

  function updateHashLeaflet(map) {
    var c = map.getCenter();
    var z = map.getZoom();
    var hash = "#/@" + c.lat.toFixed(5) + "," + c.lng.toFixed(5) + "," + z + "z";
    if (window.location.hash !== hash) {
      window.location.replace(window.location.pathname + window.location.search + hash);
    }
  }

  function updateHashGoogle(map) {
    var c = map.getCenter();
    var z = map.getZoom();
    var hash = "#/@" + c.lat().toFixed(5) + "," + c.lng().toFixed(5) + "," + z + "z";
    if (window.location.hash !== hash) {
      window.location.replace(window.location.pathname + window.location.search + hash);
    }
  }

  function init() {
    var mapEl = document.getElementById('ws-store-map');
    if (!mapEl) return;

    var initial = parseHash();
    var centerAttr = settings.atts && settings.atts.center ? String(settings.atts.center) : '';
    var center = { lat: 24.8607, lng: 67.0011 };
    var zoom = parseInt(settings.atts.zoom || 6, 10);
    if (initial) {
      center = { lat: initial.lat, lng: initial.lng };
      zoom = initial.zoom || zoom;
    } else if (centerAttr && centerAttr.indexOf(',') > -1) {
      var parts = centerAttr.split(',');
      if (parts.length === 2) center = { lat: parseFloat(parts[0]), lng: parseFloat(parts[1]) };
    }

    listEl = document.getElementById('ws-store-list');

    if (provider === 'google' && window.google && google.maps) {
      initGoogle(mapEl, center, zoom, initial, centerAttr);
    } else if (typeof L !== 'undefined') {
      initLeaflet(mapEl, center, zoom, initial, centerAttr);
    } else {
      console.error('No map provider available.');
    }
  }

  // Ensure sidebar has a scroll by matching map height
  function syncSidebarHeight(){
    try {
      var mapEl = document.getElementById('ws-store-map');
      var sidebar = document.querySelector('.ws-store-sidebar');
      if (!mapEl || !sidebar) return;
      var h = mapEl.offsetHeight;
      if (h && h > 0) {
        sidebar.style.maxHeight = h + 'px';
        sidebar.style.overflow = 'auto';
      }
    } catch (e) { /* noop */ }
  }

  function initLeaflet(mapEl, center, zoom, initial, centerAttr){
    map = L.map(mapEl).setView([center.lat, center.lng], zoom);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: 'Leaflet © OpenStreetMap',
      maxZoom: 19
    }).addTo(map);

    clusterGroup = settings.cluster ? L.markerClusterGroup() : null;
    markers = [];

    fetch(settings.restUrl)
      .then(function(r){ return r.json(); })
      .then(function(stores){
        if (!stores || !stores.length) return;
        storesData = stores;
        var bounds = [];
        stores.forEach(function(s){
          if (!s.lat || !s.lng) return;
          var iconUrl = s.icon_url || settings.defaultIcon || null;
          var icon = iconUrl ? L.icon({ iconUrl: iconUrl, iconSize: [40,40], iconAnchor: [20,40], popupAnchor: [0,-36] }) : undefined;
          var m = L.marker([parseFloat(s.lat), parseFloat(s.lng)], icon ? { icon: icon } : undefined);
          // Popup: title + external directions link (open Google Maps)
          var content = '<div class="ws-infowindow">' +
            '<h4>' + escapeHtml(decodeHtml(s.title || '')) + '</h4>' +
            '<div style="margin-top:8px;"><a class="ws-directions-ext" href="https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(s.lat + "," + s.lng) + '" target="_blank" rel="noopener">Get directions</a></div>' +
            '</div>';
          // Bind Leaflet popup so tooltip shows on marker
          m.bindPopup(content);
          // Zoom into marker on click and open popup
          m.on('click', function(){
            var ll = m.getLatLng();
            map.setView(ll, Math.max(map.getZoom(), 13));
            m.openPopup();
            // Update search box text without filtering
            if (m.store && m.store.title) {
              setSearchQuery(decodeHtml(m.store.title));
            }
            // Highlight corresponding list item
            if (m.store && m.store.id) highlightListItemById(m.store.id);
          });
          m.store = s;
          markers.push(m);
          bounds.push([parseFloat(s.lat), parseFloat(s.lng)]);
        });

        if (clusterGroup) {
          markers.forEach(function(m){ clusterGroup.addLayer(m); });
          map.addLayer(clusterGroup);
        } else {
          markers.forEach(function(m){ m.addTo(map); });
        }

        allMarkers = markers.slice();

        renderList(storesData);
        // After list renders, sync sidebar height to map for scrolling
        syncSidebarHeight();

        if (!initial && !centerAttr && bounds.length > 1) {
          map.fitBounds(bounds, { padding: [20,20] });
        }

        map.on('moveend', function(){ updateHashLeaflet(map); });

        var searchEl = document.getElementById('ws-store-search');
        if (searchEl) {
          searchEl.addEventListener('input', function(){ applyFilter(searchEl.value); });
          initPlacesAutocomplete(searchEl);
        }

        var geoBtn = document.getElementById('ws-store-geolocate');
        if (geoBtn) {
          geoBtn.addEventListener('click', function(){ locateUser(); });
        }

        // No filters: simplified UI

        if (!initial && !centerAttr) {
          tryGeolocateOnce();
        }

        // Keep sidebar height in sync on resize
        window.addEventListener('resize', syncSidebarHeight);
      })
      .catch(function(err){ console.error('Error fetching stores', err); });

    // Ensure directions click handler is wired globally
    wireDirections();
  }

  function initGoogle(mapEl, center, zoom, initial, centerAttr){
    map = new google.maps.Map(mapEl, {
      center: { lat: center.lat, lng: center.lng },
      zoom: zoom,
      mapTypeId: 'roadmap',
      gestureHandling: 'greedy'
    });

    // Ensure directions click handler is wired globally
    wireDirections();

    markers = [];
    gClusterer = settings.cluster && window.markerClusterer && window.markerClusterer.MarkerClusterer ? new window.markerClusterer.MarkerClusterer({
      map: map,
      markers: [],
      algorithm: (window.markerClusterer && window.markerClusterer.SuperClusterAlgorithm) ? new window.markerClusterer.SuperClusterAlgorithm({ maxZoom: 16, radius: 110, minPoints: 2 }) : undefined
    }) : null;

    fetch(settings.restUrl)
      .then(function(r){ return r.json(); })
      .then(function(stores){
        if (!stores || !stores.length) return;
        storesData = stores;
        var bounds = new google.maps.LatLngBounds();
        stores.forEach(function(s){
          if (!s.lat || !s.lng) return;
          var iconUrl = s.icon_url || settings.defaultIcon || null;
          var icon = iconUrl ? { url: iconUrl, scaledSize: new google.maps.Size(40,40), anchor: new google.maps.Point(20,40) } : undefined;
          var m = new google.maps.Marker({ position: { lat: parseFloat(s.lat), lng: parseFloat(s.lng) }, map: gClusterer ? null : map, icon: icon });
          // Minimal popup: title + external directions link (open Google Maps)
          var content = '<div class="ws-infowindow">' +
            '<h4>' + escapeHtml(decodeHtml(s.title || '')) + '</h4>' +
            '<div style="margin-top:8px;"><a class="ws-directions-ext" href="https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(s.lat + "," + s.lng) + '" target="_blank" rel="noopener">Get directions</a></div>' +
            '</div>';
          var iw = new google.maps.InfoWindow({ content: content });
          // Zoom into marker on click and open info window
          function handleMarkerClick(){
            var pos = m.getPosition();
            map.panTo(pos);
            map.setZoom(Math.max(map.getZoom(), 13));
            iw.open(map, m);
            // Update search box text without filtering
            if (m.store && m.store.title) {
              setSearchQuery(decodeHtml(m.store.title));
            }
          }
          google.maps.event.addListener(m, 'click', handleMarkerClick);
          // If spiderfier is present, use spider_click so overlapping markers can be separated
          google.maps.event.addListener(m, 'spider_click', handleMarkerClick);
          m.store = s;
          m.infoWindow = iw;
          markers.push(m);
          bounds.extend(new google.maps.LatLng(parseFloat(s.lat), parseFloat(s.lng)));
        });

        if (settings.cluster) {
          if (gClusterer) {
            gClusterer.clearMarkers();
            gClusterer.addMarkers(markers);
          } else {
            // Lazily load MarkerClusterer if not present
            ensureGoogleClusterer(function(){
              gClusterer = new window.markerClusterer.MarkerClusterer({
                map: map,
                markers: [],
                algorithm: (window.markerClusterer && window.markerClusterer.SuperClusterAlgorithm) ? new window.markerClusterer.SuperClusterAlgorithm({ maxZoom: 16, radius: 110, minPoints: 2 }) : undefined
              });
              gClusterer.addMarkers(markers);
            });
          }
        } else {
          // If clustering disabled, ensure markers are on the map
          markers.forEach(function(m){ m.setMap(map); });
        }

        // Ensure spiderfier is available and track markers for overlapping positions
        ensureSpiderfier(function(){
          if (!spiderfier) {
            try {
              spiderfier = new window.OverlappingMarkerSpiderfier(map, {
                markersWontMove: true,
                markersWontHide: true,
                basicFormatEvents: true
              });
            } catch (e) { console.warn('Spiderfier init failed', e); }
          }
          if (spiderfier) {
            try {
              markers.forEach(function(m){
                // When clustering is active, only track markers (do NOT add to map)
                if (gClusterer && typeof spiderfier.trackMarker === 'function') {
                  spiderfier.trackMarker(m);
                } else if (!gClusterer && typeof spiderfier.addMarker === 'function') {
                  // Without clustering, allow spiderfier to add markers to the map
                  spiderfier.addMarker(m);
                }
              });
            } catch (e) {}
          }
        });

        allMarkers = markers.slice();
        renderList(storesData);
        // After list renders, sync sidebar height to map for scrolling
        syncSidebarHeight();

        if (!initial && !centerAttr && markers.length > 1) {
          map.fitBounds(bounds);
        }

        map.addListener('idle', function(){ updateHashGoogle(map); });

        var searchEl = document.getElementById('ws-store-search');
        if (searchEl) {
          searchEl.addEventListener('input', function(){ applyFilter(searchEl.value); });
          initPlacesAutocomplete(searchEl);
        }

        var geoBtn = document.getElementById('ws-store-geolocate');
        if (geoBtn) {
          geoBtn.addEventListener('click', function(){ locateUser(); });
        }

        if (!initial && !centerAttr) {
          tryGeolocateOnce();
        }

        // Keep sidebar height in sync on resize
        window.addEventListener('resize', syncSidebarHeight);

        // Ensure directions click handler is wired globally
        wireDirections();
      })
      .catch(function(err){ console.error('Error fetching stores', err); });
  }

  function renderList(stores){
    if (!listEl) return;
    var html = stores.map(function(s){
      // Hours list
      var hoursPanel = '';
      if (s.hours && typeof s.hours === 'object') {
        var order = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
        var li = order.map(function(d){
          var v = s.hours[d];
          if (!v) return '';
          return '<li><span class="ws-day">'+d+'</span><span class="ws-time">'+ escapeHtml(String(v)) +'</span></li>';
        }).join('');
        hoursPanel = '<div class="ws-acc-section">'
          + '<button class="ws-acc-toggle" aria-expanded="false">Open Hours</button>'
          + '<div class="ws-acc-panel"><ul class="ws-hours-list">'+ li +'</ul></div>'
          + '</div>';
      }

      // Products list
      var productsPanel = '';
      if (Array.isArray(s.products) && s.products.length) {
        var pl = s.products.map(function(p){
          var name = '';
          var icon = '';
          if (p && typeof p === 'object') { name = p.name || ''; icon = p.icon_url || ''; }
          else { name = String(p || ''); }
          return '<li>'+ (icon ? ('<img class="ws-list-icon" src="'+ escapeAttr(icon) +'" alt="" />') : '') + escapeHtml(decodeHtml(name)) +'</li>';
        }).join('');
        productsPanel = '<div class="ws-acc-section">'
          + '<button class="ws-acc-toggle" aria-expanded="false">Fuel Available</button>'
          + '<div class="ws-acc-panel"><ul class="ws-section-list">'+ pl +'</ul></div>'
          + '</div>';
      }

      // Services list
      var servicesPanel = '';
      if (Array.isArray(s.services) && s.services.length) {
        var sl = s.services.map(function(x){
          var name = '';
          var icon = '';
          if (x && typeof x === 'object') { name = x.name || ''; icon = x.icon_url || ''; }
          else { name = String(x || ''); }
          return '<li>'+ (icon ? ('<img class="ws-list-icon" src="'+ escapeAttr(icon) +'" alt="" />') : '') + escapeHtml(decodeHtml(name)) +'</li>';
        }).join('');
        servicesPanel = '<div class="ws-acc-section">'
          + '<button class="ws-acc-toggle" aria-expanded="false">Services & Amenities</button>'
          + '<div class="ws-acc-panel"><ul class="ws-section-list">'+ sl +'</ul></div>'
          + '</div>';
      }

      var contactHtml = '';
      if (s.phone || s.website) {
        contactHtml = '<div class="ws-store-contact">'
          + (s.phone ? '<div class="ws-contact-item">'+ escapeHtml(String(s.phone)) +'</div>' : '')
          + (s.website ? '<div class="ws-contact-item"><a href="'+ escapeAttr(normalizeUrl(s.website)) +'" target="_blank" rel="noopener">Website</a></div>' : '')
          + '</div>';
      }

      return (
        '<div class="ws-store-item" data-id="'+ s.id +'">'
        + '<div class="ws-store-title">'+ escapeHtml(decodeHtml(s.title || '')) +'</div>'
        + (s.address ? '<div class="ws-store-address">'+ escapeHtml(decodeHtml(s.address)) +'</div>' : '')
        + contactHtml
        + '<div class="ws-accordion">'
        + hoursPanel + productsPanel + servicesPanel
        + '</div>'
        + '<div class="ws-store-actions">'
        + '<a class="button ws-directions" data-id="'+ s.id +'" data-lat="'+ (s.lat || '') +'" data-lng="'+ (s.lng || '') +'" href="#">Directions</a>'
        + '</div>'
        + '</div>'
      );
    }).join('');
    listEl.innerHTML = html;

    listEl.addEventListener('click', function(e){
      var toggle = e.target.closest('.ws-acc-toggle');
      if (toggle) {
        var panel = toggle.nextElementSibling;
        var open = panel && panel.classList.contains('open');
        if (panel) {
          panel.classList.toggle('open', !open);
          toggle.setAttribute('aria-expanded', String(!open));
        }
        return;
      }

      // Removed global View on Map handler: popup opens via marker click or list selection

      var item = e.target.closest('.ws-store-item');
      if (!item) return;
      Array.prototype.forEach.call(listEl.querySelectorAll('.ws-store-item.selected'), function(el){ el.classList.remove('selected'); });
      item.classList.add('selected');
      var id = parseInt(item.getAttribute('data-id'), 10);
      var marker = allMarkers.find(function(m){ return m.store && m.store.id === id; });
      if (marker) {
        if (provider === 'google') {
          var pos = marker.getPosition();
          map.panTo(pos);
          map.setZoom(Math.max(map.getZoom(), 13));
          if (marker.infoWindow) marker.infoWindow.open(map, marker);
        } else {
          var ll = marker.getLatLng();
          map.setView(ll, Math.max(map.getZoom(), 13));
          // Open Leaflet popup when selecting from sidebar
          marker.openPopup();
        }
        // Ensure selected style applied
        highlightListItemById(id);
      }
    });
  }

  // Filters removed

  function applyFilter(q) {
    var query = String(q || '').trim().toLowerCase();
    var visible = [];
    if (!query) {
      visible = allMarkers.slice();
    } else {
      visible = allMarkers.filter(function(m){
        var s = m.store || {};
        var title = decodeHtml(s.title || '');
        var address = decodeHtml(s.address || '');
        var servicesText = '';
        if (Array.isArray(s.services)) {
          servicesText = s.services.map(function(x){
            var name = (x && typeof x === 'object') ? (x.name || '') : String(x || '');
            return decodeHtml(name);
          }).join(' ');
        }
        var text = [title, address, servicesText].join(' ').toLowerCase();
        return text.indexOf(query) > -1;
      });
    }

    // No additional filters; search only

    if (provider === 'google') {
      if (gClusterer) {
        gClusterer.clearMarkers();
        gClusterer.addMarkers(visible);
      } else {
        allMarkers.forEach(function(m){ m.setMap(null); });
        visible.forEach(function(m){ m.setMap(map); });
      }
      if (visible.length) {
        var gb = new google.maps.LatLngBounds();
        visible.forEach(function(m){ gb.extend(m.getPosition()); });
        map.fitBounds(gb);
      }
    } else {
      if (clusterGroup) {
        clusterGroup.clearLayers();
        visible.forEach(function(m){ clusterGroup.addLayer(m); });
      } else {
        allMarkers.forEach(function(m){ if (map.hasLayer(m)) map.removeLayer(m); });
        visible.forEach(function(m){ m.addTo(map); });
      }
      if (visible.length) {
        var b = L.latLngBounds(visible.map(function(m){ return m.getLatLng(); }));
        map.fitBounds(b, { padding: [20,20] });
      }
    }

    // Update list visibility
    if (listEl) {
      var ids = new Set(visible.map(function(m){ return m.store && m.store.id; }));
      Array.prototype.forEach.call(listEl.querySelectorAll('.ws-store-item'), function(el){
        var id = parseInt(el.getAttribute('data-id'), 10);
        el.style.display = ids.has(id) ? '' : 'none';
      });
    }
  }

  function locateUser() {
    if (!navigator.geolocation) return;
    navigator.geolocation.getCurrentPosition(function(pos){
      var lat = pos.coords.latitude, lng = pos.coords.longitude;
      if (provider === 'google') {
        if (userMarker && typeof userMarker.setMap === 'function') { userMarker.setMap(null); }
        userMarker = new google.maps.Marker({
          position: { lat: lat, lng: lng },
          map: map,
          title: 'Your Location',
          icon: {
            path: google.maps.SymbolPath.CIRCLE,
            scale: 7,
            fillColor: '#1976d2',
            fillOpacity: 1,
            strokeColor: '#ffffff',
            strokeWeight: 2
          }
        });
        map.panTo({ lat: lat, lng: lng });
        map.setZoom(Math.max(map.getZoom(), 13));
      } else {
        if (userMarker) { map.removeLayer(userMarker); }
        userMarker = L.circleMarker([lat, lng], { radius: 7, color: '#ffffff', weight: 2, fillColor: '#1976d2', fillOpacity: 1 });
        userMarker.bindPopup('Your Location');
        userMarker.addTo(map);
        map.setView([lat, lng], Math.max(map.getZoom(), 13));
      }
    });
  }

  // Hours helpers removed with filters

  var geolocateAttempted = false;
  function tryGeolocateOnce() {
    if (geolocateAttempted) return;
    geolocateAttempted = true;
    locateUser();
  }

  // Decode pre-escaped HTML entities safely, then re-escape on output
  function decodeHtml(text) {
    if (!text) return '';
    var t = document.createElement('textarea');
    t.innerHTML = String(text);
    return t.value || t.textContent || '';
  }

  function escapeHtml(text) {
    if (!text) return '';
    return String(text).replace(/[&"'<>]/g, function (a) {
      return { '&':'&amp;', '"':'&quot;', "'":'&#39;', '<':'&lt;', '>':'&gt;' }[a];
    });
  }

  function escapeAttr(text) {
    return escapeHtml(text);
  }

  function normalizeUrl(url){
    var u = String(url || '').trim().replace(/\s+/g, '');
    if (!u) return '';
    if (/^https?:\/\//i.test(u)) return u;
    return 'https://' + u;
  }

  function setSearchQuery(text){
    var searchEl = document.getElementById('ws-store-search');
    if (!searchEl) return;
    var v = String(text || '').trim();
    searchEl.value = v;
  }

  // Highlight an item in the sidebar and scroll it into view
  function highlightListItemById(id){
    if (!listEl || !id) return;
    try {
      Array.prototype.forEach.call(listEl.querySelectorAll('.ws-store-item.selected'), function(el){ el.classList.remove('selected'); });
      var item = listEl.querySelector('.ws-store-item[data-id="' + id + '"]');
      if (item) {
        item.classList.add('selected');
        item.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    } catch (e) { /* noop */ }
  }

  // Wire a single global delegated click handler for directions links
  function wireDirections(){
    if (directionsWired) return;
    document.addEventListener('click', function(e){
      var dir = e.target && e.target.matches && e.target.matches('.ws-directions') ? e.target : null;
      if (dir) {
        e.preventDefault();
        var lat = parseFloat(dir.getAttribute('data-lat'));
        var lng = parseFloat(dir.getAttribute('data-lng'));
        if (isNaN(lat) || isNaN(lng)) return;
        showDirectionsOnSite(lat, lng);
      }
    });
    directionsWired = true;
  }

  function clearRoute(){
    try {
      if (provider === 'google') {
        if (gDirectionsRenderer) { gDirectionsRenderer.setMap(null); gDirectionsRenderer = null; }
      } else {
        if (routeLayer) { map.removeLayer(routeLayer); routeLayer = null; }
      }
    } catch (e) {}
  }

  function showDirectionsOnSite(destLat, destLng){
    // Try geolocation to get origin
    if (!navigator.geolocation) { console.warn('Geolocation unavailable'); return; }
    navigator.geolocation.getCurrentPosition(function(pos){
      var oLat = pos.coords.latitude, oLng = pos.coords.longitude;
      clearRoute();
      if (provider === 'google') {
        try {
          var svc = new google.maps.DirectionsService();
          gDirectionsRenderer = new google.maps.DirectionsRenderer({ map: map, suppressMarkers: false });
          svc.route({
            origin: { lat: oLat, lng: oLng },
            destination: { lat: destLat, lng: destLng },
            travelMode: google.maps.TravelMode.DRIVING
          }, function(res, status){
            if (status === 'OK') {
              gDirectionsRenderer.setDirections(res);
            } else {
              console.warn('Directions failed:', status);
            }
          });
        } catch (e) { console.error('Google directions error', e); }
      } else {
        // Use OSRM public API for routing
        var url = 'https://router.project-osrm.org/route/v1/driving/' + oLng + ',' + oLat + ';' + destLng + ',' + destLat + '?overview=full&geometries=geojson';
        fetch(url)
          .then(function(r){ return r.json(); })
          .then(function(json){
            try {
              var coords = (((json || {}).routes || [])[0] || {}).geometry && ((json.routes[0].geometry.coordinates) || []);
              if (coords && coords.length) {
                var latlngs = coords.map(function(c){ return [c[1], c[0]]; });
                routeLayer = L.polyline(latlngs, { color: '#1976d2', weight: 5, opacity: 0.9 });
                routeLayer.addTo(map);
                var b = L.latLngBounds(latlngs);
                map.fitBounds(b, { padding: [20,20] });
              }
            } catch (e) { console.error('Leaflet route draw error', e); }
          })
          .catch(function(err){ console.error('OSRM error', err); });
      }
    }, function(err){
      console.warn('Geolocation denied/unavailable', err);
    });
  }

  // Ensure Google MarkerClusterer library is available before clustering
  function ensureGoogleClusterer(cb){
    if (window.markerClusterer && window.markerClusterer.MarkerClusterer) {
      try { if (typeof cb === 'function') cb(); } catch (e) {}
      return;
    }
    loadScript('https://unpkg.com/@googlemaps/markerclusterer/dist/index.min.js', function(){
      try { if (typeof cb === 'function') cb(); } catch (e) {}
    });
  }

  // Ensure OverlappingMarkerSpiderfier library for handling exact-overlap markers
  function ensureSpiderfier(cb){
    if (window.OverlappingMarkerSpiderfier) {
      try { if (typeof cb === 'function') cb(); } catch (e) {}
      return;
    }
    loadScript('https://cdnjs.cloudflare.com/ajax/libs/OverlappingMarkerSpiderfier/1.0.3/oms.min.js', function(){
      try { if (typeof cb === 'function') cb(); } catch (e) {}
    });
  }

  // Utility: load external script
  function loadScript(src, cb){
    var s = document.createElement('script');
    s.src = src;
    s.async = true;
    s.onload = function(){ if (typeof cb === 'function') cb(); };
    s.onerror = function(){ console.error('Failed to load script:', src); };
    document.head.appendChild(s);
  }

  // Initialize Google Places Autocomplete on the search input
  function initPlacesAutocomplete(inputEl){
    if (!inputEl || placesInitialized) return;
    function wire(){
      if (!window.google || !google.maps || !google.maps.places) return;
      try {
        var autocomplete = new google.maps.places.Autocomplete(inputEl, { fields: ['geometry', 'name'], types: ['geocode'] });
        autocomplete.addListener('place_changed', function(){
          var place = autocomplete.getPlace();
          if (!place || !place.geometry || !place.geometry.location) return;
          var lat = place.geometry.location.lat();
          var lng = place.geometry.location.lng();
          if (provider === 'google') {
            map.panTo({ lat: lat, lng: lng });
            map.setZoom(Math.max(map.getZoom(), 13));
          } else if (typeof L !== 'undefined') {
            map.setView([lat, lng], Math.max(map.getZoom(), 13));
          }
        });
        placesInitialized = true;
      } catch (e) { console.error('Autocomplete init error', e); }
    }

    if (window.google && google.maps && google.maps.places) {
      wire();
    } else if (settings.gmapKey) {
      loadScript('https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(settings.gmapKey) + '&libraries=places', wire);
    }
  }

  document.addEventListener('DOMContentLoaded', init);
})(window, document);