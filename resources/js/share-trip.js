// Share a trip: story pictures (1080 × 1920) of one trip, drawn here in the viewer's browser from the card the page hands
// over (App\Support\TripCard). A photo they add is read on the device and never uploaded.

import { CREAM, HEIGHT, INK, PINE, TERRA, WIDTH, download as saveFile, drawSign, fileFrom, loadType, send as shareFile, shadow, type, write, writeMark, writeWord } from './story-art';

const MUTED = '#c9c5b6'; // quiet words on pine
const SOFT = '#b8b4a4';
const FOOT = '#e6e1d2'; // the dimmest words on the photo's dark foot
const STICKER = { width: 760, height: 600 }; // a small picture of its own, not a story: its canvas takes this size for it
const STAMP_ROOM = 160; // added under a stamped sticker, so that the stamp covers no words however long their lines run

/** A province's size and place in its own coordinates. A canvas path cannot say, so an SVG one is asked. */
function boxOf(d) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', d);
    svg.append(path);
    document.body.append(svg);
    const box = path.getBBox();
    svg.remove();

    return box;
}

/** The province as big as it goes inside the box, centred in it. */
function drawOutline(ctx, d, { x, y, width, height }, { fill, stroke, line }) {
    const box = boxOf(d);
    const scale = Math.min(width / box.width, height / box.height);

    ctx.save();
    ctx.translate(x + (width - box.width * scale) / 2 - box.x * scale, y + (height - box.height * scale) / 2 - box.y * scale);
    ctx.scale(scale, scale);
    ctx.lineJoin = 'round';
    ctx.lineWidth = line / scale;
    const shape = new Path2D(d);
    ctx.fillStyle = fill;
    ctx.fill(shape);
    ctx.strokeStyle = stroke;
    ctx.stroke(shape);
    ctx.restore();
}

/**
 * The joiner's passport stamp, as the passport page draws it (components/passport-stamp.blade.php): an opaque disc, so that it
 * reads on anything, terracotta when the host scanned them in and cream when not, leaning as that place's stamp does on the page.
 */
function drawStamp(ctx, stamp, { x, y, radius }) {
    const [disc, ink] = stamp.inked ? [TERRA, CREAM] : [CREAM, PINE];
    const words = stamp.name.trim().toUpperCase().split(/\s+/);
    let lines = [words.join(' ')];

    // Two lines at most, broken where the longer one is shortest.
    if (words.length > 1 && lines[0].length > 9) {
        const longer = (pair) => Math.max(pair[0].length, pair[1].length);
        lines = words.slice(1)
            .map((_, i) => [words.slice(0, i + 1).join(' '), words.slice(i + 1).join(' ')])
            .sort((a, b) => longer(a) - longer(b))[0];
    }

    const circle = (r) => {
        ctx.beginPath();
        ctx.arc(0, 0, r, 0, Math.PI * 2);
    };

    ctx.save();
    ctx.shadowColor = 'transparent';
    ctx.translate(x, y);
    ctx.rotate((stamp.tilt * Math.PI) / 180);

    circle(radius * 1.05); // a cream edge, which keeps a terracotta stamp off the terracotta province
    ctx.fillStyle = CREAM;
    ctx.fill();
    circle(radius);
    ctx.fillStyle = disc;
    ctx.fill();
    ctx.strokeStyle = ink;
    ctx.lineWidth = radius * 0.045;
    circle(radius * 0.88);
    ctx.stroke();
    ctx.lineWidth = radius * 0.015;
    circle(radius * 0.8);
    ctx.stroke();

    // One size for every line, as small as the longest needs to stay inside the inner ring.
    const room = radius * 1.4;
    ctx.font = type(radius * 0.31, 700);
    const widest = Math.max(...lines.map((line) => ctx.measureText(line).width));
    const size = radius * 0.31 * Math.min(1, room / widest);
    const top = lines.length === 1 ? size * 0.15 : -size * 0.4;
    lines.forEach((line, i) => write(ctx, line, 0, top + i * size * 1.1, { size, weight: 700, color: ink, align: 'center', max: room }));
    write(ctx, stamp.when, 0, radius * 0.52, { size: radius * 0.19, weight: 600, color: ink, align: 'center', max: radius * 1.15, spacing: 2 });
    ctx.restore();
}

