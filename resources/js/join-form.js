// The join form's copies of what the server does to `participants`.
//
// When an answer holds something other than what the request sent, Livewire puts the server's whole list in the
// browser, and anything typed into it while the request was out goes with it: a birthday or an emergency contact
// lost without a word on a slow connection. A copy made here, in the same update, leaves the answer with nothing new
// to say. Each one below matches a method of App\Livewire\Reservations\Register, and has to change with it.

/** @param {object} blank one empty traveller, Register::BLANK_PARTICIPANT */
export default (blank) => ({
    init() {
        const wire = this.$wire;

        // Register::mirrorBookerSeat(): seat 1 carries the booker's name while the booker is travelling.
        ['first_name', 'middle_name', 'last_name'].forEach((field) => {
            wire.$watch('contact.' + field, (value) => {
                if (wire.bookerIsTraveling && wire.participants[0]) {
                    wire.participants[0][field] = value;
                }
            });
        });

        // Register::updatedPartySize(): a row for every seat, and the rows past the seat count blank. Those are
        // blanked, never removed: a removed row is sent as the text "__rm__", which Livewire sets on its copy of the
        // list and so never finds equal to the server's shorter one. The ceiling is the number box's own max, which is
        // the server's maxSeats.
        wire.$watch('partySize', (value) => {
            const seats = Math.min(parseInt(this.$refs.party?.max, 10), parseInt(value, 10));

            // Blank while the box is cleared to be retyped, which the server leaves alone too.
            if (!(seats >= 1)) return;

            while (wire.participants.length < seats) wire.participants.push({ ...blank });
            for (let i = seats; i < wire.participants.length; i++) wire.participants[i] = { ...blank };
        });
    },
});
