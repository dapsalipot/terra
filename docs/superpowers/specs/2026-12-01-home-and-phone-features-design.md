# Home page: what joiners and hosts get. Phone sign-up: on the photo

2026-12-01. Approved and built the same day. For screens below 1024px it replaces the phone first screen in `2026-12-01-signup-two-screens-design.md`.

## Why

"on the hero section lets add a that will scroll to the map/user features and another that will scroll to the host features then lets show more details for the user and the host accounts make sure the UI is clean and easy."

And for the phone sign-up: "add here the image backdrop too on the features section and then remove the card and improve the ui". Its drawings still have a search bar and a Follow button, which look clickable.

## Goals

- From the first screen, a visitor can jump to what joiners get or what hosts get.
- The home page shows everything each account does.
- The phone sign-up matches the wide one: the photo, light words, one simple card per step.

## Not goals

- No change to the wide sign-up, the form, the log-in page, the trip rows or the top of the hero.
- No new features, feature wording, photos or libraries. The only new words are the headings and link labels below.

## It fails if

- a link or tab is hard to tap, or anything that isn't a link or button looks like one;
- the page shows a feature, label or number the app doesn't have, or a Premium part reads as free;
- on a 375×667 or 360×780 phone, the hero's buttons and links are not on the first screen above the bottom bar;
- the phone sign-up's first screen cuts anything off.

## Approaches

**Phone sign-up.** A: the wide sign-up's cards on the photo. B: only words on the photo, calmer but with no pictures. **Chosen: A.**

**Hero links.** At the foot of the photo, in place of "Where to next?": tidy, but a 375×667 phone shows them only after scrolling. Under each button: each sits with the sign-up it belongs to. **Chosen: under each button**, drawn as full buttons because plain text there was "a bit hard to click".

**Home sections.** Tabs, one step at a time with a large card: short, but three steps in four are hidden. All four at once: nothing hidden, more text. Alternating picture rows: dropped as far too long. **Chosen: all four at once on wide screens, tabs on phones** ("option 1 on mobile, option 2 on desktop. on mobile. make it tabs").

## Design

Mock-ups: `mock.js` and `hero.js` in the git-ignored `.superpowers/sdd/2026-12-01-home-and-phone-features/`.

### Hero links

- Under **Create an account**: "For Joiners". Under **Host your Trips**: "For Hosts". Each has a down arrow. (They first read "What joiners get" and "What hosts get"; reworded the same day.)
- See-through buttons with a light outline, as wide as the button above, 48px tall (46px on phones). The whole shape is the link.
- The note under the buttons moves below them. "Where to next?" stays.
- On phones the buttons start about 14px higher, so the buttons and the links stay above the bottom bar.
- They go to the joiner section and the host section, which stop below the top bar. The page glides there, or jumps for visitors who ask for less motion.
- A signed-in host sees only "For Hosts", under **Create a trip**. Joiners and admins, whose hero has no buttons, see no links.

### The joiner section

The pine map block grows. Everyone sees it, as today.

- Top: the eyebrow becomes "For joiners · Your Philippines". The headline, line, button and map stay as they are, with a guest's example map or a joiner's own, and the map credit.
- Under a thin line: "With a joiner account", then the four steps.

### The host section

It replaces the sand block. Guests and hosts see it, as today.

- The Mount Pulag photo behind it, under a flat dark shade, with light words.
- Top: "For hosts", then the heading, line, button and counts as today, for a guest and for a signed-in host. On wide screens the "Your own page" card sits beside them, tagged **Example**.
- Under a thin line: "With a host account", then the four steps.
- The three numbered "how it works" points go.

### How the four steps show

The words and icons come from the sign-up's feature list (`App\Support\SignupTour::STEPS`), so both pages always say the same.

- **1024px and wider:** four columns split by thin lines. Each has its icon, title, one-line summary, every feature, and its Premium note if it has one.
- **Below 1024px:** four tabs (Find, Book, Trip day, Your map; or Your page, Post, Fill seats, Run it) with a line under the picked one. The step shows its card from the wide sign-up tagged **Example**, then its title, summary, every feature and Premium note. Tabs work by tap and arrow keys. They don't move on by themselves, and the section is as tall as the picked step.

### Phone sign-up, first screen (below 1024px)

The photo fills the screen under the wide sign-up's shade, with light words and no white box. Top to bottom:

1. logo and the line under it;
2. the Joiner / Host switch, see-through, the picked side cream;
3. four tabs with a line under the picked one. The coloured icon squares and the dots go;
4. the step's card from the wide sign-up, with **Example**;
5. the step's title, then by screen height:
   - **760px and up:** a list of up to four features shows whole, with its Premium note and no button. A longer list shows its first three and **See all features**;
   - **700 to 759px:** the summary and **See all features**;
   - **under 700px:** only **See all features**;
6. **Register Now**, and "Already have an account? Log in".

The bottom tray keeps the full list, the Premium note and Register Now, and loses its picture. With that, the old drawings and their styles are removed. Swiping, arrow keys, the tray's behaviour and focus, changing sides and Register Now work as before. The form screen below keeps its light look.

## Checks

- Page tests: the links show to the right people and point at sections that exist; a guest gets every feature of both sides; a joiner gets no host section; the numbered points and old drawings are gone.
- Browser tests: four columns at 1440×900 and 1024×650; below that the tabs switch and nothing is cut off; each hero link lands on its section; the hero buttons and links fit above the bottom bar at 375×667 and 360×780; the phone sign-up fits at 360×560, 375×548, 375×667, 376×900 and 390×844.
- Words on the photo (hero links, host section, phone sign-up) pass WCAG AA.
- Only Chrome is tested. Real iPhone Safari is not.

## Calls made here, to check

1. **Small tablets get the tabs too** (below 1024px), because four columns would be too narrow.
2. **Signed-in hosts see only the hosts link; joiners see none.**
3. **The home tabs wait to be tapped.** Only the wide sign-up tour moves by itself.
4. **The tray loses its picture**, since the same step's card is on the screen behind it.

## Left to the build

How the pages share the cards, the feature list and the tab code; exact spacing and sizes within the rules above.
