// Share your map: story pictures (1080 × 1920) of a traveler's own map, drawn here in their browser from the outlines
// the map on the page already shows. A photo they add is read on the device and never uploaded.

const WIDTH = 1080;
const HEIGHT = 1920;
const VIEW = { width: 523, height: 900 }; // the map's viewBox (App\Support\Provinces::VIEWBOX)
const PINE = '#2C3826';
const CREAM = '#F7F4EC';
const INK = '#1F1C15';
const TERRA = '#BC4B26';
const LAND = '#56633f'; // a province not visited, on the pine poster
// The signpost from components/wordmark.blade.php, a post and a notched board in a 96 square.
const POST = 'M45 40h6a3 3 0 0 1 3 3v46a3 3 0 0 1-3 3h-6a3 3 0 0 1-3-3V43a3 3 0 0 1 3-3Z';
const BOARD = 'M15 14H81A5 5 0 0 1 86 19V24L81 28.5L86 33V43A5 5 0 0 1 81 48H15A5 5 0 0 1 10 43V37L15 32.5L10 28V19A5 5 0 0 1 15 14Z';

const type = (size, weight = 400, family = 'Geist') => `${weight} ${size}px ${family}, sans-serif`;

// A canvas draws with whatever font has loaded, so the brand's are loaded first.
const loadType = () => Promise.all([type(40), type(40, 600), type(40, 700), type(40, 600, 'Fredoka')].map((font) => document.fonts.load(font)));

/** Text no wider than `max`, shrinking from `size` until it fits. */
function write(ctx, text, x, y, { size, weight = 400, color, align = 'left', max = WIDTH - 160 }) {
    let fitted = size;
    ctx.font = type(fitted, weight);
    while (fitted > 12 && ctx.measureText(text).width > max) {
        fitted -= 2;
        ctx.font = type(fitted, weight);
    }
    ctx.fillStyle = color;
    ctx.textAlign = align;
    ctx.textBaseline = 'alphabetic';
    ctx.fillText(text, x, y);
}

/** "6 of 82 provinces", the count big and the rest beside it. */
function writeSummary(ctx, summary, x, y) {
    const [count, ...rest] = summary.split(' ');
    write(ctx, count, x, y, { size: 136, weight: 700, color: CREAM });
    const after = x + ctx.measureText(count).width + 28;
    write(ctx, rest.join(' '), after, y, { size: 68, weight: 600, color: CREAM, max: WIDTH - 80 - after });
}

/** The stats in two columns, each a small label over its figure. */
function writeStats(ctx, stats, { x, y, width, color, muted, align = 'left' }) {
    const column = width / 2;
    stats.forEach(({ label, value }, i) => {
        const left = x + (i % 2) * column + (align === 'center' ? column / 2 : 0);
        const top = y + Math.floor(i / 2) * 140;
        write(ctx, label.toUpperCase(), left, top, { size: 36, weight: 600, color: muted, align, max: column - 20 });
        write(ctx, value, left, top + 70, { size: 66, weight: 700, color, align, max: column - 20 });
    });
}

function drawSign(ctx, x, y, size, post) {
    ctx.save();
    ctx.translate(x, y);
    ctx.scale(size / 96, size / 96);
    ctx.fillStyle = post;
    ctx.fill(new Path2D(POST));
    ctx.fillStyle = TERRA;
    ctx.fill(new Path2D(BOARD));
    ctx.restore();
}

/** "joinr.ph" in the logo's type from `x`, with ".ph" in terracotta. Returns its width. */
function writeWord(ctx, x, y, size, color, baseline = 'middle') {
    ctx.font = type(size, 600, 'Fredoka');
    ctx.textAlign = 'left';
    ctx.textBaseline = baseline;
    const joinr = ctx.measureText('joinr').width;
    ctx.fillStyle = color;
    ctx.fillText('joinr', x, y);
    ctx.fillStyle = TERRA;
    ctx.fillText('.ph', x + joinr, y);

    return joinr + ctx.measureText('.ph').width;
}

/** The signpost and the word, the sign `size` tall and centred on `y`; centred on `x` too when `centred`. */
function writeMark(ctx, x, y, size, color, centred = false) {
    ctx.font = type(size * 0.9, 600, 'Fredoka');
    const gap = size * 0.15;
    const left = centred ? x - (size + gap + ctx.measureText('joinr.ph').width) / 2 : x;
    drawSign(ctx, left, y - size / 2, size, color);
    writeWord(ctx, left + size + gap, y, size * 0.9, color);
}

