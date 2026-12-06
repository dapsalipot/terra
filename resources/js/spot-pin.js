// The map pin of the meetup point form: the Google Maps button, and Google Maps' own way of copying a spot.
//
// Latitude and longitude are two boxes on the page, and Google Maps hands a spot over as one string, "14.6220, 121.0530". Pasted
// whole into either box it is split here, so a host never has to cut it in two.

const NUMBER = /^-?\d+(?:\.\d+)?$/;
const PAIR = /^\s*(-?\d+(?:\.\d+)?)\s*[,;]\s*(-?\d+(?:\.\d+)?)\s*$/;

export default () => ({
    /** The pin as "lat,lng", or null until both boxes hold a number. */
    pin() {
        const lat = String(this.$wire.lat).trim();
        const lng = String(this.$wire.lng).trim();

        return NUMBER.test(lat) && NUMBER.test(lng) ? `${lat},${lng}` : null;
    },

    /** Google Maps, looking at the pin if there is one, otherwise for what has been typed about the spot. */
    mapsUrl() {
        const picked = (kind) => {
            const select = this.$root.querySelector(`select[id$="-${kind}"]`);

            return select && select.value ? select.selectedOptions[0].text : '';
        };

        // A name often ends in its time ("Cubao terminal · 10:00 PM"), which is not part of any place.
        const query = this.pin() ?? [String(this.$wire.label).split('·')[0], this.$wire.address, picked('municipality'), picked('province'), 'Philippines']
            .map((part) => String(part).trim())
            .filter(Boolean)
            .join(', ');

        return 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(query);
    },

    /** After the box has taken what was pasted, which is the order its own listener and this one run in. */
    splitPin() {
        this.$nextTick(() => {
            const pair = String(this.$wire.lat).match(PAIR) ?? String(this.$wire.lng).match(PAIR);

            if (pair) {
                this.$wire.lat = pair[1];
                this.$wire.lng = pair[2];
            }
        });
    },
});