/** A row of figures, each a small label over its value. */
function writeFigures(ctx, items, { x, y, width, color, muted, size }) {
    const column = width / items.length;

    items.forEach(({ label, value }, i) => {
        write(ctx, label.toUpperCase(), x + i * column, y, { size: 34, weight: 600, color: muted, max: column - 20, spacing: 3 });
        write(ctx, value, x + i * column, y + size, { size, weight: 700, color, max: column - 24 });
    });
}

/** `text` broken at its spaces into lines no wider than `max`, in the font the canvas has now. */
function wrap(ctx, text, max) {
    const lines = [];
    let line = '';

    for (const word of text.split(' ')) {
        const next = line ? `${line} ${word}` : word;

        if (line && ctx.measureText(next).width > max) {
            lines.push(line);
            line = word;
        } else {
            line = next;
        }
    }

    return [...lines, line];
}

const LETTERS = typeof Intl.Segmenter === 'function' ? new Intl.Segmenter() : null;

/** `text` without its last character as a person sees it, so a cut never leaves half an emoji, or a family of them with a joiner dangling. */
function dropLast(text) {
    const letters = LETTERS ? Array.from(LETTERS.segment(text), ({ segment }) => segment) : Array.from(text);

    return letters.slice(0, -1).join('');
}

/** `text` in at most `count` lines no wider than `max`, in the font the canvas has now. What does not fit ends the last line with an ellipsis. */
function fitLines(ctx, text, max, count) {
    const lines = wrap(ctx, text, max);
    if (lines.length <= count) return lines;

    let last = lines.slice(count - 1).join(' ');
    while (last.length > 1 && ctx.measureText(`${last}…`).width > max) last = dropLast(last).trimEnd();

    return [...lines.slice(0, count - 1), `${last}…`];
}

/** `lead` and `tail` as one line, the lead cut short and ended with an ellipsis until the line fits `max` in type two steps (4px) smaller than `size`, the least that `write` will shrink it to before words give way. */
function clip(ctx, lead, tail, { size, weight, spacing = 0, max = WIDTH - 160 }) {
    ctx.font = type(size - 4, weight);
    if ('letterSpacing' in ctx) ctx.letterSpacing = `${spacing}px`;
    while (lead.length > 1 && ctx.measureText(`${lead}${tail}`).width > max) lead = `${dropLast(dropLast(lead)).trimEnd()}…`; // the ellipsis of the last cut, and a letter
    if ('letterSpacing' in ctx) ctx.letterSpacing = '0px';

    return `${lead}${tail}`;
}

/** The trip's name in large type, three lines at most where it can be, centred in the box a province would have filled. */
function writeTitle(ctx, text, { x, y, width, height }) {
    const sizes = [150, 138, 126, 114, 102, 90, 78, 66, 54];
    let size = sizes.at(-1);
    let lines = [];

    for (const candidate of sizes) {
        ctx.font = type(candidate, 700);
        lines = wrap(ctx, text, width);

        if (lines.length <= 3) {
            size = candidate;
            break;
        }
    }

    const lead = size * 1.12;
    const first = y + (height - lead * lines.length) / 2 + size * 0.85;

    lines.forEach((line, i) => write(ctx, line, x, first + i * lead, { size, weight: 700, color: CREAM, max: width }));
}