/** Diagonal stripes for a province only older trips reached, like the map's (components/province-map.blade.php). */
function stripes(ctx) {
    const tile = Object.assign(document.createElement('canvas'), { width: 36, height: 36 });
    const draw = tile.getContext('2d');
    draw.fillStyle = LAND;
    draw.fillRect(0, 0, 36, 36);
    draw.fillStyle = '#D9CDB4';
    draw.fillRect(0, 0, 10, 36);
    const pattern = ctx.createPattern(tile, 'repeat');
    pattern.setTransform(new DOMMatrix().rotate(45).scale(0.25));

    return pattern;
}

const mapWidth = (height) => (height * VIEW.width) / VIEW.height;

// The map's shades, a deeper one for each trip up to five, from the stylesheet the map itself uses (--map-1 to 5).
const shades = () => {
    const style = getComputedStyle(document.documentElement);

    return [1, 2, 3, 4, 5].map((level) => style.getPropertyValue(`--map-${level}`).trim());
};

/** The traveler's map `height` tall with its top left at (x, y): the page's own outlines, filled as `data` says. */
function drawMap(ctx, data, { x, y, height, empty, outline }) {
    const scale = height / VIEW.height;
    const locked = stripes(ctx);
    const shade = shades();

    ctx.save();
    ctx.translate(x, y);
    ctx.scale(scale, scale);
    ctx.lineJoin = 'round';
    ctx.lineWidth = 1.5 / scale;
    ctx.strokeStyle = outline;

    document.querySelectorAll('.province-map [data-province]').forEach((province) => {
        const key = province.dataset.province;
        const trips = data.filled[key] ?? 0;
        const shape = new Path2D(province.getAttribute('d'));

        ctx.fillStyle = trips ? shade[Math.min(trips, 5) - 1] : data.locked.includes(key) ? locked : empty;
        ctx.fill(shape);
        ctx.stroke(shape);
    });

    ctx.restore();
}

function shadow(ctx) {
    ctx.shadowColor = 'rgba(0, 0, 0, .45)';
    ctx.shadowBlur = 24;
}

/** A see-through map with a soft shadow: drawn apart, then laid down whole, so provinces do not shade each other. */
function drawShadowedMap(ctx, data, options) {
    const layer = Object.assign(document.createElement('canvas'), { width: WIDTH, height: HEIGHT });
    drawMap(layer.getContext('2d'), data, options);
    ctx.save();
    shadow(ctx);
    ctx.drawImage(layer, 0, 0);
    ctx.restore();
}

/** The map on pine. A free one ends in a strip that invites whoever sees it to joinr.ph. */
function paintPoster(ctx, data) {
    ctx.fillStyle = PINE;
    ctx.fillRect(0, 0, WIDTH, HEIGHT);

    write(ctx, data.heading, 80, 150, { size: 48, color: '#c9c5b6' });
    writeSummary(ctx, data.summary, 80, 292);
    const height = data.premium ? 1130 : 1070;
    drawMap(ctx, data, { x: (WIDTH - mapWidth(height)) / 2, y: 320, height, empty: LAND, outline: PINE });
    writeStats(ctx, data.stats, { x: 80, y: data.premium ? 1540 : 1500, width: WIDTH - 160, color: CREAM, muted: '#b8b4a4' });

    if (data.premium) {
        writeMark(ctx, 80, 1840, 64, CREAM);

        return;
    }

    ctx.fillStyle = CREAM;
    ctx.fillRect(0, 1690, WIDTH, HEIGHT - 1690);
    ctx.fillStyle = PINE;
    ctx.beginPath();
    ctx.roundRect(80, 1745, 120, 120, 28);
    ctx.fill();
    drawSign(ctx, 92, 1757, 96, CREAM);
    write(ctx, 'Find your next trip on', 240, 1792, { size: 44, color: INK, max: WIDTH - 320 });
    writeWord(ctx, 240, 1862, 74, PINE, 'alphabetic');
}

