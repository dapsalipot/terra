/**
 * The trips on My trips: one list, and the open trip beside it. On a phone they are two screens, the list and then the trip tapped.
 *
 * Your page works the same way with its parts in place of trips: the component keeps the open one in an `open` property, each list
 * button is `rail-KEY`, and the open one's title is `offering-title-KEY`.
 *
 * Opening a trip is a history entry (the page's `trip` address property pushes one), so the phone's Back button returns to the list.
 * The "All trips" button has to do the same, not push the list on top of the trip, or Back would walk into the trip just left. And
 * a phone hides one screen while it shows the other, which takes the focus with it, so every move puts the focus where it went:
 * the trip's title, or the trip's button in the list.
 */
export default () => ({
    /** Opens a trip from the list. `button` is the trip's own button, which a phone has hidden once the trip is open. */
    async pick(key, button) {
        if (this.$wire.$get('open') === key) return;

        await this.$wire.$set('open', key);
        // this entry came from the list, so "All trips" can step back to it instead of adding to the history
        history.replaceState({ ...history.state, fromList: true }, '');

        if (button.offsetParent) return; // from a laptop's width both screens show, and nothing was lost

        window.scrollTo({ top: 0 });
        document.getElementById(`offering-title-${key}`)?.focus({ preventScroll: true });
    },

    /** Goes back to the list from the trip `key`: a step back in the history when the list is what came before it. */
    async leave(key) {
        if (history.state?.fromList) history.back();
        else this.$wire.$set('open', '');

        // the list is on screen once the server's answer is in
        const button = () => document.getElementById(`rail-${key}`);
        for (let waited = 0; ! button()?.offsetParent && waited < 3000; waited += 50) {
            await new Promise((resolve) => setTimeout(resolve, 50));
        }

        button()?.focus();
    },
});