/** The photo cropped to fill the whole picture. */
function drawCover(ctx, photo) {
    const scale = Math.max(WIDTH / photo.naturalWidth, HEIGHT / photo.naturalHeight);
    const width = photo.naturalWidth * scale;
    const height = photo.naturalHeight * scale;
    ctx.drawImage(photo, (WIDTH - width) / 2, (HEIGHT - height) / 2, width, height);
}

/** The province on pine with the place in large type and the figures. A free poster ends in a strip that invites whoever sees it to joinr.ph. */
function paintPoster(ctx, card) {
    ctx.fillStyle = PINE;
    ctx.fillRect(0, 0, WIDTH, HEIGHT);

    // The host or the joiner's name is the part that gives way, never the date after it.
    const dot = card.top.lastIndexOf(' · ');
    const top = dot < 0 ? card.top : clip(ctx, card.top.slice(0, dot), card.top.slice(dot), { size: 40, weight: 600, spacing: 4 });
    write(ctx, top, 80, 140, { size: 40, weight: 600, color: MUTED, spacing: 4 });

    // Under the province the title takes two lines at most, and a second one is made room for by a smaller province.
    ctx.font = type(56, 600);
    const title = card.outline ? fitLines(ctx, card.title, WIDTH - 160, 2) : [];
    const lift = Math.max(0, title.length - 1) * 60;
    const drop = card.figures.length ? 0 : 260; // with no figures, the province grows into their room and the words sit lower

    if (card.outline) {
        drawOutline(ctx, card.outline, { x: 120, y: 190, width: 840, height: 800 - lift + drop }, { fill: TERRA, stroke: CREAM, line: 7 });
    } else {
        // The stamp takes the top of the box the title would otherwise be centred in.
        const under = card.stamp ? 250 : 0;
        writeTitle(ctx, card.title, { x: 80, y: 190 + under, width: WIDTH - 160, height: 800 + drop - under });
    }

    if (card.stamp) drawStamp(ctx, card.stamp, { x: 875, y: 315, radius: 128 });

    write(ctx, card.place, 80, 1112 - lift + drop, { size: card.trail ? 140 : 170, weight: 700, color: CREAM });
    write(ctx, card.where, 80, 1182 - lift + drop, { size: 52, weight: 500, color: MUTED });

    title.forEach((line, i) => write(ctx, line, 80, 1272 - lift + drop + i * 60, { size: 56, weight: 600, color: CREAM }));
    if (card.as === 'joiner') write(ctx, `with ${card.host}`, 80, 1332 + drop, { size: 42, color: SOFT });

    if (card.figures.length) writeFigures(ctx, card.figures, { x: 80, y: 1400, width: WIDTH - 160, color: CREAM, muted: SOFT, size: 84 });
    if (card.more.length) writeFigures(ctx, card.more, { x: 80, y: 1574, width: WIDTH - 160, color: CREAM, muted: SOFT, size: 64 });

    if (card.premium) {
        writeMark(ctx, 80, 1840, 64, CREAM);

        return;
    }

    ctx.fillStyle = CREAM;
    ctx.fillRect(0, 1700, WIDTH, HEIGHT - 1700);
    ctx.fillStyle = PINE;
    ctx.beginPath();
    ctx.roundRect(80, 1752, 120, 120, 28);
    ctx.fill();
    drawSign(ctx, 92, 1764, 96, CREAM);
    write(ctx, 'Find your next trip on', 240, 1798, { size: 44, color: INK, max: WIDTH - 320 });
    writeWord(ctx, 240, 1866, 74, PINE, 'alphabetic');
}

