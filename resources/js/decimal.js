/**
 * Exact arithmetic for previews in forms. Numbers are whole ten-thousandths in a BigInt, because
 * ordinary JavaScript numbers lose rupiah on large amounts. The server always calculates again.
 */
export const ONE = 10_000n;

const PATTERN = /^(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,4})\d*)?$/;

/**
 * Reads "1.250.000,5" the Indonesian way. Returns null for anything that is not a number.
 */
export function parse(text) {
    const match = PATTERN.exec(String(text ?? '').trim().replace(/^Rp\.?\s*/i, ''));

    if (!match) {
        return null;
    }

    return BigInt(match[0].split(',')[0].replaceAll('.', '')) * ONE + BigInt((match[1] ?? '').padEnd(4, '0'));
}

export function format(value, maxDecimals = 4) {
    const rounded = divide(value, 10n ** BigInt(4 - maxDecimals)) * 10n ** BigInt(4 - maxDecimals);
    const size = rounded < 0n ? -rounded : rounded;
    const whole = String(size / ONE).replace(/\B(?=(\d{3})+$)/g, '.');
    const fraction = String(size % ONE).padStart(4, '0').replace(/0+$/, '');

    return `${rounded < 0n ? '-' : ''}${whole}${fraction ? `,${fraction}` : ''}`;
}

/** Whole amounts without decimals, and all others with two of them, like the server. */
export const rupiah = (value) => `${value < 0n ? '-' : ''}Rp${format(value < 0n ? -value : value, 2).replace(/,\d$/, '$&0')}`;

/**
 * Division that rounds halves away from zero, like the server.
 */
export function divide(numerator, denominator) {
    const half = denominator / 2n;

    return numerator < 0n ? -((-numerator + half) / denominator) : (numerator + half) / denominator;
}

/**
 * The product of two numbers, rounded to a number of decimals.
 */
export function multiply(a, b, decimals = 4) {
    const step = 10n ** BigInt(4 - decimals);

    return divide(a * b, ONE * step) * step;
}
