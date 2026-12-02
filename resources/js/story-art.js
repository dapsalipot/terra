// What every story picture shares, the map's (share-map.js) and a trip's (share-trip.js): the canvas size, the brand's
// colours and type, the signpost and the logo, and the share sheet. Each picture's own drawing stays beside it.

export const WIDTH = 1080;
export const HEIGHT = 1920;
export const PINE = '#2C3826';
export const CREAM = '#F7F4EC';
export const INK = '#1F1C15';
export const TERRA = '#BC4B26';
// The signpost from components/wordmark.blade.php, a post and a notched board in a 96 square.
const POST = 'M45 40h6a3 3 0 0 1 3 3v46a3 3 0 0 1-3 3h-6a3 3 0 0 1-3-3V43a3 3 0 0 1 3-3Z';
const BOARD = 'M15 14H81A5 5 0 0 1 86 19V24L81 28.5L86 33V43A5 5 0 0 1 81 48H15A5 5 0 0 1 10 43V37L15 32.5L10 28V19A5 5 0 0 1 15 14Z';

export const type = (size, weight = 400, family = 'Geist') => `${weight} ${size}px ${family}, sans-serif`;

// A canvas draws with whatever font has loaded, so the brand's are loaded first.
export const loadType = () => Promise.all([type(40), type(40, 600), type(40, 700), type(40, 600, 'Fredoka')].map((font) => document.fonts.load(font)));

/**
 * Text no wider than `max`, shrinking from `size` until it fits. `spacing` is the gap between letters in px, used only
 * where the canvas supports it.
 */
export function write(ctx, text, x, y, { size, weight = 400, color, align = 'left', max = WIDTH - 160, spacing = 0 }) {
    const spaced = spacing && 'letterSpacing' in ctx;
    let fitted = size;
    ctx.font = type(fitted, weight);
    if (spaced) ctx.letterSpacing = `${spacing}px`;
    while (fitted > 12 && ctx.measureText(text).width > max) {
        fitted -= 2;
        ctx.font = type(fitted, weight);
    }
    ctx.fillStyle = color;
    ctx.textAlign = align;
    ctx.textBaseline = 'alphabetic';
    ctx.fillText(text, x, y);
    if (spaced) ctx.letterSpacing = '0px';
}

export function drawSign(ctx, x, y, size, post) {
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
export function writeWord(ctx, x, y, size, color, baseline = 'middle') {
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
export function writeMark(ctx, x, y, size, color, centred = false) {
    ctx.font = type(size * 0.9, 600, 'Fredoka');
    const gap = size * 0.15;
    const left = centred ? x - (size + gap + ctx.measureText('joinr.ph').width) / 2 : x;
    drawSign(ctx, left, y - size / 2, size, color);
    writeWord(ctx, left + size + gap, y, size * 0.9, color);
}

export function shadow(ctx) {
    ctx.shadowColor = 'rgba(0, 0, 0, .45)';
    ctx.shadowBlur = 24;
}

/** The canvas as a PNG file, made as soon as it is drawn so that sharing can answer the tap straight away. Null if the browser could not make one. */
export async function fileFrom(canvas, name) {
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));

    return blob ? new File([blob], name, { type: 'image/png' }) : null;
}

/**
 * Opens the share menu with the file where there is one, otherwise calls `save` in the same tap. When the menu fails
 * (closing it is not a failure) that tap is already spent, and a browser may refuse a save nobody tapped for, so `failed`
 * is called instead, for the page to offer a button that saves.
 */
export function send(file, save, failed) {
    if (! navigator.canShare?.({ files: [file] })) {
        save();

        return;
    }

    // No await before this: the browser only lets a tap open the share menu.
    navigator.share({ files: [file] }).catch((error) => {
        if (error.name !== 'AbortError') failed();
    });
}

export function download(file) {
    const url = URL.createObjectURL(file);
    const link = Object.assign(document.createElement('a'), { href: url, download: file.name });
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
