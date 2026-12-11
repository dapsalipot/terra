// The map pin picker of the meetup point form, used when the site has a Google Maps key (see App\Support\GoogleMaps).
//
// A search box and a map. Choosing a result, tapping the map or dragging the pin writes the two numbers the form has always held,
// `lat` and `lng`, so what is saved is the same whether a host used this or typed them. It sets the pin and nothing else: the
// address and the town stay as the host wrote them. Typing coordinates by hand moves the pin to match.

const PHILIPPINES = { lat: 12.8797, lng: 121.774 };

let loading = null;

/** Google's script, added once for the page however many times the dialog opens. */
function loadGoogle(key) {
    loading ??= new Promise((resolve, reject) => {
        // Google calls this when the key is refused (wrong referrer, API not enabled, billing off).
        window.gm_authFailure = () => document.dispatchEvent(new CustomEvent('maps-failed'));

        const script = document.createElement('script');
        script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(key)}&loading=async&v=weekly&region=PH`;
        script.async = true;
        script.onload = resolve;
        script.onerror = () => {
            loading = null; // a dropped connection should not stay the answer until the page reloads
            reject(new Error('Google Maps did not load'));
        };
        document.head.append(script);
    });

    return loading;
}

const frames = () => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));

/** The pin in the two boxes as numbers, or null until both hold one. */
function typedPin(wire) {
    const [lat, lng] = [wire.lat, wire.lng].map((v) => (String(v ?? '').trim() === '' ? NaN : Number(v)));

    return Number.isFinite(lat) && Number.isFinite(lng) ? { lat, lng } : null;
}

export default (key) => {
    // Kept out of the component's data on purpose: Alpine wraps what the data holds in a proxy, and Google's objects must be handed
    // back to Google as they are.
    let map = null;
    let marker = null;
    let Marker = null;

    return {
        failed: false,

        async start() {
            try {
                await loadGoogle(key);
                // The dialog is put on screen a frame after it is made, and a map built into a box that is still hidden draws blank.
                await frames();
                if (! this.$el.isConnected) return;

                const [{ Map: GoogleMap }, { AdvancedMarkerElement }, { PlaceAutocompleteElement }] = await Promise.all(
                    ['maps', 'marker', 'places'].map((library) => google.maps.importLibrary(library)),
                );
                if (! this.$el.isConnected) return;

                const saved = typedPin(this.$wire);

                map = new GoogleMap(this.$refs.map, {
                    center: saved ?? PHILIPPINES,
                    zoom: saved ? 16 : 5,
                    mapId: 'DEMO_MAP_ID', // advanced markers need a map id; this one is Google's, for use without any console setup
                    gestureHandling: 'cooperative', // the form scrolls: one finger must still be able to move past the map
                    clickableIcons: false,
                    streetViewControl: false,
                    mapTypeControl: false,
                    fullscreenControl: false,
                });
                Marker = AdvancedMarkerElement;

                map.addListener('click', (event) => this.put(event.latLng.lat(), event.latLng.lng()));

                const search = new PlaceAutocompleteElement({ includedRegionCodes: ['ph'] });
                search.placeholder = 'Like Victory Liner Cubao';
                search.setAttribute('aria-label', 'Search for the spot');
                // The element fires `gmp-select` today; its older name is kept so a Google rename does not leave the box dead.
                const chosen = async (event) => {
                    const place = event.placePrediction ? event.placePrediction.toPlace() : event.place;
                    await place.fetchFields({ fields: ['location'] });
                    if (place.location) this.put(place.location.lat(), place.location.lng());
                };
                search.addEventListener('gmp-select', chosen);
                search.addEventListener('gmp-placeselect', chosen);
                this.$refs.search.append(search);

                if (saved) this.show(saved.lat, saved.lng);

                // Coordinates typed or pasted into the boxes underneath move the pin.
                const follow = () => {
                    const typed = typedPin(this.$wire);
                    if (typed) this.show(typed.lat, typed.lng);
                };
                this.$wire.$watch('lat', follow);
                this.$wire.$watch('lng', follow);
            } catch (error) {
                this.fail();
            }
        },

        /** Put the pin where the host chose, and into the form. */
        put(lat, lng) {
            this.show(lat, lng);
            this.$wire.lat = lat.toFixed(6);
            this.$wire.lng = lng.toFixed(6);
        },

        /** Move the pin and the map to a place, without writing anything. */
        show(lat, lng) {
            const position = { lat, lng };

            if (! marker) {
                marker = new Marker({ map, position, gmpDraggable: true });
                marker.addListener('dragend', () => this.put(marker.position.lat, marker.position.lng));
            } else {
                marker.position = position;
            }

            map.panTo(position);
            if (map.getZoom() < 15) map.setZoom(16);
        },

        /** No map: the boxes are all there is, so open them. */
        fail() {
            this.failed = true;
            this.$refs.map?.remove();
            this.$refs.search?.remove();
            document.getElementById('spot-coords')?.setAttribute('open', '');
        },
    };
};