/** Their photo, cropped to fill, with the place and the figures on a dark foot and the province small in a corner. */
function paintPhoto(ctx, card, photo) {
    drawCover(ctx, photo);

    // At least 70% ink from y = 1152 down, so the words read even over a white sky.
    const shade = ctx.createLinearGradient(0, 0, 0, HEIGHT);
    [[0, 0.35], [0.15, 0.08], [0.5, 0.1], [0.6, 0.74], [0.78, 0.86], [1, 0.92]]
        .forEach(([at, ink]) => shade.addColorStop(at, `rgba(31, 28, 21, ${ink})`));
    ctx.fillStyle = shade;
    ctx.fillRect(0, 0, WIDTH, HEIGHT);

    ctx.save();
    shadow(ctx);
    writeMark(ctx, 80, 124, 72, CREAM);
    if (card.outline) {
        drawOutline(ctx, card.outline, { x: WIDTH - 80 - 330, y: 70, width: 330, height: 420 }, { fill: 'rgba(255, 255, 255, .2)', stroke: 'rgba(255, 255, 255, .9)', line: 6 });
    }
    ctx.restore();

    if (card.stamp) drawStamp(ctx, card.stamp, { x: 200, y: 340, radius: 128 });

    write(ctx, clip(ctx, card.title.toUpperCase(), ` · ${card.date}`, { size: 38, weight: 600, spacing: 3 }), 80, 1296, { size: 38, weight: 600, color: FOOT, spacing: 3 });
    write(ctx, card.place, 80, 1440, { size: 150, weight: 700, color: '#fff' });
    write(ctx, card.where, 80, 1512, { size: 54, weight: 500, color: FOOT });
    if (card.figures.length) writeFigures(ctx, card.figures, { x: 80, y: 1620, width: WIDTH - 160, color: '#fff', muted: FOOT, size: 92 });
    // With no figures, this line takes their place under the place instead of standing alone at the very foot.
    write(ctx, card.line, 80, card.figures.length ? 1820 : 1620, { size: 42, color: FOOT });
}

function paintAskForPhoto(ctx) {
    ctx.fillStyle = PINE;
    ctx.fillRect(0, 0, WIDTH, HEIGHT);
    write(ctx, 'Pick a photo to start', WIDTH / 2, HEIGHT / 2, { size: 64, weight: 600, color: CREAM, align: 'center' });
}

/** The compact sticker has nothing behind it: all centred, white words with a soft shadow, or dark words with a white glow. */
function paintSticker(ctx, card, tone) {
    const light = tone === 'light';
    const main = light ? '#fff' : INK;
    const quiet = light ? '#f0ede4' : '#3a3628';
    const x = STICKER.width / 2;
    const figures = card.figures;
    const higher = figures.length ? 0 : 73; // with no figures, the words sit in the middle of the sticker
    const lower = figures.length ? 0 : -174; // and the date and the logo close up on them
    // Written twice, so that the shadow is deep enough for small words on a photo that is not the tone's best friend.
    const say = (text, y, { at = x, ...options }) => [0, 1].forEach(() => write(ctx, text, at, y, { align: 'center', max: STICKER.width - 80, ...options }));

    ctx.shadowColor = light ? 'rgba(0, 0, 0, .9)' : 'rgba(255, 255, 255, 1)';
    ctx.shadowBlur = 8;
    ctx.shadowOffsetY = light ? 1 : 0;

    say(clip(ctx, card.title.toUpperCase(), '', { size: 30, weight: 600, spacing: 4, max: STICKER.width - 80 }), 78 + higher, { size: 30, weight: 600, color: quiet, spacing: 4 });
    say(card.place, 176 + higher, { size: 104, weight: 700, color: main });
    say(card.where, 232 + higher, { size: 40, weight: 500, color: quiet });

    if (figures.length) {
        ctx.strokeStyle = light ? 'rgba(255, 255, 255, .7)' : 'rgba(31, 28, 21, .6)';
        ctx.lineWidth = 3;
        ctx.beginPath();
        ctx.moveTo(x - 60, 276);
        ctx.lineTo(x + 60, 276);
        ctx.stroke();

        figures.forEach(({ label, value }, i) => {
            const at = x + (i - (figures.length - 1) / 2) * 240;
            say(label.toUpperCase(), 336, { size: 27, weight: 600, color: quiet, at, max: 220, spacing: 3 });
            say(value, 404, { size: 62, weight: 700, color: main, at, max: 224 });
        });
    }

    // The joiners are said here only if the figures above have not said them already.
    const said = figures.some(({ label }) => label === 'With');
    const joiners = card.joiners && ! said ? `${card.joiners} JOINER${card.joiners === 1 ? '' : 'S'}` : null;
    say([card.date, joiners].filter(Boolean).join('  ·  '), 474 + lower + higher, { size: 28, weight: 600, color: quiet, spacing: 3 });
    writeMark(ctx, x, 546 + lower + higher, 52, main, true);

    if (card.stamp) drawStamp(ctx, card.stamp, { x, y: 672 + lower + higher, radius: 72 }); // under the logo
}