/** Their photo, cropped to fill, under the stats on a dark foot, with a small map in the corner. */
function paintPhoto(ctx, data, photo) {
    const scale = Math.max(WIDTH / photo.naturalWidth, HEIGHT / photo.naturalHeight);
    const width = photo.naturalWidth * scale;
    const height = photo.naturalHeight * scale;
    ctx.drawImage(photo, (WIDTH - width) / 2, (HEIGHT - height) / 2, width, height);

    // At least 70% ink from y = 1360 down, so the words read even over a white sky.
    const shade = ctx.createLinearGradient(0, 0, 0, HEIGHT);
    [[0, 0.35], [0.45, 0.1], [1360 / HEIGHT, 0.72], [0.82, 0.85], [1, 0.92]]
        .forEach(([at, ink]) => shade.addColorStop(at, `rgba(31, 28, 21, ${ink})`));
    ctx.fillStyle = shade;
    ctx.fillRect(0, 0, WIDTH, HEIGHT);

    drawShadowedMap(ctx, data, {
        x: WIDTH - 60 - mapWidth(540), y: 60, height: 540, empty: 'rgba(255, 255, 255, .22)', outline: 'rgba(255, 255, 255, .85)',
    });
    ctx.save();
    shadow(ctx);
    writeMark(ctx, 80, 124, 72, CREAM);
    ctx.restore();

    write(ctx, data.heading, 80, 1450, { size: 48, color: '#e6e1d2' });
    write(ctx, data.summary, 80, 1558, { size: 96, weight: 700, color: '#fff' });
    writeStats(ctx, data.stats, { x: 80, y: 1650, width: WIDTH - 160, color: '#fff', muted: '#d6d2c4' });
}

/** Nothing behind it: the map, the total and the stats in white, to lay over their own story photo. */
function paintSticker(ctx, data) {
    drawShadowedMap(ctx, data, {
        x: (WIDTH - mapWidth(960)) / 2, y: 140, height: 960, empty: 'rgba(255, 255, 255, .18)', outline: 'rgba(255, 255, 255, .85)',
    });
    ctx.save();
    shadow(ctx);
    write(ctx, data.summary, WIDTH / 2, 1240, { size: 96, weight: 700, color: '#fff', align: 'center' });
    writeStats(ctx, data.stats, { x: 140, y: 1360, width: WIDTH - 280, color: '#fff', muted: '#f0ede4', align: 'center' });
    writeMark(ctx, WIDTH / 2, 1720, 76, '#fff', true);
    ctx.restore();
}

function paintAskForPhoto(ctx) {
    ctx.fillStyle = PINE;
    ctx.fillRect(0, 0, WIDTH, HEIGHT);
    write(ctx, 'Pick a photo to start', WIDTH / 2, HEIGHT / 2, { size: 64, weight: 600, color: CREAM, align: 'center' });
}

const PAINT = { poster: paintPoster, photo: paintPhoto, sticker: paintSticker };

export default function shareMap(data) {
    // Alpine only has to know when a picture is ready, so the photo and the file stay out of its reactive state.
    let photo = null;
    let file = null;
    let turn = 0;

    return {
        style: 'poster',
        ready: false,
        error: '',

        start() {
            if (! this.ready) this.draw();
        },

        choose(style) {
            this.style = style;
            this.error = '';
            this.draw();
        },

        async draw() {
            const mine = ++turn; // a later choice overtakes this one
            const style = this.style;
            this.ready = false;
            file = null;

            await loadType();
            if (mine !== turn) return;

            const canvas = this.$refs.canvas;
            const ctx = canvas.getContext('2d');
            ctx.clearRect(0, 0, WIDTH, HEIGHT);

            if (style === 'photo' && ! photo) {
                paintAskForPhoto(ctx);

                return;
            }

            PAINT[style](ctx, data, photo);

            // The file is made now, so that sharing can answer the tap straight away.
            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
            if (mine !== turn || ! blob) return;

            file = new File([blob], `joinr-philippines-${style}.png`, { type: 'image/png' });
            this.ready = true;
        },

        send() {
            if (! file) return;

            if (navigator.canShare?.({ files: [file] })) {
                // No await before this: the browser only lets a tap open the share menu.
                navigator.share({ files: [file] }).catch((error) => {
                    if (error.name !== 'AbortError') this.download();
                });

                return;
            }

            this.download();
        },

        download() {
            const url = URL.createObjectURL(file);
            const link = Object.assign(document.createElement('a'), { href: url, download: file.name });
            document.body.append(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },

        async pickPhoto(event) {
            const picked = event.target.files?.[0];
            event.target.value = ''; // so that the same photo can be picked again
            if (! picked) return;

            const url = URL.createObjectURL(picked);
            const image = new Image();
            image.src = url;

            try {
                await image.decode();
            } catch {
                this.error = "That picture couldn't be opened. Try another one.";

                return;
            } finally {
                URL.revokeObjectURL(url);
            }

            photo = image;
            this.error = '';
            this.style = 'photo';
            this.draw();
        },
    };
}