export default function shareTrip(card) {
    // Alpine only has to know when a picture is ready, so the photo and the file stay out of its reactive state.
    let photo = null;
    let file = null;
    let turn = 0;
    let pick = 0;

    return {
        style: 'poster',
        tone: 'light', // of the sticker's words
        ready: false,
        error: '',
        fileName: null,
        saveable: false, // after a share that failed, when saving is the viewer's next tap

        start() {
            if (! this.ready) this.draw();
        },

        choose(style) {
            if (style === 'sticker' && ! card.premium) return;

            pick++; // a photo still being read no longer decides the look
            this.style = style;
            this.error = '';
            this.draw();
        },

        chooseTone(tone) {
            this.tone = tone;
            this.draw();
        },

        async draw() {
            const mine = ++turn; // a later choice overtakes this one
            const { style, tone } = this;
            this.ready = false;
            this.saveable = false;
            this.fileName = null;
            file = null;

            await loadType();
            if (mine !== turn) return;

            // Setting the size also empties the canvas, and the sticker is not the size of a story.
            const canvas = this.$refs.canvas;
            [canvas.width, canvas.height] = style === 'sticker' ? [STICKER.width, STICKER.height + (card.stamp ? STAMP_ROOM : 0)] : [WIDTH, HEIGHT];
            const ctx = canvas.getContext('2d');

            if (style === 'photo' && ! photo) {
                paintAskForPhoto(ctx);

                return;
            }

            ({
                poster: () => paintPoster(ctx, card),
                photo: () => paintPhoto(ctx, card, photo),
                sticker: () => paintSticker(ctx, card, tone),
            })[style]();

            // The file is made now, so that sharing can answer the tap straight away.
            const made = await fileFrom(canvas, `joinr-${card.slug}-${style}.png`);
            if (mine !== turn || ! made) return;

            file = made;
            this.fileName = made.name;
            this.ready = true;
        },

        send() {
            if (! file) return;

            this.saveable = false;
            shareFile(file, () => this.download(), () => { this.saveable = true; });
        },

        download() {
            saveFile(file);
        },

        async pickPhoto(event) {
            const picked = event.target.files?.[0];
            event.target.value = ''; // so that the same photo can be picked again
            if (! picked) return;

            await this.show(URL.createObjectURL(picked), "That picture couldn't be opened. Try another one.");
        },

        async useCover() {
            await this.show(card.cover, "The trip's photo couldn't be opened.");
        },

        /** Reads the picture at `src`, then draws the photo look with it. */
        async show(src, failure) {
            const mine = ++pick; // a later pick, or a later choice of look, overtakes this one
            const image = new Image();
            // A cover on another host has to say that it may be drawn, or the canvas could not be saved.
            if (! src.startsWith('blob:')) image.crossOrigin = 'anonymous';
            image.src = src;

            try {
                await image.decode();
            } catch {
                if (mine === pick) this.error = failure;

                return;
            } finally {
                if (src.startsWith('blob:')) URL.revokeObjectURL(src);
            }

            if (mine !== pick) return;

            photo = image;
            this.error = '';
            this.style = 'photo';
            this.draw();
        },
    };
}
